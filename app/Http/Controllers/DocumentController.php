<?php

namespace App\Http\Controllers;

use App\Enums\SanctionCapability;
use App\Enums\StatutActivite;
use App\Enums\StatutReservation;
use App\Enums\TypeDocument;
use App\Models\User;
use App\Services\Activites\ActiviteAccess;
use App\Services\Clubs\ClubAccess;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\TableKey;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DocumentController extends Controller
{
    private const LIMIT = 200;

    private const FAVORABLE = 'Avis favorable.';

    private const DEFAVORABLE = 'Avis défavorable.';

    public function __construct(
        private ActiviteAccess $access,
        private ClubAccess $clubs,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = $this->access->scope($user);
        $ade = $this->access->adeCourante($user);

        $lignes = DB::table('document as d')
            ->join('activite as a', 'a.id_activite', '=', 'd.id_activite')
            ->when(! $scope->isGlobal(), fn (Builder $q) => $q->where(fn (Builder $visible) => $visible
                ->whereExists(fn (Builder $s) => $s->from('proposer as p')
                    ->whereColumn('p.id_activite', 'a.id_activite')
                    ->whereIn('p.id_club', $scope->clubIds ?? []))
                ->when($ade !== null, fn (Builder $q) => $q->orWhere('a.id_ade', $ade['id']))
                ->orWhere(fn (Builder $affiches) => $affiches
                    ->where('d.type_document', TypeDocument::Affiche->value)
                    ->whereIn('a.statut', array_column(TypeDocument::Affiche->statutsActivite(), 'value')))))
            ->orderByDesc('d.date_creation')->orderByDesc('d.id_document')
            ->limit(self::LIMIT)
            ->get(['d.id_document', 'd.type_document', 'd.date_creation', 'a.id_activite', 'a.nom', 'a.date_activite', 'a.id_ade', 'a.statut']);

        $clubs = $this->nomsClubs($lignes->pluck('id_activite')->all());
        $avis = DB::table('pre_valider as pv')->join('ade as d', 'd.id_ade', '=', 'pv.id_ade')
            ->whereIn('pv.id_document', $lignes->pluck('id_document'))
            ->orderBy('pv.date_avis')
            ->get(['pv.id_document', 'pv.commentaire', 'pv.date_avis', 'd.annee_universitaire'])
            ->keyBy('id_document');

        return response()->json([
            'documents' => $lignes->map(fn (object $d) => [
                'id' => (int) $d->id_document,
                'type' => $d->type_document,
                'date_creation' => CarbonImmutable::parse($d->date_creation)->toIso8601String(),
                'id_activite' => (int) $d->id_activite,
                'activite' => $d->nom,
                'date_activite' => substr((string) $d->date_activite, 0, 10),
                'organisateur' => $clubs[(int) $d->id_activite] ?? 'ADE',
                'avis' => $this->avis($avis->get($d->id_document)),
                'peut_donner_avis' => $this->peutDonnerAvis($ade, $d),
            ]),
            'membre_ade' => $ade !== null,
        ]);
    }

    public function generer(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['type' => ['required', 'in:'.implode(',', array_column(TypeDocument::cases(), 'value'))]]);
        $type = TypeDocument::from($data['type']);
        $user = $request->user();

        $creation = DB::transaction(function () use ($user, $type, $id) {
            $activite = $this->access->trouver($id, verrou: true);
            $this->autoriser($user, $activite, $type);

            $existe = DB::table('document')->where('id_activite', $id)->where('type_document', $type->value)->exists();
            if ($existe) {
                return false;
            }

            TableKey::insert('document', 'id_document', [
                'objet' => Str::limit($type->objet((string) $activite->nom), 97),
                'type_document' => $type->value,
                'url_fichier' => "/documents/activites/{$id}/{$type->value}",
                'date_creation' => now(),
                'id_utilisateur' => DbSchema::acteur('document', $user->getKey()),
                'id_activite' => $id,
            ]);

            return true;
        });

        return response()->json([
            'message' => __('Document prêt.'),
            'url' => "/documents/activites/{$id}/{$type->value}",
        ], $creation ? 201 : 200);
    }

    public function show(Request $request, int $id, string $type): JsonResponse
    {
        $user = $request->user();
        $type = TypeDocument::tryFrom($type) ?? abort(404);
        $activite = $this->access->trouver($id);
        if ($type === TypeDocument::Affiche) {
            $this->exigerStatut($activite, $type);
        } else {
            $this->autoriser($user, $activite, $type);
        }

        $clubs = $this->nomsClubs([$id]);
        $contenu = [
            'type' => $type->value,
            'titre' => $type->label(),
            'genere_le' => now()->toIso8601String(),
            'activite' => [
                'nom' => $activite->nom,
                'description' => $activite->description,
                'date' => substr((string) $activite->date_activite, 0, 10),
                'heure_debut' => $activite->heure_debut,
                'heure_fin' => $activite->heure_fin,
                'lieu' => $activite->lieu,
                'salles' => DB::table('reservation as r')->join('porter_sur as ps', 'ps.id_reservation', '=', 'r.id_reservation')
                    ->where('r.id_activite', $id)->where('r.statut_reservation', StatutReservation::Acceptee->value)
                    ->orderBy('ps.num_espace')->distinct()->pluck('ps.num_espace'),
                'statut' => $activite->statut,
                'organisateur' => $clubs[$id] ?? 'ADE',
            ],
        ];

        if ($type === TypeDocument::Liste) {
            $contenu['participants'] = DB::table('participer as pa')
                ->join('users as u', 'u.id_utilisateur', '=', 'pa.id_utilisateur')
                ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
                ->where('pa.id_activite', $id)
                ->orderBy('u.nom')->orderBy('u.prenom')
                ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'e.apogee', 'e.niveau']);
        }
        if ($type === TypeDocument::Rapport) {
            $contenu['participants_total'] = DB::table('participer')->where('id_activite', $id)->count();
            $contenu['budget'] = $activite->budget === null ? null : (float) $activite->budget;
            $contenu['cout_reel'] = $activite->cout_reel === null ? null : (float) $activite->cout_reel;
            $contenu['decisions'] = DB::table('decider as d')->join('users as u', 'u.id_utilisateur', '=', 'd.id_utilisateur')
                ->where('d.id_activite', $id)->orderBy('d.date_decision')
                ->get(['d.id_decision as id', 'd.statut_validation as statut', 'd.date_decision as date', 'd.commentaire', 'u.prenom', 'u.nom']);
        }

        return response()->json($contenu);
    }

    public function rapportClub(Request $request, int $club): JsonResponse
    {
        $user = $request->user();
        $scope = $this->access->scope($user);
        $ligne = DB::table('club as c')->leftJoin('users as u', 'u.id_utilisateur', '=', 'c.id_utilisateur')
            ->where('c.id_club', $club)->first(['c.*', 'u.prenom', 'u.nom as nom_parrain']);
        abort_if($ligne === null, 404, __('Club introuvable.'));
        abort_unless($scope->isGlobal() || in_array($club, $scope->clubIds ?? [], true), 403, __('Vous n’avez pas accès à ce document.'));
        $this->exigerSansSanction($user, [$club]);

        $annee = AnneeUniversitaire::fromLabel((string) $request->query('annee', '')) ?? AnneeUniversitaire::current();

        return response()->json([
            'type' => 'rapport_club',
            'titre' => __('Rapport annuel du club'),
            'genere_le' => now()->toIso8601String(),
            'annee' => $annee->label(),
            'club' => [
                'nom' => $ligne->nom,
                'categorie' => $ligne->categorie,
                'email' => $ligne->email_club,
                'parrain' => trim(($ligne->prenom ?? '').' '.($ligne->nom_parrain ?? '')) ?: null,
                'membres' => DB::table('adherer')->where('id_club', $club)->count(),
            ],
            'bureau' => DB::table('bureau as b')->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
                ->join('users as u', 'u.id_utilisateur', '=', 'ap.id_utilisateur')
                ->where('b.id_club', $club)->whereBetween('b.date_debut_mandat', [$annee->start(), $annee->end()])
                ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'ap.fonction']),
            'activites' => DB::table('activite as a')
                ->whereExists(fn (Builder $s) => $s->from('proposer as p')->whereColumn('p.id_activite', 'a.id_activite')->where('p.id_club', $club))
                ->whereBetween('a.date_activite', [$annee->start(), $annee->end()])
                ->orderBy('a.date_activite')
                ->select(['a.id_activite as id', 'a.nom', 'a.date_activite as date', 'a.statut', 'a.budget', 'a.cout_reel'])
                ->selectSub(fn (Builder $s) => $s->from('participer as pa')->whereColumn('pa.id_activite', 'a.id_activite')->selectRaw('count(*)'), 'participants')
                ->get()
                ->map(fn (object $a) => [
                    ...(array) $a,
                    'date' => substr((string) $a->date, 0, 10),
                    'budget' => $a->budget === null ? null : (float) $a->budget,
                    'cout_reel' => $a->cout_reel === null ? null : (float) $a->cout_reel,
                    'participants' => (int) $a->participants,
                ]),
        ]);
    }

    public function preValider(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'favorable' => ['required', 'boolean'],
            'commentaire' => ['required_if:favorable,false', 'nullable', 'string', 'max:500'],
        ], ['commentaire.required_if' => __('Expliquez un avis défavorable.')]);

        $document = DB::table('document as d')->join('activite as a', 'a.id_activite', '=', 'd.id_activite')
            ->where('d.id_document', $id)
            ->first(['d.id_document', 'd.type_document', 'a.date_activite', 'a.statut']);
        abort_if($document === null, 404, __('Document introuvable.'));

        $ade = $this->access->adeCourante($user);
        abort_unless($this->peutDonnerAvis($ade, $document), 403, __('Seule l’ADE en cours donne un avis sur les affiches de son année.'));

        $commentaire = trim(($data['favorable'] ? self::FAVORABLE : self::DEFAVORABLE).' '.($data['commentaire'] ?? ''));
        DB::table('pre_valider')->updateOrInsert(
            ['id_ade' => $ade['id'], 'id_document' => $id],
            ['date_avis' => now(), 'commentaire' => $commentaire],
        );

        return response()->json(['message' => __('Avis enregistré.')]);
    }

    /**
     * @param  array{id: int, annee: string, president: bool}|null  $ade
     */
    private function peutDonnerAvis(?array $ade, object $document): bool
    {
        if ($ade === null || $document->type_document !== TypeDocument::Affiche->value || $document->statut !== StatutActivite::Validee->value) {
            return false;
        }
        $annee = AnneeUniversitaire::fromLabel($ade['annee']);
        $date = substr((string) $document->date_activite, 0, 10);

        return $date >= $annee->start() && $date <= $annee->end();
    }

    /**
     * @return array{favorable: bool, commentaire: string|null, date: string, ade: string}|null
     */
    private function avis(?object $ligne): ?array
    {
        if ($ligne === null) {
            return null;
        }
        $texte = (string) $ligne->commentaire;
        $favorable = ! Str::startsWith($texte, self::DEFAVORABLE);

        return [
            'favorable' => $favorable,
            'commentaire' => trim(Str::replaceStart($favorable ? self::FAVORABLE : self::DEFAVORABLE, '', $texte)) ?: null,
            'date' => CarbonImmutable::parse($ligne->date_avis)->toIso8601String(),
            'ade' => $ligne->annee_universitaire,
        ];
    }

    private function autoriser(User $user, object $activite, TypeDocument $type): void
    {
        $clubs = $this->access->clubsDe((int) $activite->id_activite);
        abort_unless($this->access->peutConsulter($user, $activite, $clubs), 403, __('Vous n’avez pas accès à ce document.'));
        $this->exigerSansSanction($user, $clubs);
        $this->exigerStatut($activite, $type);
    }

    private function exigerStatut(object $activite, TypeDocument $type): void
    {
        $this->access->exigerStatut($activite, $type->statutsActivite(), $type === TypeDocument::Rapport
            ? __('Le rapport est disponible quand l’activité est réalisée.')
            : __('Ce document est disponible quand l’activité est validée.'));
    }

    /**
     * @param  list<int>  $clubs
     */
    private function exigerSansSanction(User $user, array $clubs): void
    {
        $motif = $this->access->blocageCompte($user, SanctionCapability::GenerateDocuments);
        if ($motif === null && ! $this->clubs->isStaff($user)) {
            $motif = collect($this->access->blocagesParClub($user, $clubs, SanctionCapability::GenerateDocuments))->filter()->first();
        }
        abort_if($motif !== null, 403, (string) $motif);
    }

    /**
     * @param  list<int>  $activites
     * @return array<int, string>
     */
    private function nomsClubs(array $activites): array
    {
        return DB::table('proposer as p')->join('club as c', 'c.id_club', '=', 'p.id_club')
            ->whereIn('p.id_activite', $activites)
            ->orderBy('c.nom')
            ->get(['p.id_activite', 'c.nom'])
            ->groupBy('id_activite')
            ->map(fn ($clubs) => $clubs->pluck('nom')->implode(', '))
            ->all();
    }
}
