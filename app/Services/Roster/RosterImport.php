<?php

namespace App\Services\Roster;

use App\Models\User;
use App\Services\Clubs\BureauRules;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Niveaux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RosterImport
{
    private const CHUNK = 500;

    public function __construct(private BureauRules $bureaux, private YearBackup $backups) {}

    public function listYear(): ?AnneeUniversitaire
    {
        $label = DB::table('student_roster')
            ->where('email', 'not like', '%'.User::DEMO_DOMAIN)
            ->max('annee_universitaire');

        return $label === null ? null : AnneeUniversitaire::fromLabel((string) $label);
    }

    public function workingYear(): string
    {
        return ($this->listYear() ?? AnneeUniversitaire::current())->label();
    }

    /**
     * @return list<string>
     */
    public function nextYears(): array
    {
        $current = AnneeUniversitaire::current()->debut;
        $listed = $this->listYear()?->debut;

        return collect([$current, $current + 1])
            ->filter(fn (int $year): bool => $listed === null || $year > $listed)
            ->map(fn (int $year): string => (new AnneeUniversitaire($year))->label())
            ->values()
            ->all();
    }

    /**
     * @param  list<array{email: string, prenom: ?string, nom: ?string, apogee: string, niveau: string}>  $rows
     * @return array{matched: array<int, object>, leaving: Collection<int, object>, resume: array<string, int>, absents: list<array{nom: string, niveau: ?string}>}
     */
    public function plan(array $rows, bool $newYear): array
    {
        $accounts = $this->accounts();
        $byApogee = $accounts->keyBy('apogee');
        $byEmail = $accounts->keyBy(fn (object $account): string => Str::lower($account->email));
        $listed = DB::table('student_roster')->get(['email', 'apogee']);
        $listedApogees = $listed->pluck('email', 'apogee');
        $listedEmails = $listed->pluck('apogee', 'email');

        $matched = [];
        $used = [];
        foreach ($rows as $index => $row) {
            $account = $byApogee->get($row['apogee']) ?? $byEmail->get($row['email']);
            if ($account === null) {
                continue;
            }
            if (isset($used[$account->id_utilisateur])) {
                throw ValidationException::withMessages(['file' => __('L’adresse :email et l’Apogée :apogee désignent un étudiant déjà présent sur une autre ligne.', ['email' => $row['email'], 'apogee' => $row['apogee']])]);
            }
            $used[$account->id_utilisateur] = true;
            $matched[$index] = $account;
        }

        if (! $newYear) {
            $emails = array_flip(array_column($rows, 'email'));
            foreach ($rows as $row) {
                $holder = $listedApogees->get($row['apogee']);
                if ($holder !== null && ! isset($emails[$holder])) {
                    throw ValidationException::withMessages(['file' => __('Le numéro Apogée :apogee est déjà attribué à :email dans la liste de la scolarité.', ['apogee' => $row['apogee'], 'email' => $holder])]);
                }
            }
        }

        $isNew = fn (array $row, int $index): bool => ! isset($matched[$index]) && ! $listedApogees->has($row['apogee']) && ! $listedEmails->has($row['email']);
        $leaving = $newYear
            ? $accounts->filter(fn (object $a): bool => $a->archived_at === null && ! isset($used[$a->id_utilisateur]) && ! User::isDemoEmail($a->email))->values()
            : collect();
        $unexpected = $leaving->reject(fn (object $a): bool => Niveaux::isFinalYear($a->niveau))->values();

        return [
            'matched' => $matched,
            'leaving' => $leaving,
            'resume' => [
                'lignes' => count($rows),
                'nouveaux' => count(array_filter($rows, $isNew, ARRAY_FILTER_USE_BOTH)),
                'comptes_gardes' => count(array_filter($matched, static fn (object $a): bool => $a->archived_at === null)),
                'comptes_retrouves' => count(array_filter($matched, static fn (object $a): bool => $a->archived_at !== null)),
                'comptes_archives' => $leaving->count(),
                'departs_inattendus' => $unexpected->count(),
                'adhesions' => $newYear && DbSchema::hasTable('adherer') ? DB::table('adherer')->count() : 0,
                'bureaux' => $newYear && DbSchema::hasTable('bureau') ? DB::table('bureau')->where('statut_mandat', 'actif')->count() : 0,
            ],
            'absents' => $unexpected->take(20)->map(fn (object $a): array => ['nom' => trim($a->prenom.' '.$a->nom), 'niveau' => $a->niveau])->all(),
        ];
    }

    /**
     * @param  list<array{email: string, prenom: ?string, nom: ?string, apogee: string, niveau: string}>  $rows
     * @param  array{matched: array<int, object>, leaving: Collection<int, object>, resume: array<string, int>, absents: list<array{nom: string, niveau: ?string}>}  $plan
     * @return array{resume: array<string, int|null>, retires: list<array{nom: string, niveau: ?string, fonction: string, lieu: string}>}
     */
    public function apply(array $rows, array $plan, bool $newYear, string $year, User $actor, bool $backup = true): array
    {
        $saved = $backup
            ? $this->backups->create($newYear ? YearBackup::NOUVELLE_ANNEE : YearBackup::COMPLEMENT, $year, $plan['resume'], $actor)
            : null;

        if ($newYear) {
            $this->resetClubs();
        }
        $this->writeRoster($rows, $newYear, $year, $actor);
        $updated = $this->updateAccounts($rows, $plan['matched']);

        foreach ($plan['leaving']->pluck('id_utilisateur')->chunk(self::CHUNK) as $ids) {
            DB::table('users')->whereIn('id_utilisateur', $ids)->update(['archived_at' => now(), 'remember_token' => null]);
        }

        return [
            'resume' => [...$plan['resume'], 'comptes_modifies' => $updated, 'sauvegarde' => $saved],
            'retires' => $this->bureaux->removeIneligible($newYear ? null : array_values(array_map(static fn (object $account): string => $account->id_utilisateur, $plan['matched']))),
        ];
    }

    /**
     * @return Collection<int, object>
     */
    private function accounts(): Collection
    {
        return DB::table('users as u')
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->where('u.role', User::ROLE_ETUDIANT)
            ->get(['u.id_utilisateur', 'u.email', 'u.nom', 'u.prenom', 'u.archived_at', 'e.apogee', 'e.niveau']);
    }

    private function resetClubs(): void
    {
        DB::table('club_pending_members')->delete();
        if (DbSchema::hasTable('adherer')) {
            DB::table('adherer')->delete();
        }
        if (DbSchema::hasTable('bureau')) {
            DB::table('bureau')->where('statut_mandat', 'actif')->update(['statut_mandat' => 'termine', 'date_fin_mandat' => today()->toDateString()]);
        }
    }

    /**
     * @param  list<array{email: string, prenom: ?string, nom: ?string, apogee: string, niveau: string}>  $rows
     */
    private function writeRoster(array $rows, bool $newYear, string $year, User $actor): void
    {
        $known = DB::table('student_roster')->get(['email', 'apogee', 'prenom', 'nom', 'created_at']);
        $byApogee = $known->keyBy('apogee');
        $byEmail = $known->keyBy('email');
        $now = now();

        $entries = array_map(static function (array $row) use ($byApogee, $byEmail, $year, $actor, $now): array {
            $previous = $byApogee->get($row['apogee']) ?? $byEmail->get($row['email']);

            return [
                'email' => $row['email'],
                'prenom' => $row['prenom'] ?? $previous?->prenom,
                'nom' => $row['nom'] ?? $previous?->nom,
                'apogee' => $row['apogee'],
                'niveau' => $row['niveau'],
                'annee_universitaire' => $year,
                'uploaded_by' => $actor->id_utilisateur,
                'created_at' => $previous?->created_at ?? $now,
                'updated_at' => $now,
            ];
        }, $rows);

        if ($newYear) {
            DB::table('student_roster')->where('email', 'not like', '%'.User::DEMO_DOMAIN)->delete();
        } else {
            foreach (array_chunk(array_column($entries, 'email'), self::CHUNK) as $emails) {
                DB::table('student_roster')->whereIn('email', $emails)->delete();
            }
        }
        foreach (array_chunk($entries, self::CHUNK) as $chunk) {
            DB::table('student_roster')->insert($chunk);
        }
    }

    /**
     * @param  list<array{email: string, prenom: ?string, nom: ?string, apogee: string, niveau: string}>  $rows
     * @param  array<int, object>  $matched
     */
    private function updateAccounts(array $rows, array $matched): int
    {
        $levels = [];
        $returning = [];
        $changed = [];

        foreach ($matched as $index => $account) {
            $row = $rows[$index];
            $id = $account->id_utilisateur;

            if ($account->archived_at !== null) {
                $returning[] = $id;
            }
            if ($account->apogee === null) {
                DB::table('etudiant')->insert(['id_utilisateur' => $id, 'apogee' => $row['apogee'], 'niveau' => $row['niveau']]);
                $changed[$id] = true;
            } elseif ($account->apogee !== $row['apogee']) {
                DB::table('etudiant')->where('id_utilisateur', $id)->update(['apogee' => $row['apogee'], 'niveau' => $row['niveau']]);
                $changed[$id] = true;
            } elseif ($account->niveau !== $row['niveau']) {
                $levels[$row['niveau']][] = $id;
                $changed[$id] = true;
            }

            $names = array_filter(['prenom' => $row['prenom'], 'nom' => $row['nom']]);
            if (array_diff_assoc($names, ['prenom' => $account->prenom, 'nom' => $account->nom]) !== []) {
                DB::table('users')->where('id_utilisateur', $id)->update($names);
                $changed[$id] = true;
            }
        }

        foreach ($levels as $niveau => $ids) {
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                DB::table('etudiant')->whereIn('id_utilisateur', $chunk)->update(['niveau' => $niveau]);
            }
        }
        foreach (array_chunk($returning, self::CHUNK) as $chunk) {
            DB::table('users')->whereIn('id_utilisateur', $chunk)->update(['archived_at' => null]);
        }

        return count($changed);
    }
}
