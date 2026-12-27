<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StudentRoster;
use App\Models\User;
use App\Services\Administration\AuditService;
use App\Services\Clubs\ClubAccess;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Niveaux;
use App\Support\RosterSpreadsheetParser;
use App\Support\StudentIdentity;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentRosterController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $currentYear = AnneeUniversitaire::current()->label();

        if (! DbSchema::hasTable('student_roster')) {
            return response()->json([
                'data' => [],
                'summary' => [
                    'total' => 0,
                    'registered' => 0,
                    'pending' => 0,
                    'annee_courante' => $currentYear,
                ],
                'niveaux' => Niveaux::ALL,
            ]);
        }

        $q = Str::lower(trim((string) $request->query('q', '')));
        $niveau = Str::upper(trim((string) $request->query('niveau', '')));
        $status = (string) $request->query('status', 'all');

        $summaryRow = DB::table('student_roster as sr')
            ->leftJoin('users as u', 'u.email', '=', 'sr.email')
            ->selectRaw('count(*) as total, sum(case when u.id_utilisateur is not null then 1 else 0 end) as registered')
            ->first();

        $total = (int) ($summaryRow->total ?? 0);
        $registered = (int) ($summaryRow->registered ?? 0);

        $rows = DB::table('student_roster as sr')
            ->leftJoin('users as u', 'u.email', '=', 'sr.email')
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->when($q !== '', function (Builder $builder) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $builder->where(function (Builder $sub) use ($like) {
                    $sub->whereRaw('lower(sr.email) like ?', [$like])
                        ->orWhere('sr.apogee', 'like', $like);
                });
            })
            ->when($niveau !== '' && in_array($niveau, Niveaux::ALL, true), fn (Builder $b) => $b->where('sr.niveau', $niveau))
            ->when($status === 'registered', fn (Builder $b) => $b->whereNotNull('u.id_utilisateur'))
            ->when($status === 'pending', fn (Builder $b) => $b->whereNull('u.id_utilisateur'))
            ->orderBy('sr.niveau')
            ->orderBy('sr.email')
            ->limit(300)
            ->get([
                'sr.id',
                'sr.email',
                'sr.apogee',
                'sr.niveau',
                'sr.annee_universitaire',
                'sr.updated_at',
                'u.id_utilisateur as user_id',
                'u.prenom',
                'u.nom',
                'e.niveau as current_niveau',
            ])
            ->map(function (object $row) {
                $derived = StudentIdentity::deriveNamesFromEmail((string) $row->email);

                return [
                    'id' => (int) $row->id,
                    'email' => (string) $row->email,
                    'apogee' => (string) $row->apogee,
                    'niveau' => (string) $row->niveau,
                    'annee_universitaire' => $row->annee_universitaire,
                    'registered' => $row->user_id !== null,
                    'user_id' => $row->user_id,
                    'prenom' => $row->prenom ?? ($derived['prenom'] ?? null),
                    'nom' => $row->nom ?? ($derived['nom'] ?? null),
                    'current_niveau' => $row->current_niveau,
                    'updated_at' => $row->updated_at,
                ];
            })
            ->values();

        return response()->json([
            'data' => $rows,
            'summary' => [
                'total' => $total,
                'registered' => $registered,
                'pending' => max(0, $total - $registered),
                'annee_courante' => $currentYear,
            ],
            'niveaux' => Niveaux::ALL,
        ]);
    }

    public function template(): Response
    {
        $csv = "\xEF\xBB\xBF"
            ."email,apogee,niveau\n"
            ."salma.alaoui-etu@etu.univh2c.ma,22001234,BDCC2\n"
            ."youssef.bennani-etu@etu.univh2c.ma,23004567,SDIA1\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="liste-scolarite-enset.csv"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function import(Request $request, AuditService $audit, ClubAccess $clubAccess): JsonResponse
    {
        abort_unless(DbSchema::hasTable('student_roster'), 503, __('La liste officielle de la scolarité n’est pas encore activée.'));

        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.RosterSpreadsheetParser::MAX_FILE_KB],
            'annee_universitaire' => ['nullable', 'string', 'max:20'],
            'replace_unregistered' => ['nullable', 'boolean'],
        ]);

        $rows = RosterSpreadsheetParser::parse($request->file('file'));
        $actor = $request->user();
        $year = trim((string) ($data['annee_universitaire'] ?? '')) ?: AnneeUniversitaire::current()->label();
        $replaceUnregistered = $request->boolean('replace_unregistered');

        [$stats, $warnings] = DB::transaction(function () use ($rows, $actor, $year, $replaceUnregistered, $clubAccess) {
            $importedEmails = array_column($rows, 'email');
            $importedApogees = array_column($rows, 'apogee');

            $removed = 0;
            if ($replaceUnregistered) {
                $registeredEmails = DB::table('users')
                    ->where('role', User::ROLE_ETUDIANT)
                    ->pluck('email')
                    ->map(static fn (string $email): string => Str::lower($email))
                    ->all();
                $keepEmails = array_values(array_unique(array_merge($importedEmails, $registeredEmails)));

                $removed = DB::table('student_roster')
                    ->whereNotIn('email', $keepEmails)
                    ->delete();
            }

            $conflicts = DB::table('student_roster')
                ->whereIn('apogee', $importedApogees)
                ->whereNotIn('email', $importedEmails)
                ->get(['email', 'apogee']);

            if ($conflicts->isNotEmpty()) {
                $first = $conflicts->first();
                throw ValidationException::withMessages([
                    'file' => __('Le numéro Apogée :apogee est déjà attribué à :email dans la liste de la scolarité.', [
                        'apogee' => $first->apogee,
                        'email' => $first->email,
                    ]),
                ]);
            }

            $existingEmails = DB::table('student_roster')
                ->whereIn('email', $importedEmails)
                ->pluck('email')
                ->mapWithKeys(static fn (string $email): array => [Str::lower($email) => true])
                ->all();

            $created = 0;
            $updated = 0;
            $now = now();

            foreach ($rows as $row) {
                if (isset($existingEmails[$row['email']])) {
                    DB::table('student_roster')
                        ->where('email', $row['email'])
                        ->update([
                            'apogee' => $row['apogee'],
                            'niveau' => $row['niveau'],
                            'annee_universitaire' => $year,
                            'uploaded_by' => $actor->id_utilisateur,
                            'updated_at' => $now,
                        ]);
                    $updated++;
                } else {
                    DB::table('student_roster')->insert([
                        'email' => $row['email'],
                        'apogee' => $row['apogee'],
                        'niveau' => $row['niveau'],
                        'annee_universitaire' => $year,
                        'uploaded_by' => $actor->id_utilisateur,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $created++;
                }
            }

            [$syncedAccounts, $warnings] = $this->syncRegisteredAccounts($rows, $clubAccess);

            return [
                [
                    'total_rows' => count($rows),
                    'created' => $created,
                    'updated' => $updated,
                    'removed' => $removed,
                    'synced_accounts' => $syncedAccounts,
                    'annee_universitaire' => $year,
                ],
                $warnings,
            ];
        });

        $audit->record(
            actor: $actor,
            action: 'roster.imported',
            targetType: 'roster',
            targetLabel: $year,
            metadata: [...$stats, 'warnings_count' => count($warnings)],
            request: $request,
        );

        return response()->json([
            'message' => __('Liste de la scolarité importée (:total lignes : :created ajoutées, :updated mises à jour, :synced comptes synchronisés).', [
                'total' => $stats['total_rows'],
                'created' => $stats['created'],
                'updated' => $stats['updated'],
                'synced' => $stats['synced_accounts'],
            ]),
            'stats' => $stats,
            'warnings' => $warnings,
        ]);
    }

    public function store(Request $request, AuditService $audit, ClubAccess $clubAccess): JsonResponse
    {
        abort_unless(DbSchema::hasTable('student_roster'), 503, __('La liste officielle de la scolarité n’est pas encore activée.'));

        $request->merge([
            'email' => is_string($request->input('email')) ? Str::lower(trim($request->input('email'))) : $request->input('email'),
            'apogee' => is_string($request->input('apogee')) ? trim($request->input('apogee')) : $request->input('apogee'),
            'niveau' => is_string($request->input('niveau')) ? Str::upper(trim($request->input('niveau'))) : $request->input('niveau'),
        ]);

        $data = $request->validate([
            'email' => [
                'bail',
                'required',
                'string',
                'email',
                'max:150',
                'regex:'.StudentIdentity::STUDENT_EMAIL,
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }
                    $names = StudentIdentity::deriveNamesFromEmail($value);
                    if (
                        $names === null
                        || StudentIdentity::validatePersonName($names['prenom']) !== null
                        || StudentIdentity::validatePersonName($names['nom']) !== null
                    ) {
                        $fail(__('Cette adresse e-mail ne permet pas de générer un nom et un prénom professionnels valides.'));
                    }
                },
            ],
            'apogee' => [
                'bail',
                'required',
                'string',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }
                    if (($error = StudentIdentity::validateApogee($value)) !== null) {
                        $fail($error);
                    }
                },
            ],
            'niveau' => ['required', 'string', Rule::in(Niveaux::ALL)],
        ]);

        $conflict = StudentRoster::query()
            ->where('apogee', $data['apogee'])
            ->where('email', '!=', $data['email'])
            ->first();

        if ($conflict !== null) {
            throw ValidationException::withMessages([
                'apogee' => __('Le numéro Apogée :apogee est déjà attribué à :email dans la liste de la scolarité.', [
                    'apogee' => $data['apogee'],
                    'email' => $conflict->email,
                ]),
            ]);
        }

        $actor = $request->user();
        $year = AnneeUniversitaire::current()->label();

        [$entry, $created, $warnings] = DB::transaction(function () use ($data, $actor, $year, $clubAccess) {
            $existing = StudentRoster::findByEmail($data['email']);
            $created = $existing === null;

            $entry = StudentRoster::updateOrCreate(
                ['email' => $data['email']],
                [
                    'apogee' => $data['apogee'],
                    'niveau' => $data['niveau'],
                    'annee_universitaire' => $year,
                    'uploaded_by' => $actor->id_utilisateur,
                ],
            );

            [, $warnings] = $this->syncRegisteredAccounts([$data], $clubAccess);

            return [$entry, $created, $warnings];
        });

        $audit->record(
            actor: $actor,
            action: 'roster.entry_saved',
            targetType: 'roster',
            targetId: (string) $entry->id,
            targetLabel: $entry->email,
            metadata: ['apogee' => $entry->apogee, 'niveau' => $entry->niveau, 'created' => $created],
            request: $request,
        );

        return response()->json([
            'message' => $created ? __('Étudiant ajouté à la liste officielle.') : __('Entrée de la liste officielle mise à jour.'),
            'data' => $entry,
            'warnings' => $warnings,
        ], $created ? 201 : 200);
    }

    public function destroy(Request $request, StudentRoster $entry, AuditService $audit): JsonResponse
    {
        $email = $entry->email;
        $id = (string) $entry->id;
        $entry->delete();

        $audit->record(
            actor: $request->user(),
            action: 'roster.entry_deleted',
            targetType: 'roster',
            targetId: $id,
            targetLabel: $email,
            request: $request,
        );

        return response()->json(['message' => __('Entrée supprimée de la liste officielle.')]);
    }

    /**
     * Synchronizes existing registered student accounts with imported roster records and flags active bureau conflicts.
     *
     * @param  list<array{email: string, apogee: string, niveau: string}>  $rows
     * @return array{0: int, 1: list<array{email: string, name: string, niveau: string, bureaux: list<string>}>}
     */
    private function syncRegisteredAccounts(array $rows, ClubAccess $clubAccess): array
    {
        if ($rows === [] || ! DbSchema::hasTable('etudiant')) {
            return [0, []];
        }

        $rowsByEmail = [];
        foreach ($rows as $row) {
            $rowsByEmail[$row['email']] = $row;
        }

        $users = User::query()
            ->where('role', User::ROLE_ETUDIANT)
            ->whereIn('email', array_keys($rowsByEmail))
            ->get(['id_utilisateur', 'prenom', 'nom', 'email']);

        if ($users->isEmpty()) {
            return [0, []];
        }

        $students = DB::table('etudiant')
            ->whereIn('id_utilisateur', $users->pluck('id_utilisateur')->all())
            ->get(['id_utilisateur', 'apogee', 'niveau'])
            ->keyBy('id_utilisateur');

        $synced = 0;
        $warnings = [];

        foreach ($users as $user) {
            $student = $students->get($user->id_utilisateur);
            if ($student === null) {
                continue;
            }

            $incoming = $rowsByEmail[Str::lower($user->email)];
            $updates = [];

            if ($student->niveau !== $incoming['niveau']) {
                $updates['niveau'] = $incoming['niveau'];
            }

            if ($student->apogee !== $incoming['apogee']) {
                $apogeeTaken = DB::table('etudiant')
                    ->where('apogee', $incoming['apogee'])
                    ->where('id_utilisateur', '!=', $user->id_utilisateur)
                    ->exists();
                if (! $apogeeTaken) {
                    $updates['apogee'] = $incoming['apogee'];
                }
            }

            if ($updates !== []) {
                DB::table('etudiant')
                    ->where('id_utilisateur', $user->id_utilisateur)
                    ->update($updates);
                $synced++;
            }

            if (Niveaux::isFinalYear($incoming['niveau'])) {
                $bureaux = $this->activeBureauxFor($user->id_utilisateur, $clubAccess);
                if ($bureaux !== []) {
                    $warnings[] = [
                        'email' => $user->email,
                        'name' => trim($user->prenom.' '.$user->nom),
                        'niveau' => $incoming['niveau'],
                        'bureaux' => $bureaux,
                    ];
                }
            }
        }

        return [$synced, $warnings];
    }

    /**
     * @return list<string>
     */
    private function activeBureauxFor(string $userId, ClubAccess $clubAccess): array
    {
        $activeBureaux = [];

        if (DbSchema::hasTable('bureau') && DbSchema::hasTable('appartenir') && DbSchema::hasTable('club')) {
            $clubNames = $clubAccess->currentBureau(DB::table('bureau as b'))
                ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
                ->join('club as c', 'c.id_club', '=', 'b.id_club')
                ->where('ap.id_utilisateur', $userId)
                ->orderBy('c.nom')
                ->pluck('c.nom')
                ->all();
            foreach ($clubNames as $name) {
                $activeBureaux[] = (string) $name;
            }
        }

        if (DbSchema::hasTable('ade') && DbSchema::hasTable('composer')) {
            $currentYear = AnneeUniversitaire::current()->label();
            $inAde = DB::table('composer as co')
                ->join('ade as a', 'a.id_ade', '=', 'co.id_ade')
                ->where('co.id_utilisateur', $userId)
                ->where('a.annee_universitaire', $currentYear)
                ->exists();
            if ($inAde) {
                $activeBureaux[] = "ADE {$currentYear}";
            }
        }

        return $activeBureaux;
    }
}
