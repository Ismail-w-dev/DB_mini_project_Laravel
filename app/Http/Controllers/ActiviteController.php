<?php

namespace App\Http\Controllers;

use App\Enums\SanctionCapability;
use App\Enums\StatutActivite;
use App\Models\ClubSanction;
use App\Models\User;
use App\Services\Administration\CommunicationService;
use App\Services\DashboardScope;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ActiviteController extends Controller
{
    public function __construct(private DashboardService $dashboard) {}

    private function estPresident(?string $fonction): bool
    {
        return in_array(Str::lower(Str::ascii(trim((string) $fonction))), ['president', 'presidente'], true);
    }

    private function clubsPresides(User $user, DashboardScope $scope): array
    {
        if ($user->role !== User::ROLE_ETUDIANT || $scope->type !== DashboardScope::BUREAU) {
            return [];
        }

        $clubs = [];
        foreach ($scope->clubs as $club) {
            if ($this->estPresident($club['fonction'])) {
                $clubs[$club['id']] = $club['nom'];
            }
        }

        return $clubs;
    }

    private function blocage(User $user, int $clubId): ?string
    {
        $action = SanctionCapability::ProposeActivity;
        if ($user->hasRestriction($action)) {
            return 'Votre compte ne peut pas proposer d’activité actuellement.';
        }

        foreach (ClubSanction::active()->where('club_id', $clubId)->get() as $sanction) {
            if ($sanction->type === ClubSanction::TYPE_SUSPENSION || in_array($action->value, $sanction->capabilities ?? [], true)) {
                return 'Une sanction empêche ce club de proposer une activité.';
            }
        }

        return null;
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $scope = $this->dashboard->scopeFor($user);
        $clubs = [];
        foreach ($this->clubsPresides($user, $scope) as $id => $nom) {
            $clubs[] = ['id' => $id, 'nom' => $nom, 'blocage' => $this->blocage($user, $id)];
        }

        $query = DB::table('activite as a')
            ->join('proposer as p', 'p.id_activite', '=', 'a.id_activite')
            ->join('club as c', 'c.id_club', '=', 'p.id_club');

        $etudiant = $scope->type === DashboardScope::ETUDIANT;
        if ($etudiant) {
            $mesClubs = DB::table('adherer')->where('id_utilisateur', $user->getKey())->select('id_club');
            $query->whereIn('c.id_club', $mesClubs)->where('a.statut', 'validee');
        } elseif (! $scope->isGlobal()) {
            $query->whereIn('c.id_club', $scope->clubIds);
        }

        $query->select('a.id_activite', 'a.nom', 'a.description', 'a.date_activite', 'a.heure_debut',
            'a.heure_fin', 'a.lieu', 'a.statut', 'c.nom as club', 'c.id_club');

        if (! $etudiant) {
            $query->addSelect('a.budget');
            $query->addSelect(['commentaire' => DB::table('decider')
                ->select('commentaire')->whereColumn('id_activite', 'a.id_activite')
                ->orderByDesc('date_decision')->limit(1)]);
        }

        $query->addSelect(['nb_clubs' => DB::table('proposer')
            ->selectRaw('count(*)')->whereColumn('id_activite', 'a.id_activite')]);
        $lignes = $query->orderByDesc('a.date_activite')->orderBy('c.nom')->get();
        $activites = [];
        foreach ($lignes->groupBy('id_activite') as $groupe) {
            $a = $groupe->first();
            $a->club = $groupe->pluck('club')->implode(', ');
            $a->modifiable = $a->statut === 'en_attente' && $a->nb_clubs === 1
                && collect($clubs)->contains(fn ($c) => $c['id'] === $a->id_club && ! $c['blocage']);
            unset($a->nb_clubs);
            $activites[] = $a;
        }

        return response()->json(['activites' => $activites, 'clubs' => $clubs]);
    }

    private function proposition(Request $request): array
    {
        $user = $request->user();
        $clubs = $this->clubsPresides($user, $this->dashboard->scopeFor($user));
        $clubId = $request->integer('id_club');
        abort_unless(isset($clubs[$clubId]), 403, 'Seul le président de ce club peut proposer une activité.');
        $motif = $this->blocage($user, $clubId);
        if ($motif !== null) {
            abort(403, $motif);
        }

        return $request->validate([
            'id_club' => ['required', 'integer'],
            'nom' => ['required', 'string', 'max:50'],
            'description' => ['required', 'string', 'max:2000'],
            'date_activite' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
            'lieu' => ['required', 'string', 'max:50'],
            'budget' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
        ], [
            'date_activite.after_or_equal' => 'Choisissez aujourd’hui ou une date future.',
            'heure_fin.after' => 'La fin doit être après le début.',
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->proposition($request);
        $clubId = $data['id_club'];
        unset($data['id_club']);
        $data['statut'] = StatutActivite::EnAttente->value;

        $id = DB::transaction(function () use ($data, $clubId) {
            $id = DB::table('activite')->insertGetId($data, 'id_activite');
            DB::table('proposer')->insert(['id_activite' => $id, 'id_club' => $clubId]);

            return $id;
        });

        return response()->json(['id' => $id, 'message' => 'Proposition transmise.'], 201);
    }

    private function enAttente(int $id): void
    {
        $activite = DB::table('activite')->where('id_activite', $id)->lockForUpdate()->first();
        abort_unless($activite, 404);
        abort_if($activite->statut !== 'en_attente', 409, 'Cette activité n’est plus en attente.');
    }

    public function update(Request $request, int $id)
    {
        $data = $this->proposition($request);
        $clubId = (int) $data['id_club'];
        unset($data['id_club']);

        DB::transaction(function () use ($id, $clubId, $data) {
            $this->enAttente($id);
            $clubs = DB::table('proposer')->where('id_activite', $id)->pluck('id_club');
            abort_unless($clubs->count() === 1 && (int) $clubs->first() === $clubId, 403);
            DB::table('activite')->where('id_activite', $id)->update($data);
        });

        return response()->json(['message' => 'Proposition modifiée.']);
    }

    public function decider(Request $request, int $id, CommunicationService $messages)
    {
        abort_unless($request->user()->role === User::ROLE_RESPONSABLE, 403);
        $data = $request->validate([
            'statut' => ['required', 'in:validee,refusee'],
            'commentaire' => ['required_if:statut,refusee', 'nullable', 'string', 'max:1000'],
        ], ['commentaire.required_if' => 'Précisez le motif du refus.']);

        DB::transaction(function () use ($request, $data, $id, $messages) {
            $this->enAttente($id);
            abort_unless(DB::table('proposer')->where('id_activite', $id)->exists(), 404);

            DB::table('decider')->insert([
                'id_activite' => $id,
                'id_utilisateur' => $request->user()->getKey(),
                'statut_validation' => $data['statut'],
                'date_decision' => now(),
                'commentaire' => $data['commentaire'] ?? null,
            ]);
            DB::table('activite')->where('id_activite', $id)->update(['statut' => $data['statut']]);
            $this->notifierPresidents($messages, $request->user(), $id, $data);
        });

        return response()->json(['message' => 'Décision enregistrée.']);
    }

    private function notifierPresidents(CommunicationService $messages, User $responsable, int $id, array $data): void
    {
        $membres = DB::table('proposer as p')
            ->join('bureau as b', 'p.id_club', '=', 'b.id_club')
            ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
            ->where('p.id_activite', $id)
            ->where('b.statut_mandat', 'actif')
            ->whereDate('b.date_debut_mandat', '<=', today())
            ->where(fn ($q) => $q->whereNull('b.date_fin_mandat')->orWhereDate('b.date_fin_mandat', '>=', today()))
            ->get(['ap.id_utilisateur', 'ap.fonction']);

        $ids = $membres->filter(fn ($m) => $this->estPresident($m->fonction))->pluck('id_utilisateur');
        $nom = DB::table('activite')->where('id_activite', $id)->value('nom');
        $statut = $data['statut'] === 'validee' ? 'validée' : 'refusée';
        $messages->notifyUsers(
            sender: $responsable,
            recipients: User::whereIn('id_utilisateur', $ids)->get(),
            audienceType: 'activite',
            audienceTarget: (string) $id,
            audienceLabel: 'Présidence des clubs organisateurs',
            category: 'officiel',
            subject: "Activité $statut — $nom",
            body: trim("Votre activité « $nom » a été $statut.\n\n".($data['commentaire'] ?? '')),
            senderName: 'Service de la Vie Estudiantine — ENSET',
        );
    }
}
