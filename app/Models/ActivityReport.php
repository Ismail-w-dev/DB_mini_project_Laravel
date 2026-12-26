<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityReport extends Model
{
    protected $fillable = [
        'id_activite',
        'submitted_by',
        'summary',
        'outcomes',
        'issues',
        'actual_cost',
        'present_students',
        'present_count',
        'submitted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id_activite' => 'integer',
            'actual_cost' => 'float',
            'present_students' => 'array',
            'present_count' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by', 'id_utilisateur');
    }
}
