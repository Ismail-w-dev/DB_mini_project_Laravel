<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['email', 'apogee', 'niveau', 'annee_universitaire', 'uploaded_by'])]
class StudentRoster extends Model
{
    protected $table = 'student_roster';

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by', 'id_utilisateur');
    }

    public static function findByEmail(string $email): ?self
    {
        return self::query()
            ->where('email', Str::lower(trim($email)))
            ->first();
    }
}
