<?php

namespace App\Http\Controllers\Clubs;

use App\Models\User;
use App\Models\UserSanction;
use App\Services\Clubs\BureauRules;
use App\Support\AnneeUniversitaire;
use App\Support\Fonctions;
use App\Support\TableKey;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * One bureau per club and academic year. Past mandates are history: they are never edited.
 */
class ClubMandateController extends ClubBaseController
{
    /** Functions held by one person each, in display order. Other functions are free text. */
    public const OFFICES = Fonctions::POSTES;

    /** Opens this year's mandate (or reopens it) and closes any other active one. */
    public function store(Request $request, int $club): JsonResponse
    {
        return $this->change($request, $club, 'manage_bureau', function (object $row) use ($request) {
            $reprendre = $request->validate(['reprendre' => ['nullable', 'boolean']])['reprendre'] ?? false;
            $retires = [];
            $year = AnneeUniversitaire::current();
            $bureaux = DB::table('bureau')->where('id_club', $row->id_club)->get();
            $yearOf = fn (object $b) => AnneeUniversitaire::current(CarbonImmutable::parse($b->date_debut_mandat));
            $thisYear = $bureaux->first(fn (object $b) => $yearOf($b)->debut === $year->debut);

            if ($thisYear?->statut_mandat === 'actif') {
                throw ValidationException::withMessages(['mandat' => __('Le mandat :annee est déjà ouvert.', ['annee' => $year->label()])]);
            }

            foreach ($bureaux->where('statut_mandat', 'actif') as $old) {
                DB::table('bureau')->where('id_bureau', $old->id_bureau)->update([
                    'statut_mandat' => 'termine',
                    'date_fin_mandat' => $old->date_fin_mandat ?? $yearOf($old)->end(),
                ]);
            }

            if ($thisYear !== null) {
                DB::table('bureau')->where('id_bureau', $thisYear->id_bureau)->update(['statut_mandat' => 'actif', 'date_fin_mandat' => null]);
                $rules = app(BureauRules::class);
                if ($reprendre) {
                    $retires = $rules->removeIneligible(bureauId: (int) $thisYear->id_bureau);
                    $this->reprendreAdhesions((int) $row->id_club, (int) $thisYear->id_bureau);
                } else {
                    DB::table('appartenir')
                        ->where('id_bureau', $thisYear->id_bureau)
                        ->whereNotIn('id_utilisateur', DB::table('adherer')->where('id_club', $row->id_club)->select('id_utilisateur'))
                        ->delete();
                    $retires = $rules->removeIneligible(bureauId: (int) $thisYear->id_bureau);
                }
            } else {
                TableKey::insert('bureau', 'id_bureau', [
                    'date_debut_mandat' => $year->start(),
                    'date_fin_mandat' => null,
                    'statut_mandat' => 'actif',
                    'id_club' => $row->id_club,
                ]);
            }
            $this->record($request, 'club.mandate_opened', $row, ['annee' => $year->label(), 'reprise' => (bool) $reprendre, 'retires' => $retires]);
            $message = __('Mandat :annee ouvert.', ['annee' => $year->label()]);
            if ($retires !== []) {
                $message .= ' '.__('Retirés du bureau car non éligibles : :noms.', ['noms' => implode(', ', array_column($retires, 'nom'))]);
            }

            return response()->json(['message' => $message, 'retires' => $retires], 201);
        });
    }

    private function reprendreAdhesions(int $clubId, int $bureauId): void
    {
        $today = today()->toDateString();
        $lignes = DB::table('appartenir as ap')
            ->where('ap.id_bureau', $bureauId)
            ->whereNotExists(fn ($q) => $q->from('adherer as ad')
                ->whereColumn('ad.id_utilisateur', 'ap.id_utilisateur')
                ->where('ad.id_club', $clubId))
            ->pluck('ap.id_utilisateur')
            ->map(static fn (string $id): array => ['id_club' => $clubId, 'id_utilisateur' => $id, 'date_adhesion' => $today])
            ->all();

        if ($lignes !== []) {
            DB::table('adherer')->insert($lignes);
        }
    }

    public function close(Request $request, int $club, int $bureau): JsonResponse
    {
        return $this->change($request, $club, 'manage_bureau', function (object $row) use ($request, $bureau) {
            $this->activeBureau($row, $bureau);
            DB::table('bureau')->where('id_bureau', $bureau)->update(['statut_mandat' => 'termine', 'date_fin_mandat' => today()->toDateString()]);
            $this->record($request, 'club.mandate_closed', $row, ['bureau' => $bureau]);

            return response()->json(['message' => __('Mandat clôturé.')]);
        });
    }

