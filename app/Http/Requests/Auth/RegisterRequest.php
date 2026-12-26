<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\Niveaux;
use App\Support\StudentIdentity;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public const NIVEAUX = Niveaux::ALL;

    /** Student addresses look like prenom.nom-etu@etu.univh2c.ma. */
    private const STUDENT_EMAIL = StudentIdentity::STUDENT_EMAIL;

    protected function prepareForValidation(): void
    {
        $merged = [];

        if (is_string($this->email)) {
            $merged['email'] = Str::lower(trim($this->email));
        }
        if (is_string($this->apogee)) {
            $merged['apogee'] = trim($this->apogee);
        }
        if (is_string($this->tel)) {
            $merged['tel'] = trim($this->tel);
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * Rules for an account address. Staff may use any address, students and new accounts a student one.
     *
     * @return array<int, mixed>
     */
    public static function emailRules(?User $ignore = null): array
    {
        $isStudent = $ignore === null || $ignore->role === User::ROLE_ETUDIANT;

        return [
            'bail', 'required', 'string', 'email', 'max:150',
            ...($isStudent ? [
                'regex:'.self::STUDENT_EMAIL,
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $names = StudentIdentity::deriveNamesFromEmail($value);
                    if ($names === null) {
                        $fail(__('validation.custom.email.regex'));

                        return;
                    }

                    if (
                        StudentIdentity::validatePersonName($names['prenom']) !== null
                        || StudentIdentity::validatePersonName($names['nom']) !== null
                    ) {
                        $fail(__('Cette adresse e-mail ne permet pas de générer un nom et un prénom professionnels valides.'));
                    }
                },
            ] : []),
            Rule::unique('users', 'email')->ignore($ignore),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function profileRules(): array
    {
        $nameRule = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value)) {
                return;
            }
            if (($error = StudentIdentity::validatePersonName($value)) !== null) {
                $fail($error);
            }
        };

        $phoneRule = static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '' || ! is_string($value)) {
                return;
            }
            if (($error = StudentIdentity::validatePhone($value)) !== null) {
                $fail($error);
            }
        };

        return [
            'prenom' => ['required', 'string', 'min:2', 'max:50', $nameRule],
            'nom' => ['required', 'string', 'min:2', 'max:50', $nameRule],
            'tel' => ['nullable', 'string', 'max:20', $phoneRule],
        ];
    }

    /**
     * Rules for choosing a password: at sign-up, from a reset link and in the account page.
     *
     * @param  list<string>|null  $forbiddenTokens
     * @return array<int, mixed>
     */
    public static function passwordRules(?array $forbiddenTokens = null): array
    {
        $tokens = array_values(array_unique(array_filter(
            array_map(static fn (string $token): string => Str::lower(trim($token)), $forbiddenTokens ?? []),
            static fn (string $token): bool => mb_strlen($token, 'UTF-8') >= 3,
        )));

        return [
            'required',
            'string',
            'max:72',
            'confirmed',
            Password::min(8)->letters()->mixedCase()->numbers()->symbols(),
            static function (string $attribute, mixed $value, Closure $fail) use ($tokens): void {
                if (! is_string($value)) {
                    return;
                }

                // Laravel's Password::symbols() accepts whitespace; require a visible symbol instead.
                if (! preg_match('/[^\p{L}\p{N}\s]/u', $value)) {
                    $fail(__('validation.password.symbols'));

                    return;
                }

                $lower = Str::lower($value);
                foreach ($tokens as $token) {
                    if (str_contains($lower, $token)) {
                        $fail(__('Le mot de passe ne doit pas contenir votre nom, votre e-mail ou votre numéro Apogée.'));

                        return;
                    }
                }
            },
        ];
    }

    /**
     * Derives the canonical capitalized prenom and nom from the validated student email.
     *
     * @return array{prenom: string, nom: string}
     */
    public function derivedNames(): array
    {
        $names = StudentIdentity::deriveNamesFromEmail((string) $this->validated('email'));
        if ($names === null) {
            abort(422, __('validation.custom.email.regex'));
        }

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $email = is_string($this->input('email')) ? $this->input('email') : '';
        $apogee = is_string($this->input('apogee')) ? $this->input('apogee') : '';
        $derived = StudentIdentity::deriveNamesFromEmail($email);

        $forbidden = StudentIdentity::emailTokens($email);
        if ($apogee !== '') {
            $forbidden[] = $apogee;
        }
        if ($derived !== null) {
            $forbidden[] = $derived['prenom'];
            $forbidden[] = $derived['nom'];
        }

        return [
            'email' => self::emailRules(),
            'tel' => [
                'nullable',
                'string',
                'max:20',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '' || ! is_string($value)) {
                        return;
                    }
                    if (($error = StudentIdentity::validatePhone($value)) !== null) {
                        $fail($error);
                    }
                },
            ],
            'apogee' => [
                'bail',
                'required',
                'string',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }
                    if (($error = StudentIdentity::validateApogee($value)) !== null) {
                        $fail($error);
                    }
                },
                'unique:etudiant,apogee',
            ],
            'niveau' => ['required', 'string', Rule::in(Niveaux::ALL)],
            'password' => self::passwordRules($forbidden),
        ];
    }
}
