<?php

namespace App\Services\Clubs;

use App\Enums\SanctionCapability;
use App\Models\User;
use App\Models\UserSanction;
use App\Support\RosterSpreadsheetParser;
use App\Support\StudentIdentity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ClubMemberImport
{
    public const MAX_ROWS = 1000;

    private const HEADERS = [
        'complet' => ['nomcomplet', 'nometprenom', 'prenometnom', 'nomprenom', 'prenomnom', 'etudiant'],
        'nom' => ['nom', 'nomdefamille', 'lastname'],
        'prenom' => ['prenom', 'firstname'],
        'apogee' => ['apogee', 'numeroapogee', 'numapogee', 'codeapogee', 'napogee'],
        'email' => ['email', 'mail', 'adresseemail', 'courriel'],
    ];

    /**
     * @return list<array{ligne: int, nom: string, statut: string, detail: ?string, id: ?string, apogee: ?string}>
     */
    public function read(UploadedFile $file, int $clubId): array
    {
        [$columns, $rows] = $this->table($file);
        $students = $this->students();
        $byApogee = $students->keyBy('apogee');
        $byEmail = $students->keyBy('email');
        $byName = $students->groupBy(fn (object $student): string => $this->nameKey($student->prenom.' '.$student->nom));
        $members = DB::table('adherer')->where('id_club', $clubId)->pluck('id_utilisateur')->flip();
        $waiting = DB::table('club_pending_members')->where('club_id', $clubId)->pluck('apogee')->flip();
        $blocked = $this->blocked();

        $result = [];
        $seen = [];
        foreach ($rows as $line => $row) {
            $cell = fn (string $field): string => isset($columns[$field]) ? Str::squish((string) ($row[$columns[$field]] ?? '')) : '';
            $name = $cell('complet') !== '' ? $cell('complet') : trim($cell('prenom').' '.$cell('nom'));
            $apogee = RosterSpreadsheetParser::normalizeApogee($cell('apogee'));
            $email = Str::lower($cell('email'));
            if ($name === '' && $apogee === '' && $email === '') {
                continue;
            }

            $entry = fn (string $statut, ?string $detail = null, ?object $student = null): array => [
                'ligne' => $line,
                'nom' => $student !== null ? trim($student->prenom.' '.$student->nom) : StudentIdentity::formatName($name !== '' ? $name : ($email !== '' ? $email : $apogee)),
                'statut' => $statut,
                'detail' => $detail,
                'id' => $student?->id,
                'apogee' => $student?->apogee,
            ];

            $student = $byApogee->get($apogee) ?? $byEmail->get($email);
            if ($student !== null && $name !== '' && ! $this->sameName($name, $student)) {
                $result[] = $entry('introuvable', __('Le nom ne correspond pas à l’Apogée ou à l’e-mail écrit.'));

                continue;
            }
            if ($student === null) {
                $matches = $byName->get($this->nameKey($name), collect());
                if ($matches->count() > 1) {
                    $result[] = $entry('homonyme', __(':count étudiants portent ce nom. Ajoutez le numéro Apogée.', ['count' => $matches->count()]));

                    continue;
                }
                $student = $matches->first();
            }
            if ($student === null) {
                $result[] = $entry('introuvable', __('Aucun étudiant de l’école ne correspond.'));

                continue;
            }
            if (isset($seen[$student->apogee])) {
                $result[] = $entry('doublon', __('Déjà écrit à la ligne :ligne.', ['ligne' => $seen[$student->apogee]]), $student);

                continue;
            }
            $seen[$student->apogee] = $line;

            $result[] = match (true) {
                $student->id === null => $entry($waiting->has($student->apogee) ? 'deja' : 'en_attente', __('Deviendra membre dès l’activation de son compte.'), $student),
                $members->has($student->id) => $entry('deja', null, $student),
                isset($blocked[$student->id]) => $entry('bloque', __('Cet étudiant ne peut pas adhérer à un club pour le moment.'), $student),
                default => $entry('ajoute', null, $student),
            };
        }

        if ($result === []) {
            throw ValidationException::withMessages(['file' => __('Le fichier ne contient aucun nom.')]);
        }

        return $result;
    }

    /**
     * @param  list<array{ligne: int, nom: string, statut: string, detail: ?string, id: ?string, apogee: ?string}>  $lines
     */
    public function apply(array $lines, int $clubId): void
    {
        $today = today()->toDateString();
        $now = now();
        $pick = static fn (string $statut): array => array_values(array_filter($lines, static fn (array $line): bool => $line['statut'] === $statut));

        DB::table('adherer')->insertOrIgnore(array_map(
            static fn (array $line): array => ['id_club' => $clubId, 'id_utilisateur' => $line['id'], 'date_adhesion' => $today],
            $pick('ajoute'),
        ));
        DB::table('club_pending_members')->insertOrIgnore(array_map(
            static fn (array $line): array => ['club_id' => $clubId, 'apogee' => $line['apogee'], 'created_at' => $now, 'updated_at' => $now],
            $pick('en_attente'),
        ));
    }

    public function joinWaitingClubs(User $user, string $apogee): void
    {
        $clubs = DB::table('club_pending_members as w')
            ->join('club as c', 'c.id_club', '=', 'w.club_id')
            ->where('w.apogee', $apogee)
            ->whereNotExists(fn ($q) => $q->from('adherer as ad')->whereColumn('ad.id_club', 'w.club_id')->where('ad.id_utilisateur', $user->id_utilisateur))
            ->pluck('w.club_id');

        DB::table('adherer')->insertOrIgnore($clubs->map(fn (mixed $clubId): array => [
            'id_club' => $clubId,
            'id_utilisateur' => $user->id_utilisateur,
            'date_adhesion' => today()->toDateString(),
        ])->all());
        DB::table('club_pending_members')->where('apogee', $apogee)->delete();
    }

    /**
     * @return array{0: array<string, int>, 1: array<int, list<string>>}
     */
    private function table(UploadedFile $file): array
    {
        $rows = RosterSpreadsheetParser::rows($file);

        foreach (array_slice($rows, 0, 10, true) as $index => $row) {
            $columns = $this->columns($row);
            if (! isset($columns['complet']) && ! isset($columns['apogee']) && ! isset($columns['email']) && ! isset($columns['nom'], $columns['prenom'])) {
                continue;
            }

            $body = array_slice($rows, $index + 1, null, true);
            if (count($body) > self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => __('Le fichier dépasse la limite autorisée de :max lignes.', ['max' => self::MAX_ROWS])]);
            }

            return [$columns, array_combine(array_map(static fn (int $key): int => $key + 1, array_keys($body)), array_values($body))];
        }

        throw ValidationException::withMessages(['file' => __('Colonnes introuvables. Le fichier doit avoir « Nom » et « Prénom », avec « Apogée » si possible.')]);
    }

    /**
     * @param  list<string>  $row
     * @return array<string, int>
     */
    private function columns(array $row): array
    {
        $columns = [];
        foreach ($row as $index => $label) {
            $key = preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii((string) $label))) ?? '';
            foreach (self::HEADERS as $field => $aliases) {
                if (! isset($columns[$field]) && in_array($key, $aliases, true)) {
                    $columns[$field] = $index;
                }
            }
        }

        return $columns;
    }

    private function students()
    {
        $accounts = User::query()
            ->join('etudiant as e', 'e.id_utilisateur', '=', 'users.id_utilisateur')
            ->where('role', User::ROLE_ETUDIANT)
            ->whereNotNull('email_verified_at')
            ->toBase()
            ->get(['users.id_utilisateur as id', 'users.email', 'users.prenom', 'users.nom', 'e.apogee']);
        $known = $accounts->pluck('id', 'apogee');

        $listed = DB::table('student_roster')->get(['email', 'prenom', 'nom', 'apogee'])
            ->reject(fn (object $row): bool => $known->has($row->apogee))
            ->map(function (object $row): object {
                $derived = StudentIdentity::deriveNamesFromEmail($row->email);

                return (object) [
                    'id' => null,
                    'email' => $row->email,
                    'prenom' => $row->prenom ?? $derived['prenom'] ?? '',
                    'nom' => $row->nom ?? $derived['nom'] ?? '',
                    'apogee' => $row->apogee,
                ];
            });

        return $accounts->concat($listed)->values();
    }

    /**
     * @return array<string, int>
     */
    private function blocked(): array
    {
        return UserSanction::active()->get(['user_id', 'type', 'capabilities'])
            ->filter(fn (UserSanction $s): bool => $s->type === UserSanction::TYPE_SUSPENSION || in_array(SanctionCapability::JoinClub->value, $s->capabilities ?? [], true))
            ->pluck('user_id')
            ->flip()
            ->all();
    }

    private const NAME_PARTICLES = ['el', 'al', 'ben', 'bn', 'ait', 'ould', 'de', 'du', 'la', 'le'];

    private function sameName(string $written, object $student): bool
    {
        $meaningful = static fn (string $value): array => array_values(array_filter(
            preg_split('/[^a-z]+/', Str::lower(Str::ascii($value)), flags: PREG_SPLIT_NO_EMPTY) ?: [],
            static fn (string $word): bool => strlen($word) >= 2 && ! in_array($word, self::NAME_PARTICLES, true),
        ));

        $writtenWords = $meaningful($written);
        $officialWords = $meaningful($student->prenom.' '.$student->nom);
        if ($writtenWords === [] || $officialWords === []) {
            return false;
        }

        $lastWords = $meaningful((string) $student->nom);
        $common = array_intersect($writtenWords, $officialWords);
        $matchesLastName = $lastWords !== [] && array_intersect($writtenWords, $lastWords) !== [];

        if (count($writtenWords) >= 2 && count($officialWords) >= 2) {
            return count($common) >= 2 && $matchesLastName;
        }

        return $common !== [] && ($matchesLastName || count($officialWords) === 1);
    }

    private function nameKey(string $name): string
    {
        $words = preg_split('/[^a-z]+/', Str::lower(Str::ascii($name)), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        sort($words);

        return implode(' ', $words);
    }
}
