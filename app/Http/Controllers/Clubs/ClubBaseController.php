<?php

namespace App\Http\Controllers\Clubs;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Administration\AuditService;
use App\Services\Clubs\ClubAccess;
use App\Services\Clubs\Succession;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

abstract class ClubBaseController extends Controller
{
    public function __construct(
        protected ClubAccess $access,
        protected AuditService $audit,
    ) {}

    /** The club, or 404 when it does not exist or the user may not see it. */
    protected function club(User $user, int $id, bool $lock = false): object
    {
        $club = $this->access->visibleTo(DB::table('club as c'), $user)
            ->where('c.id_club', $id)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->first(['c.*']);
        abort_if($club === null, 404, __('Club introuvable.'));

        return $club;
    }

    /**
     * Runs a change on a club in a transaction, with the club row locked so concurrent requests
     * cannot both pass the same check, after verifying the ability.
     *
     * @param  Closure(object): JsonResponse  $change
     */
    protected function change(Request $request, int $id, string $ability, Closure $change): JsonResponse
    {
        return DB::transaction(function () use ($request, $id, $ability, $change) {
            $club = $this->club($request->user(), $id, lock: true);
            abort_if($ability !== 'delete' && $this->archive($club), 409, __('Ce club est archivé. Restaurez-le avant de le modifier.'));
            abort_unless(
                $this->access->abilities($request->user(), $club)[$ability],
                403,
                __('Vous n’avez pas le droit de faire cette action sur ce club.'),
            );

            return $change($club);
        });
    }

    protected function archive(object $club): bool
    {
        return Succession::active()
            && DB::table('club_suivis')->where('club_id', $club->id_club)->whereNotNull('archive_le')->exists();
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    protected function record(Request $request, string $action, object $club, array $metadata = []): void
    {
        $this->audit->record(
            actor: $request->user(),
            action: $action,
            targetType: 'club',
            targetId: (string) $club->id_club,
            targetLabel: $club->nom,
            metadata: $metadata,
            request: $request,
        );
    }
}
