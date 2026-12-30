<?php

namespace App\Http\Controllers;

use App\Enums\SanctionCapability;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Clubs\ClubAccess;
use App\Support\DbSchema;
use App\Support\Photos;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PhotoController extends Controller
{
    public function __construct(private ClubAccess $clubs) {}

    public function show(Request $request, string $id): Response
    {
        abort_unless(DbSchema::hasTable('user_photos') && $this->visible($request->user(), $id), 404);
        $contenu = DB::table('user_photos')->where('id_utilisateur', $id)->value('contenu');
        abort_if($contenu === null, 404);

        return response(base64_decode($contenu), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => $request->filled('v') ? 'private, max-age=31536000, immutable' : 'private, max-age=86400',
        ]);
    }

    public function update(Request $request): UserResource
    {
        $user = $this->autoriser($request);
        $data = $request->validate(['photo' => ['required', 'string', 'max:210000']], attributes: ['photo' => __('photo')]);

        $image = Photos::decoder($data['photo']);
        if ($image === null) {
            throw ValidationException::withMessages(['photo' => __('Choisissez une image valide.')]);
        }

        DB::table('user_photos')->updateOrInsert(
            ['id_utilisateur' => $user->getKey()],
            ['contenu' => base64_encode($image), 'updated_at' => now()],
        );

        return new UserResource($user);
    }

    public function destroy(Request $request): UserResource
    {
        $user = $this->autoriser($request);
        DB::table('user_photos')->where('id_utilisateur', $user->getKey())->delete();

        return new UserResource($user);
    }

    private function autoriser(Request $request): User
    {
        $user = $request->user();
        abort_if($user->isDemo(), 403, __('auth.demo_account'));
        abort_if($user->hasRestriction(SanctionCapability::EditProfile), 403, __('auth.capability_restricted', [
            'capability' => SanctionCapability::EditProfile->label(),
        ]));
        abort_unless(DbSchema::hasTable('user_photos'), 503, __('Les photos ne sont pas encore activées.'));

        return $user;
    }

    private function visible(User $user, string $id): bool
    {
        return $user->getKey() === $id
            || $this->clubs->isStaff($user)
            || DB::table('appartenir')->where('id_utilisateur', $id)->exists()
            || DB::table('composer')->where('id_utilisateur', $id)->exists()
            || $this->clubs->visibleTo(DB::table('club as c'), $user)
                ->whereExists(fn (Builder $q) => $q->from('adherer as m')->whereColumn('m.id_club', 'c.id_club')->where('m.id_utilisateur', $id))
                ->exists();
    }
}
