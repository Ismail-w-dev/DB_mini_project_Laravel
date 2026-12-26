<?php

namespace App\Http\Controllers\Activites;

use App\Enums\StatutActivite;
use App\Http\Controllers\Controller;
use App\Models\ActivityReport;
use App\Models\User;
use App\Services\Activites\ActiviteAccess;
use App\Services\Administration\AuditService;
use App\Services\Administration\CommunicationService;
use App\Support\DbSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CompteRenduController extends Controller
{
    public function __construct(
        private ActiviteAccess $access,
        private AuditService $audit,
    ) {}

    public static function estTerminee(object $activite): bool
    {
        $statut = (string) $activite->statut;
        if (in_array($statut, [StatutActivite::Realisee->value, StatutActivite::Archivee->value], true)) {
            return true;
        }

        if ($statut !== StatutActivite::Validee->value) {
            return false;
        }

        $date = substr((string) $activite->date_activite, 0, 10);
        $today = today()->toDateString();
        if ($date < $today) {
            return true;
        }

        if ($date === $today) {
            $fin = substr((string) ($activite->heure_fin ?? '00:00'), 0, 5);

            return $fin <= now()->format('H:i');
        }

        return false;
    }

    public function show(Request $request, int $id): JsonResponse
    {
        abort_unless(DbSchema::hasTable('activity_reports'), 503, __('Les comptes rendus ne sont pas encore activés.'));

        $user = $request->user();
        $activite = $this->access->trouver($id);
        $clubs = $this->access->clubsDe($id);
        abort_unless($this->access->peutConsulter($user, $activite, $clubs), 403, __('Vous n’avez pas accès à ce compte rendu.'));

        $report = ActivityReport::query()
            ->with('author:id_utilisateur,prenom,nom')
            ->where('id_activite', $id)
            ->first();

        $registered = DbSchema::hasTable('participer')
            ? DB::table('participer as pa')
                ->join('users as u', 'u.id_utilisateur', '=', 'pa.id_utilisateur')
                ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
                ->where('pa.id_activite', $id)
                ->orderBy('u.nom')
                ->orderBy('u.prenom')
                ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'e.apogee', 'e.niveau'])
                ->map(fn ($row) => [
                    'id' => (string) $row->id,
                    'prenom' => (string) $row->prenom,
                    'nom' => (string) $row->nom,
                    'apogee' => $row->apogee,
                    'niveau' => $row->niveau,
                ])
                ->all()
            : [];

        $terminee = self::estTerminee($activite);
        $canSubmit = $this->peutSoumettre($user, $activite, $clubs)
            && $terminee
            && $activite->statut !== StatutActivite::Archivee->value;

        return response()->json([
            'activite' => [
                'id_activite' => $id,
                'nom' => (string) $activite->nom,
                'date_activite' => substr((string) $activite->date_activite, 0, 10),
                'heure_debut' => substr((string) $activite->heure_debut, 0, 5),
                'heure_fin' => substr((string) $activite->heure_fin, 0, 5),
                'statut' => (string) $activite->statut,
                'budget' => $activite->budget === null ? null : (float) $activite->budget,
                'cout_reel' => ($activite->cout_reel ?? null) === null ? null : (float) $activite->cout_reel,
            ],
            'terminee' => $terminee,
            'can_submit' => $canSubmit,
            'report' => $report ? $this->presentReport($report) : null,
            'registered_students' => $registered,
        ]);
    }

    public function candidates(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $activite = $this->access->trouver($id);
        $clubs = $this->access->clubsDe($id);
        abort_unless($this->peutSoumettre($user, $activite, $clubs), 403, __('Seul le président organisateur peut rechercher des étudiants pour ce compte rendu.'));

        $q = Str::lower(trim((string) $request->query('q', '')));
        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $like = '%'.addcslashes($q, '%_\\').'%';
        $hasEtudiant = DbSchema::hasTable('etudiant');

        $query = DB::table('users as u')
            ->where('u.role', User::ROLE_ETUDIANT)
            ->whereNotNull('u.email_verified_at');

        if ($hasEtudiant) {
            $query->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
                ->where(fn ($sub) => $sub
                    ->whereRaw("lower(u.prenom || ' ' || u.nom) like ?", [$like])
                    ->orWhereRaw('lower(u.email) like ?', [$like])
                    ->orWhere('e.apogee', 'like', $like));
            $cols = ['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'e.apogee', 'e.niveau'];
        } else {
            $query->where(fn ($sub) => $sub
                ->whereRaw("lower(u.prenom || ' ' || u.nom) like ?", [$like])
                ->orWhereRaw('lower(u.email) like ?', [$like]));
            $cols = ['u.id_utilisateur as id', 'u.prenom', 'u.nom'];
        }

        $students = $query
            ->orderBy('u.nom')
            ->orderBy('u.prenom')
            ->limit(10)
            ->get($cols)
            ->map(fn ($row) => [
                'id' => (string) $row->id,
                'prenom' => (string) $row->prenom,
                'nom' => (string) $row->nom,
                'apogee' => $row->apogee ?? null,
                'niveau' => $row->niveau ?? null,
            ]);

        return response()->json(['data' => $students]);
    }

    public function store(Request $request, int $id, CommunicationService $messages): JsonResponse
    {
        abort_unless(DbSchema::hasTable('activity_reports'), 503, __('Les comptes rendus ne sont pas encore activés.'));

        $user = $request->user();

        $data = $request->validate([
            'summary' => ['required', 'string', 'min:20', 'max:5000'],
            'outcomes' => ['nullable', 'string', 'max:2000'],
            'issues' => ['nullable', 'string', 'max:2000'],
            'actual_cost' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'present_student_ids' => ['present', 'array', 'max:500'],
            'present_student_ids.*' => ['uuid'],
        ], [
            'summary.required' => __('Rédigez le compte rendu de l’activité.'),
            'summary.min' => __('Le compte rendu doit contenir au moins 20 caractères.'),
        ]);

        $presentIds = array_values(array_unique($data['present_student_ids']));

        [$activite, $report, $created, $organisateurNom] = DB::transaction(function () use ($request, $user, $id, $data, $presentIds) {
            $activite = $this->access->trouver($id, verrou: true);
            $clubs = $this->access->clubsDe($id);

            abort_unless($this->peutSoumettre($user, $activite, $clubs), 403, __('Seul le président organisateur peut envoyer le compte rendu à l’administration.'));
            abort_if($activite->statut === StatutActivite::Archivee->value, 409, __('Une activité archivée ne peut plus être modifiée.'));
            abort_unless(self::estTerminee($activite), 409, __('Le compte rendu s’envoie une fois l’activité terminée.'));

            $students = $this->resolvePresentStudents($presentIds);

            if (DbSchema::hasTable('participer')) {
                $ids = array_column($students, 'id');
                if ($ids === []) {
                    DB::table('participer')->where('id_activite', $id)->delete();
                } else {
                    DB::table('participer')->where('id_activite', $id)->whereNotIn('id_utilisateur', $ids)->delete();
                    $existing = DB::table('participer')->where('id_activite', $id)->pluck('id_utilisateur')->all();
                    $toInsert = array_diff($ids, $existing);
                    if ($toInsert !== []) {
                        DB::table('participer')->insert(array_map(
                            fn (string $studentId) => ['id_activite' => $id, 'id_utilisateur' => $studentId],
                            array_values($toInsert),
                        ));
                    }
                }
            }

            $existingReport = ActivityReport::query()->where('id_activite', $id)->first();
            $created = $existingReport === null;

            $payload = [
                'submitted_by' => $user->id_utilisateur,
                'summary' => trim($data['summary']),
                'outcomes' => isset($data['outcomes']) && trim((string) $data['outcomes']) !== '' ? trim((string) $data['outcomes']) : null,
                'issues' => isset($data['issues']) && trim((string) $data['issues']) !== '' ? trim((string) $data['issues']) : null,
                'actual_cost' => $data['actual_cost'] ?? null,
                'present_students' => $students,
                'present_count' => count($students),
                'submitted_at' => now(),
            ];

            if ($existingReport !== null) {
                $existingReport->update($payload);
                $report = $existingReport->fresh('author:id_utilisateur,prenom,nom');
            } else {
                $report = ActivityReport::create(['id_activite' => $id, ...$payload])->load('author:id_utilisateur,prenom,nom');
            }

            if (
                isset($data['actual_cost'])
                && $activite->statut === StatutActivite::Realisee->value
                && ($activite->cout_reel ?? null) === null
                && DbSchema::hasColumn('activite', 'cout_reel')
            ) {
                DB::table('activite')->where('id_activite', $id)->update(['cout_reel' => $data['actual_cost']]);
            }

            $organisateurNom = $clubs !== []
                ? DB::table('club')->whereIn('id_club', $clubs)->orderBy('nom')->pluck('nom')->implode(', ')
                : 'ADE';

            $this->audit->record(
                actor: $user,
                action: 'activite.compte_rendu_envoye',
                targetType: 'activite',
                targetId: (string) $id,
                targetLabel: (string) $activite->nom,
                metadata: [
                    'report_id' => $report->id,
                    'present_count' => $report->present_count,
                    'updated' => ! $created,
                ],
                request: $request,
            );

            return [$activite, $report, $created, $organisateurNom];
        });

        $this->notifierAdministration($messages, $user, $activite, $report, $organisateurNom, ! $created);

        return response()->json([
            'message' => $created
                ? __('Compte rendu et liste des présents envoyés à l’administration.')
                : __('Compte rendu mis à jour et renvoyé à l’administration.'),
            'report' => $this->presentReport($report),
        ], $created ? 201 : 200);
    }

    public function adminIndex(): JsonResponse
    {
        if (! DbSchema::hasTable('activity_reports')) {
            return response()->json(['data' => []]);
        }

        $reports = ActivityReport::query()
            ->with('author:id_utilisateur,prenom,nom')
            ->latest('submitted_at')
            ->limit(100)
            ->get();

        $activityIds = $reports->pluck('id_activite')->all();
        $activities = ($activityIds !== [] && DbSchema::hasTable('activite'))
            ? DB::table('activite')
                ->whereIn('id_activite', $activityIds)
                ->get(['id_activite', 'nom', 'date_activite', 'statut', 'budget', 'cout_reel'])
                ->keyBy('id_activite')
            : collect();

        $clubsByActivity = ($activityIds !== [] && DbSchema::hasTable('proposer') && DbSchema::hasTable('club'))
            ? DB::table('proposer as p')
                ->join('club as c', 'c.id_club', '=', 'p.id_club')
                ->whereIn('p.id_activite', $activityIds)
                ->orderBy('c.nom')
                ->get(['p.id_activite', 'c.nom'])
                ->groupBy('id_activite')
            : collect();

        $items = $reports->map(function (ActivityReport $report) use ($activities, $clubsByActivity) {
            $act = $activities->get($report->id_activite);
            $clubNames = $clubsByActivity->get($report->id_activite, collect())->pluck('nom')->implode(', ');

            return [
                ...$this->presentReport($report),
                'id_activite' => $report->id_activite,
                'activite_nom' => $act?->nom ?? "#{$report->id_activite}",
                'date_activite' => $act ? substr((string) $act->date_activite, 0, 10) : null,
                'statut' => $act?->statut,
                'organisateur' => $clubNames !== '' ? $clubNames : 'ADE',
            ];
        })->values();

        return response()->json(['data' => $items]);
    }

    /**
     * @param  list<int>  $clubIds
     */
    private function peutSoumettre(User $user, object $activite, array $clubIds): bool
    {
        return count($clubIds) <= 1 && $this->access->estOrganisateur($user, $activite, $clubIds);
    }

    /**
     * @param  list<string>  $ids
     * @return list<array{id: string, prenom: string, nom: string, apogee: string|null, niveau: string|null}>
     */
    private function resolvePresentStudents(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $hasEtudiant = DbSchema::hasTable('etudiant');
        $query = DB::table('users as u')
            ->whereIn('u.id_utilisateur', $ids)
            ->where('u.role', User::ROLE_ETUDIANT)
            ->whereNotNull('u.email_verified_at');

        if ($hasEtudiant) {
            $query->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur');
            $cols = ['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'e.apogee', 'e.niveau'];
        } else {
            $cols = ['u.id_utilisateur as id', 'u.prenom', 'u.nom'];
        }

        $rows = $query->orderBy('u.nom')->orderBy('u.prenom')->get($cols);

        if ($rows->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'present_student_ids' => __('Certains étudiants sélectionnés sont introuvables ou non confirmés.'),
            ]);
        }

        return $rows->map(fn ($row) => [
            'id' => (string) $row->id,
            'prenom' => (string) $row->prenom,
            'nom' => (string) $row->nom,
            'apogee' => $row->apogee ?? null,
            'niveau' => $row->niveau ?? null,
        ])->all();
    }

    private function notifierAdministration(
        CommunicationService $messages,
        User $president,
        object $activite,
        ActivityReport $report,
        string $organisateurNom,
        bool $miseAJour,
    ): void {
        $admins = User::query()
            ->where('role', User::ROLE_ADMINISTRATION)
            ->whereNotNull('email_verified_at')
            ->get();

        if ($admins->isEmpty()) {
            return;
        }

        $nom = (string) $activite->nom;
        $date = substr((string) $activite->date_activite, 0, 10);
        $auteur = trim($president->prenom.' '.$president->nom);
        $presents = $report->present_students ?? [];

        $messages->notifyUsers(
            sender: $president,
            recipients: $admins,
            audienceType: 'role',
            audienceTarget: User::ROLE_ADMINISTRATION,
            audienceLabel: fn () => __('Administration'),
            category: 'officiel',
            subject: fn () => $miseAJour
                ? __('Compte rendu mis à jour — :nom', ['nom' => $nom])
                : __('Compte rendu d’activité — :nom', ['nom' => $nom]),
            body: function () use ($organisateurNom, $auteur, $nom, $date, $report, $presents): string {
                $lines = [
                    __('Organisateur : :club (:auteur)', ['club' => $organisateurNom, 'auteur' => $auteur]),
                    __('Activité : :nom (:date)', ['nom' => $nom, 'date' => $date]),
                ];
                if ($report->actual_cost !== null) {
                    $lines[] = __('Coût réel : :montant DH', ['montant' => number_format($report->actual_cost, 2, '.', ' ')]);
                }
                $lines[] = '';
                $lines[] = __('Compte rendu :');
                $lines[] = $report->summary;

                if ($report->outcomes !== null) {
                    $lines[] = '';
                    $lines[] = __('Résultats et points forts :');
                    $lines[] = $report->outcomes;
                }

                if ($report->issues !== null) {
                    $lines[] = '';
                    $lines[] = __('Difficultés et recommandations :');
                    $lines[] = $report->issues;
                }

                $lines[] = '';
                $lines[] = __('Étudiants présents (:count) :', ['count' => count($presents)]);
                if ($presents === []) {
                    $lines[] = __('Aucun étudiant présent déclaré.');
                } else {
                    foreach ($presents as $idx => $student) {
                        $meta = array_filter([$student['apogee'] ?? null, $student['niveau'] ?? null]);
                        $suffix = $meta !== [] ? ' ('.implode(' · ', $meta).')' : '';
                        $lines[] = ($idx + 1).'. '.$student['prenom'].' '.$student['nom'].$suffix;
                    }
                }

                return implode("\n", $lines);
            },
            senderName: $organisateurNom,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function presentReport(ActivityReport $report): array
    {
        return [
            'id' => $report->id,
            'summary' => $report->summary,
            'outcomes' => $report->outcomes,
            'issues' => $report->issues,
            'actual_cost' => $report->actual_cost,
            'present_students' => $report->present_students ?? [],
            'present_count' => $report->present_count,
            'submitted_at' => $report->submitted_at?->toIso8601String(),
            'submitted_by' => $report->author ? trim($report->author->prenom.' '.$report->author->nom) : null,
        ];
    }
}
