<?php

namespace App\Services\Roster;

use App\Models\User;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

class YearBackup
{
    public const NOUVELLE_ANNEE = 'nouvelle_annee';

    public const COMPLEMENT = 'complement';

    private const ROWS_PER_PART = 500;

    private const COMPLEMENTS_KEPT = 10;

    /**
     * @param  array<string, mixed>  $resume
     */
    public function create(string $type, string $annee, array $resume, User $actor): int
    {
        $id = DB::table('year_backups')->insertGetId([
            'type' => $type,
            'annee' => $annee,
            'resume' => json_encode($resume),
            'created_by' => $actor->id_utilisateur,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($this->snapshot() as $section => $rows) {
            foreach ($rows->chunk(self::ROWS_PER_PART)->values() as $position => $chunk) {
                DB::table('year_backup_parts')->insert([
                    'backup_id' => $id,
                    'section' => $section,
                    'position' => $position,
                    'lignes' => $chunk->count(),
                    'contenu' => base64_encode((string) gzcompress((string) json_encode($chunk->values(), JSON_UNESCAPED_UNICODE), 9)),
                ]);
            }
        }

        $this->prune();

        return $id;
    }

    /**
     * @return Collection<int, object>
     */
    public function rows(int $backupId, string $section): Collection
    {
        return DB::table('year_backup_parts')
            ->where('backup_id', $backupId)
            ->where('section', $section)
            ->orderBy('position')
            ->pluck('contenu')
            ->flatMap(fn (string $contenu): array => json_decode((string) gzuncompress((string) base64_decode($contenu)), flags: JSON_THROW_ON_ERROR));
    }

    public function restore(int $backupId): void
    {
        $roster = $this->rows($backupId, 'liste');
        $accounts = $this->rows($backupId, 'comptes');
        $known = $roster->pluck('apogee')->flip();

        $activated = DB::table('student_roster as sr')
            ->whereExists(fn ($q) => $q->from('etudiant as e')->whereColumn('e.apogee', 'sr.apogee'))
            ->get('sr.*')
            ->reject(fn (object $row): bool => $known->has($row->apogee));
        $emails = $roster->pluck('email')->flip();
        $kept = $activated->reject(fn (object $row): bool => $emails->has($row->email));

        DB::table('student_roster')->delete();
        $this->insertAll('student_roster', $roster->concat($kept));

        foreach ($accounts->groupBy(fn (object $row): string => $row->archived_at === null ? 'actif' : 'archive') as $state => $group) {
            foreach ($group->pluck('id_utilisateur')->chunk(self::ROWS_PER_PART) as $ids) {
                DB::table('users')->whereIn('id_utilisateur', $ids)->update(['archived_at' => $state === 'actif' ? null : now()]);
            }
        }
        $this->restoreStudents($accounts);

        $this->restoreClubs($backupId);
        DB::table('year_backups')->where('id', $backupId)->update(['restored_at' => now(), 'updated_at' => now()]);
    }

    public function zip(int $backupId): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'backup_');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Backup archive cannot be created.');
        }

