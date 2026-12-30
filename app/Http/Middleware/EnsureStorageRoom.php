<?php

namespace App\Http\Middleware;

use App\Services\Stockage\EspaceBase;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class EnsureStorageRoom
{
    public function __construct(private EspaceBase $espace) {}

    public function handle(Request $request, Closure $next, string $usage): Response
    {
        $fichiers = Arr::flatten($request->allFiles());
        if ($fichiers === []) {
            return $next($request);
        }

        $octets = array_sum(array_map(static fn ($fichier): int => (int) $fichier->getSize(), $fichiers));
        $seuil = $usage === 'discussion' ? EspaceBase::SEUIL_DISCUSSION : EspaceBase::SEUIL_OFFICIEL;

        if (! $this->espace->accepte($octets, $seuil)) {
            throw ValidationException::withMessages([
                'stockage' => __('L’espace de stockage est presque plein : les fichiers ne peuvent plus être envoyés pour le moment. Prévenez l’administration.'),
            ]);
        }

        return $next($request);
    }
}
