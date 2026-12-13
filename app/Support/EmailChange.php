<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * An address change waiting for confirmation. It is kept in the cache, so it expires by itself,
 * and there is one per user: a new request replaces the previous link.
 */
final class EmailChange
{
    public const MINUTES = 30;

    /**
     * @return string the token to send to the new address; only its hash is stored
     */
    public static function start(User $user, string $email): string
    {
        $token = Str::random(64);

        Cache::put(self::key($user), ['email' => $email, 'token' => hash('sha256', $token)], now()->addMinutes(self::MINUTES));

        return $token;
    }

    /**
     * The new address if the token is the user's latest one and has not expired.
     */
    public static function find(User $user, string $token): ?string
    {
        $pending = Cache::get(self::key($user));

        return $pending && hash_equals($pending['token'], hash('sha256', $token)) ? $pending['email'] : null;
    }

    public static function forget(User $user): void
    {
        Cache::forget(self::key($user));
    }

    private static function key(User $user): string
    {
        return 'email-change:'.$user->getKey();
    }
}
