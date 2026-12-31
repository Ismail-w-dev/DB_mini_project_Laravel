<?php

namespace App\Http\Resources;

use App\Enums\SanctionCapability;
use App\Models\User;
use App\Models\UserSanction;
use App\Services\Chat\ChatAccess;
use App\Services\Clubs\MandatsEtudiant;
use App\Support\AdminRoles;
use App\Support\EmailChange;
use App\Support\EmailMask;
use App\Support\NameChangeCooldown;
use App\Support\Photos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $restrictions = $this->activeRestrictions()->flatMap(function (UserSanction $sanction) {
            return collect($sanction->capabilities ?? [])->map(fn (string $key) => [
                'key' => $key,
                'label' => SanctionCapability::tryFrom($key)?->label() ?? $key,
                'reason' => $sanction->reason,
                'expires_at' => $sanction->expires_at?->toIso8601String(),
                'permanent' => $sanction->expires_at === null,
            ]);
        })->unique('key')->values()->all();

        $isDemo = $this->isDemo();
        $isInstitutional = $this->isInstitutional();
        $canChangeEmail = ! $isInstitutional && ! $isDemo;

        // Demo accounts cannot change name or email, and institutional accounts cannot self-change email.
        // Fetch remaining persistent-cache keys in a single Cache::many() round-trip.
        $nameChangeAvailableAt = null;
        $pendingEmailChange = null;
        if (! $isDemo && ! $request->attributes->get('standby')) {
            $nameKey = NameChangeCooldown::key($this->resource);
            $emailKey = EmailChange::key($this->resource);
            $keys = $canChangeEmail ? [$nameKey, $emailKey] : [$nameKey];
            $cached = NameChangeCooldown::cache()->many($keys);

            $nameChangeAvailableAt = NameChangeCooldown::parseValue($cached[$nameKey] ?? null)?->toIso8601String();
            if ($canChangeEmail) {
                $pendingEmailChange = EmailChange::parsePending($cached[$emailKey] ?? null);
            }
        }

        return [
            'id' => $this->id_utilisateur,
            'prenom' => $this->prenom,
            'nom' => $this->nom,
            'email' => $this->email,
            'masked_email' => EmailMask::format($this->email),
            'email_verified' => $this->hasVerifiedEmail(),
            'tel' => $this->tel,
            'role' => $this->role,
            'admin_role' => AdminRoles::effectiveRole($this->resource),
            'admin_role_label' => AdminRoles::label($this->resource),
            'admin_permissions' => AdminRoles::permissions($this->resource),
            'can_review_club_requests' => AdminRoles::canDecideClubRequests($this->resource),
            'locale' => $this->locale,
            'photo' => Photos::urls([$this->id_utilisateur])[$this->id_utilisateur] ?? null,
            'is_administration' => $this->isAdministration(),
            'is_institutional' => $isInstitutional,
            'is_demo' => $isDemo,
            'can_change_email' => $canChangeEmail,
            'name_change_available_at' => $nameChangeAvailableAt,
            'pending_email_change' => $pendingEmailChange,
            'active_restrictions' => $restrictions,
            'unread_messages_count' => $this->receivedMessages()->whereNull('read_at')->count(),
            'unread_chat_count' => app(ChatAccess::class)->unreadConversationsCount($this->resource),
            'postes' => app(MandatsEtudiant::class)->de($this->resource),
            'created_at' => $this->created_at,
            'etudiant' => $this->role === User::ROLE_ETUDIANT
                ? $this->etudiant?->only(['apogee', 'niveau'])
                : null,
        ];
    }
}
