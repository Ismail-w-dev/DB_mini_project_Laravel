<?php

namespace App\Http\Controllers\Clubs;

use App\Models\ClubBureauRequest;
use App\Models\User;
use App\Services\Administration\AuditService;
use App\Services\Administration\CommunicationService;
use App\Services\Clubs\ClubAccess;
use App\Services\Clubs\ClubApprovalPdfService;
use App\Services\Clubs\TrombinoscopeValidator;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\TableKey;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ClubBureauRequestController extends ClubBaseController
{
    public function __construct(
        ClubAccess $access,
        AuditService $audit,
        private TrombinoscopeValidator $trombinoscope,
        private ClubApprovalPdfService $pdfs,
        private CommunicationService $communications,
    ) {
        parent::__construct($access, $audit);
    }

    public function candidates(Request $request, int $club): JsonResponse
    {
        $row = $this->club($request->user(), $club);
        abort_unless($this->access->abilities($request->user(), $row)['propose_bureau_change'], 403, __('Seul le président du club peut proposer un changement de bureau.'));

        return response()->json([
            'data' => $this->trombinoscope->searchCandidates((string) $request->query('q', ''), exceptClubId: (int) $row->id_club),
        ]);
    }

    public function store(Request $request, int $club): JsonResponse
    {
        abort_unless(DbSchema::hasTable('club_bureau_requests'), 503, __('Le service de renouvellement de bureau n’est pas encore activé.'));

        return $this->change($request, $club, 'propose_bureau_change', function (object $row) use ($request) {
            $data = $request->validate([
                'trombinoscope' => ['required', 'array', 'min:1'],
                'note' => ['nullable', 'string', 'max:1000'],
            ]);

            $alreadyPending = ClubBureauRequest::query()
                ->where('club_id', $row->id_club)
                ->where('statut', ClubBureauRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->exists();
            if ($alreadyPending) {
                throw ValidationException::withMessages([
                    'trombinoscope' => __('Une demande de changement de bureau est déjà en attente de validation pour ce club.'),
                ]);
            }

            $entries = $this->trombinoscope->validate(
                entries: $data['trombinoscope'],
                requiredPresidentId: null,
                exceptClubId: (int) $row->id_club,
                requirePhotos: true,
            );

            $created = ClubBureauRequest::create([
                'club_id' => $row->id_club,
                'requested_by' => $request->user()->id_utilisateur,
                'trombinoscope' => $entries,
                'note' => isset($data['note']) && trim((string) $data['note']) !== '' ? trim((string) $data['note']) : null,
                'statut' => ClubBureauRequest::STATUS_PENDING,
            ]);

            $this->record($request, 'club.bureau_change_requested', $row, ['request_id' => $created->id, 'members_count' => count($entries)]);
            $this->notifyReviewer($request->user(), $row, $created);

            return response()->json([
                'message' => __('Le nouveau trombinoscope a été transmis à la marraine / au parrain pour validation.'),
                'id' => (int) $created->id,
            ], 201);
        });
    }

    public function approve(Request $request, int $club, ClubBureauRequest $bureauRequest): JsonResponse
    {
        abort_unless(DbSchema::hasTable('club_bureau_requests'), 503);

        return $this->change($request, $club, 'review_bureau_change', function (object $row) use ($request, $bureauRequest) {
            abort_unless((int) $bureauRequest->club_id === (int) $row->id_club, 404);

            $data = $request->validate([
                'motif' => ['required', 'string', 'min:5', 'max:1000'],
            ]);
            $motif = trim($data['motif']);

            $locked = ClubBureauRequest::query()->whereKey($bureauRequest->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->statut !== ClubBureauRequest::STATUS_PENDING, 409, __('Cette demande de changement de bureau a déjà été traitée.'));

            // Re-validate all proposed members against current eligibility & single-bureau rules.
            $entries = $this->trombinoscope->validate(
                entries: $locked->trombinoscope ?? [],
                requiredPresidentId: null,
                exceptClubId: (int) $row->id_club,
                requirePhotos: true,
            );

            $year = AnneeUniversitaire::current();
            $activeBureau = $this->access->currentBureau(DB::table('bureau as b'))
                ->where('b.id_club', $row->id_club)
                ->first(['b.id_bureau']);

            if ($activeBureau !== null) {
                $bureauId = (int) $activeBureau->id_bureau;
            } else {
                $thisYear = DB::table('bureau')
                    ->where('id_club', $row->id_club)
                    ->whereBetween('date_debut_mandat', [$year->start(), $year->end()])
                    ->orderByDesc('id_bureau')
                    ->first(['id_bureau']);

                if ($thisYear !== null) {
                    $bureauId = (int) $thisYear->id_bureau;
                    DB::table('bureau')->where('id_bureau', $bureauId)->update([
                        'statut_mandat' => 'actif',
                        'date_fin_mandat' => null,
                    ]);
                } else {
                    $bureauId = TableKey::insert('bureau', 'id_bureau', [
                        'id_club' => $row->id_club,
                        'statut_mandat' => 'actif',
                        'date_debut_mandat' => $year->start(),
                        'date_fin_mandat' => null,
                    ]);
                }
            }

            // Ensure every approved bureau member is a member of the club.
            $today = today()->toDateString();
            DB::table('adherer')->insertOrIgnore(array_map(
                static fn (array $entry): array => [
                    'id_club' => $row->id_club,
                    'id_utilisateur' => $entry['user_id'],
                    'date_adhesion' => $today,
                ],
                $entries,
            ));

            // Replace active bureau composition atomically so /clubs/{id} and /trombinoscopes update immediately.
            DB::table('appartenir')->where('id_bureau', $bureauId)->delete();
            DB::table('appartenir')->insert(array_map(
                static fn (array $entry): array => [
                    'id_bureau' => $bureauId,
                    'id_utilisateur' => $entry['user_id'],
                    'fonction' => $entry['fonction'],
                ],
                $entries,
            ));

            $this->trombinoscope->syncPhotosToProfiles($entries);

            $locked->forceFill([
                'statut' => ClubBureauRequest::STATUS_APPROVED,
                'decision_motif' => $motif,
                'decided_by' => $request->user()->id_utilisateur,
                'decided_at' => now(),
                'trombinoscope' => array_map(static fn (array $entry): array => [...$entry, 'photo_base64' => null], $entries),
            ])->save();

            $this->record($request, 'club.bureau_change_approved', $row, [
                'request_id' => $locked->id,
                'reason' => $motif,
                'members_count' => count($entries),
            ]);

            $this->notifyRequester($request->user(), $row, $locked, approved: true);

            return response()->json([
                'message' => __('Changement de bureau accepté. Le bureau et le trombinoscope publics du club ont été mis à jour automatiquement.'),
            ]);
        });
    }

    public function refuse(Request $request, int $club, ClubBureauRequest $bureauRequest): JsonResponse
    {
        abort_unless(DbSchema::hasTable('club_bureau_requests'), 503);

        return $this->change($request, $club, 'review_bureau_change', function (object $row) use ($request, $bureauRequest) {
            abort_unless((int) $bureauRequest->club_id === (int) $row->id_club, 404);

            $data = $request->validate([
                'motif' => ['required', 'string', 'min:5', 'max:1000'],
            ]);
            $motif = trim($data['motif']);

            $locked = ClubBureauRequest::query()->whereKey($bureauRequest->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->statut !== ClubBureauRequest::STATUS_PENDING, 409, __('Cette demande de changement de bureau a déjà été traitée.'));

            $locked->forceFill([
                'statut' => ClubBureauRequest::STATUS_REJECTED,
                'decision_motif' => $motif,
                'decided_by' => $request->user()->id_utilisateur,
                'decided_at' => now(),
            ])->save();

            $this->record($request, 'club.bureau_change_refused', $row, [
                'request_id' => $locked->id,
                'reason' => $motif,
            ]);

            $this->notifyRequester($request->user(), $row, $locked, approved: false);

            return response()->json([
                'message' => __('Demande de changement de bureau refusée.'),
            ]);
        });
    }

    public function trombinoscopePdf(Request $request, int $club, ClubBureauRequest $bureauRequest): Response
    {
        abort_unless(DbSchema::hasTable('club_bureau_requests'), 503);
        $row = $this->club($request->user(), $club);
        abort_unless((int) $bureauRequest->club_id === (int) $row->id_club, 404);

        $abilities = $this->access->abilities($request->user(), $row);
        abort_unless(
            $abilities['manage_members'] || $abilities['review_bureau_change'] || $bureauRequest->requested_by === $request->user()->id_utilisateur,
            403,
        );

        $members = $this->trombinoscope->hydrate($this->trombinoscope->lire($bureauRequest), includeInlineBase64: true);
        $bytes = $this->pdfs->generateTrombinoscopePdf(
            clubName: $row->nom,
            subtitle: __('Proposition de mise à jour du bureau'),
            members: $members,
            date: CarbonImmutable::parse($bureauRequest->created_at),
        );

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="trombinoscope-'.Str::slug($row->nom).'-'.$bureauRequest->id.'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function photo(Request $request, int $club, ClubBureauRequest $bureauRequest, string $membre): Response
    {
        $row = $this->club($request->user(), $club);
        abort_unless((int) $bureauRequest->club_id === (int) $row->id_club, 404);

        $abilities = $this->access->abilities($request->user(), $row);
        abort_unless(
            $abilities['manage_members'] || $abilities['review_bureau_change'] || $bureauRequest->requested_by === $request->user()->id_utilisateur,
            403,
        );

        return $this->trombinoscope->photoResponse($bureauRequest, $membre);
    }

    private function notifyReviewer(User $president, object $club, ClubBureauRequest $created): void
    {
        $recipients = collect();
        if ($club->id_utilisateur !== null) {
            $sponsor = User::query()->whereKey($club->id_utilisateur)->first();
            if ($sponsor !== null) {
                $recipients->push($sponsor);
            }
        }
        if ($recipients->isEmpty()) {
            $recipients = User::query()
                ->where('role', User::ROLE_ADMINISTRATION)
                ->whereNotNull('email_verified_at')
                ->get();
        }
        if ($recipients->isEmpty()) {
            return;
        }

        $this->communications->notifyUsers(
            sender: $president,
            recipients: $recipients,
            audienceType: 'user',
            audienceTarget: $recipients->first()->id_utilisateur,
            audienceLabel: $club->nom,
            category: 'officiel',
            subject: fn () => __('Demande de changement de bureau — :club', ['club' => $club->nom]),
            body: fn () => __("Le président du club « :club » (:president) a soumis un nouveau trombinoscope de bureau pour validation.\n\nOuvrez la page du club pour examiner le trombinoscope et accepter ou refuser cette demande.", [
                'club' => $club->nom,
                'president' => trim($president->prenom.' '.$president->nom),
            ]),
            senderName: trim($president->prenom.' '.$president->nom),
        );
    }

    private function notifyRequester(User $reviewer, object $club, ClubBureauRequest $bureauRequest, bool $approved): void
    {
        $requester = $bureauRequest->requester;
        if ($requester === null) {
            return;
        }

        $this->communications->notifyUsers(
            sender: $reviewer,
            recipients: collect([$requester]),
            audienceType: 'user',
            audienceTarget: $requester->id_utilisateur,
            audienceLabel: trim($requester->prenom.' '.$requester->nom),
            category: 'officiel',
            subject: fn () => $approved
                ? __('Changement de bureau accepté — :club', ['club' => $club->nom])
                : __('Changement de bureau refusé — :club', ['club' => $club->nom]),
            body: fn () => $approved
                ? __("Votre proposition de nouveau trombinoscope pour le club « :club » a été acceptée par :reviewer.\n\nMotif : :motif\n\nLe bureau et le trombinoscope publics du club ont été mis à jour automatiquement.", [
                    'club' => $club->nom,
                    'reviewer' => trim($reviewer->prenom.' '.$reviewer->nom),
                    'motif' => $bureauRequest->decision_motif,
                ])
                : __("Votre proposition de changement de bureau pour le club « :club » a été refusée par :reviewer.\n\nMotif : :motif", [
                    'club' => $club->nom,
                    'reviewer' => trim($reviewer->prenom.' '.$reviewer->nom),
                    'motif' => $bureauRequest->decision_motif,
                ]),
            senderName: trim($reviewer->prenom.' '.$reviewer->nom),
        );
    }
}
