<?php

namespace App\Services\Clubs;

use App\Models\User;
use App\Models\UserSanction;
use App\Support\DbSchema;
use App\Support\Fonctions;
use App\Support\Niveaux;
use App\Support\Photos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TrombinoscopeValidator
{
    public function __construct(
        private ClubAccess $access,
        private BureauRules $rules,
    ) {}

    /**
     * Validates a proposed trombinoscope list for either club creation or bureau change.
     *
     * @param  array<int, mixed>  $entries
     * @return list<array{user_id: string, fonction: string, photo_base64: ?string}>
     */
    public function validate(
        array $entries,
        ?string $requiredPresidentId = null,
        ?int $exceptClubId = null,
        bool $requirePhotos = true,
    ): array {
        if ($entries === []) {
            throw ValidationException::withMessages([
                'trombinoscope' => __('Ajoutez au moins le président dans le trombinoscope.'),
            ]);
        }

        if (count($entries) > 30) {
            throw ValidationException::withMessages([
                'trombinoscope' => __('Le trombinoscope ne peut pas dépasser 30 membres.'),
            ]);
        }

        $normalized = [];
        $seenUsers = [];
        $seenSlots = [];
        $presidentId = null;

        foreach ($entries as $index => $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages(['trombinoscope' => __('Format du trombinoscope invalide.')]);
            }

            $userId = trim((string) ($item['user_id'] ?? ''));
            $fonction = Fonctions::normaliser((string) ($item['fonction'] ?? ''));
            $photoRaw = isset($item['photo']) && is_string($item['photo']) && trim($item['photo']) !== ''
                ? trim($item['photo'])
                : (isset($item['photo_base64']) && is_string($item['photo_base64']) && trim($item['photo_base64']) !== ''
                    ? trim($item['photo_base64'])
                    : null);

            if (! Str::isUuid($userId)) {
                throw ValidationException::withMessages([
                    'trombinoscope' => __('Ligne :ligne : étudiant invalide.', ['ligne' => $index + 1]),
                ]);
            }

            if (mb_strlen($fonction, 'UTF-8') < 2 || mb_strlen($fonction, 'UTF-8') > 50) {
                throw ValidationException::withMessages([
                    'trombinoscope' => __('Ligne :ligne : indiquez une fonction valide (2 à 50 caractères).', ['ligne' => $index + 1]),
                ]);
            }

            if (isset($seenUsers[$userId])) {
                throw ValidationException::withMessages([
                    'trombinoscope' => __('Un même étudiant ne peut pas figurer deux fois dans le trombinoscope.'),
                ]);
            }
            $seenUsers[$userId] = true;

            $slot = Fonctions::slot($fonction);
            if ($slot !== null) {
                if (isset($seenSlots[$slot])) {
                    throw ValidationException::withMessages([
                        'trombinoscope' => __('Le poste « :poste » ne peut être attribué qu’à un seul étudiant.', ['poste' => $slot]),
                    ]);
                }
                $seenSlots[$slot] = true;
                if ($slot === 'Président') {
                    $presidentId = $userId;
                }
            }

            $photoBase64 = null;
            if ($photoRaw !== null) {
                if (str_starts_with($photoRaw, 'data:image/jpeg;base64,')) {
                    $decoded = Photos::decoder($photoRaw);
                    if ($decoded === null) {
                        throw ValidationException::withMessages([
                            'trombinoscope' => __('La photo d’un membre est invalide (JPG, max 150 Ko, 640×640 px).'),
                        ]);
                    }
                    $photoBase64 = base64_encode($decoded);
                } else {
                    $decoded = base64_decode($photoRaw, true);
                    $infos = $decoded !== false && strlen($decoded) <= 150_000 ? @getimagesizefromstring($decoded) : false;
                    if ($infos === false || $infos[2] !== IMAGETYPE_JPEG || max($infos[0], $infos[1]) > 640) {
                        throw ValidationException::withMessages([
                            'trombinoscope' => __('La photo d’un membre est invalide (JPG, max 150 Ko, 640×640 px).'),
                        ]);
                    }
                    $photoBase64 = $photoRaw;
                }
            }

            $normalized[] = [
                'user_id' => $userId,
                'fonction' => $fonction,
                'photo_base64' => $photoBase64,
            ];
        }

        if ($presidentId === null) {
            throw ValidationException::withMessages([
                'trombinoscope' => __('Le trombinoscope doit désigner un président (en 2e année du cycle d’ingénieur).'),
            ]);
        }

        if ($requiredPresidentId !== null && $presidentId !== $requiredPresidentId) {
            throw ValidationException::withMessages([
                'trombinoscope' => __('Le demandeur doit être désigné comme président du club.'),
            ]);
        }

        $userIds = array_column($normalized, 'user_id');

        $students = User::query()
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'users.id_utilisateur')
            ->whereIn('users.id_utilisateur', $userIds)
            ->where('users.role', User::ROLE_ETUDIANT)
            ->whereNotNull('users.email_verified_at')
            ->get(['users.id_utilisateur', 'users.prenom', 'users.nom', 'e.niveau', 'e.apogee'])
            ->keyBy('id_utilisateur');

        $suspended = UserSanction::active()
            ->where('type', UserSanction::TYPE_SUSPENSION)
            ->whereIn('user_id', $userIds)
            ->pluck('user_id')
            ->flip();

        $otherBureau = $this->activeBureauClubs($userIds, $exceptClubId);
        $existingPhotos = DbSchema::hasTable('user_photos')
            ? DB::table('user_photos')->whereIn('id_utilisateur', $userIds)->pluck('id_utilisateur')->flip()
            : collect();

        foreach ($normalized as $entry) {
            $id = $entry['user_id'];
            $student = $students->get($id);
            if ($student === null) {
                throw ValidationException::withMessages([
                    'trombinoscope' => __('Un membre sélectionné n’est pas un étudiant actif et vérifié.'),
                ]);
            }

            $fullName = trim($student->prenom.' '.$student->nom);

            if ($suspended->has($id)) {
                throw ValidationException::withMessages([
                    'trombinoscope' => __(':nom : compte suspendu, impossible de siéger au bureau.', ['nom' => $fullName]),
                ]);
            }

            if (($refusal = $this->rules->refusal($student->niveau, $entry['fonction'])) !== null) {
                throw ValidationException::withMessages([
                    'trombinoscope' => "{$fullName} : {$refusal}",
                ]);
            }

            if (isset($otherBureau[$id])) {
                throw ValidationException::withMessages([
                    'trombinoscope' => __(':nom siège déjà au bureau actif du club :club.', [
                        'nom' => $fullName,
                        'club' => $otherBureau[$id],
                    ]),
                ]);
            }

            if ($requirePhotos && $entry['photo_base64'] === null && ! $existingPhotos->has($id)) {
                throw ValidationException::withMessages([
                    'trombinoscope' => __('Ajoutez une photo pour :nom afin de compléter le trombinoscope.', ['nom' => $fullName]),
                ]);
            }
        }

        usort($normalized, static fn (array $a, array $b): int => Fonctions::rang($a['fonction']) <=> Fonctions::rang($b['fonction']));

        return $normalized;
    }

    /**
     * Enriches stored trombinoscope entries with live student info & photo URLs/data URIs.
     *
     * @param  list<array{user_id: string, fonction: string, photo_base64?: ?string}>  $entries
     * @return list<array{user_id: string, prenom: string, nom: string, niveau: ?string, apogee: ?string, fonction: string, photo: ?string, photo_base64: ?string}>
     */
    public function hydrate(array $entries, bool $includeInlineBase64 = false, ?string $photosUrl = null): array
    {
        if ($entries === []) {
            return [];
        }

        $ids = array_values(array_unique(array_column($entries, 'user_id')));
        $users = DB::table('users as u')
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->whereIn('u.id_utilisateur', $ids)
            ->get(['u.id_utilisateur', 'u.prenom', 'u.nom', 'e.niveau', 'e.apogee'])
            ->keyBy('id_utilisateur');

        $photoUrls = Photos::urls($ids);
        $storedPhotos = $includeInlineBase64 && DbSchema::hasTable('user_photos')
            ? DB::table('user_photos')->whereIn('id_utilisateur', $ids)->pluck('contenu', 'id_utilisateur')
            : collect();

        $out = [];
        foreach ($entries as $entry) {
            $id = (string) ($entry['user_id'] ?? '');
            $u = $users->get($id);
            $uploaded = isset($entry['photo_base64']) && is_string($entry['photo_base64']) && $entry['photo_base64'] !== ''
                ? $entry['photo_base64']
                : null;

            $photo = match (true) {
                $uploaded !== null => 'data:image/jpeg;base64,'.$uploaded,
                $photosUrl !== null && ($entry['photo_jointe'] ?? false) => "{$photosUrl}/{$id}",
                default => $photoUrls[$id] ?? null,
            };

            $inlineBase64 = null;
            if ($includeInlineBase64) {
                $inlineBase64 = $uploaded ?? ($storedPhotos->get($id) ?: null);
            }

            $out[] = [
                'user_id' => $id,
                'prenom' => $u ? (string) $u->prenom : '',
                'nom' => $u ? (string) $u->nom : '',
                'niveau' => $u?->niveau ? (string) $u->niveau : null,
                'apogee' => $u?->apogee ? (string) $u->apogee : null,
                'fonction' => (string) ($entry['fonction'] ?? ''),
                'photo' => $photo,
                'photo_base64' => $inlineBase64,
            ];
        }

        usort($out, static fn (array $a, array $b): int => Fonctions::rang($a['fonction']) <=> Fonctions::rang($b['fonction']));

        return $out;
    }

    /**
     * @return list<array{user_id: string, fonction: string, photo_base64?: ?string}>
     */
    public function lire(Model $demande): array
    {
        $contenu = DB::table($demande->getTable())->where('id', $demande->getKey())->value('trombinoscope');

        return is_string($contenu) ? (json_decode($contenu, true) ?? []) : [];
    }

    public function photoResponse(Model $demande, string $membre): Response
    {
        $photo = DB::getDriverName() === 'pgsql'
            ? DB::table(DB::raw($demande->getTable().' as d, json_array_elements(d.trombinoscope) as m'))
                ->where('d.id', $demande->getKey())
                ->whereRaw("m->>'user_id' = ?", [$membre])
                ->selectRaw("m->>'photo_base64' as photo")
                ->value('photo')
            : collect($this->lire($demande))->firstWhere('user_id', $membre)['photo_base64'] ?? null;
        abort_if(! is_string($photo) || $photo === '', 404);

        return response(base64_decode($photo), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=604800, immutable',
        ]);
    }

    /**
     * Persists any uploaded trombinoscope member photos into user_photos upon approval.
     *
     * @param  list<array{user_id: string, fonction: string, photo_base64?: ?string}>  $entries
     */
    public function syncPhotosToProfiles(array $entries): void
    {
        if (! DbSchema::hasTable('user_photos')) {
            return;
        }

        $now = now();
        foreach ($entries as $entry) {
            $base64 = $entry['photo_base64'] ?? null;
            if (! is_string($base64) || $base64 === '') {
                continue;
            }
            DB::table('user_photos')->updateOrInsert(
                ['id_utilisateur' => $entry['user_id']],
                ['contenu' => $base64, 'updated_at' => $now],
            );
        }
    }

    /**
     * Searches active verified students and annotates bureau/president eligibility.
     *
     * @return list<array{id: string, prenom: string, nom: string, niveau: ?string, apogee: ?string, photo: ?string, eligible_bureau: bool, eligible_president: bool, ineligible_reason: ?string}>
     */
    public function searchCandidates(string $query, ?int $exceptClubId = null): array
    {
        $q = Str::lower(trim($query));
        if (mb_strlen($q, 'UTF-8') < 2) {
            return [];
        }

        $like = '%'.addcslashes($q, '%_\\').'%';

        $rows = DB::table('users as u')
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->where('u.role', User::ROLE_ETUDIANT)
            ->whereNotNull('u.email_verified_at')
            ->when(User::canArchive(), fn ($b) => $b->whereNull('u.archived_at'))
            ->where(fn ($b) => $b
                ->whereRaw("lower(u.prenom || ' ' || u.nom) like ?", [$like])
                ->orWhereRaw("lower(u.nom || ' ' || u.prenom) like ?", [$like])
                ->orWhereRaw('lower(u.email) like ?', [$like])
                ->orWhere('e.apogee', 'like', $like))
            ->orderBy('u.nom')
            ->orderBy('u.prenom')
            ->limit(20)
            ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'e.niveau', 'e.apogee']);

        $ids = $rows->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $photos = Photos::urls($ids);
        $suspended = UserSanction::active()
            ->where('type', UserSanction::TYPE_SUSPENSION)
            ->whereIn('user_id', $ids)
            ->pluck('user_id')
            ->flip();
        $otherClubs = $this->activeBureauClubs($ids, $exceptClubId);

        return $rows->map(function (object $student) use ($photos, $suspended, $otherClubs): array {
            $reason = null;
            if ($suspended->has($student->id)) {
                $reason = __('Compte suspendu');
            } elseif (Niveaux::isFinalYear($student->niveau)) {
                $reason = __('Dernière année — non éligible');
            } elseif (! Niveaux::eligibleForBureau($student->niveau)) {
                $reason = __('Niveau non renseigné');
            } elseif (isset($otherClubs[$student->id])) {
                $reason = __('Déjà au bureau de :club', ['club' => $otherClubs[$student->id]]);
            }

            return [
                'id' => (string) $student->id,
                'prenom' => (string) $student->prenom,
                'nom' => (string) $student->nom,
                'niveau' => $student->niveau ? (string) $student->niveau : null,
                'apogee' => $student->apogee ? (string) $student->apogee : null,
                'photo' => $photos[$student->id] ?? null,
                'eligible_bureau' => $reason === null,
                'eligible_president' => $reason === null && Niveaux::eligibleForPresident($student->niveau),
                'ineligible_reason' => $reason,
            ];
        })->values()->all();
    }

    /**
     * Checks whether a user currently sits in an active bureau of any club (optionally excluding one club).
     */
    public function activeBureauClubFor(string $userId, ?int $exceptClubId = null): ?string
    {
        return $this->activeBureauClubs([$userId], $exceptClubId)[$userId] ?? null;
    }

    /**
     * @param  list<string>  $userIds
     * @return array<string, string>
     */
    private function activeBureauClubs(array $userIds, ?int $exceptClubId = null): array
    {
        if ($userIds === [] || ! DbSchema::hasTable('bureau') || ! DbSchema::hasTable('appartenir') || ! DbSchema::hasTable('club')) {
            return [];
        }

        return $this->access->currentBureau(DB::table('bureau as b'))
            ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
            ->join('club as c', 'c.id_club', '=', 'b.id_club')
            ->whereIn('ap.id_utilisateur', $userIds)
            ->when($exceptClubId !== null, fn ($q) => $q->where('b.id_club', '!=', $exceptClubId))
            ->pluck('c.nom', 'ap.id_utilisateur')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all();
    }
}
