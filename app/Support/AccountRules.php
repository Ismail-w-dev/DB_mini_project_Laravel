<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class AccountRules
{
    public static function normalizeEmail(mixed $value): string
    {
        return is_string($value) ? Str::lower(trim($value)) : '';
    }

    public static function studentAddress(): array
    {
        return ['bail', 'required', 'string', 'email', 'max:150', 'regex:'.StudentIdentity::STUDENT_EMAIL];
    }

    public static function email(User $ignore): array
    {
        return [
            ...($ignore->role === User::ROLE_ETUDIANT
                ? [...self::studentAddress(), self::check(static function (string $value): ?string {
                    $names = StudentIdentity::deriveNamesFromEmail($value);

                    return $names === null
                        || StudentIdentity::validatePersonName($names['prenom']) !== null
                        || StudentIdentity::validatePersonName($names['nom']) !== null
                            ? __('Cette adresse e-mail ne permet pas de générer un nom et un prénom professionnels valides.')
                            : null;
                })]
                : ['bail', 'required', 'string', 'email', 'max:150']),
            Rule::unique('users', 'email')->ignore($ignore),
        ];
    }

    public static function personName(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'min:2', 'max:50', self::check(StudentIdentity::validatePersonName(...))];
    }

    public static function phone(): array
    {
        return ['nullable', 'string', 'max:20', self::check(StudentIdentity::validatePhone(...))];
    }

    public static function password(array $forbiddenTokens = [], bool $confirmed = true): array
    {
        $tokens = array_values(array_unique(array_filter(
            array_map(static fn (string $token): string => Str::lower(trim($token)), $forbiddenTokens),
            static fn (string $token): bool => mb_strlen($token, 'UTF-8') >= 3,
        )));

        return [
            'required',
            'string',
            'max:72',
            ...($confirmed ? ['confirmed'] : []),
            Password::min(8)->letters()->mixedCase()->numbers()->symbols(),
            static function (string $attribute, mixed $value, Closure $fail) use ($tokens): void {
                if (! is_string($value)) {
                    return;
                }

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

    private static function check(Closure $validator): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($validator): void {
            if (is_string($value) && ($error = $validator($value)) !== null) {
                $fail($error);
            }
        };
    }
}
