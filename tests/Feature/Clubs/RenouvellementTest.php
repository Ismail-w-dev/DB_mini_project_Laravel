<?php

namespace Tests\Feature\Clubs;

use App\Models\User;
use App\Notifications\AdminCommunicationMail;
use App\Services\Clubs\ArchivageClubs;
use App\Services\Clubs\Succession;
use App\Support\AdminRoles;
use App\Support\AnneeUniversitaire;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;

class RenouvellementTest extends TestCase
{
    use CreeTablesMetier, RefreshDatabase;

    private const PHOTO = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';

    private User $directeur;

    private User $parrain;

    private User $president;

    private User $vice;

    private User $nouveau;

    private int $bureau;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('etudiant', function (Blueprint $table) {
            $table->foreignUuid('id_utilisateur')->primary()->constrained('users', 'id_utilisateur')->cascadeOnDelete();
            $table->string('apogee', 50)->unique();
            $table->string('niveau', 50)->nullable();
        });
        $this->creerTablesMetier();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->travelTo('2027-10-04 10:00:00');
        Notification::fake();

        $this->directeur = User::factory()->create(['role' => User::ROLE_ADMINISTRATION, 'admin_role' => AdminRoles::DIRECTEUR]);
        $this->parrain = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN]);
        DB::table('marrain_parrain')->insert(['id_utilisateur' => $this->parrain->getKey(), 'departement' => 'Info']);
        DB::table('club')->where('id_club', 1)->update(['id_utilisateur' => $this->parrain->getKey()]);

        $this->president = $this->presidentDe(1);
        $this->vice = $this->etudiant('BDCC1');
        $this->nouveau = $this->etudiant('GLSID2');
        $this->bureau = (int) DB::table('bureau')->where('id_club', 1)->value('id_bureau');
        DB::table('appartenir')->insert(['id_bureau' => $this->bureau, 'id_utilisateur' => $this->vice->getKey(), 'fonction' => 'Vice-présidente']);
        DB::table('bureau')->where('id_bureau', $this->bureau)->update(['date_debut_mandat' => '2026-09-01']);
        DB::table('etudiant')->where('id_utilisateur', $this->president->getKey())->update(['niveau' => 'BDCC3']);
    }

    private function cloturer(array $selection = ['tous' => true])
    {
        return $this->actingAs($this->directeur)->postJson('/api/clubs/renouvellement/cloture', $selection);
    }

    private function ouvrir(array $selection = ['clubs' => [1]])
    {
        return $this->actingAs($this->directeur)->postJson('/api/clubs/renouvellement/ouverture', $selection);
    }

    private function envoyer(User $auteur, ?User $president = null)
    {
        return $this->actingAs($auteur)->postJson('/api/clubs/1/bureau-requests', [
            'trombinoscope' => [['user_id' => ($president ?? $this->nouveau)->getKey(), 'fonction' => 'Président', 'photo' => self::PHOTO]],
        ]);
    }

    private function proposer(User $auteur)
    {
        return $this->actingAs($auteur)->post('/api/activites', [
            'id_club' => 1, 'nom' => 'Atelier '.fake()->unique()->word(), 'description' => 'Initiation', 'date_activite' => today()->addMonth()->toDateString(),
            'heure_debut' => '09:00', 'heure_fin' => '11:00', 'budget' => 200,
            'demande_pdf' => UploadedFile::fake()->createWithContent('demande.pdf', '%PDF-1.4 test'),
        ], ['Accept' => 'application/json']);
    }

    private function etat(int $club = 1): array
    {
        return collect($this->actingAs($this->directeur)->getJson('/api/clubs/renouvellement')->assertOk()->json('clubs'))->firstWhere('id', $club);
    }

    public function test_le_cycle_complet_du_president_sortant_au_consultant(): void
    {
        $this->assertSame('a_cloturer', $this->etat()['etat']);
        $this->cloturer(['clubs' => [1]])->assertOk()->assertJsonPath('total', 1);
        $this->assertSame('a_ouvrir', $this->etat()['etat']);
        $this->assertDatabaseHas('appartenir', ['id_bureau' => $this->bureau, 'id_utilisateur' => $this->president->getKey()]);

        $this->proposer($this->president)->assertCreated();
        $this->actingAs($this->president)->getJson('/api/user')
            ->assertJsonPath('data.postes.0.statut', 'sortant')
            ->assertJsonPath('data.postes.0.fonction', 'Président sortant')
            ->assertJsonPath('data.postes.0.bureau_attendu', false);
        $this->getJson('/api/clubs/1')->assertJsonPath('abilities.manage_members', true)->assertJsonPath('responsable.moi', true);
        $this->envoyer($this->president)->assertUnprocessable();
        $this->proposer($this->vice)->assertForbidden();

        Notification::fake();
        $this->ouvrir(['clubs' => [1], 'echeance' => '2027-10-20'])->assertOk()->assertJsonPath('prevenus', ['Info'])->assertJsonPath('appels', []);
        Notification::assertSentTo($this->president, AdminCommunicationMail::class);
        Notification::assertNotSentTo($this->vice, AdminCommunicationMail::class);
        $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $this->president->getKey()]);
        $this->assertSame(['en_attente', '2027-10-20'], [$this->etat()['etat'], $this->etat()['echeance']]);
        $this->actingAs($this->president)->getJson('/api/user')->assertJsonPath('data.postes.0.bureau_attendu', true)->assertJsonPath('data.postes.0.echeance', '2027-10-20');

        $this->actingAs($this->nouveau)->getJson('/api/trombinoscopes')->assertJsonPath('clubs.1.bureau', []);
        $this->getJson('/api/clubs/1')->assertJsonPath('responsable', null);

        $demande = $this->envoyer($this->president)->assertCreated()->json('id');
        $this->assertSame('recu', $this->etat()['etat']);
        $this->actingAs($this->parrain)->postJson("/api/clubs/1/bureau-requests/{$demande}/approve", ['motif' => 'Très bien'])->assertForbidden();
        $this->actingAs($this->directeur)->postJson("/api/clubs/1/bureau-requests/{$demande}/refuse", ['motif' => 'Équipe incomplète'])->assertOk();
        $this->assertSame('refuse', $this->etat()['etat']);
        $this->proposer($this->president)->assertCreated();

        $demande = $this->envoyer($this->president)->assertCreated()->json('id');
        $this->actingAs($this->directeur)->postJson("/api/clubs/1/bureau-requests/{$demande}/approve", ['motif' => 'Bureau validé'])->assertOk();

        $actuel = (int) DB::table('bureau')->where('id_club', 1)->where('statut_mandat', 'actif')->value('id_bureau');
        $this->assertNotSame($this->bureau, $actuel);
        $this->assertSame([$this->nouveau->getKey()], DB::table('appartenir')->where('id_bureau', $actuel)->pluck('id_utilisateur')->all());
        $this->assertSame(2, DB::table('appartenir')->where('id_bureau', $this->bureau)->count());

        $this->actingAs($this->president)->getJson('/api/user')->assertJsonPath('data.postes.0.fonction', 'Consultant')->assertJsonPath('data.postes.0.president', false);
        $this->proposer($this->president)->assertForbidden();
        $this->getJson('/api/clubs/1')->assertOk()->assertJsonPath('est_membre', true)->assertJsonPath('abilities.manage_members', false)->assertJsonPath('consultants.0.id', $this->president->getKey());
        $this->proposer($this->nouveau)->assertCreated();
        $this->assertSame('en_fonction', $this->etat()['etat']);

        $this->actingAs($this->president)->deleteJson("/api/clubs/1/roles/{$this->president->getKey()}")->assertForbidden();
        $this->actingAs($this->directeur)->deleteJson("/api/clubs/1/roles/{$this->president->getKey()}")->assertOk();
        $this->actingAs($this->president)->getJson('/api/user')->assertJsonPath('data.postes', []);
    }

    public function test_seuls_le_directeur_et_l_adjointe_vie_etudiante_renouvellent_les_bureaux(): void
    {
        $adjointe = User::factory()->create(['role' => User::ROLE_ADMINISTRATION, 'admin_role' => AdminRoles::ADJOINT_VIE_ETUDIANTE]);
        $secretaire = User::factory()->create(['role' => User::ROLE_ADMINISTRATION, 'admin_role' => AdminRoles::SECRETAIRE_GENERAL]);
        $responsable = User::factory()->create(['role' => User::ROLE_RESPONSABLE]);

        foreach ([$secretaire, $responsable, $this->parrain, $this->president] as $user) {
            $this->actingAs($user)->getJson('/api/clubs/renouvellement')->assertForbidden();
            foreach (['cloture', 'ouverture', 'rappel'] as $action) {
                $this->postJson("/api/clubs/renouvellement/{$action}", ['tous' => true])->assertForbidden();
            }
        }
        $this->assertDatabaseHas('bureau', ['id_bureau' => $this->bureau, 'statut_mandat' => 'actif']);
        $this->actingAs($adjointe)->postJson('/api/clubs/renouvellement/cloture', ['clubs' => []])->assertUnprocessable();
        $this->postJson('/api/clubs/renouvellement/cloture', ['tous' => true])->assertOk()->assertJsonPath('total', 1);
    }

    public function test_la_cloture_groupee_ne_touche_que_les_clubs_choisis(): void
    {
        $this->presidentDe(2);
        $this->cloturer(['clubs' => [2]])->assertJsonPath('total', 1);
        $this->assertDatabaseHas('bureau', ['id_club' => 1, 'statut_mandat' => 'actif']);
        $this->assertDatabaseHas('bureau', ['id_club' => 2, 'statut_mandat' => 'termine']);
        $this->cloturer()->assertJsonPath('total', 1);
    }

    public function test_le_vice_president_prend_le_relais_si_le_president_a_quitte_l_ecole(): void
    {
        $this->cloturer();
        $this->president->forceFill(['archived_at' => now()])->save();
        $this->ouvrir()->assertJsonPath('prevenus', ['Info']);
        Notification::assertSentTo($this->vice, AdminCommunicationMail::class);

        $this->actingAs($this->vice)->getJson('/api/user')->assertJsonPath('data.postes.0.statut', 'interim')->assertJsonPath('data.postes.0.president', true);
        $this->proposer($this->vice)->assertCreated();
        $this->envoyer($this->vice)->assertCreated();
    }

    public function test_un_appel_est_lance_quand_le_president_et_le_vice_president_sont_partis(): void
    {
        $this->cloturer();
        foreach ([$this->president, $this->vice] as $parti) {
            $parti->forceFill(['archived_at' => now()])->save();
        }
        $finissant = $this->etudiant('GIL3');
        Notification::fake();
        $this->ouvrir()->assertJsonPath('prevenus', [])->assertJsonPath('appels', ['Info']);

        Notification::assertNothingSent();
        $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $this->nouveau->getKey(), 'emailed_at' => null]);
        $this->assertDatabaseMissing('admin_message_recipients', ['recipient_id' => $finissant->getKey()]);
        $this->assertDatabaseCount('admin_messages', 1);
        $this->assertSame('sans_responsable', $this->etat()['etat']);

        $this->actingAs($finissant)->postJson('/api/clubs/1/volontaires')->assertUnprocessable();
        $this->actingAs($this->nouveau)->postJson('/api/clubs/2/volontaires')->assertUnprocessable();
        $this->getJson('/api/clubs/1')->assertJsonPath('peut_se_proposer', true)->assertJsonPath('volontaires', []);
        $this->postJson('/api/clubs/1/volontaires', ['message' => 'Je veux relancer le club'])->assertCreated();
        $this->proposer($this->nouveau)->assertForbidden();

        $this->actingAs($this->directeur)->postJson('/api/clubs/1/responsable', ['id_utilisateur' => $this->etudiant()->getKey()])->assertUnprocessable();
        $this->postJson('/api/clubs/1/responsable', ['id_utilisateur' => $this->nouveau->getKey()])->assertOk();
        Notification::assertSentTo($this->nouveau, AdminCommunicationMail::class);
        $this->proposer($this->nouveau)->assertCreated();

        $demande = $this->envoyer($this->nouveau)->assertCreated()->json('id');
        $this->actingAs($this->directeur)->postJson("/api/clubs/1/bureau-requests/{$demande}/approve", ['motif' => 'Bureau validé'])->assertOk();
        $this->assertDatabaseCount('club_roles', 0);
    }

    public function test_retirer_le_president_sortant_passe_la_main_au_vice_president(): void
    {
        $this->cloturer();
        $this->ouvrir();
        Notification::fake();
        $this->actingAs($this->directeur)->deleteJson("/api/clubs/1/roles/{$this->president->getKey()}")->assertOk();
        Notification::assertSentTo($this->vice, AdminCommunicationMail::class);
        $this->proposer($this->president)->assertForbidden();
        $this->proposer($this->vice)->assertCreated();
    }

    public function test_ouvrir_dans_la_meme_annee_cree_un_bureau_vide_et_garde_l_ancien(): void
    {
        DB::table('bureau')->where('id_bureau', $this->bureau)->update(['date_debut_mandat' => AnneeUniversitaire::current()->start()]);
        $this->cloturer();
        $this->ouvrir()->assertJsonPath('ouverts', 1);
        $this->ouvrir()->assertJsonPath('ouverts', 0);

        $this->assertSame(2, DB::table('bureau')->where('id_club', 1)->count());
        $this->assertSame(2, DB::table('appartenir')->where('id_bureau', $this->bureau)->count());
        $this->assertSame('en_attente', $this->etat()['etat']);
    }

    public function test_les_mandats_ne_se_rouvrent_pas_pendant_l_ete(): void
    {
        $this->travelTo('2027-07-05 10:00:00');
        $this->cloturer()->assertJsonPath('total', 1);
        $this->ouvrir()->assertUnprocessable();
        $this->travelTo('2027-09-02 10:00:00');
        $this->ouvrir()->assertOk();
        $this->assertDatabaseHas('bureau', ['id_club' => 1, 'statut_mandat' => 'actif', 'date_debut_mandat' => '2027-09-01']);
    }

    public function test_les_rappels_sont_limites_a_un_par_jour(): void
    {
        $this->cloturer();
        $this->ouvrir();
        $rappel = fn () => $this->actingAs($this->directeur)->postJson('/api/clubs/renouvellement/rappel', ['tous' => true])->assertOk();
        $rappel()->assertJsonPath('prevenus', []);
        $this->travel(25)->hours();
        $rappel()->assertJsonPath('prevenus', ['Info']);
        $this->envoyer($this->president)->assertCreated();
        $this->travel(25)->hours();
        $rappel()->assertJsonPath('prevenus', []);
    }

    public function test_un_club_vide_est_archive_apres_trois_mois_puis_restaurable(): void
    {
        $archivage = app(ArchivageClubs::class);
        $this->assertSame([], $archivage->passer());
        $this->assertDatabaseHas('club_suivis', ['club_id' => 2]);
        $this->assertDatabaseMissing('club_suivis', ['club_id' => 1]);

        $this->travelTo('2028-01-03 10:00:00');
        $this->assertSame([], $archivage->passer());
        $this->travelTo('2028-01-04 10:00:00');
        $this->assertSame(['Arts'], $archivage->passer());

        $this->assertSame('archive', $this->etat(2)['etat']);
        $this->assertSame([1], array_column($this->actingAs($this->nouveau)->getJson('/api/clubs')->json('data'), 'id'));
        $this->getJson('/api/clubs/2')->assertNotFound();
        $this->actingAs($this->directeur)->getJson('/api/clubs/2')->assertOk()->assertJsonPath('archive_le', '2028-01-04');
        $this->postJson('/api/clubs/2/mandats')->assertConflict();
        $this->postJson('/api/clubs/2/restauration')->assertOk();
        $this->postJson('/api/clubs/2/mandats')->assertCreated();
        $this->assertSame([], $archivage->passer());
    }

    public function test_un_club_dirige_ou_avec_des_membres_n_est_jamais_archive(): void
    {
        $archivage = app(ArchivageClubs::class);
        $this->cloturer();
        $archivage->passer();
        $this->travelTo('2027-12-01 10:00:00');
        DB::table('adherer')->insert(['id_club' => 2, 'id_utilisateur' => $this->nouveau->getKey()]);
        $archivage->passer();
        $this->assertDatabaseMissing('club_suivis', ['club_id' => 1, 'archive_le' => null]);
        $this->travelTo('2028-02-01 10:00:00');
        $this->assertSame([], $archivage->passer());

        foreach ([$this->president, $this->vice] as $parti) {
            $parti->forceFill(['archived_at' => now()])->save();
        }
        $archivage->passer();
        $this->travelTo('2028-05-02 10:00:00');
        $this->assertSame(['Info'], $archivage->passer());
    }

    public function test_le_president_sortant_garde_ses_droits_avant_la_mise_a_jour_de_la_base(): void
    {
        Schema::drop('club_roles');
        Schema::drop('club_suivis');
        DB::table('bureau')->where('id_bureau', $this->bureau)->update(['statut_mandat' => 'termine']);

        $this->assertFalse(Succession::active());
        $this->proposer($this->president)->assertCreated();
        $this->getJson('/api/clubs')->assertOk();
        $this->getJson('/api/clubs/1')->assertOk()->assertJsonPath('responsable.type', 'sortant');
        $this->actingAs($this->directeur)->getJson('/api/clubs/renouvellement')->assertServiceUnavailable();
        $this->getJson('/api/trombinoscopes')->assertOk();
    }

    public function test_le_role_de_consultant_prend_fin_automatiquement_apres_un_an(): void
    {
        $this->cloturer(['clubs' => [1]])->assertOk();
        $this->ouvrir(['clubs' => [1]])->assertOk();
        $demandeId = (int) $this->envoyer($this->president)->assertCreated()->json('id');
        $this->actingAs($this->directeur)
            ->postJson("/api/clubs/1/bureau-requests/{$demandeId}/approve", ['motif' => 'Nouveau bureau validé'])
            ->assertOk();

        // Active during the 3rd-year academic year (2027-2028)
        $this->actingAs($this->president)->getJson('/api/clubs/1')
            ->assertOk()
            ->assertJsonCount(1, 'consultants')
            ->assertJsonPath('consultants.0.id', $this->president->getKey());
        $this->assertSame([1], app(Succession::class)->clubsConseilles($this->president));

        // Still active in May of the same academic year
        $this->travelTo('2028-05-15 10:00:00');
        $this->actingAs($this->president)->getJson('/api/clubs/1')
            ->assertOk()
            ->assertJsonCount(1, 'consultants');

        // Stops automatically after 1 year (start of next academic year 2028-2029, once graduated after 3rd year)
        $this->travelTo('2028-09-01 10:00:00');
        $this->actingAs($this->president)->getJson('/api/clubs/1')
            ->assertOk()
            ->assertJsonCount(0, 'consultants');
        $this->assertSame([], app(Succession::class)->clubsConseilles($this->president));
        $this->actingAs($this->president)->getJson('/api/user')
            ->assertOk()
            ->assertJsonCount(0, 'data.postes');

        // Purging on next cycle cleanup removes the stale consultant row cleanly
        $this->assertSame(1, app(Succession::class)->purgerConsultantsExpires(1));
        $this->assertDatabaseMissing('club_roles', [
            'club_id' => 1,
            'user_id' => $this->president->getKey(),
            'role' => Succession::CONSULTANT,
        ]);
    }
}
