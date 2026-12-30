<?php

namespace App\Services\Stockage;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class EspaceBase
{
    public const SEUIL_DISCUSSION = 75;

    public const SEUIL_OFFICIEL = 90;

    private const CLE = 'espace-base:octets';

    private const DUREE = 900;

    /**
     * @return array{octets: int, limite: int, pourcentage: float}|null
     */
    public function etat(): ?array
    {
        $limite = (int) config('database.storage_limit_mb') * 1024 * 1024;
        if ($limite <= 0 || DB::getDriverName() !== 'pgsql') {
            return null;
        }

        $octets = (int) Cache::store('file')->remember(
            self::CLE,
            self::DUREE,
            static fn (): int => (int) DB::scalar('select pg_database_size(current_database())'),
        );

        return [
            'octets' => $octets,
            'limite' => $limite,
            'pourcentage' => round($octets * 100 / $limite, 1),
        ];
    }

    public function accepte(int $octets, int $seuil): bool
    {
        $etat = $this->etat();

        return $etat === null || ($etat['octets'] + $octets * 4 / 3) * 100 / $etat['limite'] < $seuil;
    }
}
