<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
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
        $expiresAt = now()->addMinutes(self::MINUTES);

        self::cache()->put(self::key($user), [
            'email' => $email,
            'token' => hash('sha256', $token),
            'expires_at' => $expiresAt->toIso8601String(),
        ], $expiresAt);

        return $token;
    }

    /**
     * The new address if the token is the user's latest one and has not expired.
     */
    public static function find(User $user, string $token): ?string
    {
        $pending = self::cache()->get(self::key($user));

        return $pending && hash_equals($pending['token'], hash('sha256', $token)) ? $pending['email'] : null;
    }

    /**
     * Metadata about the user's active pending email change, if any.
     *
     * @return array{masked_email: string, expires_at: string}|null
     */
    public static function pendingFor(User $user): ?array
    {
        return self::parsePending(self::cache()->get(self::key($user)));
    }

    /**
     * @return array{masked_email: string, expires_at: string}|null
     */
    public static function parsePending(mixed $pending): ?array
    {
        if (! is_array($pending) || ! isset($pending['email'], $pending['expires_at'])) {
            return null;
        }

        if (CarbonImmutable::parse($pending['expires_at'])->isPast()) {
            return null;
        }

        return [
            'masked_email' => (string) EmailMask::format($pending['email']),
            'expires_at' => $pending['expires_at'],
        ];
    }

    public static function forget(User $user): void
    {
        self::cache()->forget(self::key($user));
    }

    public static function cache(): \Illuminate\Contracts\Cache\Repository
    {
        return Cache::store((string) config('cache.persistent_store', config('cache.default')));
    }

    public static function key(User $user): string
    {
        return 'email-change:'.$user->getKey();
    }
}
