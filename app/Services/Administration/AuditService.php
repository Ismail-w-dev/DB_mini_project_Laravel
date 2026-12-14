<?php

namespace App\Services\Administration;

use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        User $actor,
        string $action,
        ?string $targetType = null,
        ?string $targetId = null,
        ?string $targetLabel = null,
        array $metadata = [],
        ?Request $request = null,
    ): AdminAuditLog {
        return AdminAuditLog::create([
            'actor_id' => $actor->id_utilisateur,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'target_label' => $targetLabel,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => $request?->ip(),
        ]);
    }
}
