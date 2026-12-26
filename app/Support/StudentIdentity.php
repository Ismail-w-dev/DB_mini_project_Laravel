<?php

namespace App\Support;

use Illuminate\Support\Str;

final class StudentIdentity
{
    /** Student institutional email: prenom.nom[1-2 digits]-etu@etu.univh2c.ma. */
    public const STUDENT_EMAIL = '/^[a-z]+(?:-[a-z]+)*(?:\.[a-z]+(?:-[a-z]+)*)+[0-9]{0,2}-etu@etu\.univh2c\.ma$/D';

    /** @var list<string> */
    private const BLOCKED_NAME_WORDS = [
        'admin', 'administrateur', 'administration', 'root', 'system', 'systeme',
        'superadmin', 'moderator', 'moderateur', 'test', 'testing', 'tester',
        'user', 'utilisateur', 'guest', 'invite', 'anonymous', 'anonyme',
        'inconnu', 'unknown', 'null', 'none', 'undefined', 'fake', 'troll',
        'hacker', 'azerty', 'qwerty', 'asdf', 'lol', 'lmao', 'mdr', 'ptdr',
        'haha', 'hehe', 'hihi', 'xd', 'wtf', 'omg', 'enset', 'director',
        'directeur', 'president', 'presidente', 'fuck', 'shit', 'bitch',
        'asshole', 'pute', 'putain', 'merde', 'salope', 'encule', 'connard',
        'batard', 'zebi', 'nik', 'kahba', 'zamel',
    ];

    /** @var list<string> */
    private const TRIVIAL_APOGEE = [
        '0123456', '123456', '1234567', '12345678', '123456789',
        '01234567', '987654', '876543', '87654321', '98765432', '76543210',
    ];

    /**
     * Derives capitalized prenom and nom from a valid UH2C student email.
     *
     * @return array{prenom: string, nom: string}|null
     */
    public static function deriveNamesFromEmail(string $email): ?array
    {
        $clean = Str::lower(trim($email));
        if (! preg_match(self::STUDENT_EMAIL, $clean)) {
            return null;
        }

        $local = Str::before($clean, '@etu.univh2c.ma');
        $local = Str::replaceLast('-etu', '', $local);
        $local = preg_replace('/[0-9]{1,2}$/', '', $local) ?? '';

        $parts = array_values(array_filter(explode('.', $local), static fn (string $p): bool => $p !== ''));
        if (count($parts) < 2) {
            return null;
        }

        $prenom = self::formatName($parts[0]);
        $nom = self::formatName(implode(' ', array_slice($parts, 1)));

        return ['prenom' => $prenom, 'nom' => $nom];
    }

    /**
     * Normalizes spacing and capitalization for person names while preserving hyphens and apostrophes.
     */
    public static function formatName(string $value): string
    {
        $normalized = self::normalizeUnicode($value);
        $squished = Str::squish($normalized);
        if ($squished === '') {
            return '';
        }

        return preg_replace_callback(
            '/[\p{L}\p{M}]+/u',
            static function (array $match): string {
                $word = $match[0];
                $first = mb_substr($word, 0, 1, 'UTF-8');
                $rest = mb_substr($word, 1, null, 'UTF-8');

                return mb_strtoupper($first, 'UTF-8').mb_strtolower($rest, 'UTF-8');
            },
            $squished,
        ) ?? $squished;
    }

    /**
     * Validates a real, professional person name (no digits, no trolls, no malformed punctuation).
     */
    public static function validatePersonName(string $value): ?string
    {
        $clean = Str::squish(self::normalizeUnicode($value));

        if ($clean === '') {
            return __('Ce champ est obligatoire.');
        }

        if (preg_match('/\p{N}/u', $clean)) {
            return __('Ce champ ne doit contenir aucun chiffre.');
        }

        $length = mb_strlen($clean, 'UTF-8');
        if ($length < 2 || $length > 50) {
            return __('Ce champ doit contenir entre 2 et 50 caractères.');
        }

        if (! preg_match('/^\p{L}(?:[\p{L}]|[ \'\x{2019}-](?=\p{L}))+$/u', $clean)) {
            return __('Utilisez uniquement des lettres, espaces, tirets ou apostrophes.');
        }

        if (preg_match('/(.)\1\1/iu', $clean)) {
            return __('Saisissez un vrai nom professionnel.');
        }

        $folded = Str::lower(Str::ascii($clean));
        $words = preg_split('/[ \'\x{2019}-]+/u', $folded) ?: [];
        foreach ($words as $word) {
            if ($word !== '' && in_array($word, self::BLOCKED_NAME_WORDS, true)) {
                return __('Saisissez un vrai nom professionnel.');
            }
        }

        return null;
    }

    /**
     * Validates a Moroccan university Apogee number (6 to 10 digits, rejecting trivial fake values).
     */
    public static function validateApogee(string $value): ?string
    {
        $clean = trim($value);

        if (! preg_match('/^[0-9]{6,10}$/', $clean)) {
            return __('Le numéro Apogée ne contient que des chiffres (6 à 10).');
        }

        if (preg_match('/^(.)\1+$/', $clean) || str_starts_with($clean, '000') || in_array($clean, self::TRIVIAL_APOGEE, true)) {
            return __('Saisissez un numéro Apogée valide.');
        }

        return null;
    }

    /**
     * Validates an optional Moroccan phone number (05/06/07 or +212/00212 + 5/6/7 + 8 digits).
     */
    public static function validatePhone(?string $value): ?string
    {
        $clean = trim((string) $value);
        if ($clean === '') {
            return null;
        }

        $compact = preg_replace('/[ .-]+/', '', $clean) ?? '';
        if (! preg_match('/^(?:(?:\+|00)212|0)[567][0-9]{8}$/', $compact)) {
            return __('Saisissez un numéro marocain valide, par exemple 06 12 34 56 78.');
        }

        $subscriberTail = substr($compact, -8);
        if (preg_match('/^(.)\1{7}$/', $subscriberTail)) {
            return __('Saisissez un numéro marocain valide, par exemple 06 12 34 56 78.');
        }

        return null;
    }

    /**
     * Extracts candidate forbidden tokens (length >= 3) from a student email local part.
     *
     * @return list<string>
     */
    public static function emailTokens(?string $email): array
    {
        if ($email === null || trim($email) === '') {
            return [];
        }

        $local = Str::lower(Str::before(trim($email), '@'));
        $local = Str::replaceLast('-etu', '', $local);
        $parts = preg_split('/[._\-0-9]+/', $local) ?: [];

        return array_values(array_unique(array_filter(
            $parts,
            static fn (string $token): bool => mb_strlen($token, 'UTF-8') >= 3,
        )));
    }

    private static function normalizeUnicode(string $value): string
    {
        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($value, \Normalizer::FORM_C);
            if (is_string($normalized)) {
                return $normalized;
            }
        }

        return $value;
    }
}
