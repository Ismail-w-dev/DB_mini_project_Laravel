<?php

namespace App\Http\Controllers\Activites;

use App\Enums\StatutActivite;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Activites\ActiviteAccess;
use App\Services\Administration\AuditService;
use App\Services\Administration\CommunicationService;
use App\Services\Reservations\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActiviteCycleController extends Controller
{
    public function __construct(
        private ActiviteAccess $access,
        private AuditService $audit,
        private ReservationService $reservations,
    ) {}

    public function realiser(Request $request, int $id): JsonResponse
    {
        DB::transaction(function () use ($request, $id) {
            $activite = $this->activiteGeree($request->user(), $id);
            $data = $request->validate(
                ['cout_reel' => ['required', 'numeric', 'min:0', 'max:99999999.99']],
                attributes: ['cout_reel' => __('coût réel')],
            );
            $this->access->exigerStatut($activite, [StatutActivite::Validee], __('Seule une activité validée peut être déclarée réalisée.'));

            if (substr((string) $activite->date_activite, 0, 10) > today()->toDateString()) {
                throw ValidationException::withMessages(['cout_reel' => __('Cette activité n’a pas encore eu lieu.')]);
            }

            DB::table('activite')->where('id_activite', $id)->update([
                'statut' => StatutActivite::Realisee->value,
                'cout_reel' => $data['cout_reel'],
            ]);
            $this->tracer($request, 'activite.realisee', $activite, ['cout_reel' => (float) $data['cout_reel']]);
        });

        return response()->json(['message' => __('Activité déclarée réalisée.')]);
    }

    public function archiver(Request $request, int $id): JsonResponse
    {
        abort_unless($this->access->isStaff($request->user()), 403);

        DB::transaction(function () use ($request, $id) {
            $activite = $this->access->trouver($id, verrou: true);
            $this->access->exigerStatut($activite, [StatutActivite::Realisee], __('Seule une activité réalisée peut être archivée.'));
            DB::table('activite')->where('id_activite', $id)->update(['statut' => StatutActivite::Archivee->value]);
            $this->tracer($request, 'activite.archivee', $activite);
        });

        return response()->json(['message' => __('Activité archivée.')]);
    }

    public function annuler(Request $request, int $id, CommunicationService $messages): JsonResponse
    {
        $user = $request->user();

        [$activite, $motif] = DB::transaction(function () use ($request, $user, $id) {
            $activite = $this->activiteGeree($user, $id);
            $motif = $request->validate(
                ['commentaire' => ['required', 'string', 'max:1000']],
                ['commentaire.required' => __('Précisez le motif de l’annulation.')],
            )['commentaire'];
            $this->access->exigerStatut($activite, [StatutActivite::EnAttente, StatutActivite::Validee], __('Cette activité ne peut plus être annulée.'));

            DB::table('activite')->where('id_activite', $id)->update(['statut' => StatutActivite::Annulee->value]);
            $this->reservations->liberer($id);
            $this->tracer($request, 'activite.annulee', $activite, ['reason' => $motif]);

            return [$activite, $motif];
        });

        $nom = (string) $activite->nom;
        $messages->notifyUsers(
            sender: $user,
            recipients: $this->access->organisateurs($activite)
                ->concat($this->access->participants($id))
                ->reject(fn (User $destinataire) => $destinataire->is($user)),
            audienceType: 'activite',
            audienceTarget: (string) $id,
            audienceLabel: fn () => __('Organisateurs et inscrits'),
            category: 'important',
            subject: fn () => __('Activité annulée — :nom', ['nom' => $nom]),
            body: fn () => __("L’activité « :nom » a été annulée.\n\nMotif : :motif", ['nom' => $nom, 'motif' => $motif]),
            senderName: 'Service de la Vie Estudiantine — ENSET',
        );

        return response()->json(['message' => __('Activité annulée. Les organisateurs et les inscrits sont prévenus.')]);
    }

    private function activiteGeree(User $user, int $id): object
    {
        $activite = $this->access->trouver($id, verrou: true);
        abort_unless($this->access->peutGerer($user, $activite, $this->access->clubsDe($id)), 403, __('Vous n’avez pas le droit de modifier cette activité.'));

        return $activite;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function tracer(Request $request, string $action, object $activite, array $metadata = []): void
    {
        $this->audit->record(
            actor: $request->user(),
            action: $action,
            targetType: 'activite',
            targetId: (string) $activite->id_activite,
            targetLabel: (string) $activite->nom,
            metadata: $metadata,
            request: $request,
        );
    }
}
