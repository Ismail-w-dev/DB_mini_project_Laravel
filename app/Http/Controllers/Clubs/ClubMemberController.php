<?php

namespace App\Http\Controllers\Clubs;

use App\Enums\SanctionCapability;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ClubMemberController extends ClubBaseController
{
    /** Students who can be added: confirmed accounts that are not members yet. */
    public function candidates(Request $request, int $club): JsonResponse
    {
        $row = $this->club($request->user(), $club);
        abort_unless($this->access->abilities($request->user(), $row)['add_members'], 403, 'Vous ne pouvez pas ajouter de membres.');

        $q = Str::lower(trim((string) $request->query('q', '')));
        // Three characters at least, so the student directory cannot be listed wholesale.
        if (mb_strlen($q) < 3) {
            return response()->json(['data' => []]);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';

        $students = User::query()
            ->with('etudiant')
            ->where('role', User::ROLE_ETUDIANT)
            ->whereNotNull('email_verified_at')
            ->whereNotIn('id_utilisateur', DB::table('adherer')->where('id_club', $club)->select('id_utilisateur'))
            ->where(fn (Builder $b) => $b
                ->whereRaw("lower(prenom || ' ' || nom) like ?", [$like])
                ->orWhereRaw('lower(email) like ?', [$like])
                ->orWhereHas('etudiant', fn (Builder $e) => $e->where('apogee', 'like', $like)))
            ->orderBy('nom')->orderBy('prenom')
            ->limit(8)
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id_utilisateur,
                'prenom' => $user->prenom,
                'nom' => $user->nom,
                'apogee' => $user->etudiant?->apogee,
                'niveau' => $user->etudiant?->niveau,
            ]);

        return response()->json(['data' => $students]);
    }

    public function store(Request $request, int $club): JsonResponse
    {
        return $this->change($request, $club, 'add_members', function (object $row) use ($request) {
            $id = (string) $request->input('id_utilisateur');
            $student = Str::isUuid($id) ? User::find($id) : null;

            $error = match (true) {
                $student === null || $student->role !== User::ROLE_ETUDIANT || ! $student->hasVerifiedEmail() => 'Choisissez un étudiant avec un compte confirmé.',
                $student->isSuspended() || $student->hasRestriction(SanctionCapability::JoinClub) => 'Cet étudiant ne peut pas adhérer à un club pour le moment.',
                DB::table('adherer')->where('id_club', $row->id_club)->where('id_utilisateur', $id)->exists() => 'Cet étudiant est déjà membre.',
                default => null,
            };
            if ($error !== null) {
                throw ValidationException::withMessages(['id_utilisateur' => $error]);
            }

            DB::table('adherer')->insert(['id_club' => $row->id_club, 'id_utilisateur' => $id, 'date_adhesion' => today()->toDateString()]);
            $this->record($request, 'club.member_added', $row, ['member' => $id]);

            return response()->json(['message' => 'Membre ajouté.'], 201);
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
                    'membre' => 'Ce membre siège au bureau : retirez-le d’abord du bureau.',
                ]);
            }

            $removed = DB::table('adherer')->where('id_club', $row->id_club)->where('id_utilisateur', $member)->delete();
            abort_if($removed === 0, 404, 'Membre introuvable.');
            $this->record($request, 'club.member_removed', $row, ['member' => $member]);

            return response()->json(['message' => 'Membre retiré du club.']);
        });
    }
}
