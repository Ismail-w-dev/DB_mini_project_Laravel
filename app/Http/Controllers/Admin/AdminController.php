<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SanctionCapability;
use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\AdminMessage;
use App\Models\ClubSanction;
use App\Models\SiteAnnouncement;
use App\Models\User;
use App\Models\UserSanction;
use App\Services\Administration\AuditService;
use App\Services\Administration\CommunicationService;
<<<<<<< HEAD
use App\Support\DbSchema;
=======
>>>>>>> 4d04360 (club workflow)
use App\Support\EmailMask;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
<<<<<<< HEAD
=======
use Illuminate\Support\Facades\Schema;
>>>>>>> 4d04360 (club workflow)
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function __construct(
        private CommunicationService $communications,
        private AuditService $audit,
    ) {}

    public function overview(): JsonResponse
    {
        $announcement = SiteAnnouncement::query()->current()->latest('id')->first();

<<<<<<< HEAD
        $userStats = DB::table('users')
            ->selectRaw('count(*) as total, coalesce(sum(case when email_verified_at is null then 1 else 0 end), 0) as unverified')
            ->first();

        $sanctionStats = UserSanction::active()
            ->selectRaw('type, count(distinct user_id) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return response()->json([
            'kpis' => [
                'users_total' => (int) ($userStats->total ?? 0),
                'users_unverified' => (int) ($userStats->unverified ?? 0),
                'users_suspended' => (int) ($sanctionStats->get(UserSanction::TYPE_SUSPENSION) ?? 0),
                'users_restricted' => (int) ($sanctionStats->get(UserSanction::TYPE_RESTRICTION) ?? 0),
=======
        return response()->json([
            'kpis' => [
                'users_total' => User::count(),
                'users_unverified' => User::whereNull('email_verified_at')->count(),
                'users_suspended' => UserSanction::active()->where('type', UserSanction::TYPE_SUSPENSION)->distinct()->count('user_id'),
                'users_restricted' => UserSanction::active()->where('type', UserSanction::TYPE_RESTRICTION)->distinct()->count('user_id'),
>>>>>>> 4d04360 (club workflow)
                'clubs_sanctioned' => ClubSanction::active()->distinct()->count('club_id'),
                'messages_sent' => AdminMessage::count(),
            ],
            'sender_presets' => AdminMessage::SENDER_PRESETS,
            'user_capabilities' => SanctionCapability::catalog(SanctionCapability::forUsers()),
            'club_capabilities' => SanctionCapability::catalog(SanctionCapability::forClubs()),
            'announcement' => $announcement ? [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'body' => $announcement->body,
                'level' => $announcement->level,
                'expires_at' => $announcement->expires_at?->toIso8601String(),
                'created_at' => $announcement->created_at?->toIso8601String(),
            ] : null,
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $role = (string) $request->query('role', '');
        $status = (string) $request->query('status', 'all');

        $query = User::query()
            ->with([
                'etudiant',
                'sanctions' => fn ($rel) => $rel->active()->latest('id'),
            ])
            ->when($q !== '', function (Builder $builder) use ($q) {
                $like = '%'.Str::lower($q).'%';
                $builder->where(function (Builder $sub) use ($like) {
                    $sub->whereRaw('lower(prenom) like ?', [$like])
                        ->orWhereRaw('lower(nom) like ?', [$like])
                        ->orWhereRaw('lower(email) like ?', [$like])
                        ->orWhereHas('etudiant', fn (Builder $e) => $e->whereRaw('lower(apogee) like ?', [$like]));
                });
            })
            ->when(in_array($role, [
                User::ROLE_ETUDIANT,
                User::ROLE_MARRAIN_PARRAIN,
                User::ROLE_RESPONSABLE,
                User::ROLE_ADMINISTRATION,
            ], true), fn (Builder $b) => $b->where('role', $role))
            ->when($status === 'suspended', fn (Builder $b) => $b->whereHas('sanctions', fn (Builder $s) => $s->active()->where('type', UserSanction::TYPE_SUSPENSION)))
            ->when($status === 'restricted', fn (Builder $b) => $b->whereHas('sanctions', fn (Builder $s) => $s->active()->where('type', UserSanction::TYPE_RESTRICTION)))
            ->when($status === 'unverified', fn (Builder $b) => $b->whereNull('email_verified_at'))
            ->when($status === 'active', fn (Builder $b) => $b->whereDoesntHave('sanctions', fn (Builder $s) => $s->active()))
            ->orderBy('nom')
            ->orderBy('prenom')
            ->limit(150);

        $users = $query->get()->map(function (User $user) {
            $activeSanctions = $user->sanctions;
            $suspension = $activeSanctions->firstWhere('type', UserSanction::TYPE_SUSPENSION);
            $restrictions = $activeSanctions->where('type', UserSanction::TYPE_RESTRICTION)->values();

            return [
                'id' => $user->id_utilisateur,
                'prenom' => $user->prenom,
                'nom' => $user->nom,
                'email' => $user->email,
                'masked_email' => EmailMask::format($user->email),
                'tel' => $user->tel,
                'role' => $user->role,
                'email_verified' => $user->hasVerifiedEmail(),
                'is_demo' => $user->isDemo(),
                'apogee' => $user->role === User::ROLE_ETUDIANT ? $user->etudiant?->apogee : null,
                'niveau' => $user->role === User::ROLE_ETUDIANT ? $user->etudiant?->niveau : null,
                'created_at' => $user->created_at?->toIso8601String(),
                'status' => $suspension ? 'suspended' : ($restrictions->isNotEmpty() ? 'restricted' : 'active'),
                'sanctions' => $activeSanctions->map(fn (UserSanction $s) => [
                    'id' => $s->id,
                    'type' => $s->type,
                    'capabilities' => $s->capabilities ?? [],
                    'reason' => $s->reason,
                    'expires_at' => $s->expires_at?->toIso8601String(),
                    'permanent' => $s->expires_at === null,
                    'created_at' => $s->created_at?->toIso8601String(),
                ])->values(),
            ];
        });

        return response()->json(['data' => $users]);
    }

    /** Every account, for the message composer: unlike users() it ignores the table's filters and limit. */
    public function userDirectory(): JsonResponse
    {
        $users = User::query()
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get(['id_utilisateur', 'prenom', 'nom', 'email'])
            ->map(fn (User $user) => [
                'id' => $user->id_utilisateur,
                'prenom' => $user->prenom,
                'nom' => $user->nom,
                'email' => $user->email,
            ]);

        return response()->json(['data' => $users]);
    }

    public function sanctionUser(Request $request, string $id): JsonResponse
    {
        $actor = $request->user();
        $target = Str::isUuid($id) ? User::find($id) : null;
        abort_unless($target !== null, 404, 'Utilisateur introuvable.');

        if ($target->id_utilisateur === $actor->id_utilisateur || $target->isAdministration()) {
            throw ValidationException::withMessages([
                'user' => 'Un compte administrateur ne peut pas être suspendu ou restreint.',
            ]);
        }

        $allowedCapabilities = array_map(fn (SanctionCapability $c) => $c->value, SanctionCapability::forUsers());

        $data = $request->validate([
            'type' => ['required', Rule::in([UserSanction::TYPE_SUSPENSION, UserSanction::TYPE_RESTRICTION])],
            'capabilities' => ['nullable', 'array', Rule::requiredIf(fn () => $request->input('type') === UserSanction::TYPE_RESTRICTION)],
            'capabilities.*' => ['string', Rule::in($allowedCapabilities)],
            'duration' => ['required', Rule::in(['24h', '72h', '7d', '30d', 'permanent', 'custom'])],
            'expires_at' => ['nullable', 'date', 'after:now', Rule::requiredIf(fn () => $request->input('duration') === 'custom')],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $expiresAt = $this->resolveExpiration($data['duration'], $data['expires_at'] ?? null);

        $sanction = UserSanction::create([
            'user_id' => $target->id_utilisateur,
            'created_by' => $actor->id_utilisateur,
            'type' => $data['type'],
            'capabilities' => $data['type'] === UserSanction::TYPE_RESTRICTION
                ? array_values(array_unique($data['capabilities'] ?? []))
                : null,
            'reason' => trim($data['reason']),
            'expires_at' => $expiresAt,
        ]);

        // Rotate remember_token on suspension to force immediate revocation of remembered devices.
        if ($data['type'] === UserSanction::TYPE_SUSPENSION) {
            $target->setRememberToken(Str::random(60));
            $target->save();
        }

        $durationText = $expiresAt
            ? 'temporaire jusqu’au '.$expiresAt->format('d/m/Y à H:i')
            : 'permanente';

        $subject = $data['type'] === UserSanction::TYPE_SUSPENSION
            ? 'Suspension de votre compte ENSET'
            : 'Restriction appliquée à votre compte ENSET';

        $capabilityLabels = collect($sanction->capabilities ?? [])
            ->map(fn (string $key) => SanctionCapability::tryFrom($key)?->label() ?? $key)
            ->implode(', ');

        $body = $data['type'] === UserSanction::TYPE_SUSPENSION
            ? "Votre compte a fait l’objet d’une suspension {$durationText}.\n\nMotif : {$sanction->reason}\n\nPour toute réclamation, veuillez vous adresser à l’administration de l’ENSET Mohammedia."
            : "Une restriction {$durationText} a été appliquée à votre compte pour les actions suivantes : {$capabilityLabels}.\n\nMotif : {$sanction->reason}";

        $this->communications->notifyUsers(
            sender: $actor,
            recipients: new Collection([$target]),
            audienceType: 'user',
            audienceTarget: $target->id_utilisateur,
            audienceLabel: trim($target->prenom.' '.$target->nom),
            category: 'avertissement',
            subject: $subject,
            body: $body,
        );

        $this->audit->record(
            actor: $actor,
            action: $data['type'] === UserSanction::TYPE_SUSPENSION ? 'user.suspended' : 'user.restricted',
            targetType: 'user',
            targetId: $target->id_utilisateur,
            targetLabel: trim($target->prenom.' '.$target->nom),
            metadata: [
                'sanction_id' => $sanction->id,
                'capabilities' => $sanction->capabilities,
                'expires_at' => $expiresAt?->toIso8601String(),
                'reason' => $sanction->reason,
            ],
            request: $request,
        );

        return response()->json([
            'message' => $data['type'] === UserSanction::TYPE_SUSPENSION
                ? 'Compte suspendu et notification envoyée à l’utilisateur.'
                : 'Restriction appliquée et notification envoyée à l’utilisateur.',
            'data' => $sanction,
        ], 201);
    }

    public function revokeUserSanction(Request $request, UserSanction $sanction): JsonResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($sanction->revoked_at === null) {
            $sanction->update([
                'revoked_at' => now(),
                'revoked_by' => $actor->id_utilisateur,
                'revoke_reason' => isset($data['reason']) ? trim($data['reason']) : null,
            ]);

            $target = $sanction->user;
            if ($target) {
                $note = $sanction->revoke_reason ? "\n\nNote : {$sanction->revoke_reason}" : '';
                $this->communications->notifyUsers(
                    sender: $actor,
                    recipients: new Collection([$target]),
                    audienceType: 'user',
                    audienceTarget: $target->id_utilisateur,
                    audienceLabel: trim($target->prenom.' '.$target->nom),
                    category: 'officiel',
                    subject: 'Levée de mesure sur votre compte ENSET',
                    body: "La mesure précédemment appliquée à votre compte a été levée par l’administration. Votre accès complet est rétabli.{$note}",
                );

                $this->audit->record(
                    actor: $actor,
                    action: 'user.sanction_revoked',
                    targetType: 'user',
                    targetId: $target->id_utilisateur,
                    targetLabel: trim($target->prenom.' '.$target->nom),
                    metadata: ['sanction_id' => $sanction->id, 'revoke_reason' => $sanction->revoke_reason],
                    request: $request,
                );
            }
        }

        return response()->json(['message' => 'Mesure levée et utilisateur notifié.']);
    }

    public function verifyUserEmail(Request $request, string $id): JsonResponse
    {
        $actor = $request->user();
        $target = Str::isUuid($id) ? User::find($id) : null;
        abort_unless($target !== null, 404, 'Utilisateur introuvable.');

        if (! $target->hasVerifiedEmail()) {
            $target->markEmailAsVerified();

            $this->communications->notifyUsers(
                sender: $actor,
                recipients: new Collection([$target]),
                audienceType: 'user',
                audienceTarget: $target->id_utilisateur,
                audienceLabel: trim($target->prenom.' '.$target->nom),
                category: 'officiel',
                subject: 'Confirmation administrative de votre compte',
                body: 'Votre adresse e-mail a été confirmée manuellement par l’administration de l’ENSET Mohammedia. Vous pouvez désormais accéder à l’ensemble de la plateforme.',
            );

            $this->audit->record(
                actor: $actor,
                action: 'user.email_verified_by_admin',
                targetType: 'user',
                targetId: $target->id_utilisateur,
                targetLabel: trim($target->prenom.' '.$target->nom),
                request: $request,
            );
        }

        return response()->json(['message' => 'Adresse e-mail confirmée avec succès.']);
    }

    public function forceUserPasswordReset(Request $request, string $id): JsonResponse
    {
        $actor = $request->user();
        $target = Str::isUuid($id) ? User::find($id) : null;
        abort_unless($target !== null, 404, 'Utilisateur introuvable.');

        if ($target->isDemo()) {
            throw ValidationException::withMessages(['user' => __('auth.demo_account')]);
        }

        // The broker silently drops a second link within auth.passwords.users.throttle seconds,
        // so check first: otherwise the admin would be told a link was sent when none was.
        if (Password::broker()->getRepository()->recentlyCreatedToken($target)) {
            throw ValidationException::withMessages([
                'user' => 'Un lien de réinitialisation vient déjà d’être envoyé à cet utilisateur. Réessayez dans '
                    .config('auth.passwords.users.throttle').' secondes.',
            ]);
        }

        defer(fn () => Password::sendResetLink(['email' => $target->email]));

        $this->audit->record(
            actor: $actor,
            action: 'user.password_reset_triggered',
            targetType: 'user',
            targetId: $target->id_utilisateur,
            targetLabel: trim($target->prenom.' '.$target->nom),
            request: $request,
        );

        return response()->json([
            'message' => 'Un lien de réinitialisation (valable '.config('auth.passwords.users.expire').' min) a été envoyé à l’utilisateur.',
        ]);
    }

    public function clubs(): JsonResponse
    {
<<<<<<< HEAD
        if (! DbSchema::hasTable('club')) {
=======
        if (! Schema::hasTable('club')) {
>>>>>>> 4d04360 (club workflow)
            return response()->json(['data' => []]);
        }

        $activeSanctions = ClubSanction::active()->latest('id')->get()->groupBy('club_id');

<<<<<<< HEAD
        $clubRows = DB::table('club as c')
            ->leftJoin('users as u', 'u.id_utilisateur', '=', 'c.id_utilisateur')
            ->orderBy('c.nom')
            ->select(['c.id_club as id', 'c.nom', 'c.categorie', 'c.email_club', 'c.date_creation', 'u.prenom as parrain_prenom', 'u.nom as parrain_nom'])
            ->get();

        $clubIds = $clubRows->pluck('id')->map(fn ($id) => (int) $id)->all();

        $membresByClub = ($clubIds !== [] && DbSchema::hasTable('adherer'))
            ? DB::table('adherer')
                ->whereIn('id_club', $clubIds)
                ->groupBy('id_club')
                ->selectRaw('id_club, count(*) as total')
                ->pluck('total', 'id_club')
            : collect();

        $activitesByClub = ($clubIds !== [] && DbSchema::hasTable('proposer'))
            ? DB::table('proposer')
                ->whereIn('id_club', $clubIds)
                ->groupBy('id_club')
                ->selectRaw('id_club, count(*) as total')
                ->pluck('total', 'id_club')
            : collect();

        $clubs = $clubRows->map(function ($club) use ($activeSanctions, $membresByClub, $activitesByClub) {
            $id = (int) $club->id;
            $membres = (int) ($membresByClub->get($id) ?? 0);
            $activites = (int) ($activitesByClub->get($id) ?? 0);

            $sanctions = $activeSanctions->get($id, collect());
            $suspension = $sanctions->firstWhere('type', ClubSanction::TYPE_SUSPENSION);
            $restrictions = $sanctions->where('type', ClubSanction::TYPE_RESTRICTION)->values();

            return [
                'id' => $id,
                'nom' => $club->nom,
                'categorie' => $club->categorie,
                'email_club' => $club->email_club,
                'date_creation' => $club->date_creation,
                'parrain' => trim(($club->parrain_prenom ?? '').' '.($club->parrain_nom ?? '')) ?: null,
                'membres' => $membres,
                'activites' => $activites,
                'status' => $suspension ? 'suspended' : ($restrictions->isNotEmpty() ? 'restricted' : 'active'),
                'sanctions' => $sanctions->map(fn (ClubSanction $s) => [
                    'id' => $s->id,
                    'type' => $s->type,
                    'capabilities' => $s->capabilities ?? [],
                    'reason' => $s->reason,
                    'expires_at' => $s->expires_at?->toIso8601String(),
                    'permanent' => $s->expires_at === null,
                    'created_at' => $s->created_at?->toIso8601String(),
                ])->values(),
            ];
        });
=======
        $clubs = DB::table('club as c')
            ->leftJoin('users as u', 'u.id_utilisateur', '=', 'c.id_utilisateur')
            ->orderBy('c.nom')
            ->select(['c.id_club as id', 'c.nom', 'c.categorie', 'c.email_club', 'c.date_creation', 'u.prenom as parrain_prenom', 'u.nom as parrain_nom'])
            ->get()
            ->map(function ($club) use ($activeSanctions) {
                $id = (int) $club->id;
                $membres = Schema::hasTable('adherer')
                    ? DB::table('adherer')->where('id_club', $id)->count()
                    : 0;
                $activites = Schema::hasTable('proposer')
                    ? DB::table('proposer')->where('id_club', $id)->count()
                    : 0;

                $sanctions = $activeSanctions->get($id, collect());
                $suspension = $sanctions->firstWhere('type', ClubSanction::TYPE_SUSPENSION);
                $restrictions = $sanctions->where('type', ClubSanction::TYPE_RESTRICTION)->values();

                return [
                    'id' => $id,
                    'nom' => $club->nom,
                    'categorie' => $club->categorie,
                    'email_club' => $club->email_club,
                    'date_creation' => $club->date_creation,
                    'parrain' => trim(($club->parrain_prenom ?? '').' '.($club->parrain_nom ?? '')) ?: null,
                    'membres' => $membres,
                    'activites' => $activites,
                    'status' => $suspension ? 'suspended' : ($restrictions->isNotEmpty() ? 'restricted' : 'active'),
                    'sanctions' => $sanctions->map(fn (ClubSanction $s) => [
                        'id' => $s->id,
                        'type' => $s->type,
                        'capabilities' => $s->capabilities ?? [],
                        'reason' => $s->reason,
                        'expires_at' => $s->expires_at?->toIso8601String(),
                        'permanent' => $s->expires_at === null,
                        'created_at' => $s->created_at?->toIso8601String(),
                    ])->values(),
                ];
            });
>>>>>>> 4d04360 (club workflow)

        return response()->json(['data' => $clubs]);
    }

    public function sanctionClub(Request $request, int $clubId): JsonResponse
    {
        $actor = $request->user();
<<<<<<< HEAD
        $club = DbSchema::hasTable('club')
=======
        $club = Schema::hasTable('club')
>>>>>>> 4d04360 (club workflow)
            ? DB::table('club')->where('id_club', $clubId)->first(['id_club', 'nom', 'id_utilisateur'])
            : null;
        abort_unless($club !== null, 404, 'Club introuvable.');

        $allowedCapabilities = array_map(fn (SanctionCapability $c) => $c->value, SanctionCapability::forClubs());

        $data = $request->validate([
            'type' => ['required', Rule::in([ClubSanction::TYPE_SUSPENSION, ClubSanction::TYPE_RESTRICTION])],
            'capabilities' => ['nullable', 'array', Rule::requiredIf(fn () => $request->input('type') === ClubSanction::TYPE_RESTRICTION)],
            'capabilities.*' => ['string', Rule::in($allowedCapabilities)],
            'duration' => ['required', Rule::in(['24h', '72h', '7d', '30d', 'permanent', 'custom'])],
            'expires_at' => ['nullable', 'date', 'after:now', Rule::requiredIf(fn () => $request->input('duration') === 'custom')],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $expiresAt = $this->resolveExpiration($data['duration'], $data['expires_at'] ?? null);

        $sanction = ClubSanction::create([
            'club_id' => $clubId,
            'club_name' => $club->nom,
            'created_by' => $actor->id_utilisateur,
            'type' => $data['type'],
            'capabilities' => $data['type'] === ClubSanction::TYPE_RESTRICTION
                ? array_values(array_unique($data['capabilities'] ?? []))
                : null,
            'reason' => trim($data['reason']),
            'expires_at' => $expiresAt,
        ]);

        $leaders = $this->clubStakeholders($clubId, $club->id_utilisateur ?? null);
        $durationText = $expiresAt ? 'temporaire jusqu’au '.$expiresAt->format('d/m/Y à H:i') : 'permanente';
        $capabilityLabels = collect($sanction->capabilities ?? [])
            ->map(fn (string $key) => SanctionCapability::tryFrom($key)?->label() ?? $key)
            ->implode(', ');

        $this->communications->notifyUsers(
            sender: $actor,
            recipients: $leaders,
            audienceType: 'club',
            audienceTarget: (string) $clubId,
            audienceLabel: "Club : {$club->nom}",
            category: 'avertissement',
            subject: $data['type'] === ClubSanction::TYPE_SUSPENSION
                ? "Suspension du club {$club->nom}"
                : "Restriction appliquée au club {$club->nom}",
            body: $data['type'] === ClubSanction::TYPE_SUSPENSION
                ? "Le club {$club->nom} fait l’objet d’une suspension {$durationText} par l’administration.\n\nMotif : {$sanction->reason}"
                : "Une restriction {$durationText} a été appliquée au club {$club->nom} concernant : {$capabilityLabels}.\n\nMotif : {$sanction->reason}",
        );

        $this->audit->record(
            actor: $actor,
            action: $data['type'] === ClubSanction::TYPE_SUSPENSION ? 'club.suspended' : 'club.restricted',
            targetType: 'club',
            targetId: (string) $clubId,
            targetLabel: $club->nom,
            metadata: [
                'sanction_id' => $sanction->id,
                'capabilities' => $sanction->capabilities,
                'expires_at' => $expiresAt?->toIso8601String(),
                'reason' => $sanction->reason,
            ],
            request: $request,
        );

        return response()->json([
            'message' => 'Mesure appliquée au club et bureau/parrain notifiés.',
            'data' => $sanction,
        ], 201);
    }

    public function revokeClubSanction(Request $request, ClubSanction $sanction): JsonResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($sanction->revoked_at === null) {
            $sanction->update([
                'revoked_at' => now(),
                'revoked_by' => $actor->id_utilisateur,
                'revoke_reason' => isset($data['reason']) ? trim($data['reason']) : null,
            ]);

<<<<<<< HEAD
            $clubSponsor = DbSchema::hasTable('club')
=======
            $clubSponsor = Schema::hasTable('club')
>>>>>>> 4d04360 (club workflow)
                ? DB::table('club')->where('id_club', $sanction->club_id)->value('id_utilisateur')
                : null;
            $leaders = $this->clubStakeholders($sanction->club_id, is_string($clubSponsor) ? $clubSponsor : null);
            $clubName = $sanction->club_name ?? "Club #{$sanction->club_id}";

            $this->communications->notifyUsers(
                sender: $actor,
                recipients: $leaders,
                audienceType: 'club',
                audienceTarget: (string) $sanction->club_id,
                audienceLabel: "Club : {$clubName}",
                category: 'officiel',
                subject: "Levée de mesure sur le club {$clubName}",
                body: "L’administration a levé la mesure précédemment appliquée au club {$clubName}. Ses activités normales peuvent reprendre.",
            );

            $this->audit->record(
                actor: $actor,
                action: 'club.sanction_revoked',
                targetType: 'club',
                targetId: (string) $sanction->club_id,
                targetLabel: $clubName,
                metadata: ['sanction_id' => $sanction->id, 'revoke_reason' => $sanction->revoke_reason],
                request: $request,
            );
        }

        return response()->json(['message' => 'Mesure sur le club levée avec succès.']);
    }

    public function messages(): JsonResponse
    {
        $messages = AdminMessage::query()
            ->with('sender:id_utilisateur,prenom,nom')
            ->withCount(['recipients as read_count' => fn (Builder $q) => $q->whereNotNull('read_at')])
            ->latest('id')
            ->limit(60)
            ->get()
            ->map(fn (AdminMessage $m) => [
                'id' => $m->id,
                'sender_name' => $m->sender_name,
                'author' => $m->sender ? trim($m->sender->prenom.' '.$m->sender->nom) : 'Administration',
                'audience_type' => $m->audience_type,
                'audience_label' => $m->audience_label,
                'category' => $m->category,
                'subject' => $m->subject,
                'body' => $m->body,
                'recipients_count' => $m->recipients_count,
                'read_count' => $m->read_count,
                'emailed_at' => $m->emailed_at?->toIso8601String(),
                'created_at' => $m->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $messages]);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'audience_type' => ['required', Rule::in(['user', 'club', 'role', 'all'])],
            'audience_target' => ['nullable', 'string', 'max:100', Rule::requiredIf(fn () => $request->input('audience_type') !== 'all')],
            'sender_name' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[\p{L}\p{N}\p{M} \'\x{2019}\x{2014}.-]+$/u'],
            'category' => ['required', Rule::in(AdminMessage::CATEGORIES)],
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'body' => ['required', 'string', 'min:5', 'max:5000'],
        ]);

        $result = $this->communications->send(
            sender: $request->user(),
            senderName: trim($data['sender_name']),
            audienceType: $data['audience_type'],
            audienceTarget: $data['audience_target'] ?? null,
            category: $data['category'],
            subject: trim($data['subject']),
            body: trim($data['body']),
        );

        $message = $result['message'];

        $this->audit->record(
            actor: $request->user(),
            action: 'communication.sent',
            targetType: $message->audience_type,
            targetId: $message->audience_target,
            targetLabel: $message->audience_label,
            metadata: [
                'message_id' => $message->id,
                'sender_name' => $message->sender_name,
                'subject' => $message->subject,
                'recipients_count' => $message->recipients_count,
            ],
            request: $request,
        );

        return response()->json([
            'message' => "Message déposé dans l’application et e-mail envoyé à {$message->recipients_count} destinataire".($message->recipients_count > 1 ? 's' : '').'.',
            'data' => [
                'id' => $message->id,
                'recipients_count' => $message->recipients_count,
                'emailed_at' => $message->emailed_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function publishAnnouncement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'body' => ['required', 'string', 'min:5', 'max:600'],
            'level' => ['required', Rule::in(SiteAnnouncement::LEVELS)],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $announcement = DB::transaction(function () use ($request, $data) {
            SiteAnnouncement::where('is_active', true)->update(['is_active' => false]);

            return SiteAnnouncement::create([
                'created_by' => $request->user()->id_utilisateur,
                'title' => trim($data['title']),
                'body' => trim($data['body']),
                'level' => $data['level'],
                'is_active' => true,
                'expires_at' => $data['expires_at'] ?? null,
            ]);
        });

        $this->audit->record(
            actor: $request->user(),
            action: 'announcement.published',
            targetType: 'announcement',
            targetId: (string) $announcement->id,
            targetLabel: $announcement->title,
            metadata: ['level' => $announcement->level, 'expires_at' => $announcement->expires_at?->toIso8601String()],
            request: $request,
        );

        return response()->json([
            'message' => 'Annonce officielle publiée sur la plateforme.',
            'data' => $announcement,
        ], 201);
    }

    public function clearAnnouncement(Request $request): JsonResponse
    {
        SiteAnnouncement::where('is_active', true)->update(['is_active' => false]);

        $this->audit->record(
            actor: $request->user(),
            action: 'announcement.cleared',
            request: $request,
        );

        return response()->json(['message' => 'Annonce officielle retirée.']);
    }

    public function auditLogs(): JsonResponse
    {
        $logs = AdminAuditLog::query()
            ->with('actor:id_utilisateur,prenom,nom')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (AdminAuditLog $log) => [
                'id' => $log->id,
                'actor' => $log->actor ? trim($log->actor->prenom.' '.$log->actor->nom) : 'Administration',
                'action' => $log->action,
                'target_type' => $log->target_type,
                'target_label' => $log->target_label,
                'metadata' => $log->metadata,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $logs]);
    }

    private function resolveExpiration(string $duration, ?string $custom): ?CarbonInterface
    {
        return match ($duration) {
            '24h' => now()->addHours(24),
            '72h' => now()->addHours(72),
            '7d' => now()->addDays(7),
            '30d' => now()->addDays(30),
            'custom' => $custom ? CarbonImmutable::parse($custom) : null,
            default => null,
        };
    }

    /**
     * Active bureau members + club sponsor who should receive institutional club sanction notices.
     *
     * @return Collection<int, User>
     */
    private function clubStakeholders(int $clubId, ?string $sponsorId): Collection
    {
        $ids = [];
        if ($sponsorId !== null && $sponsorId !== '') {
            $ids[] = $sponsorId;
        }

<<<<<<< HEAD
        if (DbSchema::hasTable('bureau') && DbSchema::hasTable('appartenir')) {
=======
        if (Schema::hasTable('bureau') && Schema::hasTable('appartenir')) {
>>>>>>> 4d04360 (club workflow)
            $bureauIds = DB::table('appartenir as ap')
                ->join('bureau as b', 'b.id_bureau', '=', 'ap.id_bureau')
                ->where('b.id_club', $clubId)
                ->where('b.statut_mandat', 'actif')
                ->pluck('ap.id_utilisateur')
                ->all();
            $ids = [...$ids, ...$bureauIds];
<<<<<<< HEAD
        } elseif (DbSchema::hasTable('adherer')) {
=======
        } elseif (Schema::hasTable('adherer')) {
>>>>>>> 4d04360 (club workflow)
            $ids = [...$ids, ...DB::table('adherer')->where('id_club', $clubId)->pluck('id_utilisateur')->all()];
        }

        return $ids === []
            ? new Collection
            : User::query()->whereIn('id_utilisateur', array_unique($ids))->get();
    }
}
