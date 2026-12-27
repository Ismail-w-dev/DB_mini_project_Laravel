<?php

namespace App\Http\Requests\Account;

use App\Support\AccountRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChangeEmailRequest extends AccountRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => Str::lower($this->email)]);
        }
    }

    protected function fieldRules(): array
    {
        return ['email' => [...AccountRules::email($this->user()), Rule::notIn([$this->user()->email])]];
    }

    protected function passedValidation(): void
    {
        if ($this->user()->isInstitutional()) {
            throw ValidationException::withMessages([
                'email' => __('auth.institutional_email_locked'),
            ])->status(403);
        }

        parent::passedValidation();
    }
}
