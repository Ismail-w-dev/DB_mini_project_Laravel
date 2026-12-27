<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityReport extends Model
{
    protected $fillable = [
        'id_activite',
        'submitted_by',
        'notes',
        'actual_cost',
        'pdf_name',
        'pdf_size',
        'pdf_content',
        'excel_name',
        'excel_mime',
        'excel_size',
        'excel_content',
        'submitted_at',
    ];

    protected $hidden = [
        'pdf_content',
        'excel_content',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id_activite' => 'integer',
            'actual_cost' => 'float',
            'pdf_size' => 'integer',
            'excel_size' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }
}
