<?php

namespace Tests\Feature;

use App\Models\ClubSanction;
use App\Models\User;
use App\Models\UserSanction;
use App\Support\AnneeUniversitaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;

class VieDesActivitesTest extends TestCase
{
    use CreeTablesMetier, RefreshDatabase;

    private User $president;

    private User $responsable;

    private User $administration;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withHeader('Origin', 'http://localhost:5173');
        DB::statement('CREATE TABLE IF NOT EXISTS etudiant (id_utilisateur TEXT PRIMARY KEY, apogee TEXT, niveau TEXT)');
        $this->creerTablesMetier();
        $this->president = $this->presidentDe(1);
        $this->responsable = User::factory()->create(['role' => User::ROLE_RESPONSABLE]);
        $this->administration = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
    }

    private function demander(User $user, int $activite, array $valeurs = [])
    {
        return $this->actingAs($user)->postJson('/api/reservations', [
            'id_activite' => $activite, 'espaces' => ['AMPHI-A'], 'heure_debut' => '09:00', 'heure_fin' => '11:00', 'motivation' => 'Atelier', ...$valeurs,
        ]);
    }

    public function test_une_salle_acceptee_bloque_les_creneaux_qui_se_chevauchent(): void
    {
        $arts = $this->presidentDe(2);
        $premiere = $this->demander($this->president, $this->activite())->assertCreated()->json('id');
        $deuxieme = $this->demander($arts, $this->activite(clubId: 2), ['heure_debut' => '10:00', 'heure_fin' => '12:00'])->assertCreated()->json('id');

        $this->actingAs($this->responsable)->postJson("/api/reservations/{$premiere}/decision", ['statut' => 'acceptee'])->assertOk();
        $this->actingAs($this->administration)->postJson("/api/reservations/{$deuxieme}/decision", ['statut' => 'acceptee'])->assertConflict();
        $this->actingAs($this->administration)->postJson("/api/reservations/{$deuxieme}/decision", ['statut' => 'refusee'])->assertUnprocessable();
        $this->actingAs($this->administration)->postJson("/api/reservations/{$deuxieme}/decision", ['statut' => 'refusee', 'commentaire' => 'Déjà prise'])->assertOk();

        $this->demander($arts, $this->activite(clubId: 2), ['heure_debut' => '10:30', 'heure_fin' => '12:00'])->assertConflict();
        $this->demander($arts, $this->activite(clubId: 2), ['heure_debut' => '11:00', 'heure_fin' => '12:00'])->assertCreated();
        $this->assertDatabaseHas('effectuer', ['id_club' => 1, 'id_reservation' => $premiere]);
    }

    public function test_une_demande_de_salle_respecte_les_droits_la_disponibilite_et_les_sanctions(): void
    {
        $activite = $this->activite();
        $this->demander($this->etudiant(), $activite)->assertForbidden();
        $this->demander($this->presidentDe(2), $activite)->assertForbidden();
        $this->demander($this->president, $activite, ['espaces' => ['SALLE-14']])->assertUnprocessable();
        $this->demander($this->president, $this->activite(['statut' => 'refusee']))->assertConflict();

        ClubSanction::create(['club_id' => 1, 'created_by' => $this->administration->getKey(), 'type' => 'restriction', 'capabilities' => ['book_room'], 'reason' => 'Retards']);
        $this->demander($this->president, $activite)->assertForbidden();
        $this->actingAs($this->president)->getJson('/api/reservations')->assertOk()->assertJsonPath('activites.0.id', $activite);
        $this->assertNotNull($this->getJson('/api/reservations')->json('activites.0.blocage'));
    }

    public function test_annuler_une_activite_libere_la_salle_et_previent_les_inscrits(): void
    {
        $activite = $this->activite();
        $inscrit = $this->etudiant();
        $reservation = $this->demander($this->president, $activite)->json('id');
        $this->actingAs($this->administration)->postJson("/api/reservations/{$reservation}/decision", ['statut' => 'acceptee'])->assertOk();
        $this->actingAs($inscrit)->postJson("/api/activites/{$activite}/inscription")->assertCreated();
        $this->actingAs($inscrit)->postJson("/api/activites/{$activite}/inscription")->assertOk();
        $this->assertSame(1, DB::table('participer')->count());

        $this->actingAs($inscrit)->postJson("/api/activites/{$activite}/annulation", ['commentaire' => 'x'])->assertForbidden();
        $this->actingAs($this->president)->postJson("/api/activites/{$activite}/annulation")->assertUnprocessable();
        $this->actingAs($this->president)->postJson("/api/activites/{$activite}/annulation", ['commentaire' => 'Météo'])->assertOk();

        $this->assertDatabaseHas('activite', ['id_activite' => $activite, 'statut' => 'annulee']);
        $this->assertDatabaseHas('reservation', ['id_reservation' => $reservation, 'statut_reservation' => 'annulee']);
        $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $inscrit->getKey()]);
        $this->actingAs($this->president)->postJson("/api/activites/{$activite}/annulation", ['commentaire' => 'x'])->assertConflict();
    }

    public function test_realiser_pointer_puis_archiver(): void
    {
        $future = $this->activite();
        $this->actingAs($this->president)->postJson("/api/activites/{$future}/realisation", ['cout_reel' => 10])->assertUnprocessable();

        $activite = $this->activite(['date_activite' => today()->toDateString()]);
        $present = $this->etudiant();
        $absent = $this->etudiant();
        foreach ([$present, $absent] as $etudiant) {
            $this->actingAs($etudiant)->postJson("/api/activites/{$activite}/inscription")->assertCreated();
        }

        $this->actingAs($this->president)->postJson("/api/activites/{$activite}/realisation", ['cout_reel' => 180.5])->assertOk();
        $this->assertDatabaseHas('activite', ['id_activite' => $activite, 'statut' => 'realisee', 'cout_reel' => 180.5]);
        $this->actingAs($absent)->deleteJson("/api/activites/{$activite}/inscription")->assertConflict();

        $this->actingAs($absent)->putJson("/api/activites/{$activite}/presences", ['presents' => []])->assertForbidden();
        $this->actingAs($this->president)->putJson("/api/activites/{$activite}/presences", ['presents' => [$present->getKey()]])
            ->assertOk()->assertJsonPath('message', 'Pointage enregistré : 1 présent.');
        $this->assertSame([$present->getKey()], DB::table('participer')->pluck('id_utilisateur')->all());

        $this->actingAs($this->president)->postJson("/api/activites/{$activite}/archivage")->assertForbidden();
        $this->actingAs($this->responsable)->postJson("/api/activites/{$activite}/archivage")->assertOk();
        $this->actingAs($this->president)->putJson("/api/activites/{$activite}/presences", ['presents' => []])->assertConflict();
    }

    public function test_soumettre_a_nouveau_apres_un_refus_garde_l_historique(): void
    {
        $activite = $this->activite(['statut' => 'en_attente']);
        $reservation = $this->demander($this->president, $activite)->json('id');
        $this->actingAs($this->responsable)->postJson("/api/activites/{$activite}/decision", ['statut' => 'refusee', 'commentaire' => 'Budget'])->assertOk();
        $this->assertDatabaseHas('reservation', ['id_reservation' => $reservation, 'statut_reservation' => 'refusee']);

        $corrige = ['id_club' => 1, 'nom' => 'Atelier Git', 'description' => 'Moins cher', 'date_activite' => today()->addWeek()->toDateString(), 'heure_debut' => '09:00', 'heure_fin' => '11:00', 'budget' => 50, 'demande_pdf' => UploadedFile::fake()->createWithContent('demande.pdf', '%PDF-1.4')];
        DB::table('club')->where('id_club', 1)->update(['id_utilisateur' => User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN])->getKey()]);
        $this->actingAs($this->president)->putJson("/api/activites/{$activite}", $corrige)->assertConflict();
        $this->actingAs($this->president)->postJson("/api/activites/{$activite}/resoumission", $corrige)->assertOk();
        $this->assertDatabaseHas('activite', ['id_activite' => $activite, 'statut' => 'en_attente', 'budget' => 50]);
        $this->assertSame(1, DB::table('decider')->count());
    }

    public function test_l_ade_propose_et_reserve_pour_son_annee(): void
    {
        $ade = $this->presidentAde();
        $idAde = DB::table('ade')->value('id_ade');
        $proposition = ['id_ade' => $idAde, 'nom' => 'Gala', 'description' => 'Fin d’année', 'date_activite' => today()->addWeek()->toDateString(), 'heure_debut' => '18:00', 'heure_fin' => '22:00', 'budget' => 5000, 'demande_pdf' => UploadedFile::fake()->createWithContent('demande.pdf', '%PDF-1.4')];

        $this->actingAs($this->president)->postJson('/api/activites', $proposition)->assertForbidden();
        $id = $this->actingAs($ade)->postJson('/api/activites', $proposition)->assertCreated()->json('id');
        $this->assertDatabaseHas('activite', ['id_activite' => $id, 'id_ade' => $idAde, 'statut' => 'en_attente']);
        $this->demander($ade, $id, ['heure_debut' => '18:00', 'heure_fin' => '22:00'])->assertCreated();
        $this->actingAs($ade)->getJson('/api/activites')->assertJsonPath('activites.0.id_activite', $id)->assertJsonPath('activites.0.modifiable', true);
        $this->actingAs($this->president)->getJson('/api/activites')->assertJsonCount(0, 'activites');
    }

    public function test_seul_le_personnel_gere_l_ade_de_l_annee_en_cours(): void
    {
        $this->actingAs($this->president)->postJson('/api/ade', ['email_ade' => 'ade@enset.test'])->assertForbidden();
        $id = $this->actingAs($this->responsable)->postJson('/api/ade', ['email_ade' => 'ade@enset.test'])->assertCreated()->json('id');
        $this->postJson('/api/ade', ['email_ade' => 'ade@enset.test'])->assertUnprocessable();

        foreach (['BDCC1', 'SDIA1', 'LE-SEG2', 'BDCC3'] as $niveau) {
            $this->putJson("/api/ade/{$id}/membres", ['id_utilisateur' => $this->etudiant($niveau)->getKey(), 'poste' => 'Présidente'])
                ->assertUnprocessable()->assertJsonValidationErrors('id_utilisateur');
        }
        $premiere = $this->etudiant('BDCC1');
        $this->putJson("/api/ade/{$id}/membres", ['id_utilisateur' => $premiere->getKey(), 'poste' => 'Vice-président'])->assertOk();
        $this->deleteJson("/api/ade/{$id}/membres/{$premiere->getKey()}")->assertOk();

        [$a, $b] = [$this->etudiant(), $this->etudiant()];
        $this->putJson("/api/ade/{$id}/membres", ['id_utilisateur' => $a->getKey(), 'poste' => 'Président'])->assertOk();
        $this->putJson("/api/ade/{$id}/membres", ['id_utilisateur' => $b->getKey(), 'poste' => 'Présidente'])->assertUnprocessable();

        // Final-year and suspended students cannot sit on the ADE bureau.
        $senior = $this->etudiant('SDIA2');
        $this->putJson("/api/ade/{$id}/membres", ['id_utilisateur' => $senior->getKey(), 'poste' => 'Trésorier'])
            ->assertUnprocessable()->assertJsonValidationErrors('id_utilisateur');

        $suspended = $this->etudiant('BDCC1');
        UserSanction::create([
            'user_id' => $suspended->getKey(),
            'created_by' => $this->administration->getKey(),
            'type' => UserSanction::TYPE_SUSPENSION,
            'reason' => 'Test suspension',
        ]);
        $this->putJson("/api/ade/{$id}/membres", ['id_utilisateur' => $suspended->getKey(), 'poste' => 'Trésorier'])
            ->assertUnprocessable()->assertJsonValidationErrors('id_utilisateur');

        $passee = DB::table('ade')->insertGetId(['annee_universitaire' => (new AnneeUniversitaire(AnneeUniversitaire::current()->debut - 1))->label()], 'id_ade');
        $this->putJson("/api/ade/{$passee}/membres", ['id_utilisateur' => $b->getKey(), 'poste' => 'Trésorier'])->assertUnprocessable();

        $this->actingAs($b)->getJson('/api/trombinoscopes')->assertOk()
            ->assertJsonPath('ade.membres.0.id', $a->getKey())
            ->assertJsonPath('clubs.1.bureau.0.fonction', 'Président')
            ->assertJsonPath('clubs.1.membres_visibles', false)
            ->assertJsonMissingPath('clubs.1.bureau.0.email');
        $this->getJson('/api/trombinoscopes/clubs/1')->assertNotFound();
    }

    public function test_le_calendrier_filtre_et_ne_montre_que_les_activites_publiques(): void
    {
        $ade = DB::table('ade')->insertGetId(['annee_universitaire' => '2026-2027'], 'id_ade');
        $validee = $this->activite();
        $this->activite(['statut' => 'en_attente', 'nom' => 'Secrète']);
        $gala = $this->activite(['id_ade' => $ade, 'nom' => 'Gala', 'statut' => 'realisee'], null);
        $reservation = $this->demander($this->president, $validee)->json('id');
        $this->actingAs($this->administration)->postJson("/api/reservations/{$reservation}/decision", ['statut' => 'acceptee']);

        $url = '/api/calendrier?debut='.today()->toDateString().'&fin='.today()->addDays(30)->toDateString();
        $this->actingAs($this->etudiant());
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'evenements')->assertDontSee('Secrète');
        $this->getJson($url.'&ade=1')->assertJsonCount(1, 'evenements')->assertJsonPath('evenements.0.id', $gala);
        $this->getJson($url.'&espace=AMPHI-A')->assertJsonCount(1, 'evenements')->assertJsonPath('evenements.0.salles', ['AMPHI-A']);
        $this->getJson($url.'&club=2')->assertJsonCount(0, 'evenements');
        $this->getJson($url.'&statut=en_attente')->assertUnprocessable();
    }

    public function test_les_documents_respectent_les_droits_et_l_avis_de_l_ade(): void
    {
        $activite = $this->activite();
        $etudiant = $this->etudiant();
        $this->actingAs($etudiant)->postJson("/api/activites/{$activite}/documents", ['type' => 'affiche'])->assertForbidden();
        $this->actingAs($this->president)->postJson("/api/activites/{$activite}/documents", ['type' => 'rapport'])->assertConflict();
        $this->postJson("/api/activites/{$activite}/documents", ['type' => 'affiche'])->assertCreated();
        $this->postJson("/api/activites/{$activite}/documents", ['type' => 'affiche'])->assertOk();
        $this->assertSame(1, DB::table('document')->count());

        $this->actingAs($etudiant)->getJson("/api/activites/{$activite}/documents/affiche")->assertOk();
        $this->getJson("/api/activites/{$activite}/documents/liste")->assertForbidden();
        $this->getJson('/api/clubs/1/rapport')->assertForbidden();

        $document = DB::table('document')->value('id_document');
        $this->actingAs($this->president)->postJson("/api/documents/{$document}/avis", ['favorable' => true])->assertForbidden();
        $ade = $this->presidentAde();
        $this->actingAs($ade)->postJson("/api/documents/{$document}/avis", ['favorable' => false])->assertUnprocessable();
        $this->postJson("/api/documents/{$document}/avis", ['favorable' => false, 'commentaire' => 'Logo absent'])->assertOk();
        $this->postJson("/api/documents/{$document}/avis", ['favorable' => true])->assertOk();
        $this->assertSame(1, DB::table('pre_valider')->count());
        $this->getJson('/api/documents')->assertJsonPath('documents.0.avis.favorable', true);

        UserSanction::create(['user_id' => $this->president->getKey(), 'created_by' => $this->administration->getKey(), 'type' => 'restriction', 'capabilities' => ['generate_documents'], 'reason' => 'Abus']);
        $this->actingAs($this->president)->postJson("/api/activites/{$activite}/documents", ['type' => 'liste'])->assertForbidden();
        $this->getJson('/api/clubs/1/rapport')->assertForbidden();
    }

    public function test_les_photos_suivent_les_droits_du_trombinoscope(): void
    {
        $jpeg = 'data:image/jpeg;base64,'.'/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDABsSFBcUERsXFhceHBsgKEIrKCUlKFE6PTBCYFVlZF9VXVtqeJmBanGQc1tdhbWGkJ6jq62rZ4C8ybqmx5moq6T/2wBDARweHigjKE4rK06kbl1upKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKSkpKT/wAARCAAIAAgDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDLooorsOQ//9k=';
        $membre = $this->etudiant();
        $exterieur = $this->etudiant();
        DB::table('adherer')->insert(['id_utilisateur' => $membre->getKey(), 'id_club' => 1]);

        $this->actingAs($membre)->putJson('/api/account/photo', ['photo' => 'data:image/jpeg;base64,'.base64_encode('<svg/>')])->assertUnprocessable();
        $url = $this->putJson('/api/account/photo', ['photo' => $jpeg])->assertOk()->json('data.photo');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->president)->get($url)->assertOk();
        $this->actingAs($exterieur)->get($url)->assertNotFound();

        $this->actingAs($this->president)->putJson('/api/account/photo', ['photo' => $jpeg])->assertOk();
        $publique = $this->actingAs($exterieur)->getJson('/api/trombinoscopes')->json('clubs.1.bureau.0.photo');
        $this->get($publique)->assertOk();

        $this->actingAs($this->president)->deleteJson('/api/account/photo')->assertOk()->assertJsonPath('data.photo', null);
        $demo = User::factory()->create(['email' => 'x@demo.enset.test']);
        $this->actingAs($demo)->putJson('/api/account/photo', ['photo' => $jpeg])->assertForbidden();
    }
}
