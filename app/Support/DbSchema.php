<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Caches PostgreSQL schema/catalog introspection in a single batched snapshot so cold containers
 * pay at most one lightweight pg_catalog query instead of 6+ serial information_schema round-trips,
 * while keeping SQLite tests dynamic.
 */
final class DbSchema
{
    private const TTL_SECONDS = 86400;

    private const MISS_SECONDS = 60;

    /** @var array<string, bool> */
    private static array $misses = [];

    /**
     * @var array<string, array{tables: array<string, true>, columns: array<string, true>, genkeys: array<string, true>}>
     */
    private static array $snapshots = [];

    /** @var array<string, ?string> */
    private static array $foreignKeys = [];

    public static function hasTable(string $table): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return Schema::hasTable($table);
        }

        return isset(self::snapshot()['tables'][$table])
            || self::recheck("table:{$table}", static fn (): bool => Schema::hasTable($table));
    }

    public static function hasColumn(string $table, string $column): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return Schema::hasColumn($table, $column);
        }

        return isset(self::snapshot()['columns']["{$table}.{$column}"])
            || self::recheck("column:{$table}.{$column}", static fn (): bool => Schema::hasColumn($table, $column));
    }

    public static function hasGeneratedKey(string $table, string $key): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return true;
        }

        return isset(self::snapshot()['genkeys']["{$table}.{$key}"]);
    }

    public static function referencedTable(string $table, string $column): ?string
    {
        $connection = DB::getDefaultConnection();
        $memoKey = "{$connection}:{$table}.{$column}";

        if (DB::getDriverName() === 'pgsql' && array_key_exists($memoKey, self::$foreignKeys)) {
            return self::$foreignKeys[$memoKey];
        }

        $resolver = static function () use ($table, $column): string {
            foreach (Schema::getForeignKeys($table) as $key) {
                if ($key['columns'] === [$column]) {
                    return $key['foreign_table'];
                }
            }

            return '';
        };

        $value = DB::getDriverName() === 'pgsql'
            ? Cache::store('file')->remember("db-schema:{$connection}:fk:{$table}.{$column}", self::TTL_SECONDS, $resolver)
            : $resolver();

        $resolved = $value === '' ? null : $value;

        if (DB::getDriverName() === 'pgsql') {
            self::$foreignKeys[$memoKey] = $resolved;
        }

        return $resolved;
    }

    public static function acteur(string $table, string $userId): ?string
    {
        $reference = self::referencedTable($table, 'id_utilisateur');
        $accepte = $reference === null
            || $reference === 'users'
            || DB::table($reference)->where('id_utilisateur', $userId)->exists();

        return $accepte ? $userId : null;
    }

    private static function recheck(string $key, Closure $live): bool
    {
        return self::$misses[$key] ??= Cache::store('file')->remember('db-schema:'.DB::getDefaultConnection().":miss:{$key}", self::MISS_SECONDS, $live);
    }

    public static function clearMemo(): void
    {
        self::$misses = [];
        self::$snapshots = [];
        self::$foreignKeys = [];
    }

    /**
     * @return array{tables: array<string, true>, columns: array<string, true>, genkeys: array<string, true>}
     */
    private static function snapshot(): array
    {
        $connection = DB::getDefaultConnection();

        if (isset(self::$snapshots[$connection])) {
            return self::$snapshots[$connection];
        }

        $cacheKey = "db-schema:{$connection}:snapshot:v2";

        $snapshot = Cache::store('file')->remember($cacheKey, self::TTL_SECONDS, static function (): array {
            $rows = DB::select(<<<'SQL'
                select c.relname as table_name,
                       a.attname as column_name,
                       (a.attidentity <> '' or d.adbin is not null) as has_generated_default
                from pg_class c
                join pg_namespace n on n.oid = c.relnamespace
                left join pg_attribute a on a.attrelid = c.oid and a.attnum > 0 and not a.attisdropped
                left join pg_attrdef d on d.adrelid = a.attrelid and d.adnum = a.attnum
                where n.nspname = ?
                  and c.relkind in ('r', 'p', 'v', 'm', 'f')
                SQL, [DB::getDefaultConnection() === 'standby' ? 'enset_snapshot' : 'public']);

            $tables = [];
            $columns = [];
            $genkeys = [];

            foreach ($rows as $row) {
                $table = (string) $row->table_name;
                $tables[$table] = true;

                if ($row->column_name !== null) {
                    $colKey = "{$table}.{$row->column_name}";
                    $columns[$colKey] = true;

                    if ($row->has_generated_default === true || $row->has_generated_default === 't' || $row->has_generated_default === 1) {
                        $genkeys[$colKey] = true;
                    }
                }
            }

            return [
                'tables' => $tables,
                'columns' => $columns,
                'genkeys' => $genkeys,
            ];
        });

        return self::$snapshots[$connection] = $snapshot;
    }
}
