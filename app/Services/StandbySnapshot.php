<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class StandbySnapshot
{
    public string $problem = '';

    public int $tables = 0;

    /** The caller must close the read transaction in a finally block. */
    public function open(bool $deep = false): ?string
    {
        $this->problem = '';
        $this->tables = 0;
        if (! config('database.connections.standby.url') || ! config('database.standby.id')) {
            return $this->reject('Set DB_STANDBY_URL and DB_STANDBY_ID.');
        }

        if (config('session.driver') !== 'cookie' || config('cache.default') !== 'file') {
            return $this->reject('Standby requires cookie sessions and the file cache in this deployment.');
        }

        try {
            $db = DB::connection('standby');
            $db->beginTransaction();
            $db->statement('SET TRANSACTION READ ONLY');
            $db->statement($deep ? "SET LOCAL statement_timeout = '120s'" : "SET LOCAL statement_timeout = '8s'");
            $db->statement("SET LOCAL lock_timeout = '4s'");
            $db->selectOne('SELECT pg_advisory_xact_lock_shared(482031)');
            $db->statement('SET LOCAL search_path = enset_snapshot');
            $row = $db->selectOne(<<<'SQL'
                SELECT deployment, inventory,
                       to_char(captured_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS captured,
                       EXTRACT(EPOCH FROM clock_timestamp() - captured_at) AS age,
                       EXISTS (SELECT 1 FROM enset_snapshot.users) AS populated,
                       current_user = 'enset_reader'
                          AND NOT has_schema_privilege(current_user, 'enset_snapshot', 'CREATE')
                          AND NOT EXISTS (
                              SELECT 1 FROM pg_class c
                              WHERE c.relnamespace = 'enset_snapshot'::regnamespace
                                AND c.relkind IN ('r', 'p')
                                AND (NOT has_table_privilege(c.oid, 'SELECT')
                                  OR has_table_privilege(c.oid, 'INSERT,UPDATE,DELETE,TRUNCATE'))
                          ) AS restricted
                FROM enset_snapshot.snapshot_info WHERE version = 2
                SQL);
            if (! $row || $row->deployment !== config('database.standby.id')) {
                return $this->reject('Snapshot missing or wrong deployment ID.');
            }
            if (! $row->restricted || ! $row->populated) {
                return $this->reject('Check the reader privileges and the user directory.');
            }
            if ($row->age < 0 || $row->age > (int) config('database.standby.max_age')) {
                return $this->reject('Snapshot expired or database clocks disagree.');
            }

            $inventory = json_decode($row->inventory, true, flags: JSON_THROW_ON_ERROR);
            $contract = json_decode(file_get_contents(config_path('standby-schema.json')), true, flags: JSON_THROW_ON_ERROR);
            $columns = $db->selectOne(<<<'SQL'
                SELECT json_object_agg(name, fields) AS catalog FROM (
                    SELECT c.relname AS name, array_agg(a.attname ORDER BY a.attnum) AS fields
                    FROM pg_class c JOIN pg_attribute a ON a.attrelid = c.oid
                    WHERE c.relnamespace = 'enset_snapshot'::regnamespace
                      AND c.relkind = 'r' AND a.attnum > 0 AND NOT a.attisdropped
                    GROUP BY c.relname
                ) AS tables
                SQL);
            $catalog = json_decode($columns->catalog, true, flags: JSON_THROW_ON_ERROR);
            foreach ($contract as $table => $names) {
                if (! isset($inventory[$table]) || array_diff(explode(' ', $names), $catalog[$table] ?? [])) {
                    return $this->reject("Missing required table or column in {$table}.");
                }
            }
            if ($deep) {
                // Match the refresh worker's PostgreSQL text representations.
                $db->unprepared(<<<'SQL'
                    SET LOCAL DateStyle = 'ISO, YMD';
                    SET LOCAL TimeZone = 'UTC';
                    SET LOCAL IntervalStyle = 'postgres';
                    SET LOCAL bytea_output = 'hex';
                    SET LOCAL extra_float_digits = 3;
                    SQL);
                $query = file_get_contents(config_path('standby-fingerprint.sql'));
            }
            foreach ($inventory as $name => $entry) {
                if (! preg_match('/^[a-z_]+$/D', $name) || ($catalog[$name] ?? null) !== $entry['columns']) {
                    return $this->reject('Standby schema differs from its inventory.');
                }
                if ($deep) {
                    $fields = array_map(static fn (string $col) => '("'.str_replace('"', '""', $col).'")::text', $catalog[$name]);
                    $stats = $db->selectOne(strtr($query, [
                        '{table}' => 'enset_snapshot."'.$name.'"',
                        '{fields}' => implode(', ', $fields),
                    ]));
                    if ((int) $stats->row_count !== $entry['rows'] || $stats->digest !== $entry['sha256']) {
                        return $this->reject("Contents differ from the published inventory in {$name}.");
                    }
                }
            }
            $this->tables = count($inventory);

            return $row->captured;
        } catch (Throwable $error) {
            return $this->reject('Cannot read standby. Check the URL, TLS, database and schema. ('.class_basename($error).')');
        }
    }

    private function reject(string $reason): ?string
    {
        $this->problem = $reason;
        Log::warning($reason);

        return null;
    }

    public function close(): void
    {
        DB::purge('standby');
    }
}
