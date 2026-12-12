<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public const NIVEAUX = ['Bac+1', 'Bac+2', 'Bac+3', 'Bac+4', 'Bac+5', 'Doctorat'];

    /** Student addresses look like prenom.nom-etu@etu.univh2c.ma. */
    private const STUDENT_EMAIL = '/^[a-z0-9_-]+(\.[a-z0-9_-]+)+-etu@etu\.univh2c\.ma$/D';

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => Str::lower($this->email)]);
        }
    }

    /**
     * Rules for a student account address.
     *
     * @return array<int, mixed>
     */
    public static function emailRules(?User $ignore = null): array
    {
        return [
            'bail', 'required', 'string', 'email', 'max:150',
            'regex:'.self::STUDENT_EMAIL,
            Rule::unique('users', 'email')->ignore($ignore),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'prenom' => ['required', 'string', 'max:100'],
            'nom' => ['required', 'string', 'max:100'],
            'email' => self::emailRules(),
            'tel' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 .-]{9,20}$/'],
            'apogee' => ['required', 'string', 'regex:/^[0-9]{5,12}$/', 'unique:etudiant,apogee'],
            'niveau' => ['required', 'string', Rule::in(self::NIVEAUX)],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)->letters()->numbers()],
        ];
    }
}
