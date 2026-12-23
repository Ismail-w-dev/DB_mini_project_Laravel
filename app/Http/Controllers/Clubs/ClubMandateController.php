<?php

namespace App\Http\Controllers\Clubs;

use App\Support\AnneeUniversitaire;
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
    public const OFFICES = ['Président', 'Vice-président', 'Secrétaire général', 'Trésorier'];

    /** Maps normalized masculine/feminine variants to their unique office slot. */
    private const OFFICE_SLOTS = [
        'president' => 'Président',
        'presidente' => 'Président',
        'vice-president' => 'Vice-président',
        'vice-presidente' => 'Vice-président',
        'secretaire general' => 'Secrétaire général',
        'secretaire generale' => 'Secrétaire général',
        'tresorier' => 'Trésorier',
        'tresoriere' => 'Trésorier',
    ];

    /** Opens this year's mandate (or reopens it) and closes any other active one. */
    public function store(Request $request, int $club): JsonResponse
    {
        return $this->change($request, $club, 'manage_bureau', function (object $row) use ($request) {
            $year = AnneeUniversitaire::current();
            $bureaux = DB::table('bureau')->where('id_club', $row->id_club)->get();
            $yearOf = fn (object $b) => AnneeUniversitaire::current(CarbonImmutable::parse($b->date_debut_mandat));
            $thisYear = $bureaux->first(fn (object $b) => $yearOf($b)->debut === $year->debut);

            if ($thisYear?->statut_mandat === 'actif') {
                throw ValidationException::withMessages(['mandat' => "Le mandat {$year->label()} est déjà ouvert."]);
            }

            foreach ($bureaux->where('statut_mandat', 'actif') as $old) {
                DB::table('bureau')->where('id_bureau', $old->id_bureau)->update([
                    'statut_mandat' => 'termine',
                    'date_fin_mandat' => $old->date_fin_mandat ?? $yearOf($old)->end(),
                ]);
            }

            if ($thisYear !== null) {
                DB::table('bureau')->where('id_bureau', $thisYear->id_bureau)->update(['statut_mandat' => 'actif', 'date_fin_mandat' => null]);
            } else {
                TableKey::insert('bureau', 'id_bureau', [
                    'date_debut_mandat' => $year->start(),
                    'date_fin_mandat' => null,
                    'statut_mandat' => 'actif',
                    'id_club' => $row->id_club,
                ]);
            }
            $this->record($request, 'club.mandate_opened', $row, ['annee' => $year->label()]);

            return response()->json(['message' => "Mandat {$year->label()} ouvert."], 201);
        });
    }

    public function close(Request $request, int $club, int $bureau): JsonResponse
    {
        return $this->change($request, $club, 'manage_bureau', function (object $row) use ($request, $bureau) {
            $this->activeBureau($row, $bureau);
            DB::table('bureau')->where('id_bureau', $bureau)->update(['statut_mandat' => 'termine', 'date_fin_mandat' => today()->toDateString()]);
            $this->record($request, 'club.mandate_closed', $row, ['bureau' => $bureau]);

            return response()->json(['message' => 'Mandat clôturé.']);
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
            ], attributes: ['id_utilisateur' => 'membre']);

            $member = $data['id_utilisateur'];
            // "président" and "Président" are the same office; masculine/feminine variants share the same unique slot.
            $normalized = Str::lower(Str::ascii($data['fonction']));
            $fonction = collect(self::OFFICES)->first(fn (string $o) => Str::lower($o) === Str::lower($data['fonction'])) ?? $data['fonction'];
            $slot = self::OFFICE_SLOTS[$normalized] ?? null;

            if (! DB::table('adherer')->where('id_club', $row->id_club)->where('id_utilisateur', $member)->exists()) {
                throw ValidationException::withMessages(['id_utilisateur' => 'Seul un membre du club peut siéger au bureau.']);
            }

            if ($slot !== null) {
                $taken = DB::table('appartenir')
                    ->where('id_bureau', $bureau)
                    ->where('id_utilisateur', '!=', $member)
                    ->pluck('fonction')
                    ->contains(fn (?string $existing) => (self::OFFICE_SLOTS[Str::lower(Str::ascii(Str::squish((string) $existing)))] ?? null) === $slot);

                if ($taken) {
                    throw ValidationException::withMessages(['fonction' => "La fonction « {$fonction} » est déjà occupée."]);
                }
            }

            DB::table('appartenir')->updateOrInsert(['id_bureau' => $bureau, 'id_utilisateur' => $member], ['fonction' => $fonction]);
            $this->record($request, 'club.bureau_member_set', $row, ['bureau' => $bureau, 'member' => $member, 'fonction' => $fonction]);

            return response()->json(['message' => 'Bureau mis à jour.']);
        });
    }

    public function removeMember(Request $request, int $club, int $bureau, string $member): JsonResponse
    {
        return $this->change($request, $club, 'manage_bureau', function (object $row) use ($request, $bureau, $member) {
            $this->activeBureau($row, $bureau);
            abort_unless(Str::isUuid($member), 404);

            $removed = DB::table('appartenir')->where('id_bureau', $bureau)->where('id_utilisateur', $member)->delete();
            abort_if($removed === 0, 404, 'Membre du bureau introuvable.');
            $this->record($request, 'club.bureau_member_removed', $row, ['bureau' => $bureau, 'member' => $member]);

            return response()->json(['message' => 'Retiré du bureau.']);
        });
    }

    /** The bureau must belong to this club and be this year's open mandate. */
    private function activeBureau(object $club, int $bureau): void
    {
        $row = DB::table('bureau')->where('id_bureau', $bureau)->where('id_club', $club->id_club)->first();
        abort_if($row === null, 404, 'Mandat introuvable.');

        $year = AnneeUniversitaire::current(CarbonImmutable::parse($row->date_debut_mandat));
        if ($row->statut_mandat !== 'actif' || $year->debut !== AnneeUniversitaire::current()->debut) {
            throw ValidationException::withMessages(['mandat' => 'Ce mandat est terminé : il ne peut plus être modifié.']);
        }
    }
}
