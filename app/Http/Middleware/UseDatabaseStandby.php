<?php

namespace App\Http\Middleware;

use App\Services\StandbySnapshot;
use Closure;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;
use Symfony\Component\HttpFoundation\Response;

/** Select one database before Sanctum, route bindings or controllers run. */
final class UseDatabaseStandby
{
    private const RETRY_KEY = 'standby:primary-unreachable';

    public function __construct(private StandbySnapshot $snapshot) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('database.standby.enabled') || ! $request->is('api/*')
            || $request->isMethod('OPTIONS') || DB::getDefaultConnection() !== 'pgsql') {
            return $next($request);
        }

        $writable = $this->primaryWritable();
        if ($writable === null) {
            return $this->unavailable('unavailable');
        }
        if ($writable) {
            $response = $next($request);
            // A connection may disappear after probing. Never dispatch a controller twice.
            if (($response->exception ?? null) instanceof PDOException && $this->transient($response->exception)) {
                $this->cooldown();

                return $this->unavailable('unavailable');
            }
            $response->headers->set('X-Database-Mode', 'primary');

            return $response;
        }

        try {
            $captured = $this->snapshot->open();
            if ($captured === null) {
                return $this->unavailable('unavailable');
            }

            $logout = $request->isMethod('POST') && $request->is('api/logout');
            if ((! in_array($request->method(), ['GET', 'HEAD'], true) && ! $logout)
                || $request->is('api/activation/*') || $request->bearerToken()) {
                return $this->unavailable('standby', $captured);
            }

            DB::setDefaultConnection('standby');
            $request->attributes->set('standby', true);
            $response = $next($request);
            if (($response->exception ?? null) instanceof PDOException) {
                return $this->unavailable('unavailable');
            }
            $response->headers->set('X-Database-Mode', 'standby');
            $response->headers->set('X-Snapshot-At', $captured);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        } finally {
            DB::setDefaultConnection('pgsql');
            $this->snapshot->close();
        }
    }

    /** Null means a configuration error. Do not substitute stale data in this case. */
    private function primaryWritable(): ?bool
    {
        if (config('database.standby.retry_after') > 0 && Cache::store('file')->has(self::RETRY_KEY)) {
            return false;
        }

        try {
            $state = DB::connection('pgsql')->getPdo()->query('SHOW transaction_read_only')->fetchColumn();
            if ($state === 'off') {
                return true;
            }
        } catch (PDOException $error) {
            if (! $this->transient($error)) {
                Log::error('Primary database probe failed. Check credentials and TLS settings.');

                return null;
            }
        }

        $this->cooldown();

        return false;
    }

    private function transient(PDOException $error): bool
    {
        if (preg_match('/password authentication failed|certificate verify failed|no pg_hba.conf entry|does not match host name/i', $error->getMessage())) {
            return false;
        }

        return str_starts_with((string) $error->getCode(), '08')
            || in_array((string) $error->getCode(), ['53300', '57P01', '57P02', '57P03', '25006'], true)
            || (new LostConnectionDetector)->causedByLostConnection($error);
    }

    private function cooldown(): void
    {
        $seconds = (int) config('database.standby.retry_after');
        if ($seconds > 0) {
            Cache::store('file')->put(self::RETRY_KEY, true, $seconds);
        }
        Log::warning('Primary unavailable or read-only. Checking standby.');
    }

    private function unavailable(string $mode, ?string $captured = null): Response
    {
        return response()->json([
            'code' => $mode === 'standby' ? 'database_read_only' : 'database_unavailable',
            'message' => $mode === 'standby'
                ? 'Lecture seule. Les connexions et les modifications sont temporairement suspendues.'
                : 'Données temporairement indisponibles. Réessayez dans un instant.',
        ], 503, array_filter([
            'Cache-Control' => 'private, no-store',
            'Retry-After' => (string) max(1, (int) config('database.standby.retry_after')),
            'X-Database-Mode' => $mode,
            'X-Snapshot-At' => $captured,
        ]));
    }
}
