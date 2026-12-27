<?php

namespace App\Models;

use App\Support\StudentIdentity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['email', 'prenom', 'nom', 'apogee', 'niveau', 'annee_universitaire', 'uploaded_by'])]
class StudentRoster extends Model
{
    protected $table = 'student_roster';

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by', 'id_utilisateur');
    }

    public function names(): array
    {
        $derived = StudentIdentity::deriveNamesFromEmail($this->email);

        return [
            'prenom' => $this->prenom ?? $derived['prenom'] ?? '',
            'nom' => $this->nom ?? $derived['nom'] ?? '',
        ];
    }

    public static function findByEmail(string $email): ?self
    {
        return self::query()
            ->where('email', Str::lower(trim($email)))
            ->first();
    }
}
