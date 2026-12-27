<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ChatConversation extends Model
{
    public const KIND_DIRECT = 'direct';

    public const KIND_ADMINISTRATION = 'administration';

    protected $fillable = [
        'kind',
        'pair_key',
        'user_one_id',
        'user_two_id',
        'last_message_id',
        'user_one_last_read_id',
        'user_two_last_read_id',
        'last_message_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_message_id' => 'integer',
            'user_one_last_read_id' => 'integer',
            'user_two_last_read_id' => 'integer',
            'last_message_at' => 'datetime',
        ];
    }

    public function userOne(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_one_id', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function userTwo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_two_id', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class, 'conversation_id')->latestOfMany('id');
    }

    public static function directPairKey(string $a, string $b): string
    {
        return strcmp($a, $b) <= 0 ? "{$a}|{$b}" : "{$b}|{$a}";
    }

    public static function adminPairKey(string $userId): string
    {
        return "admin|{$userId}";
    }
}
