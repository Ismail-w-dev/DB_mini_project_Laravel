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
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class CompteRenduController extends Controller
{
    public const MAX_PDF_KB = 3072;

    public const MAX_EXCEL_KB = 1024;

    public const MAX_PDF_BYTES = 3 * 1024 * 1024;

    public const MAX_EXCEL_BYTES = 1024 * 1024;

    /** @var list<string> */
    private const METADATA_COLUMNS = [
        'id',
        'id_activite',
        'submitted_by',
        'notes',
        'actual_cost',
        'pdf_name',
        'pdf_size',
        'excel_name',
        'excel_mime',
        'excel_size',
        'submitted_at',
    ];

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
        abort_unless(DbSchema::hasTable('activity_reports') && DbSchema::hasColumn('activity_reports', 'pdf_name'), 503, __('Les comptes rendus ne sont pas encore activés.'));

        $user = $request->user();
        $activite = $this->access->trouver($id);
        $clubs = $this->access->clubsDe($id);
        abort_unless($this->access->peutConsulter($user, $activite, $clubs), 403, __('Vous n’avez pas accès à ce compte rendu.'));

        $report = ActivityReport::query()
            ->select(self::METADATA_COLUMNS)
            ->with('author:id_utilisateur,prenom,nom')
            ->where('id_activite', $id)
            ->first();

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
            'limits' => [
                'pdf_max_bytes' => self::MAX_PDF_BYTES,
                'excel_max_bytes' => self::MAX_EXCEL_BYTES,
            ],
            'report' => $report ? $this->presentReport($report) : null,
        ]);
    }

    public function store(Request $request, int $id, CommunicationService $messages): JsonResponse
    {
        abort_unless(DbSchema::hasTable('activity_reports') && DbSchema::hasColumn('activity_reports', 'pdf_name'), 503, __('Les comptes rendus ne sont pas encore activés.'));

        $user = $request->user();

        $data = $request->validate([
            'compte_rendu_pdf' => ['nullable', 'file', 'max:'.self::MAX_PDF_KB],
            'presence_excel' => ['nullable', 'file', 'max:'.self::MAX_EXCEL_KB],
            'notes' => ['nullable', 'string', 'max:1000'],
            'actual_cost' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
        ], [
            'compte_rendu_pdf.file' => __('Le compte rendu doit être un fichier PDF valide (3 Mo maximum).'),
            'compte_rendu_pdf.max' => __('Le fichier PDF du compte rendu ne doit pas dépasser 3 Mo.'),
            'presence_excel.file' => __('La liste des présents doit être un fichier Excel valide (.xlsx, .xls ou .csv, 1 Mo maximum).'),
            'presence_excel.max' => __('Le fichier Excel de présence ne doit pas dépasser 1 Mo.'),
        ]);

        /** @var UploadedFile|null $pdfFile */
        $pdfFile = $request->file('compte_rendu_pdf');
        /** @var UploadedFile|null $excelFile */
        $excelFile = $request->file('presence_excel');

        [$activite, $report, $created, $organisateurNom] = DB::transaction(function () use ($request, $user, $id, $data, $pdfFile, $excelFile) {
            $activite = $this->access->trouver($id, verrou: true);
            $clubs = $this->access->clubsDe($id);

            abort_unless($this->peutSoumettre($user, $activite, $clubs), 403, __('Seul le président organisateur peut envoyer le compte rendu à l’administration.'));
            abort_if($activite->statut === StatutActivite::Archivee->value, 409, __('Une activité archivée ne peut plus être modifiée.'));
            abort_unless(self::estTerminee($activite), 409, __('Le compte rendu s’envoie une fois l’activité terminée.'));

            $existing = ActivityReport::query()
                ->select(self::METADATA_COLUMNS)
                ->where('id_activite', $id)
                ->first();
            $created = $existing === null;

            if ($created) {
                $missing = [];
                if ($pdfFile === null) {
                    $missing['compte_rendu_pdf'] = __('Joignez le compte rendu au format PDF (3 Mo maximum).');
                }
                if ($excelFile === null) {
                    $missing['presence_excel'] = __('Joignez la liste des présents au format Excel (.xlsx, .xls ou .csv, 1 Mo maximum).');
                }
                if ($missing !== []) {
                    throw ValidationException::withMessages($missing);
                }
            }

            $pdf = $pdfFile !== null ? $this->validerPdf($pdfFile) : null;
            $excel = $excelFile !== null ? $this->validerExcel($excelFile) : null;

            $payload = [
                'submitted_by' => $user->id_utilisateur,
                'notes' => array_key_exists('notes', $data)
                    ? (trim((string) ($data['notes'] ?? '')) !== '' ? trim((string) $data['notes']) : null)
                    : $existing?->notes,
                'actual_cost' => array_key_exists('actual_cost', $data)
                    ? ($data['actual_cost'] !== null && $data['actual_cost'] !== '' ? $data['actual_cost'] : null)
                    : $existing?->actual_cost,
                'submitted_at' => now(),
            ];

            if ($pdf !== null) {
                $payload['pdf_name'] = $pdf['name'];
                $payload['pdf_size'] = $pdf['size'];
                $payload['pdf_content'] = $pdf['content'];
            }

            if ($excel !== null) {
                $payload['excel_name'] = $excel['name'];
                $payload['excel_mime'] = $excel['mime'];
                $payload['excel_size'] = $excel['size'];
                $payload['excel_content'] = $excel['content'];
            }

            if ($existing !== null) {
                $existing->update($payload);
                $reportId = $existing->id;
            } else {
                $createdReport = ActivityReport::create(['id_activite' => $id, ...$payload]);
                $reportId = $createdReport->id;
            }

            $report = ActivityReport::query()
                ->select(self::METADATA_COLUMNS)
                ->with('author:id_utilisateur,prenom,nom')
                ->findOrFail($reportId);

            if (
                isset($data['actual_cost'])
                && $data['actual_cost'] !== ''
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
                    'pdf_name' => $report->pdf_name,
                    'pdf_size' => $report->pdf_size,
                    'excel_name' => $report->excel_name,
                    'excel_size' => $report->excel_size,
                    'updated' => ! $created,
                ],
                request: $request,
            );

            return [$activite, $report, $created, $organisateurNom];
        });

        $this->notifierAdministration($messages, $user, $activite, $report, $organisateurNom, ! $created);

        return response()->json([
            'message' => $created
                ? __('Compte rendu (PDF) et liste des présents (Excel) envoyés à l’administration.')
                : __('Compte rendu mis à jour et renvoyé à l’administration.'),
            'report' => $this->presentReport($report),
        ], $created ? 201 : 200);
    }

    public function download(Request $request, int $id, string $kind): Response
    {
        abort_unless(in_array($kind, ['pdf', 'excel'], true), 404);
        abort_unless(DbSchema::hasTable('activity_reports') && DbSchema::hasColumn('activity_reports', 'pdf_name'), 404);

        $activite = $this->access->trouver($id);
        $clubs = $this->access->clubsDe($id);
        abort_unless($this->access->peutConsulter($request->user(), $activite, $clubs), 403, __('Vous n’avez pas accès à ce compte rendu.'));

        if ($kind === 'pdf') {
            $row = DB::table('activity_reports')
                ->where('id_activite', $id)
                ->first(['pdf_name as name', 'pdf_size as size', 'pdf_content as content']);
            abort_if($row === null, 404, __('Fichier introuvable.'));
            $mime = 'application/pdf';
        } else {
            $row = DB::table('activity_reports')
                ->where('id_activite', $id)
                ->first(['excel_name as name', 'excel_mime as mime', 'excel_size as size', 'excel_content as content']);
            abort_if($row === null, 404, __('Fichier introuvable.'));
            $mime = (string) $row->mime;
        }

        $bytes = base64_decode((string) $row->content, true);
        abort_if($bytes === false, 500, __('Impossible de lire le fichier.'));

        $name = (string) $row->name;
        $asciiFallback = preg_replace('/[^A-Za-z0-9._-]/', '_', Str::ascii($name)) ?: ($kind === 'pdf' ? 'compte-rendu.pdf' : 'presences.xlsx');
        $encodedName = rawurlencode($name);

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => "attachment; filename=\"{$asciiFallback}\"; filename*=UTF-8''{$encodedName}",
            'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function adminIndex(): JsonResponse
    {
        if (! DbSchema::hasTable('activity_reports') || ! DbSchema::hasColumn('activity_reports', 'pdf_name')) {
            return response()->json(['data' => []]);
        }

        $reports = ActivityReport::query()
            ->select(self::METADATA_COLUMNS)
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
     * @return array{name: string, size: int, content: string}
     */
    private function validerPdf(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();
        $bytes = $path !== false ? file_get_contents($path) : false;

        if (
            $extension !== 'pdf'
            || $bytes === false
            || $bytes === ''
            || strlen($bytes) > self::MAX_PDF_BYTES
            || ! str_starts_with($bytes, '%PDF-')
        ) {
            throw ValidationException::withMessages([
                'compte_rendu_pdf' => __('Le compte rendu doit être un fichier PDF valide (3 Mo maximum).'),
            ]);
        }

        return [
            'name' => $this->nettoyerNom($file->getClientOriginalName(), 'compte-rendu.pdf'),
            'size' => strlen($bytes),
            'content' => base64_encode($bytes),
        ];
    }

    /**
     * @return array{name: string, mime: string, size: int, content: string}
     */
    private function validerExcel(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();
        $bytes = $path !== false ? file_get_contents($path) : false;

        $invalide = fn () => ValidationException::withMessages([
            'presence_excel' => __('La liste des présents doit être un fichier Excel valide (.xlsx, .xls ou .csv, 1 Mo maximum).'),
        ]);

        if (
            ! in_array($extension, ['xlsx', 'xls', 'csv'], true)
            || $bytes === false
            || $bytes === ''
            || strlen($bytes) > self::MAX_EXCEL_BYTES
        ) {
            throw $invalide();
        }

        if ($extension === 'xlsx') {
            if (! str_starts_with($bytes, "PK\x03\x04") || ! $this->estArchiveXlsxValide($path)) {
                throw $invalide();
            }
            $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        } elseif ($extension === 'xls') {
            if (! str_starts_with($bytes, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
                throw $invalide();
            }
            $mime = 'application/vnd.ms-excel';
        } else {
            if (str_contains($bytes, "\0") || ! mb_check_encoding($bytes, 'UTF-8')) {
                throw $invalide();
            }
            $mime = 'text/csv; charset=UTF-8';
        }

        return [
            'name' => $this->nettoyerNom($file->getClientOriginalName(), "presences.{$extension}"),
            'mime' => $mime,
            'size' => strlen($bytes),
            'content' => base64_encode($bytes),
        ];
    }

    private function estArchiveXlsxValide(string $path): bool
    {
        if (! class_exists(ZipArchive::class)) {
            return false;
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }

        $hasContentTypes = $zip->locateName('[Content_Types].xml') !== false;
        $hasXlEntry = false;
        if ($hasContentTypes) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (is_string($entryName) && str_starts_with($entryName, 'xl/')) {
                    $hasXlEntry = true;
                    break;
                }
            }
        }
        $zip->close();

        return $hasContentTypes && $hasXlEntry;
    }

    private function nettoyerNom(string $original, string $fallback): string
    {
        $clean = trim(basename(str_replace('\\', '/', $original)));
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', '', $clean) ?? '';

        return $clean !== '' ? mb_substr($clean, 0, 180) : $fallback;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return "{$bytes} B";
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / (1024 * 1024), 2).' MB';
    }

    /**
     * @param  list<int>  $clubIds
     */
    private function peutSoumettre(User $user, object $activite, array $clubIds): bool
    {
        return count($clubIds) <= 1 && $this->access->estOrganisateur($user, $activite, $clubIds);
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
        $pdfInfo = $report->pdf_name.' ('.$this->formatBytes($report->pdf_size).')';
        $excelInfo = $report->excel_name.' ('.$this->formatBytes($report->excel_size).')';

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
            body: function () use ($organisateurNom, $auteur, $nom, $date, $report, $pdfInfo, $excelInfo): string {
                $lines = [
                    __('Organisateur : :club (:auteur)', ['club' => $organisateurNom, 'auteur' => $auteur]),
                    __('Activité : :nom (:date)', ['nom' => $nom, 'date' => $date]),
                ];
                if ($report->actual_cost !== null) {
                    $lines[] = __('Coût réel : :montant DH', ['montant' => number_format($report->actual_cost, 2, '.', ' ')]);
                }
                $lines[] = '';
                $lines[] = __('Compte rendu (PDF) : :fichier', ['fichier' => $pdfInfo]);
                $lines[] = __('Liste des présents (Excel) : :fichier', ['fichier' => $excelInfo]);

                if ($report->notes !== null) {
                    $lines[] = '';
                    $lines[] = __('Remarque :');
                    $lines[] = $report->notes;
                }

                $lines[] = '';
                $lines[] = __('Consultez et téléchargez les fichiers dans l’onglet Comptes rendus du centre d’administration.');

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
            'notes' => $report->notes,
            'actual_cost' => $report->actual_cost,
            'pdf_name' => $report->pdf_name,
            'pdf_size' => $report->pdf_size,
            'pdf_url' => "/api/activites/{$report->id_activite}/compte-rendu/fichiers/pdf",
            'excel_name' => $report->excel_name,
            'excel_size' => $report->excel_size,
            'excel_url' => "/api/activites/{$report->id_activite}/compte-rendu/fichiers/excel",
            'submitted_at' => $report->submitted_at?->toIso8601String(),
            'submitted_by' => $report->author ? trim($report->author->prenom.' '.$report->author->nom) : null,
        ];
    }
}
