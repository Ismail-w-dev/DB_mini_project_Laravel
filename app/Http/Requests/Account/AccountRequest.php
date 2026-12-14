<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * A change to one's own account. Always asks for the current password, so an unlocked
 * computer or a stolen session is not enough to take over the account.
 */
abstract class AccountRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_SECONDS = 15 * 60;

    /**
     * @return array<string, mixed>
     */
    abstract protected function fieldRules(): array;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...$this->fieldRules(), 'current_password' => ['required', 'string']];
    }

    protected function passedValidation(): void
    {
        $user = $this->user();

        if ($user->isDemo()) {
            $this->refuse(__('auth.demo_account'));
        }

        // Counted per account, not per IP address: all guesses add up wherever they come from.
        $key = 'current-password:'.$user->getKey();
        $attempts = RateLimiter::attempts($key);

        if ($attempts >= self::MAX_ATTEMPTS && RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $this->refuse(__('auth.password_throttle', [
                'minutes' => (int) ceil(RateLimiter::availableIn($key) / 60),
            ]), 429);
        }

        if (! Hash::check($this->input('current_password'), $user->password)) {
            RateLimiter::hit($key, self::LOCK_SECONDS);

            $this->refuse(__('auth.password'));
        }

        if ($attempts > 0) {
            RateLimiter::clear($key);
        }
    }

    private function refuse(string $message, int $status = 422): never
    {
        throw ValidationException::withMessages(['current_password' => $message])->status($status);
    }
}
