<?php

namespace App\Support;

final class Niveaux
{
    /** @var array<string, list<string>> */
    public const GROUPS = [
        'Cycle d’Ingénieur' => [
            'BDCC1', 'BDCC2', 'BDCC3',
            'CCN1', 'CCN2', 'CCN3',
            'GLSID1', 'GLSID2', 'GLSID3',
            'GIL1', 'GIL2', 'GIL3',
            'GMSI1', 'GMSI2', 'GMSI3',
            'GECSI1', 'GECSI2', 'GECSI3',
            'GEER1', 'GEER2', 'GEER3',
        ],
        'Cycle Master' => [
            'SDIA1', 'SDIA2',
            'MRMI1', 'MRMI2',
            'GESII1', 'GESII2',
            'ICMD1', 'ICMD2',
            'TNPEIC1', 'TNPEIC2',
        ],
        'Licence d’Éducation' => [
            'LE-SEG1', 'LE-SEG2', 'LE-SEG3',
        ],
    ];

    /** @var list<string> */
    public const ALL = [
        'BDCC1', 'BDCC2', 'BDCC3',
        'CCN1', 'CCN2', 'CCN3',
        'GLSID1', 'GLSID2', 'GLSID3',
        'GIL1', 'GIL2', 'GIL3',
        'GMSI1', 'GMSI2', 'GMSI3',
        'GECSI1', 'GECSI2', 'GECSI3',
        'GEER1', 'GEER2', 'GEER3',
        'SDIA1', 'SDIA2',
        'MRMI1', 'MRMI2',
        'GESII1', 'GESII2',
        'ICMD1', 'ICMD2',
        'TNPEIC1', 'TNPEIC2',
        'LE-SEG1', 'LE-SEG2', 'LE-SEG3',
    ];

    /** @var list<string> */
    public const ENGINEERING_SECOND_YEARS = [
        'BDCC2',
        'CCN2',
        'GLSID2',
        'GIL2',
        'GMSI2',
        'GECSI2',
        'GEER2',
    ];

    /** @var list<string> */
    public const FINAL_YEARS = [
        'BDCC3',
        'CCN3',
        'GLSID3',
        'GIL3',
        'GMSI3',
        'GECSI3',
        'GEER3',
        'SDIA2',
        'MRMI2',
        'GESII2',
        'ICMD2',
        'TNPEIC2',
        'LE-SEG3',
        // Legacy records kept ineligible for bureau leadership.
        'Bac+5',
        'Doctorat',
    ];

    public static function isFinalYear(?string $niveau): bool
    {
        if ($niveau === null) {
            return false;
        }

        $normalized = mb_strtolower(trim($niveau));
        if ($normalized === '') {
            return false;
        }

        foreach (self::FINAL_YEARS as $finalYear) {
            if (mb_strtolower($finalYear) === $normalized) {
                return true;
            }
        }

        return false;
    }

    public static function eligibleForBureau(?string $niveau): bool
    {
        return in_array(mb_strtoupper(trim((string) $niveau)), self::ALL, true) && ! self::isFinalYear($niveau);
    }

    public static function eligibleForPresident(?string $niveau): bool
    {
        return in_array(mb_strtoupper(trim((string) $niveau)), self::ENGINEERING_SECOND_YEARS, true);
    }

    /**
     * @return list<string>
     */
    public static function eligibleLevels(): array
    {
        return array_values(array_filter(
            self::ALL,
            static fn (string $niveau): bool => self::eligibleForBureau($niveau),
        ));
    }
}
