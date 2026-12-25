<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

    private const MAX_ACCOUNT_ATTEMPTS = 15;

    private const MAX_IP_ATTEMPTS = 30;

    private const ACCOUNT_LOCK_SECONDS = 15 * 60;

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => Str::lower($this->email)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ];
    }

    /**
     * Log the user in, checking per-(email, IP), per-account, and per-IP spray limits in one cache read.
     */
    public function authenticate(): void
    {
        $email = (string) $this->string('email');
        $ip = (string) $this->ip();

        $limits = [
            [RateLimiter::cleanRateLimiterKey('login:'.$email.'|'.$ip), self::MAX_ATTEMPTS, 60],
            [RateLimiter::cleanRateLimiterKey('login-account:'.$email), self::MAX_ACCOUNT_ATTEMPTS, self::ACCOUNT_LOCK_SECONDS],
            [RateLimiter::cleanRateLimiterKey('login-ip:'.$ip), self::MAX_IP_ATTEMPTS, 60],
        ];

        $counts = Cache::many(array_column($limits, 0));

        foreach ($limits as [$key, $max]) {
            if ((int) ($counts[$key] ?? 0) >= $max && RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
                ])->status(429);
            }
        }

        if (! Auth::guard('web')->attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            foreach ($limits as [$key, , $decay]) {
                RateLimiter::hit($key, $decay);
            }

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        // Skip cache DELETE round-trips when there were no prior failed attempts.
        foreach (array_slice($limits, 0, 2) as [$key]) {
            if ((int) ($counts[$key] ?? 0) > 0) {
                RateLimiter::clear($key);
            }
        }

        $user = Auth::guard('web')->user();
        if ($user && ($suspension = $user->activeSuspension()) !== null) {
            Auth::guard('web')->logout();

            $message = $suspension->expires_at
                ? __('auth.account_suspended_temp', [
                    'until' => $suspension->expires_at->format(__('d/m/Y à H:i')),
                    'reason' => $suspension->reason,
                ])
                : __('auth.account_suspended_perm', ['reason' => $suspension->reason]);

            throw ValidationException::withMessages(['email' => $message])->status(403);
        }
    }
}
