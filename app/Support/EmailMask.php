<?php

namespace App\Support;

final class EmailMask
{
    /**
     * Masks an email address as "a*************@domain.tld", keeping the first character and domain visible.
     */
    public static function format(?string $email): ?string
    {
        if ($email === null || ! str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);
        $length = mb_strlen($local);

        if ($length <= 1) {
            return $local.'*@'.$domain;
        }

        return mb_substr($local, 0, 1).str_repeat('*', $length - 1).'@'.$domain;
    }
}
