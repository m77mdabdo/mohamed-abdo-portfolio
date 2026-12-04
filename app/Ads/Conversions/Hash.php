<?php

namespace App\Ads\Conversions;

/** Normalises and hashes personal data the way ad platforms require (SHA-256, lower case, trimmed). */
final class Hash
{
    public static function email(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email !== '' ? hash('sha256', $email) : null;
    }

    /** Digits only, with country code (as typed in international format). */
    public static function phone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        $digits = ltrim($digits, '0') === '' ? '' : (str_starts_with($digits, '00') ? substr($digits, 2) : $digits);

        return strlen($digits) >= 7 ? hash('sha256', $digits) : null;
    }

    public static function text(?string $value): ?string
    {
        $value = mb_strtolower(trim((string) $value));

        return $value !== '' ? hash('sha256', $value) : null;
    }
}
