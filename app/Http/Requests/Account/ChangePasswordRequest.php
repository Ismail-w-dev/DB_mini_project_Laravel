<?php

namespace App\Http\Requests\Account;

use App\Http\Requests\Auth\RegisterRequest;

class ChangePasswordRequest extends AccountRequest
{
    protected function fieldRules(): array
    {
        return ['password' => [...RegisterRequest::passwordRules(), 'different:current_password']];
    }
}
