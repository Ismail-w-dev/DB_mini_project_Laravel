<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Inserts into the domain tables created in Supabase, whose ids may be identity columns or plain bigints.
 * Call it inside a transaction.
 */
final class TableKey
{
    /**
     * @param  array<string, mixed>  $row
     */
    public static function insert(string $table, string $key, array $row): int
    {
        if (DB::getDriverName() !== 'pgsql' || self::isGenerated($table, $key)) {
            return (int) DB::table($table)->insertGetId($row, $key);
        }

        // No sequence: block other writers until commit so two requests cannot take the same max + 1.
        DB::statement("lock table {$table} in exclusive mode");
        $id = (int) DB::table($table)->max($key) + 1;
        DB::table($table)->insert([$key => $id, ...$row]);

        return $id;
    }

    private static function isGenerated(string $table, string $key): bool
    {
        return (bool) DB::scalar(
            "select a.attidentity <> '' or d.adbin is not null
             from pg_attribute a left join pg_attrdef d on d.adrelid = a.attrelid and d.adnum = a.attnum
             where a.attrelid = ?::regclass and a.attname = ?",
            [$table, $key],
        );
    }
}
