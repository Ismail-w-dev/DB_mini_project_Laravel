<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Chat\ChatAccess;
use App\Support\DbSchema;
use App\Support\Photos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    private const MAX_CONVERSATIONS = 100;

    private const MAX_MESSAGES = 100;

    public function __construct(private ChatAccess $access) {}

    public function contacts(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = Str::lower(trim((string) $request->query('q', '')));

        $contacts = [];

        // Non-admin users always see a single anonymous "Administration" contact — never individual admin names.
        if (! $user->isAdministration()) {
            $adminLabel = __('Administration');
            $matchesAdmin = $q === ''
                || Str::contains(Str::lower($adminLabel), $q)
                || Str::contains('administration', $q)
                || Str::contains('enset', $q);

            if ($matchesAdmin) {
                $contacts[] = [
                    'type' => 'administration',
                    'id' => 'administration',
                    'name' => $adminLabel,
                    'role' => User::ROLE_ADMINISTRATION,
                    'subtitle' => __('ENSET Mohammedia'),
                    'photo' => null,
                ];
            }
        }

        ['query' => $query, 'clubLabels' => $clubLabels] = $this->access->allowedUserContacts($user);

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function (Builder $sub) use ($like) {
                $sub->whereRaw("lower(prenom || ' ' || nom) like ?", [$like])
                    ->orWhereRaw('lower(nom) like ?', [$like])
                    ->orWhereRaw('lower(prenom) like ?', [$like])
                    ->orWhereRaw('lower(email) like ?', [$like]);
            });
        }

        $rows = $query
            ->orderByRaw("case when role = ? then 0 when role = ? then 1 else 2 end", [
                User::ROLE_RESPONSABLE,
                User::ROLE_MARRAIN_PARRAIN,
            ])
            ->orderBy('nom')
            ->orderBy('prenom')
            ->limit(30)
            ->get(['id_utilisateur', 'prenom', 'nom', 'role']);

        $photos = Photos::urls($rows->pluck('id_utilisateur')->all());

        // Sort paired club contacts (my sponsor / my sponsored club's presidents) right after Administration.
        $sorted = $rows->sortBy(fn (User $target) => [
            isset($clubLabels[$target->id_utilisateur]) ? 0 : 1,
            $target->role === User::ROLE_RESPONSABLE ? 0 : 1,
            Str::lower($target->nom.' '.$target->prenom),
        ])->values();

        foreach ($sorted as $target) {
            $clubs = $clubLabels[$target->id_utilisateur] ?? [];
            $contacts[] = [
                'type' => 'user',
                'id' => $target->id_utilisateur,
                'name' => trim($target->prenom.' '.$target->nom),
                'prenom' => $target->prenom,
                'nom' => $target->nom,
                'role' => $target->role,
                'subtitle' => $this->subtitleFor($target, $clubs),
                'photo' => $photos[$target->id_utilisateur] ?? null,
            ];
        }

        return response()->json(['data' => $contacts]);
    }

    public function conversations(Request $request): JsonResponse
    {
        if (! DbSchema::hasTable('chat_conversations')) {
            return response()->json(['data' => [], 'unread_count' => 0]);
        }

        $user = $request->user();
        $isAdmin = $user->isAdministration();

        $query = ChatConversation::query()
            ->with(['userOne:id_utilisateur,prenom,nom,role', 'userTwo:id_utilisateur,prenom,nom,role', 'latestMessage']);

        if ($isAdmin) {
            $query->where('kind', ChatConversation::KIND_ADMINISTRATION);
        } else {
            $id = $user->id_utilisateur;
            $query->where(function (Builder $q) use ($id) {
                $q->where('user_one_id', $id)
                    ->orWhere(fn (Builder $b) => $b
                        ->where('kind', ChatConversation::KIND_DIRECT)
                        ->where('user_two_id', $id));
            });
        }

        $rows = $query
            ->orderByRaw('coalesce(last_message_at, updated_at) desc')
            ->orderByDesc('id')
            ->limit(self::MAX_CONVERSATIONS)
            ->get();

        $otherIds = [];
        foreach ($rows as $conv) {
            $other = $this->counterpartUser($user, $conv);
            if ($other !== null) {
                $otherIds[] = $other->id_utilisateur;
            }
        }
        $photos = $otherIds !== [] ? Photos::urls($otherIds) : [];

        $items = $rows->map(fn (ChatConversation $conv) => $this->presentConversation($user, $conv, $photos))->values();
        $unread = $items->where('unread', true)->count();

        return response()->json([
            'data' => $items,
            'unread_count' => $unread,
        ]);
    }

    public function open(Request $request): JsonResponse
    {
        abort_unless(DbSchema::hasTable('chat_conversations'), 503, __('La discussion n’est pas encore activée.'));

        $user = $request->user();
        $data = $request->validate([
            'target_type' => ['required', 'in:administration,user'],
            'target_id' => ['required_if:target_type,user', 'nullable', 'uuid'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);

        $kind = ChatConversation::KIND_DIRECT;
        $userOneId = $user->id_utilisateur;
        $userTwoId = null;
        $pairKey = '';

        if ($data['target_type'] === 'administration') {
            abort_if($user->isAdministration(), 422, __('Sélectionnez un utilisateur à contacter.'));
            $kind = ChatConversation::KIND_ADMINISTRATION;
            $userOneId = $user->id_utilisateur;
            $userTwoId = null;
            $pairKey = ChatConversation::adminPairKey($user->id_utilisateur);
        } else {
            $target = User::find($data['target_id']);
            abort_if($target === null, 404, __('Utilisateur introuvable.'));
            abort_unless($this->access->canContactUser($user, $target), 403, __('Vous ne pouvez pas contacter cet utilisateur.'));

            if ($user->isAdministration()) {
                $kind = ChatConversation::KIND_ADMINISTRATION;
                $userOneId = $target->id_utilisateur;
                $userTwoId = null;
                $pairKey = ChatConversation::adminPairKey($target->id_utilisateur);
            } else {
                $kind = ChatConversation::KIND_DIRECT;
                if (strcmp($user->id_utilisateur, $target->id_utilisateur) <= 0) {
                    $userOneId = $user->id_utilisateur;
                    $userTwoId = $target->id_utilisateur;
                } else {
                    $userOneId = $target->id_utilisateur;
                    $userTwoId = $user->id_utilisateur;
                }
                $pairKey = ChatConversation::directPairKey($user->id_utilisateur, $target->id_utilisateur);
            }
        }

        $body = isset($data['body']) ? trim((string) $data['body']) : '';

        [$conversation, $created] = DB::transaction(function () use ($kind, $pairKey, $userOneId, $userTwoId, $user, $body) {
            $conversation = ChatConversation::query()->where('pair_key', $pairKey)->first();
            $created = false;

            if ($conversation === null) {
                try {
                    $conversation = ChatConversation::create([
                        'kind' => $kind,
                        'pair_key' => $pairKey,
                        'user_one_id' => $userOneId,
                        'user_two_id' => $userTwoId,
                    ]);
                    $created = true;
                } catch (QueryException) {
                    $conversation = ChatConversation::query()->where('pair_key', $pairKey)->firstOrFail();
                }
            }

            if ($body !== '') {
                $this->storeMessage($conversation, $user, $body);
            }

            return [$conversation->fresh(['userOne:id_utilisateur,prenom,nom,role', 'userTwo:id_utilisateur,prenom,nom,role', 'latestMessage']), $created];
        });

        $other = $this->counterpartUser($user, $conversation);
        $photos = $other !== null ? Photos::urls([$other->id_utilisateur]) : [];

        return response()->json([
            'conversation' => $this->presentConversation($user, $conversation, $photos),
            'unread_count' => $this->access->unreadConversationsCount($user),
        ], $created ? 201 : 200);
    }

    public function messages(Request $request, int $id): JsonResponse
    {
        abort_unless(DbSchema::hasTable('chat_conversations'), 503, __('La discussion n’est pas encore activée.'));

        $user = $request->user();
        $conversation = ChatConversation::query()
            ->with(['userOne:id_utilisateur,prenom,nom,role', 'userTwo:id_utilisateur,prenom,nom,role', 'latestMessage'])
            ->find($id);

        abort_if($conversation === null, 404, __('Discussion introuvable.'));
        abort_unless($this->access->canAccessConversation($user, $conversation), 403, __('Accès refusé à cette discussion.'));

        $messages = ChatMessage::query()
            ->with('sender:id_utilisateur,prenom,nom,role')
            ->where('conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->limit(self::MAX_MESSAGES)
            ->get()
            ->reverse()
            ->values();

        if ($conversation->last_message_id !== null) {
            $column = $this->readColumnFor($user, $conversation);
            if (($conversation->{$column} ?? 0) < $conversation->last_message_id) {
                $conversation->forceFill([$column => $conversation->last_message_id])->save();
            }
        }

        $other = $this->counterpartUser($user, $conversation);
        $photos = $other !== null ? Photos::urls([$other->id_utilisateur]) : [];

        return response()->json([
            'conversation' => $this->presentConversation($user, $conversation, $photos),
            'can_reply' => $this->access->canReplyToConversation($user, $conversation),
            'messages' => $messages->map(fn (ChatMessage $msg) => $this->presentMessage($user, $msg))->values(),
            'unread_count' => $this->access->unreadConversationsCount($user),
        ]);
    }

    public function send(Request $request, int $id): JsonResponse
    {
        abort_unless(DbSchema::hasTable('chat_conversations'), 503, __('La discussion n’est pas encore activée.'));

        $user = $request->user();
        $conversation = ChatConversation::query()
            ->with(['userOne', 'userTwo'])
            ->find($id);

        abort_if($conversation === null, 404, __('Discussion introuvable.'));
        abort_unless($this->access->canAccessConversation($user, $conversation), 403, __('Accès refusé à cette discussion.'));
        abort_unless($this->access->canReplyToConversation($user, $conversation), 403, __('Vous ne pouvez plus envoyer de message dans cette discussion.'));

        $data = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ]);
        $body = trim($data['body']);
        abort_if($body === '', 422, __('Écrivez un message avant d’envoyer.'));

        $message = DB::transaction(fn () => $this->storeMessage($conversation, $user, $body));
        $message->load('sender:id_utilisateur,prenom,nom,role');

        return response()->json([
            'message' => $this->presentMessage($user, $message),
            'unread_count' => $this->access->unreadConversationsCount($user),
        ], 201);
    }

    private function storeMessage(ChatConversation $conversation, User $sender, string $body): ChatMessage
    {
        $now = now();
        $message = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $sender->id_utilisateur,
            'sender_as_admin' => $sender->isAdministration(),
            'body' => $body,
            'created_at' => $now,
        ]);

        $column = $this->readColumnFor($sender, $conversation);
        $conversation->forceFill([
            'last_message_id' => $message->id,
            'last_message_at' => $now,
            $column => $message->id,
        ])->save();

        return $message;
    }

    private function readColumnFor(User $user, ChatConversation $conversation): string
    {
        if ($conversation->kind === ChatConversation::KIND_ADMINISTRATION) {
            return $user->isAdministration() ? 'user_two_last_read_id' : 'user_one_last_read_id';
        }

        return $conversation->user_one_id === $user->id_utilisateur
            ? 'user_one_last_read_id'
            : 'user_two_last_read_id';
    }

    private function counterpartUser(User $viewer, ChatConversation $conversation): ?User
    {
        if ($conversation->kind === ChatConversation::KIND_ADMINISTRATION) {
            // Non-admin viewers NEVER receive any personal admin user object.
            return $viewer->isAdministration() ? $conversation->userOne : null;
        }

        return $conversation->user_one_id === $viewer->id_utilisateur
            ? $conversation->userTwo
            : $conversation->userOne;
    }

    /**
     * @param  array<string, string>  $photos
     * @return array<string, mixed>
     */
    private function presentConversation(User $viewer, ChatConversation $conversation, array $photos): array
    {
        $isAdminThread = $conversation->kind === ChatConversation::KIND_ADMINISTRATION;
        $other = $this->counterpartUser($viewer, $conversation);

        if ($isAdminThread && ! $viewer->isAdministration()) {
            $counterpart = [
                'type' => 'administration',
                'id' => 'administration',
                'name' => __('Administration'),
                'role' => User::ROLE_ADMINISTRATION,
                'subtitle' => __('ENSET Mohammedia'),
                'photo' => null,
            ];
        } else {
            $counterpart = $other ? [
                'type' => 'user',
                'id' => $other->id_utilisateur,
                'name' => trim($other->prenom.' '.$other->nom),
                'prenom' => $other->prenom,
                'nom' => $other->nom,
                'role' => $other->role,
                'subtitle' => $this->roleLabel($other->role),
                'photo' => $photos[$other->id_utilisateur] ?? null,
            ] : [
                'type' => 'user',
                'id' => null,
                'name' => __('Utilisateur supprimé'),
                'role' => null,
                'subtitle' => '',
                'photo' => null,
            ];
        }

        $readColumn = $this->readColumnFor($viewer, $conversation);
        $lastId = $conversation->last_message_id;
        $unread = $lastId !== null && $lastId > (int) ($conversation->{$readColumn} ?? 0);

        $latest = $conversation->latestMessage;

        return [
            'id' => $conversation->id,
            'kind' => $conversation->kind,
            'counterpart' => $counterpart,
            'unread' => $unread,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'last_message' => $latest ? [
                'id' => $latest->id,
                'body' => Str::limit($latest->body, 120),
                'from_me' => $this->isFromViewerSide($viewer, $latest),
                'created_at' => $latest->created_at?->toIso8601String(),
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMessage(User $viewer, ChatMessage $message): array
    {
        $fromMe = $this->isFromViewerSide($viewer, $message);

        if ($message->sender_as_admin && ! $viewer->isAdministration()) {
            // Strictly mask individual administration accounts: only "Administration" is ever exposed.
            $senderName = __('Administration');
            $senderId = null;
        } elseif ($message->sender_as_admin && $viewer->isAdministration()) {
            $senderName = __('Administration');
            $senderId = null;
        } else {
            $senderName = $message->sender
                ? trim($message->sender->prenom.' '.$message->sender->nom)
                : __('Utilisateur');
            $senderId = $message->sender_id;
        }

        return [
            'id' => $message->id,
            'body' => $message->body,
            'from_me' => $fromMe,
            'sender_id' => $senderId,
            'sender_name' => $senderName,
            'sender_as_admin' => $message->sender_as_admin,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    private function isFromViewerSide(User $viewer, ChatMessage $message): bool
    {
        if ($viewer->isAdministration() && $message->sender_as_admin) {
            return true;
        }

        return ! $message->sender_as_admin && $message->sender_id === $viewer->id_utilisateur;
    }

    /**
     * @param  list<string>  $clubs
     */
    private function subtitleFor(User $user, array $clubs): string
    {
        $role = $this->roleLabel($user->role);

        if ($clubs !== []) {
            return $role.' · '.implode(', ', $clubs);
        }

        return $role;
    }

    private function roleLabel(string $role): string
    {
        return match ($role) {
            User::ROLE_ETUDIANT => __('Étudiant'),
            User::ROLE_MARRAIN_PARRAIN => __('Marraine / Parrain'),
            User::ROLE_RESPONSABLE => __('Responsable Vie Estudiantine'),
            User::ROLE_ADMINISTRATION => __('Administration'),
            default => $role,
        };
    }
}