    /** Adds a club member to the bureau, or changes their function. */
    public function setMember(Request $request, int $club, int $bureau): JsonResponse
    {
        return $this->change($request, $club, 'manage_bureau', function (object $row) use ($request, $bureau) {
            $this->activeBureau($row, $bureau);
            $request->merge(['fonction' => Str::squish((string) $request->input('fonction'))]);
            $data = $request->validate([
                'id_utilisateur' => ['required', 'uuid'],
                'fonction' => ['required', 'string', 'max:50', 'regex:/^[\p{L}\p{M} \'’\-]+$/u'],
            ], attributes: ['id_utilisateur' => __('membre')]);

            $member = $data['id_utilisateur'];
            // "président" and "Président" are the same office; masculine/feminine variants share the same unique slot.
            $fonction = collect(self::OFFICES)->first(fn (string $o) => Str::lower($o) === Str::lower($data['fonction'])) ?? Fonctions::normaliser($data['fonction']);
            $slot = Fonctions::slot($fonction);

            if (! DB::table('adherer')->where('id_club', $row->id_club)->where('id_utilisateur', $member)->exists()) {
                throw ValidationException::withMessages(['id_utilisateur' => __('Seul un membre du club peut siéger au bureau.')]);
            }

            $student = User::find($member);
            if ($student === null || $student->role !== User::ROLE_ETUDIANT) {
                throw ValidationException::withMessages(['id_utilisateur' => __('Seul un étudiant peut siéger au bureau d’un club.')]);
            }

            $suspended = UserSanction::active()
                ->where('user_id', $member)
                ->where('type', UserSanction::TYPE_SUSPENSION)
                ->exists();
            if ($suspended) {
                throw ValidationException::withMessages(['id_utilisateur' => __('Un étudiant suspendu ne peut pas siéger au bureau d’un club.')]);
            }

            $niveau = DB::table('etudiant')->where('id_utilisateur', $member)->value('niveau');
            $refusal = app(BureauRules::class)->refusal($niveau, $fonction);
            if ($refusal !== null) {
                throw ValidationException::withMessages(['id_utilisateur' => $refusal]);
            }

            $otherClub = $this->access->currentBureau(DB::table('bureau as b'))
                ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
                ->join('club as c', 'c.id_club', '=', 'b.id_club')
                ->where('ap.id_utilisateur', $member)
                ->where('b.id_club', '!=', $row->id_club)
                ->first(['c.nom']);
            if ($otherClub !== null) {
                throw ValidationException::withMessages([
                    'id_utilisateur' => __('Cet étudiant siège déjà au bureau d’un autre club (:club) pour ce mandat.', ['club' => $otherClub->nom]),
                ]);
            }

            if ($slot !== null) {
                $taken = DB::table('appartenir')
                    ->where('id_bureau', $bureau)
                    ->where('id_utilisateur', '!=', $member)
                    ->pluck('fonction')
                    ->contains(fn (?string $existing) => Fonctions::slot($existing) === $slot);

                if ($taken) {
                    throw ValidationException::withMessages(['fonction' => __('La fonction « :fonction » est déjà occupée.', ['fonction' => __($fonction)])]);
                }
            }

            DB::table('appartenir')->updateOrInsert(['id_bureau' => $bureau, 'id_utilisateur' => $member], ['fonction' => $fonction]);
            $this->record($request, 'club.bureau_member_set', $row, ['bureau' => $bureau, 'member' => $member, 'fonction' => $fonction]);

            return response()->json(['message' => __('Bureau mis à jour.')]);
        });
    }

    public function removeMember(Request $request, int $club, int $bureau, string $member): JsonResponse
    {
        return $this->change($request, $club, 'manage_bureau', function (object $row) use ($request, $bureau, $member) {
            $this->activeBureau($row, $bureau);
            abort_unless(Str::isUuid($member), 404);

            $removed = DB::table('appartenir')->where('id_bureau', $bureau)->where('id_utilisateur', $member)->delete();
            abort_if($removed === 0, 404, __('Membre du bureau introuvable.'));
            $this->record($request, 'club.bureau_member_removed', $row, ['bureau' => $bureau, 'member' => $member]);

            return response()->json(['message' => __('Retiré du bureau.')]);
        });
    }

    /** The bureau must belong to this club and be this year's open mandate. */
    private function activeBureau(object $club, int $bureau): void
    {
        $row = DB::table('bureau')->where('id_bureau', $bureau)->where('id_club', $club->id_club)->first();
        abort_if($row === null, 404, __('Mandat introuvable.'));

        $year = AnneeUniversitaire::current(CarbonImmutable::parse($row->date_debut_mandat));
        if ($row->statut_mandat !== 'actif' || $year->debut !== AnneeUniversitaire::current()->debut) {
            throw ValidationException::withMessages(['mandat' => __('Ce mandat est terminé : il ne peut plus être modifié.')]);
        }
    }
}
