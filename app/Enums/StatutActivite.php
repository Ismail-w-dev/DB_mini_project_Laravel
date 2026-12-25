<?php

namespace App\Enums;

/**
 * Values stored in activite.statut (and decider.statut_validation).
 * The column is a plain varchar, so this enum is the only list of allowed values: use exactly these strings.
 */
enum StatutActivite: string
{
    case EnAttente = 'en_attente';
    case Validee = 'validee';
    case Refusee = 'refusee';
    case Realisee = 'realisee';
    case Archivee = 'archivee';
    case Annulee = 'annulee';

    public function label(): string
    {
        return match ($this) {
            self::EnAttente => __('En attente de validation'),
            self::Validee => __('Validée'),
            self::Refusee => __('Refusée'),
            self::Realisee => __('Réalisée'),
            self::Archivee => __('Archivée'),
            self::Annulee => __('Annulée'),
        };
    }

    /**
     * Also labels values typed outside this list, so the dashboard still shows them.
     */
    public static function labelFor(?string $value): string
    {
        if ($value === null || $value === '') {
            return __('Sans statut');
        }

        return self::tryFrom($value)?->label() ?? ucfirst(str_replace('_', ' ', $value));
    }

    /**
     * An archived activity took place before it was archived, so it counts as carried out.
     *
     * @return list<string>
     */
    public static function realisees(): array
    {
        return [self::Realisee->value, self::Archivee->value];
    }

    /**
     * Activities still planned: submitted or validated, not yet carried out.
     *
     * @return list<string>
     */
    public static function prevues(): array
    {
        return [self::EnAttente->value, self::Validee->value];
    }

    /**
     * @return list<string>
     */
    public static function abandonnees(): array
    {
        return [self::Refusee->value, self::Annulee->value];
    }
}
