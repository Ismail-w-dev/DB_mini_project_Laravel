<?php

namespace App\Http\Controllers\Clubs;

use App\Models\User;
use App\Models\UserSanction;
use App\Services\Administration\AuditService;
use App\Services\Clubs\BureauRules;
use App\Services\Clubs\ClubAccess;
use App\Services\Clubs\Renouvellement;
use App\Services\Clubs\Succession;
use App\Support\AnneeUniversitaire;
use App\Support\Fonctions;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * One open bureau per club at a time. Past mandates are history: they are never edited.
 */
class ClubMandateController extends ClubBaseController
{
    /** Functions held by one person each, in display order. Other functions are free text. */
    public const OFFICES = Fonctions::POSTES;

    public function __construct(
        ClubAccess $access,
        AuditService $audit,
        private Renouvellement $renouvellement,
        private Succession $succession,
    ) {
        parent::__construct($access, $audit);
    }

    /** Opens this year's mandate and asks the person in charge for the new bureau, or gives the closed bureau its rights back. */
    public function store(Request $request, int $club): JsonResponse
    {
        $data = $request->validate([
            'reprendre' => ['nullable', 'boolean'],
            'echeance' => ['nullable', 'date_format:Y-m-d', 'after:today', 'before:+3 months'],
        ]);
        $reprendre = (bool) ($data['reprendre'] ?? false);

        return $this->change($request, $club, 'manage_bureau', function (object $row) use ($request, $reprendre, $data) {
            $year = AnneeUniversitaire::current();
            $retires = $this->renouvellement->ouvrir((int) $row->id_club, $reprendre);
            $this->record($request, 'club.mandate_opened', $row, ['annee' => $year->label(), 'reprise' => $reprendre, 'retires' => $retires]);

            $message = __('Mandat :annee ouvert.', ['annee' => $year->label()]);
            if ($retires !== []) {
                $message .= ' '.__('Retirés du bureau car non éligibles : :noms.', ['noms' => implode(', ', array_column($retires, 'nom'))]);
            }
            if (! $reprendre) {
                $envoi = $this->renouvellement->prevenir($request->user(), collect([$row]), $data['echeance'] ?? null);
                $appels = $this->renouvellement->appeler($request->user(), $this->renouvellement->aAppeler($envoi['orphelins']));
                if ($envoi['prevenus'] !== []) {
                    $message .= ' '.__('Le responsable du club a reçu la demande de trombinoscope.');
                } elseif ($appels !== []) {
                    $message .= ' '.__('Le club n’a plus de responsable : un appel a été envoyé aux étudiants.');
                }
            }

            return response()->json(['message' => $message, 'retires' => $retires], 201);
        });
    }

    public function close(Request $request, int $club, int $bureau): JsonResponse
    {
        return $this->change($request, $club, 'manage_bureau', function (object $row) use ($request, $bureau) {
            $this->activeBureau($row, $bureau);
            $this->renouvellement->cloturer((int) $row->id_club);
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

            $clubId = (int) $row->id_club;
            $ancien = $this->succession->enCharge([$clubId])[$clubId] ?? null;
            $vide = DB::table('appartenir')->where('id_bureau', $bureau)->doesntExist();
            DB::table('appartenir')->updateOrInsert(['id_bureau' => $bureau, 'id_utilisateur' => $member], ['fonction' => $fonction]);
            if ($vide) {
                $this->succession->terminer($clubId, $ancien, [$member]);
            }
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
