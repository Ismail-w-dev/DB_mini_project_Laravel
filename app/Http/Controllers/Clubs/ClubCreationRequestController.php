<?php

namespace App\Http\Controllers\Clubs;

use App\Http\Controllers\Controller;
use App\Models\ClubCreationRequest;
use App\Models\User;
use App\Services\Administration\AuditService;
use App\Services\Administration\CommunicationService;
use App\Services\Clubs\ClubApprovalPdfService;
use App\Services\Clubs\TrombinoscopeValidator;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Niveaux;
use App\Support\TableKey;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ClubCreationRequestController extends Controller
{
    private const MAX_PDF_BYTES = 2 * 1024 * 1024;

    private const MAX_SIGNATURE_BYTES = 200_000;

    public function __construct(
        private TrombinoscopeValidator $trombinoscope,
        private ClubApprovalPdfService $pdfs,
        private AuditService $audit,
        private CommunicationService $communications,
    ) {}

    public function candidates(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === User::ROLE_ETUDIANT || $user->isAdministration(), 403);

        return response()->json([
            'data' => $this->trombinoscope->searchCandidates((string) $request->query('q', '')),
        ]);
    }

    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === User::ROLE_ETUDIANT, 403);

        if (! DbSchema::hasTable('club_creation_requests')) {
            return response()->json([
                'can_submit' => false,
                'reason' => __('Le service de demande de création de club n’est pas encore activé.'),
                'data' => [],
            ]);
        }

        [$canSubmit, $reason] = $this->applicantEligibility($user);

        $requests = ClubCreationRequest::query()
            ->with(['applicant', 'decider', 'sponsor'])
            ->where('applicant_id', $user->id_utilisateur)
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (ClubCreationRequest $item): array => $this->serialize($item, forAdmin: false))
            ->values();

        return response()->json([
            'can_submit' => $canSubmit,
            'reason' => $reason,
            'data' => $requests,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(DbSchema::hasTable('club_creation_requests'), 503, __('Le service de demande de création de club n’est pas encore activé.'));

        $user = $request->user();
        abort_unless($user->role === User::ROLE_ETUDIANT, 403, __('Seul un étudiant de 2e année du cycle d’ingénieur peut demander la création d’un club.'));

        [$canSubmit, $reason] = $this->applicantEligibility($user);
        if (! $canSubmit) {
            throw ValidationException::withMessages(['nom' => $reason ?? __('Vous ne remplissez pas les conditions pour créer un club.')]);
        }

        $data = $request->validate([
            'nom' => ['required', 'string', 'min:3', 'max:100'],
            'categorie' => ['required', 'string', 'max:60'],
            'email_club' => ['nullable', 'string', 'email', 'max:150'],
            'description' => ['required', 'string', 'min:20', 'max:3000'],
            'demande_pdf' => ['required', 'file', 'max:2048'],
            'trombinoscope' => ['required'],
        ]);

        $pdfFile = $request->file('demande_pdf');
        $pdfBytes = $pdfFile?->getRealPath() ? @file_get_contents($pdfFile->getRealPath()) : false;
        if (
            ! is_string($pdfBytes)
            || $pdfBytes === ''
            || strlen($pdfBytes) > self::MAX_PDF_BYTES
            || ! str_starts_with($pdfBytes, '%PDF-')
        ) {
            throw ValidationException::withMessages([
                'demande_pdf' => __('La demande doit être un fichier PDF valide de 2 Mo maximum.'),
            ]);
        }

        $rawTrombinoscope = is_string($data['trombinoscope'])
            ? json_decode($data['trombinoscope'], true)
            : $data['trombinoscope'];
        if (! is_array($rawTrombinoscope)) {
            throw ValidationException::withMessages(['trombinoscope' => __('Format du trombinoscope invalide.')]);
        }

        $nom = Str::squish($data['nom']);
        $this->assertClubNameAvailable($nom);

        $entries = $this->trombinoscope->validate(
            entries: $rawTrombinoscope,
            requiredPresidentId: $user->id_utilisateur,
            requirePhotos: true,
        );

        $created = DB::transaction(function () use ($user, $nom, $data, $pdfFile, $pdfBytes, $entries) {
            $stillPending = ClubCreationRequest::query()
                ->where('applicant_id', $user->id_utilisateur)
                ->where('statut', ClubCreationRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->exists();
            if ($stillPending) {
                throw ValidationException::withMessages([
                    'nom' => __('Vous avez déjà une demande de création de club en attente de décision.'),
                ]);
            }

            $originalName = Str::limit(
                preg_replace('/[^\p{L}\p{N}._-]+/u', '_', (string) $pdfFile->getClientOriginalName()) ?: 'demande-club.pdf',
                240,
                '',
            );
            if (! str_ends_with(Str::lower($originalName), '.pdf')) {
                $originalName .= '.pdf';
            }

            return ClubCreationRequest::create([
                'applicant_id' => $user->id_utilisateur,
                'nom' => $nom,
                'categorie' => Str::squish($data['categorie']),
                'email_club' => isset($data['email_club']) && trim((string) $data['email_club']) !== ''
                    ? Str::lower(trim((string) $data['email_club']))
                    : null,
                'description' => trim($data['description']),
                'demande_pdf_name' => $originalName,
                'demande_pdf_size' => strlen($pdfBytes),
                'demande_pdf_content' => base64_encode($pdfBytes),
                'trombinoscope' => $entries,
                'statut' => ClubCreationRequest::STATUS_PENDING,
            ]);
        });

        $this->audit->record(
            actor: $user,
            action: 'club_request.submitted',
            targetType: 'club_request',
            targetId: (string) $created->id,
            targetLabel: $created->nom,
            metadata: ['categorie' => $created->categorie, 'members_count' => count($entries)],
            request: $request,
        );

        $this->notifyAdminsOfNewRequest($user, $created);

        return response()->json([
            'message' => __('Votre demande de création et le trombinoscope ont été transmis à l’administration.'),
            'data' => $this->serialize($created->load(['applicant', 'decider', 'sponsor']), forAdmin: false),
        ], 201);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        if (! DbSchema::hasTable('club_creation_requests')) {
            return response()->json(['data' => [], 'sponsors' => $this->sponsors()]);
        }

        $items = ClubCreationRequest::query()
            ->with(['applicant', 'decider', 'sponsor', 'sender'])
            ->orderByRaw("case when statut = 'en_attente' then 0 else 1 end")
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (ClubCreationRequest $item): array => $this->serialize($item, forAdmin: true))
            ->values();

        return response()->json([
            'data' => $items,
            'sponsors' => $this->sponsors(),
        ]);
    }

    public function approve(Request $request, ClubCreationRequest $clubRequest): JsonResponse
    {
        abort_unless(DbSchema::hasTable('club_creation_requests'), 503);

        $data = $request->validate([
            'motif' => ['required', 'string', 'min:5', 'max:1000'],
            'sponsor_id' => ['required', 'uuid'],
            'signature' => ['nullable', 'string'],
        ]);

        $sponsor = DB::table('marrain_parrain as m')
            ->join('users as u', 'u.id_utilisateur', '=', 'm.id_utilisateur')
            ->where('m.id_utilisateur', $data['sponsor_id'])
            ->first(['u.id_utilisateur', 'u.prenom', 'u.nom', 'm.departement']);

        if ($sponsor === null) {
            throw ValidationException::withMessages([
                'sponsor_id' => __('Sélectionnez une marraine ou un parrain valide.'),
            ]);
        }

        $signatureBase64 = $this->decodeSignature($data['signature'] ?? null);
        $actor = $request->user();
        $motif = trim($data['motif']);

        $updated = DB::transaction(function () use ($clubRequest, $sponsor, $signatureBase64, $actor, $motif) {
            $locked = ClubCreationRequest::query()->whereKey($clubRequest->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->statut !== ClubCreationRequest::STATUS_PENDING, 409, __('Cette demande a déjà été traitée.'));

            $this->assertClubNameAvailable($locked->nom, ignoreRequestId: $locked->id);

            // Re-validate every bureau member against current DB state before creating the club.
            $entries = $this->trombinoscope->validate(
                entries: $locked->trombinoscope ?? [],
                requiredPresidentId: $locked->applicant_id,
                requirePhotos: true,
            );

            $now = CarbonImmutable::now();
            $year = AnneeUniversitaire::current($now);

            $clubEmail = $locked->email_club
                ?: Str::slug($locked->nom, '.').'@clubs.enset-media.ac.ma';

            $clubId = TableKey::insert('club', 'id_club', [
                'nom' => $locked->nom,
                'categorie' => $locked->categorie,
                'email_club' => $clubEmail,
                'date_creation' => $now->toDateString(),
                'logo' => null,
                'id_utilisateur' => $sponsor->id_utilisateur,
            ]);

            $bureauId = TableKey::insert('bureau', 'id_bureau', [
                'id_club' => $clubId,
                'statut_mandat' => 'actif',
                'date_debut_mandat' => $year->start(),
                'date_fin_mandat' => null,
            ]);

            $today = $now->toDateString();
            DB::table('adherer')->insertOrIgnore(array_map(
                static fn (array $entry): array => [
                    'id_club' => $clubId,
                    'id_utilisateur' => $entry['user_id'],
                    'date_adhesion' => $today,
                ],
                $entries,
            ));

            DB::table('appartenir')->insert(array_map(
                static fn (array $entry): array => [
                    'id_bureau' => $bureauId,
                    'id_utilisateur' => $entry['user_id'],
                    'fonction' => $entry['fonction'],
                ],
                $entries,
            ));

            $this->trombinoscope->syncPhotosToProfiles($entries);

            $hydrated = $this->trombinoscope->hydrate($entries, includeInlineBase64: true);
            $presidentRow = collect($hydrated)->firstWhere('user_id', $locked->applicant_id) ?? $hydrated[0];
            $reference = sprintf('ENSET-CLUB-%s-%04d', $now->format('Y'), $locked->id);

            $pdfBinary = $this->pdfs->generateApprovalPdf([
                'reference' => $reference,
                'date' => $now,
                'club_name' => $locked->nom,
                'categorie' => $locked->categorie,
                'email_club' => $clubEmail,
                'description' => $locked->description,
                'president_name' => trim($presidentRow['prenom'].' '.$presidentRow['nom']),
                'president_apogee' => $presidentRow['apogee'],
                'president_niveau' => $presidentRow['niveau'],
                'sponsor_name' => trim($sponsor->prenom.' '.$sponsor->nom),
                'sponsor_department' => $sponsor->departement,
                'admin_name' => trim($actor->prenom.' '.$actor->nom),
                'motif' => $motif,
                'signature_base64' => $signatureBase64,
                'members' => $hydrated,
            ]);

            $locked->forceFill([
                'statut' => ClubCreationRequest::STATUS_APPROVED,
                'decision_motif' => $motif,
                'decided_by' => $actor->id_utilisateur,
                'decided_at' => $now,
                'sponsor_id' => $sponsor->id_utilisateur,
                'created_club_id' => $clubId,
                'approval_reference' => $reference,
                'approval_pdf_content' => base64_encode($pdfBinary),
                'approval_pdf_size' => strlen($pdfBinary),
                'approval_signature_base64' => $signatureBase64,
            ])->save();

            return $locked->fresh(['applicant', 'decider', 'sponsor', 'sender']);
        });

        $this->audit->record(
            actor: $actor,
            action: 'club_request.approved',
            targetType: 'club_request',
            targetId: (string) $updated->id,
            targetLabel: $updated->nom,
            metadata: [
                'club_id' => $updated->created_club_id,
                'sponsor_id' => $updated->sponsor_id,
                'reference' => $updated->approval_reference,
                'reason' => $motif,
            ],
            request: $request,
        );

        return response()->json([
            'message' => __('Club créé, marraine/parrain affecté et attestation signée générée. Vous pouvez maintenant la consulter et l’envoyer au président.'),
            'data' => $this->serialize($updated, forAdmin: true),
        ]);
    }

    public function refuse(Request $request, ClubCreationRequest $clubRequest): JsonResponse
    {
        abort_unless(DbSchema::hasTable('club_creation_requests'), 503);

        $data = $request->validate([
            'motif' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $motif = trim($data['motif']);
        $actor = $request->user();

        $updated = DB::transaction(function () use ($clubRequest, $actor, $motif) {
            $locked = ClubCreationRequest::query()->whereKey($clubRequest->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->statut !== ClubCreationRequest::STATUS_PENDING, 409, __('Cette demande a déjà été traitée.'));

            $locked->forceFill([
                'statut' => ClubCreationRequest::STATUS_REJECTED,
                'decision_motif' => $motif,
                'decided_by' => $actor->id_utilisateur,
                'decided_at' => now(),
            ])->save();

            return $locked->fresh(['applicant', 'decider', 'sponsor', 'sender']);
        });

        $this->audit->record(
            actor: $actor,
            action: 'club_request.refused',
            targetType: 'club_request',
            targetId: (string) $updated->id,
            targetLabel: $updated->nom,
            metadata: ['reason' => $motif],
            request: $request,
        );

        if ($updated->applicant !== null) {
            $this->communications->notifyUsers(
                sender: $actor,
                recipients: collect([$updated->applicant]),
                audienceType: 'user',
                audienceTarget: $updated->applicant->id_utilisateur,
                audienceLabel: trim($updated->applicant->prenom.' '.$updated->applicant->nom),
                category: 'officiel',
                subject: fn () => __('Décision sur votre demande de création du club « :nom »', ['nom' => $updated->nom]),
                body: fn () => __("Bonjour :prenom,\n\nVotre demande de création du club « :nom » n’a pas été retenue par l’administration.\n\nMotif : :motif\n\nVous pouvez soumettre une nouvelle demande après avoir pris en compte ces remarques.", [
                    'prenom' => $updated->applicant->prenom,
                    'nom' => $updated->nom,
                    'motif' => $motif,
                ]),
            );
        }

        return response()->json([
            'message' => __('Demande refusée et motif transmis à l’étudiant.'),
            'data' => $this->serialize($updated, forAdmin: true),
        ]);
    }

    public function sendApproval(Request $request, ClubCreationRequest $clubRequest): JsonResponse
    {
        abort_unless(DbSchema::hasTable('club_creation_requests'), 503);
        abort_if(
            $clubRequest->statut !== ClubCreationRequest::STATUS_APPROVED || $clubRequest->approval_pdf_content === null,
            409,
            __('Seule une demande acceptée dispose d’un document d’approbation signé.'),
        );

        $clubRequest->load(['applicant', 'sponsor', 'decider']);
        $president = $clubRequest->applicant;
        abort_if($president === null, 404);

        $defaults = $this->defaultApprovalEmail($clubRequest);
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'min:3', 'max:180'],
            'body' => ['nullable', 'string', 'min:10', 'max:5000'],
        ]);

        $subject = isset($data['subject']) && trim($data['subject']) !== '' ? trim($data['subject']) : $defaults['subject'];
        $body = isset($data['body']) && trim($data['body']) !== '' ? trim($data['body']) : $defaults['body'];

        $pdfBytes = base64_decode((string) $clubRequest->approval_pdf_content, true);
        abort_if($pdfBytes === false || $pdfBytes === '', 500);

        $filename = 'approbation-'.Str::slug($clubRequest->nom).'-'.($clubRequest->approval_reference ?? $clubRequest->id).'.pdf';

        $this->communications->send(
            sender: $request->user(),
            senderName: __('Administration — ENSET Mohammedia'),
            audienceType: 'user',
            audienceTarget: $president->id_utilisateur,
            category: 'officiel',
            subject: $subject,
            body: $body,
            attachments: [[
                'original_name' => $filename,
                'mime_type' => 'application/pdf',
                'size' => strlen($pdfBytes),
                'is_image' => false,
                'content' => $pdfBytes,
            ]],
        );

        $clubRequest->forceFill([
            'approval_sent_at' => now(),
            'approval_sent_by' => $request->user()->id_utilisateur,
        ])->save();

        $this->audit->record(
            actor: $request->user(),
            action: 'club_request.approval_sent',
            targetType: 'club_request',
            targetId: (string) $clubRequest->id,
            targetLabel: $clubRequest->nom,
            metadata: ['reference' => $clubRequest->approval_reference, 'recipient' => $president->email],
            request: $request,
        );

        return response()->json([
            'message' => __('Document signé envoyé par e-mail et dans la messagerie interne au président du club.'),
            'data' => $this->serialize($clubRequest->fresh(['applicant', 'decider', 'sponsor', 'sender']), forAdmin: true),
        ]);
    }

    public function demandePdf(Request $request, ClubCreationRequest $clubRequest): Response
    {
        $user = $request->user();
        abort_unless($user->isAdministration() || $clubRequest->applicant_id === $user->id_utilisateur, 403);

        $bytes = base64_decode((string) $clubRequest->demande_pdf_content, true);
        abort_if($bytes === false || $bytes === '', 404);

        return $this->pdfResponse($bytes, $clubRequest->demande_pdf_name, $request->boolean('download'));
    }

    public function approvalPdf(Request $request, ClubCreationRequest $clubRequest): Response
    {
        $user = $request->user();
        abort_unless($user->isAdministration() || $clubRequest->applicant_id === $user->id_utilisateur, 403);
        abort_if($clubRequest->statut !== ClubCreationRequest::STATUS_APPROVED || ! $clubRequest->approval_pdf_content, 404);

        $bytes = base64_decode((string) $clubRequest->approval_pdf_content, true);
        abort_if($bytes === false || $bytes === '', 404);

        $filename = 'approbation-'.Str::slug($clubRequest->nom).'-'.($clubRequest->approval_reference ?? $clubRequest->id).'.pdf';

        return $this->pdfResponse($bytes, $filename, $request->boolean('download'));
    }

    public function trombinoscopePdf(Request $request, ClubCreationRequest $clubRequest): Response
    {
        $user = $request->user();
        abort_unless($user->isAdministration() || $clubRequest->applicant_id === $user->id_utilisateur, 403);

        $members = $this->trombinoscope->hydrate($clubRequest->trombinoscope ?? [], includeInlineBase64: true);
        $bytes = $this->pdfs->generateTrombinoscopePdf(
            clubName: $clubRequest->nom,
            subtitle: __('Demande de création — :categorie', ['categorie' => $clubRequest->categorie]),
            members: $members,
            date: CarbonImmutable::parse($clubRequest->created_at),
        );

        return $this->pdfResponse($bytes, 'trombinoscope-'.Str::slug($clubRequest->nom).'.pdf', $request->boolean('download'));
    }

    /**
     * @return array{0: bool, 1: ?string}
     */
    private function applicantEligibility(User $user): array
    {
        if ($user->role !== User::ROLE_ETUDIANT) {
            return [false, __('Seul un étudiant de 2e année du cycle d’ingénieur peut demander la création d’un club.')];
        }

        if ($user->isSuspended()) {
            return [false, __('Votre compte est actuellement suspendu.')];
        }

        $niveau = DB::table('etudiant')->where('id_utilisateur', $user->id_utilisateur)->value('niveau');
        if (! Niveaux::eligibleForPresident(is_string($niveau) ? $niveau : null)) {
            return [false, __('Seuls les étudiants de 2e année du cycle d’ingénieur peuvent demander la création d’un club.')];
        }

        if (($club = $this->trombinoscope->activeBureauClubFor($user->id_utilisateur)) !== null) {
            return [false, __('Vous siégez déjà au bureau actif du club :club.', ['club' => $club])];
        }

        $hasPending = ClubCreationRequest::query()
            ->where('applicant_id', $user->id_utilisateur)
            ->where('statut', ClubCreationRequest::STATUS_PENDING)
            ->exists();
        if ($hasPending) {
            return [false, __('Vous avez déjà une demande de création de club en cours d’examen.')];
        }

        return [true, null];
    }

    private function assertClubNameAvailable(string $nom, ?int $ignoreRequestId = null): void
    {
        $existsClub = DB::table('club')
            ->whereRaw('lower(nom) = ?', [Str::lower($nom)])
            ->exists();
        if ($existsClub) {
            throw ValidationException::withMessages(['nom' => __('Un club porte déjà ce nom.')]);
        }

        $existsPending = ClubCreationRequest::query()
            ->where('statut', ClubCreationRequest::STATUS_PENDING)
            ->when($ignoreRequestId !== null, fn ($q) => $q->where('id', '!=', $ignoreRequestId))
            ->whereRaw('lower(nom) = ?', [Str::lower($nom)])
            ->exists();
        if ($existsPending) {
            throw ValidationException::withMessages(['nom' => __('Une demande de création pour ce nom de club est déjà en attente.')]);
        }
    }

    private function decodeSignature(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $prefix = 'data:image/jpeg;base64,';
        if (! str_starts_with($raw, $prefix)) {
            throw ValidationException::withMessages([
                'signature' => __('Le cachet ou la signature doit être une image valide (PNG, JPG ou WebP).'),
            ]);
        }

        $bytes = base64_decode(substr($raw, strlen($prefix)), true);
        $infos = $bytes !== false && strlen($bytes) <= self::MAX_SIGNATURE_BYTES ? @getimagesizefromstring($bytes) : false;
        if ($infos === false || $infos[2] !== IMAGETYPE_JPEG || $infos[0] > 900 || $infos[1] > 600) {
            throw ValidationException::withMessages([
                'signature' => __('Le cachet ou la signature dépasse les dimensions autorisées.'),
            ]);
        }

        return base64_encode($bytes);
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function defaultApprovalEmail(ClubCreationRequest $item): array
    {
        $president = $item->applicant;
        $sponsorName = $item->sponsor ? trim($item->sponsor->prenom.' '.$item->sponsor->nom) : '—';
        $date = ($item->decided_at ?? now())->format('d/m/Y');

        return [
            'subject' => __('Approbation officielle de création du club « :nom » (:ref)', [
                'nom' => $item->nom,
                'ref' => $item->approval_reference ?? '',
            ]),
            'body' => __("Bonjour :prenom,\n\nNous avons le plaisir de vous informer que l’Administration de l’ENSET Mohammedia a approuvé la création du club « :nom » en date du :date.\n\nMarraine / Parrain affecté(e) : :parrain\nRéférence officielle : :ref\n\nVous trouverez ci-joint l’attestation officielle signée d’approbation de création de votre club. Votre club ainsi que son bureau fondateur sont désormais actifs sur la plateforme.\n\nCordialement,\nAdministration — ENSET Mohammedia", [
                'prenom' => $president?->prenom ?? '',
                'nom' => $item->nom,
                'date' => $date,
                'parrain' => $sponsorName,
                'ref' => $item->approval_reference ?? '—',
            ]),
        ];
    }

    private function notifyAdminsOfNewRequest(User $applicant, ClubCreationRequest $created): void
    {
        $admins = User::query()
            ->where('role', User::ROLE_ADMINISTRATION)
            ->whereNotNull('email_verified_at')
            ->get();

        if ($admins->isEmpty()) {
            return;
        }

        $this->communications->notifyUsers(
            sender: $applicant,
            recipients: $admins,
            audienceType: 'role',
            audienceTarget: User::ROLE_ADMINISTRATION,
            audienceLabel: fn () => __('Administration'),
            category: 'officiel',
            subject: fn () => __('Nouvelle demande de création de club — :nom', ['nom' => $created->nom]),
            body: fn () => __("L’étudiant(e) :nom_etu a soumis une demande de création pour le club « :club » (:categorie), accompagnée du PDF de demande et du trombinoscope du bureau fondateur.\n\nConsultez l’onglet « Demandes de clubs » dans le centre d’administration pour l’examiner.", [
                'nom_etu' => trim($applicant->prenom.' '.$applicant->nom),
                'club' => $created->nom,
                'categorie' => $created->categorie,
            ]),
            senderName: trim($applicant->prenom.' '.$applicant->nom),
        );
    }

    private function serialize(ClubCreationRequest $item, bool $forAdmin): array
    {
        $hydrated = $this->trombinoscope->hydrate($item->trombinoscope ?? []);
        $out = [
            'id' => (int) $item->id,
            'nom' => $item->nom,
            'categorie' => $item->categorie,
            'email_club' => $item->email_club,
            'description' => $item->description,
            'statut' => $item->statut,
            'decision_motif' => $item->decision_motif,
            'decided_at' => $item->decided_at?->toIso8601String(),
            'decided_by' => $item->decider ? trim($item->decider->prenom.' '.$item->decider->nom) : null,
            'created_club_id' => $item->created_club_id,
            'approval_reference' => $item->approval_reference,
            'approval_sent_at' => $item->approval_sent_at?->toIso8601String(),
            'created_at' => $item->created_at?->toIso8601String(),
            'applicant' => $item->applicant ? [
                'id' => $item->applicant->id_utilisateur,
                'prenom' => $item->applicant->prenom,
                'nom' => $item->applicant->nom,
                'email' => $item->applicant->email,
            ] : null,
            'sponsor' => $item->sponsor ? [
                'id' => $item->sponsor->id_utilisateur,
                'prenom' => $item->sponsor->prenom,
                'nom' => $item->sponsor->nom,
            ] : null,
            'demande_pdf' => [
                'name' => $item->demande_pdf_name,
                'size' => $item->demande_pdf_size,
                'view_url' => "/api/club-requests/{$item->id}/demande-pdf",
                'download_url' => "/api/club-requests/{$item->id}/demande-pdf?download=1",
            ],
            'trombinoscope_pdf_url' => "/api/club-requests/{$item->id}/trombinoscope-pdf?download=1",
            'approval_pdf' => $item->statut === ClubCreationRequest::STATUS_APPROVED && $item->approval_pdf_content !== null ? [
                'reference' => $item->approval_reference,
                'size' => $item->approval_pdf_size,
                'view_url' => "/api/club-requests/{$item->id}/approval-pdf",
                'download_url' => "/api/club-requests/{$item->id}/approval-pdf?download=1",
            ] : null,
            'trombinoscope' => array_map(static fn (array $m): array => [
                'user_id' => $m['user_id'],
                'prenom' => $m['prenom'],
                'nom' => $m['nom'],
                'niveau' => $m['niveau'],
                'apogee' => $m['apogee'],
                'fonction' => $m['fonction'],
                'photo' => $m['photo'],
            ], $hydrated),
        ];

        if ($forAdmin && $item->statut === ClubCreationRequest::STATUS_APPROVED) {
            $out['default_email'] = $this->defaultApprovalEmail($item);
        }

        return $out;
    }

    private function pdfResponse(string $bytes, string $filename, bool $download): Response
    {
        $disposition = ($download ? 'attachment' : 'inline').'; filename="'.str_replace('"', '', $filename).'"';
        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if (! $download) {
            // Allow same-origin inline <iframe> preview inside the SPA while blocking third-party framing.
            $headers['X-Frame-Options'] = 'SAMEORIGIN';
            $headers['Content-Security-Policy'] = "default-src 'none'; frame-ancestors 'self'";
        }

        return response($bytes, 200, $headers);
    }

    private function sponsors(): mixed
    {
        if (! DbSchema::hasTable('marrain_parrain')) {
            return [];
        }

        return DB::table('marrain_parrain as m')
            ->join('users as u', 'u.id_utilisateur', '=', 'm.id_utilisateur')
            ->orderBy('u.nom')->orderBy('u.prenom')
            ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'm.departement']);
    }
}
