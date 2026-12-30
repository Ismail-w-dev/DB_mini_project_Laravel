<?php

namespace App\Http\Controllers\Ade;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Administration\AuditService;
use App\Services\Clubs\ClubAccess;
use App\Services\Clubs\MandatsEtudiant;
use App\Support\AdminRoles;
use App\Support\AnneeUniversitaire;
use App\Support\Fonctions;
use App\Support\Niveaux;
use App\Support\Photos;
use App\Support\TableKey;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdeController extends Controller
{
    public function __construct(
        private ClubAccess $clubs,
        private AuditService $audit,
    ) {}

    public function trombinoscope(Request $request): JsonResponse
    {
        $user = $request->user();
        $courante = AnneeUniversitaire::current();
        $annee = AnneeUniversitaire::fromLabel((string) $request->query('annee', '')) ?? $courante;

        $ade = DB::table('ade')->where('annee_universitaire', $annee->label())->first();
        $clubs = DB::table('club as c')
            ->when($annee->debut === $courante->debut, fn ($q) => $this->clubs->ouverts($q))
            ->orderBy('c.nom')
            ->get(['c.id_club', 'c.nom', 'c.categorie', 'c.logo']);
        $visibles = $this->clubs->visibleTo(DB::table('club as c'), $user)->pluck('c.id_club')->map(fn ($id) => (int) $id)->all();

        $bureaux = DB::table('bureau as b')
            ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
            ->join('users as u', 'u.id_utilisateur', '=', 'ap.id_utilisateur')
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->whereBetween('b.date_debut_mandat', [$annee->start(), $annee->end()])
            ->orderBy('u.nom')
            ->get(['b.id_club', 'b.id_bureau', 'u.id_utilisateur as id', 'u.prenom', 'u.nom', 'ap.fonction', 'e.niveau'])
            ->groupBy('id_club');
        $mandats = $this->mandats($annee);
        $bureaux = $bureaux->map(fn ($lignes, $club) => $annee->debut === $courante->debut && ! ($mandats[(int) $club]['ouvert'] ?? false)
            ? collect()
            : $lignes->where('id_bureau', $mandats[(int) $club]['id'] ?? null)->values());

        $membresAde = $ade === null ? collect() : $this->membres((int) $ade->id_ade);
        $photos = Photos::urls($membresAde->pluck('id')->merge($bureaux->flatten(1)->pluck('id')));

        $annees = DB::table('ade')->pluck('annee_universitaire')
            ->merge(DB::table('bureau')->whereNotNull('date_debut_mandat')->distinct()->pluck('date_debut_mandat')
                ->map(fn ($date) => AnneeUniversitaire::current(now()->parse($date))->label()))
            ->push($courante->label(), $annee->label())
            ->filter(fn ($label) => AnneeUniversitaire::fromLabel((string) $label) !== null)
            ->unique()->sortDesc()->values();

        return response()->json([
            'annee' => $annee->label(),
            'annee_courante' => $courante->label(),
            'annees' => $annees,
            'ade' => $ade === null ? null : [
                'id' => (int) $ade->id_ade,
                'email' => $ade->email_ade,
                'membres' => $this->trier($membresAde, $photos),
            ],
            'clubs' => $clubs->map(fn (object $club) => [
                'id' => (int) $club->id_club,
                'nom' => $club->nom,
                'categorie' => $club->categorie,
                'logo' => $club->logo,
                'bureau' => $this->trier($bureaux->get($club->id_club, collect()), $photos),
                'mandat_ouvert' => $annee->debut === $courante->debut ? ($mandats[(int) $club->id_club]['ouvert'] ?? null) : null,
                'membres_visibles' => in_array((int) $club->id_club, $visibles, true),
            ]),
            'peut_gerer' => AdminRoles::canManageAde($user),
        ]);
    }

    /**
     * @return array<int, array{id: int, ouvert: bool}>
     */
    private function mandats(AnneeUniversitaire $annee): array
    {
        $mandats = [];
        $lignes = DB::table('bureau')
            ->whereBetween('date_debut_mandat', [$annee->start(), $annee->end()])
            ->orderBy('id_bureau')
            ->get(['id_bureau', 'id_club', 'statut_mandat', 'date_debut_mandat', 'date_fin_mandat']);

        foreach ($lignes as $bureau) {
            $ouvert = MandatsEtudiant::estOuvert($bureau);
            if ($ouvert || ! ($mandats[(int) $bureau->id_club]['ouvert'] ?? false)) {
                $mandats[(int) $bureau->id_club] = ['id' => (int) $bureau->id_bureau, 'ouvert' => $ouvert];
            }
        }

        return $mandats;
    }

    public function membresClub(Request $request, int $club): JsonResponse
    {
        $visible = $this->clubs->visibleTo(DB::table('club as c'), $request->user())->where('c.id_club', $club)->exists();
        abort_unless($visible, 404, __('Club introuvable.'));

        $membres = DB::table('adherer as ad')
            ->join('users as u', 'u.id_utilisateur', '=', 'ad.id_utilisateur')
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->where('ad.id_club', $club)
            ->orderBy('u.nom')->orderBy('u.prenom')
            ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'e.niveau']);
        $photos = Photos::urls($membres->pluck('id'));

        return response()->json([
            'membres' => $membres->map(fn (object $m) => [...(array) $m, 'photo' => $photos[$m->id] ?? null]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->exigerStaff($request);
        $email = $this->email($request);
        $annee = AnneeUniversitaire::current()->label();

        return DB::transaction(function () use ($request, $email, $annee) {
            if (DB::table('ade')->where('annee_universitaire', $annee)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['ade' => __('L’ADE :annee existe déjà.', ['annee' => $annee])]);
            }

            $id = TableKey::insert('ade', 'id_ade', ['annee_universitaire' => $annee, 'email_ade' => $email]);
            $this->tracer($request, 'ade.creee', $id, $annee);

            return response()->json(['message' => __('ADE :annee créée.', ['annee' => $annee]), 'id' => $id], 201);
        });
    }

    public function update(Request $request, int $ade): JsonResponse
    {
        return $this->modifier($request, $ade, function (object $ligne) use ($request) {
            DB::table('ade')->where('id_ade', $ligne->id_ade)->update(['email_ade' => $this->email($request)]);
            $this->tracer($request, 'ade.modifiee', (int) $ligne->id_ade, $ligne->annee_universitaire);

            return response()->json(['message' => __('ADE mise à jour.')]);
        });
    }

    public function candidats(Request $request, int $ade): JsonResponse
    {
        $this->exigerStaff($request);
        $q = Str::lower(trim((string) $request->query('q', '')));
        if (mb_strlen($q) < 1) {
            return response()->json(['data' => []]);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';

        return response()->json([
            'data' => DB::table('users as u')
                ->join('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
                ->where('u.role', User::ROLE_ETUDIANT)
                ->whereNotNull('u.email_verified_at')
                ->when(User::canArchive(), fn (Builder $b) => $b->whereNull('u.archived_at'))
                ->whereNotExists(fn (Builder $s) => $s->from('composer as co')->where('co.id_ade', $ade)->whereColumn('co.id_utilisateur', 'u.id_utilisateur'))
                ->where(fn (Builder $b) => $b
                    ->whereRaw("lower(u.prenom || ' ' || u.nom) like ?", [$like])
                    ->orWhereRaw("lower(u.nom || ' ' || u.prenom) like ?", [$like])
                    ->orWhereRaw('lower(u.email) like ?', [$like])
                    ->orWhere('e.apogee', 'like', $like))
                ->orderBy('u.nom')->orderBy('u.prenom')
                ->limit(10)
                ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'e.apogee', 'e.niveau'])
                ->map(fn (object $row) => [
                    'id' => $row->id,
                    'prenom' => $row->prenom,
                    'nom' => $row->nom,
                    'apogee' => $row->apogee,
                    'niveau' => $row->niveau,
                    'eligible' => Niveaux::eligibleForBureau($row->niveau),
                ]),
        ]);
    }

    public function definirMembre(Request $request, int $ade): JsonResponse
    {
        return $this->modifier($request, $ade, function (object $ligne) use ($request) {
            $request->merge(['poste' => Fonctions::normaliser((string) $request->input('poste'))]);
            $data = $request->validate([
                'id_utilisateur' => ['required', 'uuid'],
                'poste' => ['required', 'string', 'max:50', 'regex:/^[\p{L}\p{M} \'’\-]+$/u'],
            ], attributes: ['id_utilisateur' => __('étudiant'), 'poste' => __('poste')]);

            $etudiant = User::find($data['id_utilisateur']);
            if ($etudiant === null || $etudiant->role !== User::ROLE_ETUDIANT || ! $etudiant->hasVerifiedEmail()) {
                throw ValidationException::withMessages(['id_utilisateur' => __('Choisissez un étudiant avec un compte confirmé.')]);
            }

            if ($etudiant->isSuspended()) {
                throw ValidationException::withMessages(['id_utilisateur' => __('Un étudiant suspendu ne peut pas siéger à l’ADE.')]);
            }

            $niveau = DB::table('etudiant')->where('id_utilisateur', $etudiant->getKey())->value('niveau');
            if (! Niveaux::eligibleForBureau($niveau)) {
                throw ValidationException::withMessages([
                    'id_utilisateur' => Niveaux::isFinalYear($niveau)
                        ? __('Les étudiants de dernière année (3e année ou Master 2) ne peuvent pas siéger au bureau de l’ADE.')
                        : __('Le niveau de cet étudiant n’est pas renseigné. L’administration doit le compléter.'),
                ]);
            }

            if (Fonctions::estPresident($data['poste']) && ! Niveaux::eligibleForPresident($niveau)) {
                throw ValidationException::withMessages(['id_utilisateur' => __('Le président de l’ADE doit être en 2e année du cycle d’ingénieur.')]);
            }

            $slot = Fonctions::slot($data['poste']);
            $occupe = $slot !== null && DB::table('composer')
                ->where('id_ade', $ligne->id_ade)
                ->where('id_utilisateur', '!=', $etudiant->getKey())
                ->pluck('poste')
                ->contains(fn (?string $poste) => Fonctions::slot($poste) === $slot);
            if ($occupe) {
                throw ValidationException::withMessages(['poste' => __('La fonction « :fonction » est déjà occupée.', ['fonction' => __($data['poste'])])]);
            }

            DB::table('composer')->updateOrInsert(
                ['id_ade' => $ligne->id_ade, 'id_utilisateur' => $etudiant->getKey()],
                ['poste' => $data['poste']],
            );
            $this->tracer($request, 'ade.membre_defini', (int) $ligne->id_ade, $ligne->annee_universitaire, ['member' => $etudiant->getKey(), 'poste' => $data['poste']]);

            return response()->json(['message' => __('Composition de l’ADE mise à jour.')]);
        });
    }

    public function retirerMembre(Request $request, int $ade, string $membre): JsonResponse
    {
        abort_unless(Str::isUuid($membre), 404);

        return $this->modifier($request, $ade, function (object $ligne) use ($request, $membre) {
            $retire = DB::table('composer')->where('id_ade', $ligne->id_ade)->where('id_utilisateur', $membre)->delete();
            abort_if($retire === 0, 404, __('Membre introuvable.'));
            $this->tracer($request, 'ade.membre_retire', (int) $ligne->id_ade, $ligne->annee_universitaire, ['member' => $membre]);

            return response()->json(['message' => __('Retiré de l’ADE.')]);
        });
    }

    private function exigerStaff(Request $request): void
    {
        abort_unless(AdminRoles::canManageAde($request->user()), 403, __('Seules l’administration et la vie estudiantine gèrent l’ADE.'));
    }

    private function email(Request $request): string
    {
        return $request->validate(
            ['email_ade' => ['required', 'email', 'max:150']],
            attributes: ['email_ade' => __('e-mail de l’ADE')],
        )['email_ade'];
    }

    /**
     * @param  Closure(object): JsonResponse  $changement
     */
    private function modifier(Request $request, int $ade, Closure $changement): JsonResponse
    {
        $this->exigerStaff($request);

        return DB::transaction(function () use ($ade, $changement) {
            $ligne = DB::table('ade')->where('id_ade', $ade)->lockForUpdate()->first();
            abort_if($ligne === null, 404, __('ADE introuvable.'));
            if ($ligne->annee_universitaire !== AnneeUniversitaire::current()->label()) {
                throw ValidationException::withMessages(['ade' => __('Cette ADE appartient à une année terminée : elle ne peut plus être modifiée.')]);
            }

            return $changement($ligne);
        });
    }

    private function membres(int $ade)
    {
        return DB::table('composer as co')
            ->join('users as u', 'u.id_utilisateur', '=', 'co.id_utilisateur')
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->where('co.id_ade', $ade)
            ->orderBy('u.nom')
            ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'co.poste as fonction', 'e.niveau']);
    }

    /**
     * @param  array<string, string>  $photos
     */
    private function trier($membres, array $photos)
    {
        return $membres
            ->sortBy(fn (object $m) => Fonctions::rang($m->fonction))
            ->map(fn (object $m) => ['id' => $m->id, 'prenom' => $m->prenom, 'nom' => $m->nom, 'fonction' => $m->fonction, 'niveau' => $m->niveau, 'photo' => $photos[$m->id] ?? null])
            ->values();
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function tracer(Request $request, string $action, int $id, string $annee, array $metadata = []): void
    {
        $this->audit->record(
            actor: $request->user(),
            action: $action,
            targetType: 'ade',
            targetId: (string) $id,
            targetLabel: "ADE {$annee}",
            metadata: $metadata,
            request: $request,
        );
    }
}
