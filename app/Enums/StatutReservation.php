<?php

namespace App\Enums;

/**
 * Values stored in reservation.statut_reservation.
 */
enum StatutReservation: string
{
    case EnAttente = 'en_attente';
    case Acceptee = 'acceptee';
    case Refusee = 'refusee';
    case Annulee = 'annulee';
}
