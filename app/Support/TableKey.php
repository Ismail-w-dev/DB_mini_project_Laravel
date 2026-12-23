<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Inserts into the domain tables created in Supabase, whose ids may be identity columns or plain bigints.
 * Uses cached schema detection (DbSchema) and a transaction-scoped advisory lock when no sequence exists.
 * Call inside a transaction.
 */
final class TableKey
{
    /**
     * @param  array<string, mixed>  $row
     */
    public static function insert(string $table, string $key, array $row): int
    {
        if (DbSchema::hasGeneratedKey($table, $key)) {
            return (int) DB::table($table)->insertGetId($row, $key);
        }

        // Advisory transaction lock serializes max(id)+1 allocation without locking out readers.
        DB::statement('select pg_advisory_xact_lock(hashtext(?))', ["{$table}.{$key}"]);
        $id = (int) DB::table($table)->max($key) + 1;
        DB::table($table)->insert([$key => $id, ...$row]);

        return $id;
    }
}
