<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminMessageAttachment extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'message_id',
        'original_name',
        'mime_type',
        'size',
        'is_image',
        'content',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_image' => 'boolean',
            'size' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(AdminMessage::class, 'message_id');
    }
}
