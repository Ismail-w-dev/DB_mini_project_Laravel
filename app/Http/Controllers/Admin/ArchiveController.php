<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Administration\AuditService;
use App\Services\Roster\RosterImport;
use App\Services\Roster\YearBackup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ArchiveController extends Controller
{
    public function __construct(private AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $q = Str::lower(trim((string) $request->query('q', '')));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $backups = DB::table('year_backups as b')
            ->leftJoin('users as u', 'u.id_utilisateur', '=', 'b.created_by')
            ->orderByDesc('b.id')
            ->get(['b.id', 'b.type', 'b.annee', 'b.resume', 'b.created_at', 'b.restored_at', 'u.prenom', 'u.nom']);
        $sizes = DB::table('year_backup_parts')
            ->groupBy('backup_id')
            ->selectRaw('backup_id, sum(length(contenu)) as octets')
            ->pluck('octets', 'backup_id');
        $latest = $backups->firstWhere('restored_at', null)?->id;

        $students = DB::table('users as u')
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->whereNotNull('u.archived_at')
            ->when($q !== '', fn ($query) => $query->where(fn ($sub) => $sub
                ->whereRaw("lower(u.prenom || ' ' || u.nom) like ?", [$like])
                ->orWhereRaw('lower(u.email) like ?', [$like])
                ->orWhere('e.apogee', 'like', $like)));

        return response()->json([
            'sauvegardes' => $backups->map(fn (object $b): array => [
                'id' => (int) $b->id,
                'type' => $b->type,
                'annee' => $b->annee,
                'resume' => json_decode($b->resume, true),
                'auteur' => trim($b->prenom.' '.$b->nom),
                'octets' => (int) ($sizes->get($b->id) ?? 0),
                'created_at' => $b->created_at,
                'restored_at' => $b->restored_at,
                'restaurable' => $b->id === $latest,
            ]),
            'total' => (clone $students)->count(),
            'etudiants' => $students->orderBy('u.nom')->orderBy('u.prenom')->limit(300)
                ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'u.email', 'u.archived_at', 'e.apogee', 'e.niveau']),
        ]);
    }

    public function download(int $id, YearBackup $backups): Response
    {
        $backup = DB::table('year_backups')->where('id', $id)->first();
        abort_if($backup === null, 404);

        return response($backups->zip($id), 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="sauvegarde-'.$backup->annee.'-'.$id.'.zip"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function restore(Request $request, int $id, YearBackup $backups): JsonResponse
    {
        DB::transaction(function () use ($request, $id, $backups) {
            DB::table('year_backups')->lockForUpdate()->get('id');
            $latest = DB::table('year_backups')->whereNull('restored_at')->max('id');
            abort_if($latest === null || (int) $latest !== $id, 409, __('Seul le dernier import peut être annulé.'));

            $backups->restore($id);
            $this->audit->record(
                actor: $request->user(),
                action: 'roster.restored',
                targetType: 'roster',
                targetId: (string) $id,
                targetLabel: DB::table('year_backups')->where('id', $id)->value('annee'),
                request: $request,
            );
        });

        return response()->json(['message' => __('L’import est annulé. Tout est revenu comme avant.')]);
    }

    public function restoreStudent(Request $request, string $id, RosterImport $imports): JsonResponse
    {
        abort_unless(Str::isUuid($id), 404);

        $user = DB::transaction(function () use ($request, $id, $imports) {
            $user = User::withoutGlobalScope(User::ACTIVE_SCOPE)->whereNotNull('archived_at')->lockForUpdate()->findOrFail($id);
            $user->forceFill(['archived_at' => null])->save();

            $student = $user->etudiant;
            if ($student !== null && ! DB::table('student_roster')->where('apogee', $student->apogee)->orWhere('email', $user->email)->exists()) {
                DB::table('student_roster')->insert([
                    'email' => $user->email,
                    'prenom' => $user->prenom,
                    'nom' => $user->nom,
                    'apogee' => $student->apogee,
                    'niveau' => $student->niveau,
                    'annee_universitaire' => $imports->workingYear(),
                    'uploaded_by' => $request->user()->id_utilisateur,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->audit->record(
                actor: $request->user(),
                action: 'user.unarchived',
                targetType: 'user',
                targetId: $user->id_utilisateur,
                targetLabel: trim($user->prenom.' '.$user->nom),
                request: $request,
            );

            return $user;
        });

        return response()->json(['message' => __('Le compte de :nom est de nouveau actif, avec le même mot de passe.', ['nom' => trim($user->prenom.' '.$user->nom)])]);
    }
}
