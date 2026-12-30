<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use App\Support\AnneeUniversitaire;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * GET /api/dashboard?annee=2026-2027 (the current academic year when annee is left out).
     */
    public function __invoke(Request $request, DashboardService $dashboard): JsonResponse
    {
        $validated = $request->validate([
            'annee' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (AnneeUniversitaire::fromLabel((string) $value) === null) {
                    $fail(__('L’année universitaire doit s’écrire comme 2026-2027.'));
                }
            }],
        ]);

        $annee = isset($validated['annee'])
            ? AnneeUniversitaire::fromLabel($validated['annee'])
            : AnneeUniversitaire::current();

        return response()->json($dashboard->for($request->user(), $annee));
    }
}
