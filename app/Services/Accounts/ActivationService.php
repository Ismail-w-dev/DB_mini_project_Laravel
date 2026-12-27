<?php

namespace App\Services\Accounts;

use App\Models\Etudiant;
use App\Models\StudentRoster;
use App\Models\User;
use App\Notifications\AccountAlreadyActive;
use App\Notifications\ActivateAccount;
use App\Services\Clubs\ClubMemberImport;
use App\Support\DbSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class ActivationService
{
    public function __construct(private ClubMemberImport $memberships) {}

    public function sendLink(string $email, string $locale): bool
    {
        $entry = StudentRoster::findByEmail($email);
        if ($entry === null) {
            return false;
        }

        $prenom = $entry->names()['prenom'];
        $mail = $this->isActive($entry)
            ? new AccountAlreadyActive($prenom)
            : new ActivateAccount($prenom, $this->link($entry));

        Notification::route('mail', $entry->email)->notify($mail->locale($locale));

        return true;
    }

    public function hash(StudentRoster $entry): string
    {
        return sha1($entry->email);
    }

    public function isActive(StudentRoster $entry): bool
    {
        $user = $this->accountFor($entry);

        return $user !== null && ($user->role !== User::ROLE_ETUDIANT || $user->hasVerifiedEmail());
    }

    public function activate(StudentRoster $entry, string $password): User
    {
        return DB::transaction(function () use ($entry, $password) {
            StudentRoster::query()->whereKey($entry->getKey())->lockForUpdate()->first();
            abort_if($this->isActive($entry), 409, __('Ce compte est déjà actif. Connectez-vous.'));

            $user = $this->accountFor($entry) ?? new User;
            $user->fill([
                ...$entry->names(),
                'email' => $entry->email,
                'password' => $password,
            ]);
            $user->role = User::ROLE_ETUDIANT;
            $user->email_verified_at = now();
            if (User::canArchive()) {
                $user->archived_at = null;
            }
            $user->setRememberToken(Str::random(60));
            $user->save();

            $user->etudiant()->updateOrCreate(
                ['id_utilisateur' => $user->id_utilisateur],
                ['apogee' => $entry->apogee, 'niveau' => $entry->niveau],
            );

            if (DbSchema::hasTable('club_pending_members') && DbSchema::hasTable('club') && DbSchema::hasTable('adherer')) {
                $this->memberships->joinWaitingClubs($user, $entry->apogee);
            }

            return $user->load('etudiant');
        });
    }

    private function link(StudentRoster $entry): string
    {
        $path = URL::temporarySignedRoute('activation.show', now()->addMinutes(config('auth.verification.expire', 60)), [
            'entry' => $entry->getKey(),
            'hash' => $this->hash($entry),
        ], absolute: false);

        return config('app.frontend_url').Str::replaceStart('/api/activation', '/activer-compte', $path);
    }

    private function accountFor(StudentRoster $entry): ?User
    {
        $byEmail = User::withoutGlobalScope(User::ACTIVE_SCOPE)
            ->where('email', $entry->email)
            ->first();
        if ($byEmail !== null) {
            return $byEmail;
        }

        $studentId = Etudiant::query()->where('apogee', $entry->apogee)->value('id_utilisateur');

        return $studentId === null
            ? null
            : User::withoutGlobalScope(User::ACTIVE_SCOPE)->find($studentId);
    }
}
