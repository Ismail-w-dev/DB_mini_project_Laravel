<?php

namespace App\Http\Controllers\Activites;

use App\Enums\StatutActivite;
use App\Enums\StatutReservation;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CalendrierController extends Controller
{
    private const MAX_JOURS = 45;

    private const STATUTS = [StatutActivite::Validee->value, StatutActivite::Realisee->value, StatutActivite::Archivee->value];

    public function __invoke(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'debut' => ['required', 'date_format:Y-m-d'],
            'fin' => ['required', 'date_format:Y-m-d', 'after_or_equal:debut'],
            'club' => ['nullable', 'integer'],
            'ade' => ['nullable', 'boolean'],
            'espace' => ['nullable', 'string', 'max:50'],
            'statut' => ['nullable', Rule::in(self::STATUTS)],
        ]);
        $debut = $filtres['debut'];
        $fin = min($filtres['fin'], CarbonImmutable::parse($debut)->addDays(self::MAX_JOURS)->toDateString());
        $club = isset($filtres['club']) ? (int) $filtres['club'] : null;
        $espace = $filtres['espace'] ?? null;
        $ade = (bool) ($filtres['ade'] ?? false);
        $user = $request->user();

        $activites = DB::table('activite as a')
            ->whereBetween('a.date_activite', [$debut, $fin])
            ->whereIn('a.statut', isset($filtres['statut']) ? [$filtres['statut']] : self::STATUTS)
            ->when($club !== null, fn (Builder $q) => $q->whereExists(fn (Builder $s) => $s
                ->from('proposer as p')->whereColumn('p.id_activite', 'a.id_activite')->where('p.id_club', $club)))
            ->when($ade, fn (Builder $q) => $q->whereNotNull('a.id_ade'))
            ->when($espace !== null, fn (Builder $q) => $q->whereExists(fn (Builder $s) => $this->reservationsAcceptees($s->from('reservation as r'))
                ->whereColumn('r.id_activite', 'a.id_activite')
                ->where('ps.num_espace', $espace)))
            ->orderBy('a.date_activite')->orderBy('a.heure_debut')
            ->get(['a.id_activite', 'a.nom', 'a.description', 'a.date_activite', 'a.heure_debut', 'a.heure_fin', 'a.lieu', 'a.statut', 'a.id_ade']);
        $ids = $activites->pluck('id_activite')->all();

        $clubs = DB::table('proposer as p')->join('club as c', 'c.id_club', '=', 'p.id_club')
            ->whereIn('p.id_activite', $ids)->orderBy('c.nom')->get(['p.id_activite', 'c.nom'])->groupBy('id_activite');
        $salles = $this->reservationsAcceptees(DB::table('reservation as r'))
            ->whereIn('r.id_activite', $ids)->orderBy('ps.num_espace')->get(['r.id_activite', 'ps.num_espace'])->groupBy('id_activite');
        $inscriptions = $user->role === User::ROLE_ETUDIANT
            ? DB::table('participer')->whereIn('id_activite', $ids)->where('id_utilisateur', $user->getKey())->pluck('id_activite')->all()
            : [];
        $aujourdhui = today()->toDateString();

        $evenements = $activites->map(function (object $a) use ($clubs, $salles, $inscriptions, $user, $aujourdhui) {
            $date = substr((string) $a->date_activite, 0, 10);

            return [
                'type' => 'activite',
                'id' => (int) $a->id_activite,
                'nom' => $a->nom,
                'description' => $a->description,
                'date' => $date,
                'heure_debut' => $a->heure_debut,
                'heure_fin' => $a->heure_fin,
                'lieu' => $a->lieu,
                'salles' => $salles->get($a->id_activite, collect())->pluck('num_espace')->unique()->values(),
                'statut' => $a->statut,
                'organisateur' => $clubs->has($a->id_activite) ? $clubs->get($a->id_activite)->pluck('nom')->implode(', ') : 'ADE',
                'inscrit' => in_array($a->id_activite, $inscriptions),
                'inscription_ouverte' => $user->role === User::ROLE_ETUDIANT && $a->statut === StatutActivite::Validee->value && $date >= $aujourdhui,
            ];
        });

        return response()->json([
            'evenements' => $evenements
                ->concat(isset($filtres['statut']) ? [] : $this->sallesReservees($debut, $fin, $club, $ade, $espace))
                ->sortBy(fn (array $e) => $e['date'].$e['heure_debut'])
                ->values(),
            'clubs' => DB::table('club')->orderBy('nom')->get(['id_club as id', 'nom']),
            'espaces' => DB::table('espace')->orderBy('num_espace')->pluck('num_espace'),
        ]);
    }

    private function reservationsAcceptees(Builder $query): Builder
    {
        return $query
            ->join('porter_sur as ps', 'ps.id_reservation', '=', 'r.id_reservation')
            ->where('r.statut_reservation', StatutReservation::Acceptee->value);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sallesReservees(string $debut, string $fin, ?int $club, bool $ade, ?string $espace): array
    {
        return $this->reservationsAcceptees(DB::table('reservation as r'))
            ->leftJoin('activite as a', 'a.id_activite', '=', 'r.id_activite')
            ->where(fn (Builder $q) => $q->whereNull('a.id_activite')->orWhere('a.statut', StatutActivite::EnAttente->value))
            ->whereBetween('r.date_reservation', [$debut, $fin])
            ->when($club !== null, fn (Builder $q) => $q->whereExists(fn (Builder $s) => $s
                ->from('effectuer as ef')->whereColumn('ef.id_reservation', 'r.id_reservation')->where('ef.id_club', $club)))
            ->when($ade, fn (Builder $q) => $q->whereNotNull('a.id_ade'))
            ->when($espace !== null, fn (Builder $q) => $q->where('ps.num_espace', $espace))
            ->get(['r.id_reservation', 'r.date_reservation', 'r.heure_debut', 'r.heure_fin', 'ps.num_espace'])
            ->groupBy('id_reservation')
            ->map(fn ($lignes, $id) => [
                'type' => 'reservation',
                'id' => (int) $id,
                'nom' => __('Salle réservée'),
                'date' => substr((string) $lignes[0]->date_reservation, 0, 10),
                'heure_debut' => $lignes[0]->heure_debut,
                'heure_fin' => $lignes[0]->heure_fin,
                'salles' => $lignes->pluck('num_espace')->sort()->values(),
                'statut' => 'reservation',
            ])
            ->values()
            ->all();
    }
}
