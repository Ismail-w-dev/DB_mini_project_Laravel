<?php

namespace App\Http\Controllers\Clubs;

use App\Enums\SanctionCapability;
use App\Models\User;
use App\Models\UserSanction;
use App\Services\Clubs\ClubMemberImport;
use App\Support\DbSchema;
use App\Support\RosterSpreadsheetParser;
use App\Support\XlsxWriter;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ClubMemberController extends ClubBaseController
{
    /** Students who can be added: confirmed accounts that are not members yet. */
    public function candidates(Request $request, int $club): JsonResponse
    {
        $row = $this->club($request->user(), $club);
        abort_unless($this->access->abilities($request->user(), $row)['add_members'], 403, __('Vous ne pouvez pas ajouter de membres.'));

        $q = Str::lower(trim((string) $request->query('q', '')));
        // Three characters at least, so the student directory cannot be listed wholesale.
        if (mb_strlen($q) < 3) {
            return response()->json(['data' => []]);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';

        // Single JOIN query (avoids eager-loading query + orWhereHas subquery).
        $students = DB::table('users as u')
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->where('u.role', User::ROLE_ETUDIANT)
            ->whereNotNull('u.email_verified_at')
            ->when(User::canArchive(), fn (Builder $b) => $b->whereNull('u.archived_at'))
            ->whereNotExists(fn (Builder $s) => $s
                ->from('adherer as ad')
                ->where('ad.id_club', $club)
                ->whereColumn('ad.id_utilisateur', 'u.id_utilisateur'))
            ->where(fn (Builder $b) => $b
                ->whereRaw("lower(u.prenom || ' ' || u.nom) like ?", [$like])
                ->orWhereRaw('lower(u.email) like ?', [$like])
                ->orWhere('e.apogee', 'like', $like))
            ->orderBy('u.nom')->orderBy('u.prenom')
            ->limit(8)
            ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'e.apogee', 'e.niveau'])
            ->map(fn ($student) => [
                'id' => $student->id,
                'prenom' => $student->prenom,
                'nom' => $student->nom,
                'apogee' => $student->apogee,
                'niveau' => $student->niveau,
            ]);

        return response()->json(['data' => $students]);
    }

    public function store(Request $request, int $club): JsonResponse
    {
        return $this->change($request, $club, 'add_members', function (object $row) use ($request) {
            $id = (string) $request->input('id_utilisateur');
            $student = Str::isUuid($id) ? User::find($id) : null;

            $error = null;
            if ($student === null || $student->role !== User::ROLE_ETUDIANT || ! $student->hasVerifiedEmail()) {
                $error = __('Choisissez un étudiant avec un compte confirmé.');
            } elseif ($this->studentBlockedFromJoining($student)) {
                $error = __('Cet étudiant ne peut pas adhérer à un club pour le moment.');
            } elseif (DB::table('adherer')->where('id_club', $row->id_club)->where('id_utilisateur', $id)->exists()) {
                $error = __('Cet étudiant est déjà membre.');
            }

            if ($error !== null) {
                throw ValidationException::withMessages(['id_utilisateur' => $error]);
            }

            DB::table('adherer')->insert(['id_club' => $row->id_club, 'id_utilisateur' => $id, 'date_adhesion' => today()->toDateString()]);
            $this->record($request, 'club.member_added', $row, ['member' => $id]);

            return response()->json(['message' => __('Membre ajouté.')], 201);
        });
    }

    public function template(Request $request, int $club): Response
    {
        $row = $this->club($request->user(), $club);
        abort_unless($this->access->abilities($request->user(), $row)['add_members'], 403, __('Vous ne pouvez pas ajouter de membres.'));

        return XlsxWriter::download([['Nom', 'Prénom', 'Apogée']], 'inscriptions-club.xlsx');
    }

    public function import(Request $request, int $club, ClubMemberImport $imports): JsonResponse
    {
        abort_unless(DbSchema::hasTable('club_pending_members'), 503, __('L’import des inscriptions n’est pas encore activé.'));

        return $this->change($request, $club, 'add_members', function (object $row) use ($request, $imports) {
            $request->validate([
                'file' => ['required', 'file', 'max:'.RosterSpreadsheetParser::MAX_FILE_KB],
                'apercu' => ['nullable', 'boolean'],
            ]);

            $lines = $imports->read($request->file('file'), (int) $row->id_club);
            $counts = array_count_values(array_column($lines, 'statut'));
            $added = $counts['ajoute'] ?? 0;
            $waiting = $counts['en_attente'] ?? 0;

            if (! $request->boolean('apercu')) {
                $imports->apply($lines, (int) $row->id_club);
                $this->record($request, 'club.members_imported', $row, $counts);
            }

            return response()->json([
                'message' => __(':ajoutes membres ajoutés, :attente en attente d’activation.', ['ajoutes' => $added, 'attente' => $waiting]),
                'resume' => $counts,
                'lignes' => array_map(static fn (array $line): array => Arr::except($line, ['id', 'apogee']), $lines),
            ]);
        });
    }

    public function destroy(Request $request, int $club, string $member): JsonResponse
    {
        return $this->change($request, $club, 'manage_members', function (object $row) use ($request, $member) {
            abort_unless(Str::isUuid($member), 404);

            $inBureau = DB::table('appartenir as ap')
                ->join('bureau as b', 'b.id_bureau', '=', 'ap.id_bureau')
                ->where('b.id_club', $row->id_club)
                ->where('b.statut_mandat', 'actif')
                ->where('ap.id_utilisateur', $member)
                ->exists();
            if ($inBureau) {
                throw ValidationException::withMessages([
                    'membre' => __('Ce membre siège au bureau : retirez-le d’abord du bureau.'),
                ]);
            }

            $removed = DB::table('adherer')->where('id_club', $row->id_club)->where('id_utilisateur', $member)->delete();
            abort_if($removed === 0, 404, __('Membre introuvable.'));
            $this->record($request, 'club.member_removed', $row, ['member' => $member]);

            return response()->json(['message' => __('Membre retiré du club.')]);
        });
    }

    /** Checks suspension and JoinClub restriction in a single query. */
    private function studentBlockedFromJoining(User $student): bool
    {
        $sanctions = UserSanction::active()
            ->where('user_id', $student->id_utilisateur)
            ->get(['type', 'capabilities']);

        return $sanctions->contains(
            fn (UserSanction $s) => $s->type === UserSanction::TYPE_SUSPENSION
                || in_array(SanctionCapability::JoinClub->value, $s->capabilities ?? [], true),
        );
    }
}
