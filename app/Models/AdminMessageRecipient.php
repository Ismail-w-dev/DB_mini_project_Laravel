<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['message_id', 'recipient_id', 'read_at', 'emailed_at'])]
class AdminMessageRecipient extends Model
{
    public function message(): BelongsTo
    {
        return $this->belongsTo(AdminMessage::class, 'message_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'emailed_at' => 'datetime',
        ];
    }
}
