<?php

namespace App\Http\Controllers;

use App\Models\AdminMessageAttachment;
use App\Models\AdminMessageRecipient;
use App\Models\SiteAnnouncement;
use App\Support\DbSchema;
use App\Support\MessageAttachments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class MessageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $with = ['message'];
        if (DbSchema::hasTable('admin_message_attachments')) {
            $with[] = 'message.attachments:id,message_id,original_name,mime_type,size,is_image';
        }

        $items = AdminMessageRecipient::query()
            ->with($with)
            ->where('recipient_id', $user->id_utilisateur)
            ->latest('id')
            ->limit(100)
            ->get()
            ->filter(fn (AdminMessageRecipient $row) => $row->message !== null)
            ->map(fn (AdminMessageRecipient $row) => [
                'id' => $row->id,
                'message_id' => $row->message_id,
                'sender_name' => $row->message->sender_name,
                'category' => $row->message->category,
                'subject' => $row->message->subject,
                'body' => $row->message->body,
                'audience_label' => $row->message->audience_label,
                'attachments' => $row->message->relationLoaded('attachments')
                    ? $row->message->attachments
                        ->map(fn (AdminMessageAttachment $att) => MessageAttachments::present($att, '/api/messages/attachments'))
                        ->values()
                        ->all()
                    : [],
                'read_at' => $row->read_at?->toIso8601String(),
                'emailed_at' => $row->emailed_at?->toIso8601String(),
                'created_at' => $row->created_at?->toIso8601String(),
            ])
            ->values();

        $unread = $items->whereNull('read_at')->count();

        return response()->json([
            'unread_count' => $unread,
            'data' => $items,
        ]);
    }

    public function attachment(Request $request, int $id): Response
    {
        abort_unless(DbSchema::hasTable('admin_message_attachments'), 404);

        $attachment = DB::table('admin_message_attachments')
            ->where('id', $id)
            ->first(['id', 'message_id', 'original_name', 'mime_type', 'size', 'is_image', 'content']);

        abort_if($attachment === null, 404, __('Fichier introuvable.'));

        $user = $request->user();
        $allowed = $user->isAdministration()
            || AdminMessageRecipient::query()
                ->where('message_id', $attachment->message_id)
                ->where('recipient_id', $user->id_utilisateur)
                ->exists();

        abort_unless($allowed, 404);

        return MessageAttachments::serve($attachment, $request->boolean('inline'));
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $row = AdminMessageRecipient::query()
            ->where('id', $id)
            ->where('recipient_id', $request->user()->id_utilisateur)
            ->first();

        abort_unless($row !== null, 404);

        if ($row->read_at === null) {
            $row->update(['read_at' => now()]);
        }

        return response()->json(['read_at' => $row->read_at->toIso8601String()]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        AdminMessageRecipient::query()
            ->where('recipient_id', $request->user()->id_utilisateur)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => __('Tous les messages ont été marqués comme lus.')]);
    }

    public function announcement(): JsonResponse
    {
        $announcement = SiteAnnouncement::query()->current()->latest('id')->first();

        return response()->json([
            'data' => $announcement ? [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'body' => $announcement->body,
                'level' => $announcement->level,
                'expires_at' => $announcement->expires_at?->toIso8601String(),
            ] : null,
        ]);
    }
}
