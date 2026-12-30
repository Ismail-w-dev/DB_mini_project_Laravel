<?php

namespace App\Http\Controllers\Clubs;

use App\Models\ClubBureauRequest;
use App\Models\User;
use App\Services\Administration\AuditService;
use App\Services\Administration\CommunicationService;
use App\Services\Clubs\ClubAccess;
use App\Services\Clubs\ClubApprovalPdfService;
use App\Services\Clubs\Succession;
use App\Services\Clubs\TrombinoscopeValidator;
use App\Support\AdminRoles;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Fonctions;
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
        private Succession $succession,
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

            if ($this->succession->mandatCourant((int) $row->id_club) === null) {
                throw ValidationException::withMessages([
                    'trombinoscope' => __('Le mandat :annee n’est pas encore ouvert. Vous recevrez un message dès que l’administration l’ouvrira.', ['annee' => AnneeUniversitaire::current()->label()]),
                ]);
            }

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
                entries: $this->completerPhotos((int) $row->id_club, $data['trombinoscope']),
                requiredPresidentId: null,
                exceptClubId: (int) $row->id_club,
                requirePhotos: true,
            );

            $this->allegerRefus((int) $row->id_club);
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
                'message' => __('Le nouveau trombinoscope a été transmis à l’administration pour validation.'),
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

            $clubId = (int) $row->id_club;
            $mandat = $this->succession->mandatCourant($clubId);
            if ($mandat === null) {
                throw ValidationException::withMessages(['mandat' => __('Ouvrez d’abord le mandat :annee de ce club.', ['annee' => AnneeUniversitaire::current()->label()])]);
            }
            $bureauId = (int) $mandat->id_bureau;
            $ancien = $this->succession->enCharge([$clubId])[$clubId] ?? null;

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
            $consultant = $this->succession->terminer($clubId, $ancien, array_column($entries, 'user_id'));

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

            $this->notifyRequester($request->user(), $row, $locked, approved: true, consultant: $consultant && $ancien['user_id'] === $locked->requested_by);
            $this->notifyNewBureau($request->user(), $row, $locked, $entries);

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
        $nom = trim($president->prenom.' '.$president->nom);
        $administration = User::query()->where('role', User::ROLE_ADMINISTRATION)->whereNotNull('email_verified_at')->get()
            ->filter(static fn (User $user): bool => AdminRoles::canManageClubs($user))
            ->values();

        $this->communications->notifyUsers(
            sender: $president,
            recipients: $administration,
            audienceType: 'role',
            audienceTarget: User::ROLE_ADMINISTRATION,
            audienceLabel: $club->nom,
            category: 'officiel',
            subject: fn () => __('Nouveau bureau à valider — :club', ['club' => $club->nom]),
            body: fn () => __("Le responsable du club « :club » (:president) a envoyé le trombinoscope du nouveau bureau.\n\nOuvrez la page du club pour l’examiner, puis l’accepter ou le refuser. Une fois accepté, le bureau est installé automatiquement.", [
                'club' => $club->nom,
                'president' => $nom,
            ]),
            senderName: $nom,
        );
    }

    private function notifyNewBureau(User $reviewer, object $club, ClubBureauRequest $bureauRequest, array $entries): void
    {
        $president = collect($entries)->first(static fn (array $entry): bool => Fonctions::estPresident($entry['fonction']))['user_id'] ?? null;
        $ids = array_values(array_unique(array_filter([$president, $club->id_utilisateur])));

        foreach (User::query()->whereIn('id_utilisateur', $ids)->get() as $user) {
            $estPresident = $user->id_utilisateur === $president;
            if ($estPresident && $user->id_utilisateur === $bureauRequest->requested_by) {
                continue;
            }
            $this->communications->notifyUsers(
                sender: $reviewer,
                recipients: collect([$user]),
                audienceType: 'user',
                audienceTarget: $user->id_utilisateur,
                audienceLabel: trim($user->prenom.' '.$user->nom),
                category: 'officiel',
                subject: fn () => $estPresident
                    ? __('Vous êtes président du club :club', ['club' => $club->nom])
                    : __('Nouveau bureau installé — :club', ['club' => $club->nom]),
                body: fn () => $estPresident
                    ? __("L’administration a validé le nouveau bureau du club « :club ». Vous en êtes le président.\n\nVous pouvez dès maintenant gérer les membres, proposer des activités et suivre leur validation.", ['club' => $club->nom])
                    : __('L’administration a validé le nouveau bureau du club « :club », que vous parrainez. Il est visible sur la page du club.', ['club' => $club->nom]),
            );
        }
    }

    /**
     * @param  array<int, mixed>  $entries
     * @return array<int, mixed>
     */
    private function completerPhotos(int $clubId, array $entries): array
    {
        $sansPhoto = array_filter($entries, static fn (mixed $entry): bool => is_array($entry) && empty($entry['photo']) && isset($entry['user_id']));
        $refusee = $sansPhoto === [] ? null : ClubBureauRequest::query()
            ->where('club_id', $clubId)
            ->where('statut', ClubBureauRequest::STATUS_REJECTED)
            ->latest('id')
            ->first(['id', 'trombinoscope']);
        $photos = collect($refusee?->trombinoscope ?? [])->filter(static fn (array $m): bool => ! empty($m['photo_base64']))->pluck('photo_base64', 'user_id');

        foreach (array_keys($sansPhoto) as $index) {
            $photo = $photos->get((string) $entries[$index]['user_id']);
            if ($photo !== null) {
                $entries[$index]['photo_base64'] = $photo;
            }
        }

        return $entries;
    }

    private function allegerRefus(int $clubId): void
    {
        $refus = ClubBureauRequest::query()->leger()->where('club_id', $clubId)->where('statut', ClubBureauRequest::STATUS_REJECTED)->get();
        foreach ($refus as $demande) {
            ClubBureauRequest::query()->whereKey($demande->id)->toBase()->update([
                'trombinoscope' => json_encode(array_map(static fn (array $m): array => ['user_id' => $m['user_id'], 'fonction' => $m['fonction'], 'photo_base64' => null], $demande->trombinoscope ?? [])),
            ]);
        }
    }

    private function notifyRequester(User $reviewer, object $club, ClubBureauRequest $bureauRequest, bool $approved, bool $consultant = false): void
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
                ? ($consultant ? __("Le nouveau bureau du club « :club » est installé. Vous n’êtes plus président sortant.\n\nVous restez rattaché au club comme consultant pour l’année universitaire en cours, afin d’aider la nouvelle équipe. Ce rôle prend fin automatiquement après un an (en fin d’année universitaire), et l’administration peut aussi vous le retirer plus tôt sur demande.", ['club' => $club->nom]) : __("Votre proposition de nouveau trombinoscope pour le club « :club » a été acceptée par :reviewer.\n\nMotif : :motif\n\nLe bureau et le trombinoscope publics du club ont été mis à jour automatiquement.", [
                    'club' => $club->nom,
                    'reviewer' => trim($reviewer->prenom.' '.$reviewer->nom),
                    'motif' => $bureauRequest->decision_motif,
                ]))
                : __("Votre proposition de changement de bureau pour le club « :club » a été refusée par :reviewer.\n\nMotif : :motif", [
                    'club' => $club->nom,
                    'reviewer' => trim($reviewer->prenom.' '.$reviewer->nom),
                    'motif' => $bureauRequest->decision_motif,
                ]),
            senderName: trim($reviewer->prenom.' '.$reviewer->nom),
        );
    }
}
