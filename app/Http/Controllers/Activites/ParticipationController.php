<?php

namespace App\Http\Controllers\Activites;

use App\Enums\StatutActivite;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Activites\ActiviteAccess;
use App\Services\Administration\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ParticipationController extends Controller
{
    public function __construct(
        private ActiviteAccess $access,
        private AuditService $audit,
    ) {}

    public function index(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $activite = $this->access->trouver($id);
        $clubs = $this->access->clubsDe($id);
        abort_unless($this->access->peutConsulter($user, $activite, $clubs), 403, __('Vous n’avez pas accès à cette liste.'));

        return response()->json([
            'participants' => DB::table('participer as pa')
                ->join('users as u', 'u.id_utilisateur', '=', 'pa.id_utilisateur')
                ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
                ->where('pa.id_activite', $id)
                ->orderBy('u.nom')->orderBy('u.prenom')
                ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'e.apogee', 'e.niveau']),
            'pointage' => $this->pointageOuvert($activite) && $this->access->peutGerer($user, $activite, $clubs),
        ]);
    }

    public function inscrire(Request $request, int $id): JsonResponse
    {
        $user = $this->etudiant($request);

        $cree = DB::transaction(function () use ($user, $id) {
            $this->exigerInscriptionsOuvertes($this->access->trouver($id, verrou: true));
            $ligne = ['id_utilisateur' => $user->getKey(), 'id_activite' => $id];

            return ! DB::table('participer')->where($ligne)->exists() && DB::table('participer')->insert($ligne);
        });

        return response()->json(['message' => __('Inscription enregistrée.')], $cree ? 201 : 200);
    }

    public function desinscrire(Request $request, int $id): JsonResponse
    {
        $user = $this->etudiant($request);

        DB::transaction(function () use ($user, $id) {
            $this->exigerInscriptionsOuvertes($this->access->trouver($id, verrou: true));
            DB::table('participer')->where('id_activite', $id)->where('id_utilisateur', $user->getKey())->delete();
        });

        return response()->json(['message' => __('Inscription annulée.')]);
    }

    public function pointer(Request $request, int $id): JsonResponse
    {
        $presents = DB::transaction(function () use ($request, $id) {
            $activite = $this->access->trouver($id, verrou: true);
            abort_unless($this->access->peutGerer($request->user(), $activite, $this->access->clubsDe($id)), 403, __('Vous n’avez pas le droit de modifier cette activité.'));
            abort_unless($this->pointageOuvert($activite), 409, __('Le pointage est possible à partir du jour de l’activité et jusqu’à son archivage.'));

            $presents = $request->validate(['presents' => ['present', 'array'], 'presents.*' => ['uuid']])['presents'];
            $absents = DB::table('participer')
                ->where('id_activite', $id)
                ->whereNotIn('id_utilisateur', $presents)
                ->delete();

            $this->audit->record(
                actor: $request->user(),
                action: 'activite.pointage',
                targetType: 'activite',
                targetId: (string) $id,
                targetLabel: (string) $activite->nom,
                metadata: ['absents' => $absents],
                request: $request,
            );

            return DB::table('participer')->where('id_activite', $id)->count();
        });

        return response()->json([
            'message' => trans_choice('{0} Pointage enregistré : aucun présent.|{1} Pointage enregistré : :count présent.|[2,*] Pointage enregistré : :count présents.', $presents),
            'presents' => $presents,
        ]);
    }

    private function etudiant(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->role === User::ROLE_ETUDIANT, 403, __('Seuls les étudiants s’inscrivent aux activités.'));

        return $user;
    }

    private function exigerInscriptionsOuvertes(object $activite): void
    {
        $this->access->exigerStatut($activite, [StatutActivite::Validee], __('Les inscriptions à cette activité sont fermées.'));
        abort_if(substr((string) $activite->date_activite, 0, 10) < today()->toDateString(), 409, __('Les inscriptions à cette activité sont fermées.'));
    }

    private function pointageOuvert(object $activite): bool
    {
        return in_array($activite->statut, [StatutActivite::Validee->value, StatutActivite::Realisee->value], true)
            && substr((string) $activite->date_activite, 0, 10) <= today()->toDateString();
    }
}
