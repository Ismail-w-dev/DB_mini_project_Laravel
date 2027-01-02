<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class Photos
{
    private const PREFIXE = 'data:image/jpeg;base64,';

    private const MAX_OCTETS = 150_000;

    private const MAX_PIXELS = 640;

    /**
     * @param  iterable<string>  $ids
     * @return array<string, string>
     */
    public static function urls(iterable $ids): array
    {
        if (! DbSchema::hasTable('user_photos')) {
            return [];
        }

        return DB::table('user_photos')
            ->whereIn('id_utilisateur', collect($ids)->unique()->values())
            ->pluck('updated_at', 'id_utilisateur')
            ->map(fn ($date, $id) => "/api/photos/{$id}?v=".CarbonImmutable::parse($date)->getTimestamp())
            ->all();
    }

    /** Returns false when the image is not an accepted JPEG. */
    public static function enregistrer(string $id, string $photo): bool
    {
        $image = self::decoder($photo);
        if ($image === null) {
            return false;
        }

        DB::table('user_photos')->updateOrInsert(
            ['id_utilisateur' => $id],
            ['contenu' => base64_encode($image), 'updated_at' => now()],
        );

        return true;
    }

    public static function retirer(string $id): bool
    {
        return DB::table('user_photos')->where('id_utilisateur', $id)->delete() > 0;
    }

    public static function decoder(string $photo): ?string
    {
        if (! str_starts_with($photo, self::PREFIXE)) {
            return null;
        }

        $image = base64_decode(substr($photo, strlen(self::PREFIXE)), true);
        if ($image === false || strlen($image) > self::MAX_OCTETS) {
            return null;
        }

        $infos = @getimagesizefromstring($image);

        return $infos !== false && $infos[2] === IMAGETYPE_JPEG && max($infos[0], $infos[1]) <= self::MAX_PIXELS ? $image : null;
    }
}
