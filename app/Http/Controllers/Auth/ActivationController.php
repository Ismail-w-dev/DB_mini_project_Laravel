<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\StudentRoster;
use App\Services\Accounts\ActivationService;
use App\Support\AccountRules;
use App\Support\StudentIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActivationController extends Controller
{
    public function __construct(private ActivationService $activation) {}

    public function sendLink(Request $request): JsonResponse
    {
        $request->merge(['email' => AccountRules::normalizeEmail($request->input('email'))]);
        $email = $request->validate(['email' => AccountRules::studentAddress()])['email'];
        $locale = app()->getLocale();

        defer(fn () => $this->activation->sendLink($email, $locale));

        return response()->json([
            'message' => __('Si cette adresse est reconnue, un e-mail vient de lui être envoyé.'),
        ]);
    }

    public function show(StudentRoster $entry, string $hash): JsonResponse
    {
        $this->authorizeLink($entry, $hash);

        return response()->json(['data' => [
            ...$entry->names(),
            'email' => $entry->email,
            'apogee' => $entry->apogee,
            'niveau' => $entry->niveau,
        ]]);
    }

    public function store(Request $request, StudentRoster $entry, string $hash): JsonResponse
    {
        abort_unless($request->hasSession(), 400, 'Origin not listed in SANCTUM_STATEFUL_DOMAINS.');
        $this->authorizeLink($entry, $hash);

        $data = $request->validate([
            'password' => AccountRules::password([
                ...StudentIdentity::emailTokens($entry->email),
                ...array_values($entry->names()),
                $entry->apogee,
            ], confirmed: false),
        ]);

        $user = $this->activation->activate($entry, $data['password']);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    private function authorizeLink(StudentRoster $entry, string $hash): void
    {
        abort_unless(hash_equals($this->activation->hash($entry), $hash), 403);
        abort_if($this->activation->isActive($entry), 409, __('Ce compte est déjà actif. Connectez-vous.'));
    }
}
