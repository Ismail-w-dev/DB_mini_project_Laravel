<?php

namespace App\Http\Requests\Account;

use App\Http\Requests\Auth\RegisterRequest;

class UpdateProfileRequest extends AccountRequest
{
    protected function fieldRules(): array
    {
        return RegisterRequest::profileRules();
    }
}
