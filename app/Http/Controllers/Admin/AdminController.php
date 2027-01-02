<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SanctionCapability;
use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\AdminMessage;
use App\Models\AdminMessageAttachment;
use App\Models\ClubSanction;
use App\Models\SiteAnnouncement;
use App\Models\User;
use App\Models\UserSanction;
use App\Services\Administration\AuditService;
use App\Services\Administration\CommunicationService;
use App\Services\Clubs\ClubAccess;
use App\Services\Clubs\Succession;
use App\Services\Stockage\EspaceBase;
use App\Support\AccountRules;
use App\Support\AdminRoles;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Fonctions;
use App\Support\EmailMask;
use App\Support\MessageAttachments;
use App\Support\Niveaux;
use App\Support\Photos;
use App\Support\StudentIdentity;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function __construct(
        private CommunicationService $communications,
        private AuditService $audit,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $actor = $request->user();
        $announcement = SiteAnnouncement::query()->current()->latest('id')->first();
        $now = now();

        $kpiRow = DB::query()
            ->selectSub(User::query()->selectRaw('count(*)')->toBase(), 'users_total')
            ->selectSub(User::query()->whereNull('email_verified_at')->selectRaw('count(*)')->toBase(), 'users_unverified')
            ->selectSub(
                DB::table('user_sanctions')
                    ->where('type', UserSanction::TYPE_SUSPENSION)
                    ->whereNull('revoked_at')
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                    ->selectRaw('count(distinct user_id)'),
                'users_suspended',
            )
            ->selectSub(
                DB::table('user_sanctions')
                    ->where('type', UserSanction::TYPE_RESTRICTION)
                    ->whereNull('revoked_at')
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                    ->selectRaw('count(distinct user_id)'),
                'users_restricted',
            )
            ->selectSub(
                DB::table('club_sanctions')
                    ->whereNull('revoked_at')
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                    ->selectRaw('count(distinct club_id)'),
                'clubs_sanctioned',
            )
            ->selectSub(DB::table('admin_messages')->selectRaw('count(*)'), 'messages_sent')
            ->first();

        $clubRequestsPending = DbSchema::hasTable('club_creation_requests')
            ? DB::table('club_creation_requests')->where('statut', 'en_attente')->count()
            : 0;

        return response()->json([
            'kpis' => [
                'users_total' => (int) ($kpiRow->users_total ?? 0),
                'users_unverified' => (int) ($kpiRow->users_unverified ?? 0),
                'users_suspended' => (int) ($kpiRow->users_suspended ?? 0),
                'users_restricted' => (int) ($kpiRow->users_restricted ?? 0),
                'clubs_sanctioned' => (int) ($kpiRow->clubs_sanctioned ?? 0),
                'messages_sent' => (int) ($kpiRow->messages_sent ?? 0),
                'club_requests_pending' => $clubRequestsPending,
            ],
            'promotions' => AdminRoles::can($actor, 'roster') ? $this->promotions() : [],
            'stockage' => app(EspaceBase::class)->etat(),
            'admin_role' => AdminRoles::effectiveRole($actor),
            'admin_role_label' => AdminRoles::label($actor),
            'admin_permissions' => AdminRoles::permissions($actor),
            'sender_presets' => array_values(array_unique([
                ...(AdminRoles::label($actor) ? [AdminRoles::label($actor)] : []),
                ...AdminMessage::SENDER_PRESETS,
            ])),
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

    private function promotions(): Collection
    {
        if (! DbSchema::hasTable('student_roster') || ! DbSchema::hasTable('etudiant')) {
            return collect();
        }

        return DB::table('student_roster as sr')
            ->leftJoin('etudiant as e', 'e.apogee', '=', 'sr.apogee')
            ->leftJoin('users as u', fn ($join) => $join->on('u.id_utilisateur', '=', 'e.id_utilisateur')
                ->whereNotNull('u.email_verified_at')
                ->when(User::canArchive(), fn ($q) => $q->whereNull('u.archived_at')))
            ->groupBy('sr.niveau')
            ->selectRaw('sr.niveau, count(*) as total, count(u.id_utilisateur) as registered')
            ->get()
            ->map(fn (object $row) => ['niveau' => $row->niveau, 'total' => (int) $row->total, 'registered' => (int) $row->registered]);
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
                $like = '%'.addcslashes(Str::lower($q), '%_\\').'%';
                $builder->where(function (Builder $sub) use ($like) {
                    $sub->whereRaw('lower(prenom) like ?', [$like])
                        ->orWhereRaw('lower(nom) like ?', [$like])
                        ->orWhereRaw("lower(prenom || ' ' || nom) like ?", [$like])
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

        $actor = $request->user();
        $accounts = $query->get();
        $photos = AdminRoles::can($actor, 'user_profiles') ? Photos::urls($accounts->modelKeys()) : [];

        $users = $accounts->map(function (User $user) use ($actor, $photos) {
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
                'photo' => $photos[$user->id_utilisateur] ?? null,
                'can_edit_profile' => AdminRoles::canEditProfile($actor, $user),
                'role' => $user->role,
                'admin_role' => AdminRoles::effectiveRole($user),
                'admin_role_label' => AdminRoles::label($user),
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
        abort_unless($target !== null, 404, __('Utilisateur introuvable.'));

        if ($target->id_utilisateur === $actor->id_utilisateur || $target->isAdministration()) {
            throw ValidationException::withMessages([
                'user' => __('Un compte administrateur ne peut pas être suspendu ou restreint.'),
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

        $suspension = $data['type'] === UserSanction::TYPE_SUSPENSION;

        $this->communications->notifyUsers(
            sender: $actor,
            recipients: new Collection([$target]),
            audienceType: 'user',
            audienceTarget: $target->id_utilisateur,
            audienceLabel: trim($target->prenom.' '.$target->nom),
            category: 'avertissement',
            subject: fn () => $suspension
                ? __('Suspension de votre compte ENSET')
                : __('Restriction appliquée à votre compte ENSET'),
            body: fn () => $suspension
                ? __("Votre compte a fait l’objet d’une suspension :duree.\n\nMotif : :motif\n\nPour toute réclamation, veuillez vous adresser à l’administration de l’ENSET Mohammedia.", [
                    'duree' => $this->durationText($expiresAt),
                    'motif' => $sanction->reason,
                ])
                : __("Une restriction :duree a été appliquée à votre compte pour les actions suivantes : :actions.\n\nMotif : :motif", [
                    'duree' => $this->durationText($expiresAt),
                    'actions' => $this->capabilityLabels($sanction->capabilities),
                    'motif' => $sanction->reason,
                ]),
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
                ? __('Compte suspendu et notification envoyée à l’utilisateur.')
                : __('Restriction appliquée et notification envoyée à l’utilisateur.'),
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
                $this->communications->notifyUsers(
                    sender: $actor,
                    recipients: new Collection([$target]),
                    audienceType: 'user',
                    audienceTarget: $target->id_utilisateur,
                    audienceLabel: trim($target->prenom.' '.$target->nom),
                    category: 'officiel',
                    subject: fn () => __('Levée de mesure sur votre compte ENSET'),
                    body: fn () => __('La mesure précédemment appliquée à votre compte a été levée par l’administration. Votre accès complet est rétabli.')
                        .($sanction->revoke_reason ? "\n\n".__('Note : :note', ['note' => $sanction->revoke_reason]) : ''),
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

        return response()->json(['message' => __('Mesure levée et utilisateur notifié.')]);
    }

    public function verifyUserEmail(Request $request, string $id): JsonResponse
    {
        $actor = $request->user();
        $target = Str::isUuid($id) ? User::find($id) : null;
        abort_unless($target !== null, 404, __('Utilisateur introuvable.'));

        if (! $target->hasVerifiedEmail()) {
            $target->markEmailAsVerified();

            $this->communications->notifyUsers(
                sender: $actor,
                recipients: new Collection([$target]),
                audienceType: 'user',
                audienceTarget: $target->id_utilisateur,
                audienceLabel: trim($target->prenom.' '.$target->nom),
                category: 'officiel',
                subject: fn () => __('Confirmation administrative de votre compte'),
                body: fn () => __('Votre adresse e-mail a été confirmée manuellement par l’administration de l’ENSET Mohammedia. Vous pouvez désormais accéder à l’ensemble de la plateforme.'),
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

        return response()->json(['message' => __('Adresse e-mail confirmée avec succès.')]);
    }

    public function forceUserPasswordReset(Request $request, string $id): JsonResponse
    {
        $actor = $request->user();
        $target = Str::isUuid($id) ? User::find($id) : null;
        abort_unless($target !== null, 404, __('Utilisateur introuvable.'));

        if ($target->isDemo()) {
            throw ValidationException::withMessages(['user' => __('auth.demo_account')]);
        }

        // The broker silently drops a second link within auth.passwords.users.throttle seconds,
        // so check first: otherwise the admin would be told a link was sent when none was.
        if (Password::broker()->getRepository()->recentlyCreatedToken($target)) {
            throw ValidationException::withMessages([
                'user' => __('Un lien de réinitialisation vient déjà d’être envoyé à cet utilisateur. Réessayez dans :secondes secondes.', [
                    'secondes' => config('auth.passwords.users.throttle'),
                ]),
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
            'message' => __('Un lien de réinitialisation (valable :minutes min) a été envoyé à l’utilisateur.', ['minutes' => config('auth.passwords.users.expire')]),
        ]);
    }

    /** Only the submitted fields change. A null photo removes it. */
    public function updateUserProfile(Request $request, string $id, ClubAccess $clubAccess): JsonResponse
    {
        $actor = $request->user();
        $target = Str::isUuid($id) ? User::find($id) : null;
        abort_unless($target !== null, 404, __('Utilisateur introuvable.'));
        abort_if($target->isDemo(), 403, __('auth.demo_account'));
        abort_unless(AdminRoles::canEditProfile($actor, $target), 403, $target->is($actor)
            ? __('Modifiez votre propre compte depuis « Mon espace ».')
            : __('Seul le directeur peut modifier un compte de l’administration.'));

        $data = $request->validate([
            'prenom' => ['sometimes', ...AccountRules::personName()],
            'nom' => ['sometimes', ...AccountRules::personName()],
            'tel' => ['sometimes', ...AccountRules::phone()],
            'niveau' => ['sometimes', 'required', 'string', Rule::in(Niveaux::ALL)],
            'photo' => ['sometimes', 'nullable', 'string', 'max:210000'],
        ], attributes: ['photo' => __('photo')]);

        $changesPhoto = array_key_exists('photo', $data);
        abort_if($changesPhoto && ! DbSchema::hasTable('user_photos'), 503, __('Les photos ne sont pas encore activées.'));

        foreach (['prenom', 'nom'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = StudentIdentity::formatName($data[$field]);
            }
        }

        $before = $target->only(['prenom', 'nom', 'tel']);
        if (isset($data['niveau'])) {
            if ($target->role !== User::ROLE_ETUDIANT) {
                throw ValidationException::withMessages(['niveau' => __('Seul le niveau d’un étudiant peut être modifié.')]);
            }
            $before['niveau'] = $this->checkNiveau($target, $data['niveau'], $clubAccess);
        }

        DB::transaction(function () use ($request, $actor, $target, $data, $changesPhoto, $before): void {
            $target->update(Arr::only($data, ['prenom', 'nom', 'tel']));
            $changes = Arr::only($target->getChanges(), ['prenom', 'nom', 'tel']);
            if (isset($data['niveau']) && $data['niveau'] !== $before['niveau']) {
                DB::table('etudiant')->where('id_utilisateur', $target->id_utilisateur)->update(['niveau' => $data['niveau']]);
                $changes['niveau'] = $data['niveau'];
            }

            // The roster keeps its own copy of the name and level: without this it would show the old ones.
            $roster = Arr::only($changes, ['prenom', 'nom', 'niveau']);
            if ($roster !== [] && $target->role === User::ROLE_ETUDIANT && DbSchema::hasColumn('student_roster', 'prenom')) {
                DB::table('student_roster')
                    ->where('email', Str::lower($target->email))
                    ->update([...$roster, 'updated_at' => now()]);
            }

            $photo = null;
            if ($changesPhoto && $data['photo'] !== null) {
                if (! Photos::enregistrer($target->getKey(), $data['photo'])) {
                    throw ValidationException::withMessages(['photo' => __('Choisissez une image valide.')]);
                }
                $photo = 'updated';
            } elseif ($changesPhoto && Photos::retirer($target->getKey())) {
                $photo = 'removed';
            }

            if ($changes === [] && $photo === null) {
                return;
            }

            $this->audit->record(
                actor: $actor,
                action: 'user.profile_updated',
                targetType: 'user',
                targetId: $target->id_utilisateur,
                targetLabel: trim($target->prenom.' '.$target->nom),
                metadata: array_filter([
                    'from' => array_intersect_key($before, $changes),
                    'to' => $changes,
                    'photo' => $photo,
                ]),
                request: $request,
            );
        });

        return response()->json(['message' => __('Informations du compte mises à jour.')]);
    }

    public function updateUserNiveau(Request $request, string $id, ClubAccess $clubAccess): JsonResponse
    {
        $actor = $request->user();
        $target = Str::isUuid($id) ? User::find($id) : null;
        abort_unless($target !== null, 404, __('Utilisateur introuvable.'));

        if ($target->role !== User::ROLE_ETUDIANT) {
            throw ValidationException::withMessages([
                'user' => __('Seul le niveau d’un étudiant peut être modifié.'),
            ]);
        }

        $data = $request->validate([
            'niveau' => ['required', 'string', Rule::in(Niveaux::ALL)],
        ]);

        $newNiveau = $data['niveau'];

        $oldNiveau = $this->checkNiveau($target, $newNiveau, $clubAccess);

        DB::table('etudiant')->where('id_utilisateur', $target->id_utilisateur)->update(['niveau' => $newNiveau]);

        if (DbSchema::hasTable('student_roster')) {
            DB::table('student_roster')
                ->where('email', Str::lower($target->email))
                ->update(['niveau' => $newNiveau, 'updated_at' => now()]);
        }

        $this->audit->record(
            actor: $actor,
            action: 'user.niveau_updated',
            targetType: 'user',
            targetId: $target->id_utilisateur,
            targetLabel: trim($target->prenom.' '.$target->nom),
            metadata: ['from' => $oldNiveau, 'to' => $newNiveau],
            request: $request,
        );

        return response()->json([
            'message' => __('Niveau étudiant mis à jour.'),
            'niveau' => $newNiveau,
        ]);
    }

    /** Applies the bureau and presidency rules to a level change, and returns the current level. */
    private function checkNiveau(User $target, string $newNiveau, ClubAccess $clubAccess): ?string
    {
        if (Niveaux::isFinalYear($newNiveau)) {
            $activeBureaux = [];

            if (DbSchema::hasTable('bureau') && DbSchema::hasTable('appartenir') && DbSchema::hasTable('club')) {
                $clubNames = $clubAccess->currentBureau(DB::table('bureau as b'))
                    ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
                    ->join('club as c', 'c.id_club', '=', 'b.id_club')
                    ->where('ap.id_utilisateur', $target->id_utilisateur)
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
                    ->where('co.id_utilisateur', $target->id_utilisateur)
                    ->where('a.annee_universitaire', $currentYear)
                    ->exists();
                if ($inAde) {
                    $activeBureaux[] = "ADE {$currentYear}";
                }
            }

            if ($activeBureaux !== []) {
                throw ValidationException::withMessages([
                    'niveau' => __('Cet étudiant siège actuellement dans un bureau actif (:bureaux) : retirez-le d’abord du bureau avant de le passer en dernière année.', [
                        'bureaux' => implode(', ', $activeBureaux),
                    ]),
                ]);
            }
        }

        if (! Niveaux::eligibleForPresident($newNiveau)) {
            $presided = DbSchema::hasTable('bureau') && DbSchema::hasTable('appartenir') && $clubAccess->currentBureau(DB::table('bureau as b'))
                ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
                ->where('ap.id_utilisateur', $target->id_utilisateur)
                ->pluck('ap.fonction')
                ->contains(fn (?string $fonction): bool => Fonctions::estPresident($fonction));
            $presidesAde = DbSchema::hasTable('ade') && DbSchema::hasTable('composer') && DB::table('composer as co')
                ->join('ade as a', 'a.id_ade', '=', 'co.id_ade')
                ->where('a.annee_universitaire', AnneeUniversitaire::current()->label())
                ->where('co.id_utilisateur', $target->id_utilisateur)
                ->pluck('co.poste')
                ->contains(fn (?string $poste): bool => Fonctions::estPresident($poste));
            if ($presided || $presidesAde) {
                throw ValidationException::withMessages(['niveau' => __('Cet étudiant est président et doit rester en 2e année du cycle d’ingénieur. Retirez-le d’abord du bureau.')]);
            }
        }

        $oldNiveau = DB::table('etudiant')->where('id_utilisateur', $target->id_utilisateur)->value('niveau');
        if (! DB::table('etudiant')->where('id_utilisateur', $target->id_utilisateur)->exists()) {
            throw ValidationException::withMessages([
                'niveau' => __('Fiche étudiant introuvable.'),
            ]);
        }

        return $oldNiveau;
    }

    public function clubs(): JsonResponse
    {
        if (! DbSchema::hasTable('club')) {
            return response()->json(['data' => []]);
        }

        $activeSanctions = ClubSanction::active()->latest('id')->get()->groupBy('club_id');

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

        $sponsors = DbSchema::hasTable('marrain_parrain')
            ? DB::table('marrain_parrain as m')
                ->join('users as u', 'u.id_utilisateur', '=', 'm.id_utilisateur')
                ->where('u.role', User::ROLE_MARRAIN_PARRAIN)
                ->orderBy('u.nom')
                ->orderBy('u.prenom')
                ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'm.departement'])
            : collect();

        return response()->json([
            'data' => $clubs,
            'sponsors' => $sponsors,
        ]);
    }

    public function sanctionClub(Request $request, int $clubId): JsonResponse
    {
        $actor = $request->user();
        $club = DbSchema::hasTable('club')
            ? DB::table('club')->where('id_club', $clubId)->first(['id_club', 'nom', 'id_utilisateur'])
            : null;
        abort_unless($club !== null, 404, __('Club introuvable.'));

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
        $suspension = $data['type'] === ClubSanction::TYPE_SUSPENSION;

        $this->communications->notifyUsers(
            sender: $actor,
            recipients: $leaders,
            audienceType: 'club',
            audienceTarget: (string) $clubId,
            audienceLabel: fn () => __('Club : :nom', ['nom' => $club->nom]),
            category: 'avertissement',
            subject: fn () => $suspension
                ? __('Suspension du club :nom', ['nom' => $club->nom])
                : __('Restriction appliquée au club :nom', ['nom' => $club->nom]),
            body: fn () => $suspension
                ? __("Le club :nom fait l’objet d’une suspension :duree par l’administration.\n\nMotif : :motif", [
                    'nom' => $club->nom,
                    'duree' => $this->durationText($expiresAt),
                    'motif' => $sanction->reason,
                ])
                : __("Une restriction :duree a été appliquée au club :nom concernant : :actions.\n\nMotif : :motif", [
                    'nom' => $club->nom,
                    'duree' => $this->durationText($expiresAt),
                    'actions' => $this->capabilityLabels($sanction->capabilities),
                    'motif' => $sanction->reason,
                ]),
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
            'message' => __('Mesure appliquée au club et bureau/parrain notifiés.'),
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

            $clubSponsor = DbSchema::hasTable('club')
                ? DB::table('club')->where('id_club', $sanction->club_id)->value('id_utilisateur')
                : null;
            $leaders = $this->clubStakeholders($sanction->club_id, is_string($clubSponsor) ? $clubSponsor : null);
            $clubName = $sanction->club_name ?? "Club #{$sanction->club_id}";

            $this->communications->notifyUsers(
                sender: $actor,
                recipients: $leaders,
                audienceType: 'club',
                audienceTarget: (string) $sanction->club_id,
                audienceLabel: fn () => __('Club : :nom', ['nom' => $clubName]),
                category: 'officiel',
                subject: fn () => __('Levée de mesure sur le club :nom', ['nom' => $clubName]),
                body: fn () => __('L’administration a levé la mesure précédemment appliquée au club :nom. Ses activités normales peuvent reprendre.', ['nom' => $clubName]),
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

        return response()->json(['message' => __('Mesure sur le club levée avec succès.')]);
    }

    public function messages(): JsonResponse
    {
        $with = ['sender:id_utilisateur,prenom,nom'];
        if (DbSchema::hasTable('admin_message_attachments')) {
            $with[] = 'attachments:id,message_id,original_name,mime_type,size,is_image';
        }

        $messages = AdminMessage::query()
            ->with($with)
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
                'attachments' => $m->relationLoaded('attachments')
                    ? $m->attachments
                        ->map(fn (AdminMessageAttachment $att) => MessageAttachments::present($att, '/api/messages/attachments'))
                        ->values()
                        ->all()
                    : [],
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
            'attachments' => ['nullable', 'array', 'max:'.MessageAttachments::MAX_FILES],
            'attachments.*' => ['file', 'max:'.MessageAttachments::MAX_FILE_KB],
        ]);

        $rawFiles = $request->file('attachments');
        $attachments = is_array($rawFiles)
            ? MessageAttachments::validateFiles($rawFiles, 'attachments')
            : [];

        if ($attachments !== []) {
            abort_unless(DbSchema::hasTable('admin_message_attachments'), 503, __('Les pièces jointes ne sont pas encore activées.'));
        }

        $result = $this->communications->send(
            sender: $request->user(),
            senderName: trim($data['sender_name']),
            audienceType: $data['audience_type'],
            audienceTarget: $data['audience_target'] ?? null,
            category: $data['category'],
            subject: trim($data['subject']),
            body: trim($data['body']),
            attachments: $attachments,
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
                'attachments_count' => count($attachments),
            ],
            request: $request,
        );

        return response()->json([
            'message' => trans_choice('{1} Message déposé dans l’application et e-mail envoyé à :count destinataire.|[2,*] Message déposé dans l’application et e-mail envoyé à :count destinataires.', $message->recipients_count),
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
            'message' => __('Annonce officielle publiée sur la plateforme.'),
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

        return response()->json(['message' => __('Annonce officielle retirée.')]);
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

        if (DbSchema::hasTable('bureau') && DbSchema::hasTable('appartenir')) {
            $bureauIds = DB::table('appartenir as ap')
                ->join('bureau as b', 'b.id_bureau', '=', 'ap.id_bureau')
                ->where('b.id_club', $clubId)
                ->where('b.statut_mandat', 'actif')
                ->pluck('ap.id_utilisateur')
                ->all();
            $ids = [...$ids, ...$bureauIds, ...array_column(app(Succession::class)->enCharge([$clubId]), 'user_id')];
        } elseif (DbSchema::hasTable('adherer')) {
            $ids = [...$ids, ...DB::table('adherer')->where('id_club', $clubId)->pluck('id_utilisateur')->all()];
        }

        return $ids === []
            ? new Collection
            : User::query()->whereIn('id_utilisateur', array_unique($ids))->get();
    }

    private function durationText(?CarbonInterface $expiresAt): string
    {
        return $expiresAt
            ? __('temporaire jusqu’au :date', ['date' => $expiresAt->format(__('d/m/Y à H:i'))])
            : __('permanente');
    }

    /**
     * @param  list<string>|null  $capabilities
     */
    private function capabilityLabels(?array $capabilities): string
    {
        return collect($capabilities ?? [])
            ->map(fn (string $key) => SanctionCapability::tryFrom($key)?->label() ?? $key)
            ->implode(', ');
    }
}
