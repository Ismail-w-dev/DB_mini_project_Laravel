<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['sender_id', 'sender_name', 'audience_type', 'audience_target', 'audience_label', 'category', 'subject', 'body', 'recipients_count', 'emailed_at'])]
class AdminMessage extends Model
{
    public const SENDER_PRESETS = [
        'Administration — ENSET Mohammedia',
        'Direction de l’ENSET Mohammedia',
        'Service de la Vie Estudiantine — ENSET',
        'Vie étudiante ENSET',
    ];

    public const CATEGORIES = ['information', 'important', 'avertissement', 'officiel'];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(AdminMessageRecipient::class, 'message_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(AdminMessageAttachment::class, 'message_id')->orderBy('id');
    }

    protected function casts(): array
    {
        return [
            'emailed_at' => 'datetime',
        ];
    }
}
