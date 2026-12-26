<?php

namespace App\Http\Controllers;

use App\Models\ChatAttachment;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Chat\ChatAccess;
use App\Support\DbSchema;
use App\Support\MessageAttachments;
use App\Support\Photos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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

        $with = ['userOne:id_utilisateur,prenom,nom,role', 'userTwo:id_utilisateur,prenom,nom,role', 'latestMessage'];
        if (DbSchema::hasTable('chat_attachments')) {
            $with[] = 'latestMessage.attachments:id,message_id,original_name,mime_type,size,is_image';
        }

        $query = ChatConversation::query()->with($with);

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

            $freshWith = ['userOne:id_utilisateur,prenom,nom,role', 'userTwo:id_utilisateur,prenom,nom,role', 'latestMessage'];
            if (DbSchema::hasTable('chat_attachments')) {
                $freshWith[] = 'latestMessage.attachments:id,message_id,original_name,mime_type,size,is_image';
            }

            return [$conversation->fresh($freshWith), $created];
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

        $hasAttachmentsTable = DbSchema::hasTable('chat_attachments');
        $convWith = ['userOne:id_utilisateur,prenom,nom,role', 'userTwo:id_utilisateur,prenom,nom,role', 'latestMessage'];
        if ($hasAttachmentsTable) {
            $convWith[] = 'latestMessage.attachments:id,message_id,original_name,mime_type,size,is_image';
        }

        $user = $request->user();
        $conversation = ChatConversation::query()
            ->with($convWith)
            ->find($id);

        abort_if($conversation === null, 404, __('Discussion introuvable.'));
        abort_unless($this->access->canAccessConversation($user, $conversation), 403, __('Accès refusé à cette discussion.'));

        $msgWith = ['sender:id_utilisateur,prenom,nom,role'];
        if ($hasAttachmentsTable) {
            $msgWith[] = 'attachments:id,message_id,original_name,mime_type,size,is_image';
        }

        $messages = ChatMessage::query()
            ->with($msgWith)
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
            'body' => ['nullable', 'string', 'max:2000'],
            'attachments' => ['nullable', 'array', 'max:'.MessageAttachments::MAX_FILES],
            'attachments.*' => ['file', 'max:'.MessageAttachments::MAX_FILE_KB],
        ]);
        $body = trim((string) ($data['body'] ?? ''));
        $rawFiles = $request->file('attachments');
        $attachments = is_array($rawFiles)
            ? MessageAttachments::validateFiles($rawFiles, 'attachments')
            : [];

        if ($attachments !== []) {
            abort_unless(DbSchema::hasTable('chat_attachments'), 503, __('Les pièces jointes ne sont pas encore activées.'));
        }

        abort_if($body === '' && $attachments === [], 422, __('Écrivez un message ou joignez un fichier avant d’envoyer.'));

        $message = DB::transaction(fn () => $this->storeMessage($conversation, $user, $body, $attachments));
        $load = ['sender:id_utilisateur,prenom,nom,role'];
        if (DbSchema::hasTable('chat_attachments')) {
            $load[] = 'attachments:id,message_id,original_name,mime_type,size,is_image';
        }
        $message->load($load);

        return response()->json([
            'message' => $this->presentMessage($user, $message),
            'unread_count' => $this->access->unreadConversationsCount($user),
        ], 201);
    }

    public function attachment(Request $request, int $id): Response
    {
        abort_unless(DbSchema::hasTable('chat_attachments'), 404);

        $attachment = DB::table('chat_attachments as ca')
            ->join('chat_messages as cm', 'cm.id', '=', 'ca.message_id')
            ->where('ca.id', $id)
            ->first([
                'ca.id',
                'ca.original_name',
                'ca.mime_type',
                'ca.size',
                'ca.is_image',
                'ca.content',
                'cm.conversation_id',
            ]);

        abort_if($attachment === null, 404, __('Fichier introuvable.'));

        $conversation = ChatConversation::find($attachment->conversation_id);
        abort_if($conversation === null, 404, __('Discussion introuvable.'));
        abort_unless($this->access->canAccessConversation($request->user(), $conversation), 403, __('Accès refusé à ce fichier.'));

        return MessageAttachments::serve($attachment, $request->boolean('inline'));
    }

    /**
     * @param  list<array{original_name: string, mime_type: string, size: int, is_image: bool, content: string}>  $attachments
     */
    private function storeMessage(ChatConversation $conversation, User $sender, string $body, array $attachments = []): ChatMessage
    {
        $now = now();
        $message = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $sender->id_utilisateur,
            'sender_as_admin' => $sender->isAdministration(),
            'body' => $body,
            'created_at' => $now,
        ]);

        foreach ($attachments as $item) {
            ChatAttachment::create([
                'message_id' => $message->id,
                ...$item,
                'created_at' => $now,
            ]);
        }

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
        $latestAttachments = ($latest !== null && $latest->relationLoaded('attachments'))
            ? $latest->attachments
            : collect();
        $latestPreview = null;
        if ($latest !== null) {
            if ($latest->body !== '') {
                $latestPreview = Str::limit($latest->body, 120);
            } elseif ($latestAttachments->isNotEmpty()) {
                $onlyImages = $latestAttachments->every(fn (ChatAttachment $att) => $att->is_image);
                $latestPreview = $onlyImages ? '📎 '.__('Image') : '📎 '.__('Pièce jointe');
            } else {
                $latestPreview = '';
            }
        }

        return [
            'id' => $conversation->id,
            'kind' => $conversation->kind,
            'counterpart' => $counterpart,
            'unread' => $unread,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'last_message' => $latest ? [
                'id' => $latest->id,
                'body' => $latestPreview,
                'has_attachments' => $latestAttachments->isNotEmpty(),
                'attachment_count' => $latestAttachments->count(),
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

        $attachments = $message->relationLoaded('attachments')
            ? $message->attachments
                ->map(fn (ChatAttachment $att) => MessageAttachments::present($att, '/api/chat/attachments'))
                ->values()
                ->all()
            : [];

        return [
            'id' => $message->id,
            'body' => $message->body,
            'attachments' => $attachments,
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
