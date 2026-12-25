<?php

namespace App\Services\Reservations;

use App\Enums\StatutReservation;
use App\Support\DbSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReservationService
{
    /**
     * @param  list<string>  $espaces
     * @param  list<StatutReservation>  $statuts
     */
    public function chevauchements(string $date, string $debut, string $fin, array $espaces, array $statuts, ?int $sauf = null): Builder
    {
        return DB::table('reservation as r')
            ->join('porter_sur as ps', 'ps.id_reservation', '=', 'r.id_reservation')
            ->whereDate('r.date_reservation', $date)
            ->where('r.heure_debut', '<', $fin)
            ->where('r.heure_fin', '>', $debut)
            ->whereIn('ps.num_espace', $espaces)
            ->whereIn('r.statut_reservation', array_column($statuts, 'value'))
            ->when($sauf !== null, fn (Builder $q) => $q->where('r.id_reservation', '!=', $sauf));
    }

    public function liberer(int $activiteId, bool $activiteRefusee = false): int
    {
        if (! DbSchema::hasTable('reservation')) {
            return 0;
        }

        $enAttente = DB::table('reservation')
            ->where('id_activite', $activiteId)
            ->where('statut_reservation', StatutReservation::EnAttente->value)
            ->update(['statut_reservation' => ($activiteRefusee ? StatutReservation::Refusee : StatutReservation::Annulee)->value]);

        $acceptees = DB::table('reservation')
            ->where('id_activite', $activiteId)
            ->where('statut_reservation', StatutReservation::Acceptee->value)
            ->update(['statut_reservation' => StatutReservation::Annulee->value]);

        return $enAttente + $acceptees;
    }
}
