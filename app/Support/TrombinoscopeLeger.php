<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

final class TrombinoscopeLeger
{
    public static function colonne(): Expression|string
    {
        if (DB::getDriverName() !== 'pgsql') {
            return 'trombinoscope';
        }

        return DB::raw(<<<'SQL'
            (select json_agg(json_build_object(
                'user_id', m->>'user_id',
                'fonction', m->>'fonction',
                'photo_jointe', coalesce(m->>'photo_base64', '') <> ''
            )) from json_array_elements(trombinoscope) as m) as trombinoscope
            SQL);
    }
}