        foreach (array_keys($this->snapshotQueries()) as $section) {
            $rows = $this->rows($backupId, $section);
            $out = fopen('php://temp', 'r+');
            fwrite($out, "\xEF\xBB\xBF");
            if ($rows->isNotEmpty()) {
                fputcsv($out, array_keys((array) $rows->first()), ';', '"', '');
            }
            foreach ($rows as $row) {
                fputcsv($out, array_map($this->csvCell(...), array_values((array) $row)), ';', '"', '');
            }
            rewind($out);
            $zip->addFromString("{$section}.csv", (string) stream_get_contents($out));
            fclose($out);
        }

        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    private function csvCell(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    /**
     * @return array<string, Collection<int, object>>
     */
    private function snapshot(): array
    {
        return array_map(static fn ($query): Collection => $query === null ? collect() : $query->get(), $this->snapshotQueries());
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotQueries(): array
    {
        $clubs = DbSchema::hasTable('bureau') && DbSchema::hasTable('appartenir') && DbSchema::hasTable('adherer');
        $ade = DbSchema::hasTable('ade') && DbSchema::hasTable('composer');
        $year = AnneeUniversitaire::current()->label();

        return [
            'liste' => DB::table('student_roster')->orderBy('id'),
            'comptes' => DB::table('users as u')
                ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
                ->where('u.role', User::ROLE_ETUDIANT)
                ->orderBy('u.id_utilisateur')
                ->select(['u.id_utilisateur', 'u.nom', 'u.prenom', 'u.email', 'u.tel', 'u.created_at', 'u.archived_at', 'e.apogee', 'e.niveau']),
            'membres' => $clubs ? DB::table('adherer')->orderBy('id_club')->orderBy('id_utilisateur')->select(['id_club', 'id_utilisateur', 'date_adhesion']) : null,
            'bureaux' => $clubs ? DB::table('bureau')->where('statut_mandat', 'actif')->orderBy('id_bureau')->select(['id_bureau', 'id_club', 'statut_mandat', 'date_debut_mandat', 'date_fin_mandat']) : null,
            'postes' => $clubs ? DB::table('appartenir as ap')
                ->join('bureau as b', 'b.id_bureau', '=', 'ap.id_bureau')
                ->where('b.statut_mandat', 'actif')
                ->orderBy('ap.id_bureau')->orderBy('ap.id_utilisateur')
                ->select(['ap.id_bureau', 'ap.id_utilisateur', 'ap.fonction']) : null,
            'ade' => $ade ? DB::table('composer as co')
                ->join('ade as a', 'a.id_ade', '=', 'co.id_ade')
                ->where('a.annee_universitaire', $year)
                ->orderBy('co.id_utilisateur')
                ->select(['co.id_ade', 'co.id_utilisateur', 'co.poste']) : null,
            'membres_en_attente' => DB::table('club_pending_members')->orderBy('id')->select(['club_id', 'apogee', 'created_at', 'updated_at']),
        ];
    }

    /**
     * @param  Collection<int, object>  $accounts
     */
    private function restoreStudents(Collection $accounts): void
    {
        $current = DB::table('users as u')
            ->join('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->get(['u.id_utilisateur', 'u.nom', 'u.prenom', 'e.apogee', 'e.niveau'])
            ->keyBy('id_utilisateur');

        foreach ($accounts->groupBy('niveau') as $group) {
            $ids = $group->filter(fn (object $row): bool => $current->get($row->id_utilisateur)?->niveau !== $row->niveau)->pluck('id_utilisateur');
            foreach ($ids->chunk(self::ROWS_PER_PART) as $chunk) {
                DB::table('etudiant')->whereIn('id_utilisateur', $chunk)->update(['niveau' => $group->first()->niveau]);
            }
        }

        foreach ($accounts as $row) {
            $now = $current->get($row->id_utilisateur);
            if ($now !== null && ($now->nom !== $row->nom || $now->prenom !== $row->prenom)) {
                DB::table('users')->where('id_utilisateur', $row->id_utilisateur)->update(['nom' => $row->nom, 'prenom' => $row->prenom]);
            }
            if ($now !== null && $now->apogee !== $row->apogee) {
                DB::table('etudiant')->where('id_utilisateur', $row->id_utilisateur)->update(['apogee' => $row->apogee]);
            }
        }
    }

    private function restoreClubs(int $backupId): void
    {
        if (DbSchema::hasTable('adherer') && DbSchema::hasTable('bureau') && DbSchema::hasTable('appartenir')) {
            $clubs = DB::table('club')->pluck('id_club')->flip();
            $this->insertMissing('adherer', $this->rows($backupId, 'membres')->filter(fn (object $row): bool => $clubs->has($row->id_club)), ['id_club', 'id_utilisateur']);

            $reopened = DB::table('bureau')->where('statut_mandat', 'actif')->pluck('id_bureau', 'id_club');
            $bureaux = $this->rows($backupId, 'bureaux')
                ->filter(fn (object $row): bool => $clubs->has($row->id_club) && ($reopened->get($row->id_club) ?? $row->id_bureau) === $row->id_bureau);
            foreach ($bureaux as $bureau) {
                DB::table('bureau')->where('id_bureau', $bureau->id_bureau)->update([
                    'statut_mandat' => $bureau->statut_mandat,
                    'date_fin_mandat' => $bureau->date_fin_mandat,
                ]);
            }
            $ids = $bureaux->pluck('id_bureau')->flip();
            $this->insertMissing('appartenir', $this->rows($backupId, 'postes')->filter(fn (object $row): bool => $ids->has($row->id_bureau)), ['id_bureau', 'id_utilisateur']);
        }

        if (DbSchema::hasTable('composer')) {
            $this->insertMissing('composer', $this->rows($backupId, 'ade'), ['id_ade', 'id_utilisateur']);
        }
        $this->insertMissing('club_pending_members', $this->rows($backupId, 'membres_en_attente'), ['club_id', 'apogee']);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  list<string>  $keys
     */
    private function insertMissing(string $table, Collection $rows, array $keys): void
    {
        $key = static fn (object $row): string => implode('|', array_map(static fn (string $k): string => (string) $row->{$k}, $keys));
        $existing = DB::table($table)->get($keys)->map($key)->flip();

        $this->insertAll($table, $rows->reject(fn (object $row): bool => $existing->has($key($row))));
    }

    /**
     * @param  Collection<int, object>  $rows
     */
    private function insertAll(string $table, Collection $rows): void
    {
        foreach ($rows->chunk(self::ROWS_PER_PART) as $chunk) {
            DB::table($table)->insert($chunk->map(fn (object $row): array => (array) $row)->values()->all());
        }
    }

    private function prune(): void
    {
        $old = DB::table('year_backups')
            ->where('type', self::COMPLEMENT)
            ->orderByDesc('id')
            ->limit(1000)
            ->pluck('id')
            ->slice(self::COMPLEMENTS_KEPT);

        DB::table('year_backup_parts')->whereIn('backup_id', $old)->delete();
        DB::table('year_backups')->whereIn('id', $old)->delete();
    }
}
