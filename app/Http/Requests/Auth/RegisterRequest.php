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
     * Rules for an account address. Staff may use any address, students and new accounts a student one.
     *
     * @return array<int, mixed>
     */
    public static function emailRules(?User $ignore = null): array
    {
        return [
            'bail', 'required', 'string', 'email', 'max:150',
            ...($ignore === null || $ignore->role === User::ROLE_ETUDIANT ? ['regex:'.self::STUDENT_EMAIL] : []),
            Rule::unique('users', 'email')->ignore($ignore),
        ];
    }

    /** Letters, spaces, hyphens and apostrophes only (blocks Markdown/HTML injection in emails). */
    private const PERSON_NAME = '/^[\p{L}\p{M} \'\x{2019}-]+$/u';

    private const PHONE_REGEX = '/^(?=(?:[^0-9]*[0-9]){9,})\+?[0-9 .-]{9,20}$/';

    /**
     * @return array<string, mixed>
     */
    public static function profileRules(): array
    {
        return [
            'prenom' => ['required', 'string', 'max:100', 'regex:'.self::PERSON_NAME],
            'nom' => ['required', 'string', 'max:100', 'regex:'.self::PERSON_NAME],
            'tel' => ['nullable', 'string', 'max:20', 'regex:'.self::PHONE_REGEX],
        ];
    }

    /**
     * Rules for choosing a password: at sign-up, from a reset link and in the account page.
     *
     * @return array<int, mixed>
     */
    public static function passwordRules(): array
    {
        return ['required', 'string', 'max:72', 'confirmed', Password::min(8)->letters()->numbers()];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...self::profileRules(),
            'email' => self::emailRules(),
            'apogee' => ['required', 'string', 'regex:/^[0-9]{5,12}$/', 'unique:etudiant,apogee'],
            'niveau' => ['required', 'string', Rule::in(self::NIVEAUX)],
            'password' => self::passwordRules(),
        ];
    }
}
