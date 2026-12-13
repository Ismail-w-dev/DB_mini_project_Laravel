<?php

namespace App\Http\Requests\Account;

use App\Http\Requests\Auth\RegisterRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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
        return ['email' => [...RegisterRequest::emailRules($this->user()), Rule::notIn([$this->user()->email])]];
    }
}
