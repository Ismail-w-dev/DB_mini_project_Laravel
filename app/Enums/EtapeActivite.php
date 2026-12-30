<?php

namespace App\Enums;

/**
 * Values stored in activity_requests.etape: who must decide on a pending activity, in this order.
 */
enum EtapeActivite: string
{
    case Parrain = 'parrain';
    case Ade = 'ade';
    case Responsable = 'responsable';
    case Secretaire = 'secretaire';

    public function label(): string
    {
        return match ($this) {
            self::Parrain => __('Marraine / parrain'),
            self::Ade => __('ADE'),
            self::Responsable => __('Vie estudiantine'),
            self::Secretaire => __('Secrétariat général'),
        };
    }

    /**
     * The step after an approval. Null for the last two: Student Life chooses whether to forward.
     */
    public function suivante(): ?self
    {
        return match ($this) {
            self::Parrain => self::Ade,
            self::Ade => self::Responsable,
            default => null,
        };
    }

    /**
     * The ADE has no sponsor and does not review itself: its own activities start at Student Life.
     */
    public static function initiale(bool $ade): self
    {
        return $ade ? self::Responsable : self::Parrain;
    }
}
