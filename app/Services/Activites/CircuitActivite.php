<?php

namespace App\Services\Activites;

use App\Enums\EtapeActivite;
use App\Models\User;
use App\Services\DashboardScope;
use App\Support\AdminRoles;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Fonctions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Approval circuit of an activity: sponsor, ADE, Student Life, then the General Secretary when
 * Student Life forwards the request (budget or logistics). activite.statut stays "en_attente" until the last decision.
 *
 * Activities proposed before the circuit have no activity_requests row: Student Life alone decides.
 */
class CircuitActivite
{
    /** Value of decider.statut_validation when a step approves and another one follows. */
    public const TRANSMISE = 'transmise';

    private const COLONNES = ['id_activite', 'etape', 'pdf_name', 'pdf_size'];

    public function __construct(private ActiviteAccess $access) {}

    public function actif(): bool
    {
        return DbSchema::hasTable('activity_requests');
    }

    /**
     * Requests without the PDF content, keyed by activity.
     *
     * @param  list<int>  $activiteIds
     * @return Collection<int, object>
     */
    public function demandes(array $activiteIds): Collection
    {
        return $activiteIds === [] || ! $this->actif()
            ? collect()
            : DB::table('activity_requests')->whereIn('id_activite', $activiteIds)->get(self::COLONNES)->keyBy(fn ($d) => (int) $d->id_activite);
    }

    public function demande(int $activiteId): ?object
    {
        return $this->demandes([$activiteId])->get($activiteId);
    }

    public function etape(?object $demande): EtapeActivite
    {
        return $demande === null ? EtapeActivite::Responsable : EtapeActivite::from($demande->etape);
    }

    /**
     * Once a step has approved, the proposal is frozen: what was approved must be what is carried out.
     */
    public function modifiable(?object $demande, bool $ade): bool
    {
        return $demande === null || $this->etape($demande) === EtapeActivite::initiale($ade);
    }

    /**
     * Records the request and (re)starts the circuit. The current PDF is kept when none is given.
     *
     * @param  array{original_name: string, size: int, content: string}|null  $pdf
     */
    public function demarrer(int $activiteId, User $user, bool $ade, ?array $pdf): object
    {
        DB::table('activity_requests')->updateOrInsert(['id_activite' => $activiteId], fn (bool $existe) => [
            'submitted_by' => $user->getKey(),
            'etape' => EtapeActivite::initiale($ade)->value,
            ...($pdf === null ? [] : [
                'pdf_name' => $pdf['original_name'],
                'pdf_size' => $pdf['size'],
                'pdf_content' => $pdf['content'],
            ]),
            ...($existe ? [] : ['created_at' => now()]),
            'updated_at' => now(),
        ]);

        return $this->demande($activiteId);
    }

    public function avancer(int $activiteId, EtapeActivite $etape): void
    {
        DB::table('activity_requests')->where('id_activite', $activiteId)->update(['etape' => $etape->value, 'updated_at' => now()]);
    }

    /**
     * @param  list<int>  $clubIds
     * @param  array{id: int, annee: string, president: bool, valideur: bool}|null  $ade
     * @param  list<int>  $presides
     */
    public function peutDecider(User $user, EtapeActivite $etape, array $clubIds, DashboardScope $scope, ?array $ade, array $presides): bool
    {
        return match ($etape) {
            EtapeActivite::Parrain => $scope->type === DashboardScope::PARRAIN && array_intersect($clubIds, $scope->clubIds ?? []) !== [],
            // Nobody approves the activity of a club they preside.
            EtapeActivite::Ade => $ade !== null && $ade['valideur'] && array_intersect($clubIds, $presides) === [],
            EtapeActivite::Responsable => AdminRoles::isVieEstudiantine($user),
            EtapeActivite::Secretaire => AdminRoles::effectiveRole($user) === AdminRoles::SECRETAIRE_GENERAL,
        };
    }

    /**
     * @param  list<int>  $clubIds
     */
    public function estDecideur(User $user, EtapeActivite $etape, array $clubIds): bool
    {
        $scope = $this->access->scope($user);

        return $this->peutDecider($user, $etape, $clubIds, $scope, $this->access->adeCourante($user), array_keys($this->access->clubsPresides($user, $scope)));
    }

    /**
     * @param  list<int>  $clubIds
     * @return Collection<int, User>
     */
    public function decideurs(EtapeActivite $etape, array $clubIds): Collection
    {
        return match ($etape) {
            EtapeActivite::Parrain => User::where('role', User::ROLE_MARRAIN_PARRAIN)->whereIn('id_utilisateur', DB::table('club')->whereIn('id_club', $clubIds)->whereNotNull('id_utilisateur')->select('id_utilisateur'))->get(),
            EtapeActivite::Ade => User::whereIn('id_utilisateur', DB::table('composer as co')
                ->join('ade as d', 'd.id_ade', '=', 'co.id_ade')
                ->where('d.annee_universitaire', AnneeUniversitaire::current()->label())
                ->get(['co.id_utilisateur', 'co.poste'])
                ->filter(fn (object $membre) => self::valideurAde($membre->poste))
                ->pluck('id_utilisateur'))->get()
                ->filter(fn (User $user) => $this->estDecideur($user, $etape, $clubIds)),
            EtapeActivite::Responsable => User::whereIn('role', [User::ROLE_RESPONSABLE, User::ROLE_ADMINISTRATION])->get()
                ->filter(fn (User $user) => AdminRoles::isVieEstudiantine($user)),
            EtapeActivite::Secretaire => User::where('role', User::ROLE_ADMINISTRATION)->get()
                ->filter(fn (User $user) => AdminRoles::effectiveRole($user) === AdminRoles::SECRETAIRE_GENERAL),
        };
    }

    /**
     * The vice-president stands in when the president is away, or presides the requesting club.
     */
    public static function valideurAde(?string $poste): bool
    {
        return in_array(Fonctions::slot($poste), ['Président', 'Vice-président'], true);
    }

    /**
     * Fields of the request added to an activity in the API.
     *
     * @return array<string, mixed>
     */
    public function presenter(?object $demande): array
    {
        return [
            'etape' => $this->etape($demande)->value,
            'etape_label' => $this->etape($demande)->label(),
            'demande' => $demande === null ? null : [
                'nom' => $demande->pdf_name,
                'taille' => (int) $demande->pdf_size,
                'url' => "/api/activites/{$demande->id_activite}/demande",
            ],
        ];
    }
}
