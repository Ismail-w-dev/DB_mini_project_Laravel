<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['actor_id', 'action', 'target_type', 'target_id', 'target_label', 'metadata', 'ip_address'])]
class AdminAuditLog extends Model
{
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }
}
