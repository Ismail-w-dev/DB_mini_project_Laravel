<?php

namespace App\Services\Administration;

use App\Models\AdminMessage;
use App\Models\AdminMessageAttachment;
use App\Models\AdminMessageRecipient;
use App\Models\User;
use App\Notifications\AdminCommunicationMail;
use App\Support\DbSchema;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Validation\ValidationException;

/**
 * Unified dual-channel institutional messaging:
 * every email sent automatically creates an in-app message, and every in-app message automatically triggers an email,
 * except announcements to every student, which stay in the app.
 */
class CommunicationService
{
    use Localizable;

    /**
     * @param  list<array{original_name: string, mime_type: string, size: int, is_image: bool, content: string}>  $attachments
     * @return array{message: AdminMessage, recipients: Collection<int, User>}
     */
    public function send(
        User $sender,
        string $senderName,
        string $audienceType,
        ?string $audienceTarget,
        string $category,
        string $subject,
        string $body,
        array $attachments = [],
    ): array {
        [$recipients, $audienceLabel] = $this->resolveAudience($audienceType, $audienceTarget);

        if ($recipients->isEmpty()) {
            throw ValidationException::withMessages([
                'audience_target' => __('Aucun destinataire trouvé pour cette sélection.'),
            ]);
        }

        return $this->dispatchCoupled(
            sender: $sender,
            senderName: $senderName,
            audienceType: $audienceType,
            audienceTarget: $audienceTarget,
            audienceLabel: $audienceLabel,
            category: $category,
            subject: $subject,
            body: $body,
            recipients: $recipients,
            attachments: $attachments,
        );
    }

    /**
     * Sends a coupled institutional notification (in-app + email) to an explicit list of users
     * (e.g., when a user or club sanction is issued or lifted).
     *
     * @param  Collection<int, User>  $recipients
     */
    public function notifyUsers(
        User $sender,
        Collection $recipients,
        string $audienceType,
        ?string $audienceTarget,
        string|Closure $audienceLabel,
        string $category,
        string|Closure $subject,
        string|Closure $body,
        string $senderName = 'Administration — ENSET Mohammedia',
        bool $email = true,
    ): ?AdminMessage {
        $unique = $recipients->unique('id_utilisateur')->values();
        if ($unique->isEmpty()) {
            return null;
        }

        $message = null;
        foreach ($unique->groupBy(fn (User $user) => $user->preferredLocale()) as $locale => $group) {
            $message = $this->withLocale($locale, fn () => $this->dispatchCoupled(
                sender: $sender,
                senderName: __($senderName),
                audienceType: $audienceType,
                audienceTarget: $audienceTarget,
                audienceLabel: value($audienceLabel),
                category: $category,
                subject: Str::limit(value($subject), 177),
                body: value($body),
                recipients: $group,
                email: $email,
            )['message']);
        }

        return $message;
    }

    /**
     * @param  Collection<int, User>  $recipients
     * @param  list<array{original_name: string, mime_type: string, size: int, is_image: bool, content: string}>  $attachments
     * @return array{message: AdminMessage, recipients: Collection<int, User>}
     */
    private function dispatchCoupled(
        User $sender,
        string $senderName,
        string $audienceType,
        ?string $audienceTarget,
        string $audienceLabel,
        string $category,
        string $subject,
        string $body,
        Collection $recipients,
        array $attachments = [],
        bool $email = true,
    ): array {
        $now = now();
        $emailedAt = $email ? $now : null;

        $message = DB::transaction(function () use (
            $sender, $senderName, $audienceType, $audienceTarget, $audienceLabel, $category, $subject, $body, $recipients, $attachments, $now, $emailedAt
        ) {
            $message = AdminMessage::create([
                'sender_id' => $sender->id_utilisateur,
                'sender_name' => $senderName,
                'audience_type' => $audienceType,
                'audience_target' => $audienceTarget,
                'audience_label' => $audienceLabel,
                'category' => $category,
                'subject' => $subject,
                'body' => $body,
                'recipients_count' => $recipients->count(),
                'emailed_at' => $emailedAt,
            ]);

            foreach ($attachments as $item) {
                AdminMessageAttachment::create([
                    'message_id' => $message->id,
                    ...$item,
                    'created_at' => $now,
                ]);
            }

            $rows = $recipients->map(fn (User $recipient) => [
                'message_id' => $message->id,
                'recipient_id' => $recipient->id_utilisateur,
                'read_at' => null,
                'emailed_at' => $emailedAt,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            foreach (array_chunk($rows, 200) as $chunk) {
                AdminMessageRecipient::insert($chunk);
            }

            return $message;
        });

        if (! $email) {
            return ['message' => $message, 'recipients' => $recipients];
        }

        // Automatically pair every in-app message with an institutional email (deferred so SMTP cannot block the UI).
        defer(function () use ($recipients, $senderName, $category, $subject, $body, $attachments) {
            foreach ($recipients as $recipient) {
                if (User::isDemoEmail($recipient->email)) {
                    continue;
                }
                $recipient->notify(new AdminCommunicationMail(
                    recipientFirstName: $recipient->prenom,
                    senderName: $senderName,
                    category: $category,
                    subject: $subject,
                    body: $body,
                    attachments: $attachments,
                ));
            }
        });

        return ['message' => $message, 'recipients' => $recipients];
    }

    /**
     * @return array{0: Collection<int, User>, 1: string}
     */
    private function resolveAudience(string $type, ?string $target): array
    {
        return match ($type) {
            'all' => [
                User::query()->orderBy('nom')->get(),
                __('Tous les utilisateurs de la plateforme'),
            ],
            'role' => [
                User::query()->where('role', (string) $target)->orderBy('nom')->get(),
                __('Rôle : :role', ['role' => $this->roleLabel((string) $target)]),
            ],
            'club' => $this->resolveClubMembers((int) $target),
            'user' => $this->resolveSingleUser((string) $target),
            default => [new Collection, 'Inconnu'],
        };
    }

    /**
     * @return array{0: Collection<int, User>, 1: string}
     */
    private function resolveSingleUser(string $userId): array
    {
        $user = User::find($userId);
        if (! $user) {
            return [new Collection, 'Utilisateur'];
        }

        return [new Collection([$user]), trim($user->prenom.' '.$user->nom)];
    }

    /**
     * @return array{0: Collection<int, User>, 1: string}
     */
    private function resolveClubMembers(int $clubId): array
    {
        if (! DbSchema::hasTable('club')) {
            return [new Collection, "Club #{$clubId}"];
        }

        $club = DB::table('club')->where('id_club', $clubId)->first(['id_club', 'nom', 'id_utilisateur']);
        if (! $club) {
            return [new Collection, "Club #{$clubId}"];
        }

        $memberIds = DbSchema::hasTable('adherer')
            ? DB::table('adherer')->where('id_club', $clubId)->pluck('id_utilisateur')->all()
            : [];

        if (! empty($club->id_utilisateur)) {
            $memberIds[] = $club->id_utilisateur;
        }

        $users = $memberIds === []
            ? new Collection
            : User::query()->whereIn('id_utilisateur', array_unique($memberIds))->orderBy('nom')->get();

        return [$users, __('Club : :nom', ['nom' => $club->nom])];
    }

    private function roleLabel(string $role): string
    {
        return match ($role) {
            User::ROLE_ETUDIANT => __('Étudiants'),
            User::ROLE_MARRAIN_PARRAIN => __('Marraines et parrains'),
            User::ROLE_RESPONSABLE => __('Responsables Vie Estudiantine'),
            User::ROLE_ADMINISTRATION => __('Administration'),
            default => $role,
        };
    }
}
