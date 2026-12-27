<?php

namespace App\Http\Requests\Account;

use App\Support\AccountRules;

class UpdateProfileRequest extends AccountRequest
{
    protected function fieldRules(): array
    {
        return [
            'prenom' => AccountRules::personName(),
            'nom' => AccountRules::personName(),
            'tel' => AccountRules::phone(),
        ];
    }
}
