<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StudentRoster;
use App\Models\User;
use App\Services\Administration\AuditService;
use App\Services\Roster\RosterImport;
use App\Services\Roster\YearBackup;
use App\Support\AccountRules;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Niveaux;
use App\Support\RosterSpreadsheetParser;
use App\Support\StudentIdentity;
use App\Support\XlsxWriter;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class StudentRosterController extends Controller
{
    public function index(Request $request, RosterImport $imports): JsonResponse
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
        $filiere = Str::upper(trim((string) $request->query('filiere', '')));
        $status = (string) $request->query('status', 'all');

        $joinActiveUser = static fn ($join) => $join
            ->on('u.id_utilisateur', '=', 'e.id_utilisateur')
            ->whereNotNull('u.email_verified_at')
            ->when(User::canArchive(), fn ($q) => $q->whereNull('u.archived_at'));

        $summaryRow = DB::table('student_roster as sr')
            ->leftJoin('etudiant as e', 'e.apogee', '=', 'sr.apogee')
            ->leftJoin('users as u', $joinActiveUser)
            ->selectRaw('count(*) as total, sum(case when u.id_utilisateur is not null then 1 else 0 end) as registered')
            ->first();

        $total = (int) ($summaryRow->total ?? 0);
        $registered = (int) ($summaryRow->registered ?? 0);

        $rows = DB::table('student_roster as sr')
            ->leftJoin('etudiant as e', 'e.apogee', '=', 'sr.apogee')
            ->leftJoin('users as u', $joinActiveUser)
            ->when($q !== '', function (Builder $builder) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $builder->where(function (Builder $sub) use ($like) {
                    $sub->whereRaw('lower(sr.email) like ?', [$like])
                        ->orWhereRaw('lower(sr.nom) like ?', [$like])
                        ->orWhereRaw('lower(sr.prenom) like ?', [$like])
                        ->orWhere('sr.apogee', 'like', $like);
                });
            })
            ->when($niveau !== '' && in_array($niveau, Niveaux::ALL, true), fn (Builder $b) => $b->where('sr.niveau', $niveau))
            ->when($filiere !== '', fn (Builder $b) => $b->whereIn('sr.niveau', array_values(array_filter(
                Niveaux::ALL,
                static fn (string $value): bool => rtrim($value, '0123456789') === $filiere,
            ))))
            ->when($status === 'registered', fn (Builder $b) => $b->whereNotNull('u.id_utilisateur'))
            ->when($status === 'pending', fn (Builder $b) => $b->whereNull('u.id_utilisateur'))
            ->orderByRaw('lower(coalesce(u.nom, sr.nom, sr.email))')
            ->orderByRaw('lower(coalesce(u.prenom, sr.prenom, sr.email))')
            ->limit(300)
            ->get([
                'sr.id',
                'sr.email',
                'sr.prenom as roster_prenom',
                'sr.nom as roster_nom',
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
                    'prenom' => $row->prenom ?? $row->roster_prenom ?? ($derived['prenom'] ?? null),
                    'nom' => $row->nom ?? $row->roster_nom ?? ($derived['nom'] ?? null),
                    'current_niveau' => $row->current_niveau,
                    'updated_at' => $row->updated_at,
                ];
            })
            ->sortBy(static fn (array $row): string => Str::lower(Str::ascii("{$row['nom']} {$row['prenom']}")))
            ->values();

        return response()->json([
            'data' => $rows,
            'summary' => [
                'total' => $total,
                'registered' => $registered,
                'pending' => max(0, $total - $registered),
                'annee_courante' => $currentYear,
                'annee_liste' => $imports->listYear()?->label(),
                'annees_suivantes' => $imports->nextYears(),
            ],
            'niveaux' => Niveaux::ALL,
        ]);
    }

    public function template(): Response
    {
        return XlsxWriter::download([
            ['email', 'nom', 'prenom', 'apogee', 'niveau'],
            ['salma.alaoui-etu@etu.univh2c.ma', 'Alaoui', 'Salma', '22001234', 'BDCC2'],
            ['youssef.bennani-etu@etu.univh2c.ma', 'Bennani', 'Youssef', '23004567', 'SDIA1'],
        ], 'liste-scolarite-enset.xlsx');
    }

    public function import(Request $request, RosterImport $imports, AuditService $audit): JsonResponse
    {
        $this->ensureReady();
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.RosterSpreadsheetParser::MAX_FILE_KB],
            'mode' => ['nullable', Rule::in([YearBackup::COMPLEMENT, YearBackup::NOUVELLE_ANNEE])],
            'annee' => ['nullable', 'required_if:mode,'.YearBackup::NOUVELLE_ANNEE, Rule::in($imports->nextYears())],
            'apercu' => ['nullable', 'boolean'],
            'departs' => ['nullable', 'integer'],
        ], ['annee.in' => __('Cette année est déjà commencée.')]);

        $rows = RosterSpreadsheetParser::parse($request->file('file'));
        $newYear = ($data['mode'] ?? YearBackup::COMPLEMENT) === YearBackup::NOUVELLE_ANNEE;
        $year = $newYear ? $data['annee'] : $imports->workingYear();

        if ($request->boolean('apercu')) {
            $plan = $imports->plan($rows, $newYear);

            return response()->json(['resume' => $plan['resume'], 'absents' => $plan['absents'], 'annee' => $year]);
        }

        $result = DB::transaction(function () use ($request, $rows, $newYear, $year, $data, $imports) {
            DB::table('year_backups')->lockForUpdate()->get('id');
            DB::table('users')->where('role', User::ROLE_ADMINISTRATION)->orderBy('id_utilisateur')->lockForUpdate()->get(['id_utilisateur']);
            $plan = $imports->plan($rows, $newYear);
            abort_if(
                $newYear && (int) ($data['departs'] ?? -1) !== $plan['resume']['comptes_archives'],
                409,
                __('Vérifiez d’abord l’aperçu, puis confirmez le nombre de comptes à archiver.'),
            );

            return $imports->apply($rows, $plan, $newYear, $year, $request->user());
        });

        $audit->record(
            actor: $request->user(),
            action: $newYear ? 'roster.new_year' : 'roster.imported',
            targetType: 'roster',
            targetLabel: $year,
            metadata: [...$result['resume'], 'retires' => $result['retires']],
            request: $request,
        );

        return response()->json([
            'message' => $newYear
                ? __('Année :annee commencée : :nouveaux nouveaux, :gardes comptes gardés, :archives archivés.', [
                    'annee' => $year,
                    'nouveaux' => $result['resume']['nouveaux'],
                    'gardes' => $result['resume']['comptes_gardes'],
                    'archives' => $result['resume']['comptes_archives'],
                ])
                : __('Liste complétée : :lignes lignes lues, :nouveaux nouveaux étudiants.', [
                    'lignes' => $result['resume']['lignes'],
                    'nouveaux' => $result['resume']['nouveaux'],
                ]),
            ...$result,
        ]);
    }

    public function store(Request $request, RosterImport $imports, AuditService $audit): JsonResponse
    {
        $this->ensureReady();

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
            'prenom' => AccountRules::personName(required: false),
            'nom' => AccountRules::personName(required: false),
            'niveau' => ['required', 'string', Rule::in(Niveaux::ALL)],
        ]);
        $names = array_filter([
            'prenom' => StudentIdentity::formatName((string) ($data['prenom'] ?? '')),
            'nom' => StudentIdentity::formatName((string) ($data['nom'] ?? '')),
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
        $created = StudentRoster::findByEmail($data['email']) === null;
        $row = [
            'email' => $data['email'],
            'prenom' => $names['prenom'] ?? null,
            'nom' => $names['nom'] ?? null,
            'apogee' => $data['apogee'],
            'niveau' => $data['niveau'],
        ];
        $result = DB::transaction(fn (): array => $imports->apply([$row], $imports->plan([$row], false), false, $imports->workingYear(), $actor, backup: false));
        $entry = StudentRoster::findByEmail($data['email']);

        $audit->record(
            actor: $actor,
            action: 'roster.entry_saved',
            targetType: 'roster',
            targetId: (string) $entry->id,
            targetLabel: $entry->email,
            metadata: ['apogee' => $entry->apogee, 'niveau' => $entry->niveau, 'created' => $created, 'retires' => $result['retires']],
            request: $request,
        );

        return response()->json([
            'message' => $created ? __('Étudiant ajouté à la liste officielle.') : __('Entrée de la liste officielle mise à jour.'),
            'data' => $entry,
            'retires' => $result['retires'],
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

    private function ensureReady(): void
    {
        abort_unless(DbSchema::hasTable('student_roster') && User::canArchive(), 503, __('La liste officielle de la scolarité n’est pas encore activée.'));
    }
}
