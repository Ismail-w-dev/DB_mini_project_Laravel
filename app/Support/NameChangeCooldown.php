<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Limits name (prenom/nom) changes to once every 48 hours per user, stored in the cache store.
 */
final class NameChangeCooldown
{
    public const HOURS = 48;

    public static function record(User $user): void
    {
        $until = now()->addHours(self::HOURS);

<<<<<<< HEAD
        self::cache()->put(self::key($user), $until->toIso8601String(), $until);
=======
        Cache::put(self::key($user), $until->toIso8601String(), $until);
>>>>>>> 4d04360 (club workflow)
    }

    public static function nextAllowedAt(User $user): ?CarbonImmutable
    {
<<<<<<< HEAD
        $value = self::cache()->get(self::key($user));
=======
        $value = Cache::get(self::key($user));
>>>>>>> 4d04360 (club workflow)
        if (! is_string($value)) {
            return null;
        }

        $until = CarbonImmutable::parse($value);

        return $until->isFuture() ? $until : null;
    }

    public static function isLocked(User $user): bool
    {
        return self::nextAllowedAt($user) !== null;
    }

<<<<<<< HEAD
    private static function cache(): \Illuminate\Contracts\Cache\Repository
    {
        return Cache::store((string) config('cache.persistent_store', config('cache.default')));
    }

=======
>>>>>>> 4d04360 (club workflow)
    private static function key(User $user): string
    {
        return 'name-change-cooldown:'.$user->getKey();
    }
}
