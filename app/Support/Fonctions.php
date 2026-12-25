<?php

namespace App\Support;

use Illuminate\Support\Str;

final class Fonctions
{
    public const POSTES = ['Président', 'Vice-président', 'Secrétaire général', 'Trésorier'];

    private const SLOTS = [
        'president' => 'Président',
        'presidente' => 'Président',
        'vice-president' => 'Vice-président',
        'vice-presidente' => 'Vice-président',
        'secretaire general' => 'Secrétaire général',
        'secretaire generale' => 'Secrétaire général',
        'tresorier' => 'Trésorier',
        'tresoriere' => 'Trésorier',
    ];

    public static function slot(?string $fonction): ?string
    {
        return self::SLOTS[Str::lower(Str::ascii(Str::squish((string) $fonction)))] ?? null;
    }

    public static function estPresident(?string $fonction): bool
    {
        return self::slot($fonction) === 'Président';
    }

    public static function rang(?string $fonction): int
    {
        $rang = array_search(self::slot($fonction), self::POSTES, true);

        return $rang === false ? count(self::POSTES) : $rang;
    }
}
