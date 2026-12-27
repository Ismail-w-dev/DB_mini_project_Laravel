<?php

namespace App\Http\Controllers\Clubs;

use App\Support\DbSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClubAnnouncementController extends ClubBaseController
{
    public function store(Request $request, int $club): JsonResponse
    {
        abort_unless(DbSchema::hasTable('club_announcements'), 503, __('Les annonces de club ne sont pas encore activées.'));

        return $this->change($request, $club, 'manage_members', function (object $row) use ($request) {
            $data = $request->validate([
                'titre' => ['required', 'string', 'min:3', 'max:120'],
                'contenu' => ['required', 'string', 'min:3', 'max:1500'],
            ], attributes: ['titre' => __('titre'), 'contenu' => __('message')]);

            DB::table('club_announcements')->insert([
                ...$data,
                'club_id' => $row->id_club,
                'author_id' => $request->user()->id_utilisateur,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->record($request, 'club.announcement_published', $row, ['titre' => $data['titre']]);

            return response()->json(['message' => __('Annonce publiée pour les membres du club.')], 201);
        });
    }

    public function destroy(Request $request, int $club, int $annonce): JsonResponse
    {
        abort_unless(DbSchema::hasTable('club_announcements'), 503, __('Les annonces de club ne sont pas encore activées.'));

        return $this->change($request, $club, 'manage_members', function (object $row) use ($request, $annonce) {
            $removed = DB::table('club_announcements')->where('club_id', $row->id_club)->where('id', $annonce)->delete();
            abort_if($removed === 0, 404);
            $this->record($request, 'club.announcement_removed', $row);

            return response()->json(['message' => __('Annonce supprimée.')]);
        });
    }
}
