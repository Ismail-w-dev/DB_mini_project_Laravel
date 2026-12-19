<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Caches PostgreSQL schema/catalog introspection so production requests do not hit
 * information_schema / pg_catalog on every HTTP call, while keeping SQLite tests dynamic.
 */
final class DbSchema
{
    private const TTL_SECONDS = 86400;

    /** @var array<string, bool> */
    private static array $memo = [];

    public static function hasTable(string $table): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return Schema::hasTable($table);
        }

        return self::remember("table:{$table}", static fn () => Schema::hasTable($table));
    }

    public static function hasColumn(string $table, string $column): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return Schema::hasColumn($table, $column);
        }

        return self::remember("column:{$table}.{$column}", static fn () => Schema::hasColumn($table, $column));
    }

    public static function hasGeneratedKey(string $table, string $key): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return true;
        }

        return self::remember("genkey:{$table}.{$key}", static fn () => (bool) DB::scalar(
            "select a.attidentity <> '' or d.adbin is not null
             from pg_attribute a left join pg_attrdef d on d.adrelid = a.attrelid and d.adnum = a.attnum
             where a.attrelid = ?::regclass and a.attname = ?",
            [$table, $key],
        ));
    }

    public static function clearMemo(): void
    {
        self::$memo = [];
    }

    /**
     * @param  callable(): bool  $resolver
     */
    private static function remember(string $suffix, callable $resolver): bool
    {
        $connection = DB::getDefaultConnection();
        $cacheKey = "db-schema:{$connection}:{$suffix}";

        if (array_key_exists($cacheKey, self::$memo)) {
            return self::$memo[$cacheKey];
        }

        $value = (bool) Cache::store('file')->remember($cacheKey, self::TTL_SECONDS, $resolver);

        return self::$memo[$cacheKey] = $value;
    }
}
