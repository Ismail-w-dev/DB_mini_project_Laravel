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
        return self::SLOTS[self::cle($fonction)] ?? null;
    }

    public static function normaliser(string $fonction): string
    {
        $texte = Str::squish($fonction);
        $slot = self::slot($texte);

        return $slot === null || isset(self::SLOTS[Str::lower(Str::ascii($texte))]) ? $texte : $slot;
    }

    private static function cle(?string $fonction): string
    {
        $cle = Str::lower(Str::ascii(Str::squish((string) $fonction)));
        $cle = (string) preg_replace('/\s*\((?:e|ne|trice)\)|[.\/-]e\b/', '', $cle);
        $cle = (string) preg_replace("/\s+(?:du|de la|de l'|de|d')\s*(?:club|bureau|ade|association)\b.*$/", '', $cle);

        return (string) preg_replace('/^vice[\s-]*president/', 'vice-president', trim($cle));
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
