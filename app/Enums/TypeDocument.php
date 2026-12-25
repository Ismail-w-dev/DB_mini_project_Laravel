<?php

namespace App\Enums;

enum TypeDocument: string
{
    case Affiche = 'affiche';
    case Liste = 'liste';
    case Rapport = 'rapport';

    public function label(): string
    {
        return match ($this) {
            self::Affiche => __('Affiche'),
            self::Liste => __('Liste des participants'),
            self::Rapport => __('Rapport d’activité'),
        };
    }

    public function objet(string $activite): string
    {
        return match ($this) {
            self::Affiche => 'Affiche : '.$activite,
            self::Liste => 'Liste des participants : '.$activite,
            self::Rapport => 'Rapport d’activité : '.$activite,
        };
    }

    /**
     * @return list<StatutActivite>
     */
    public function statutsActivite(): array
    {
        return $this === self::Rapport
            ? [StatutActivite::Realisee, StatutActivite::Archivee]
            : [StatutActivite::Validee, StatutActivite::Realisee, StatutActivite::Archivee];
    }
}
