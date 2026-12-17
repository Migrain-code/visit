<?php

namespace App\Support;

/**
 * Türkiye cep telefonu numarası: farklı yazımları (0532 111 22 33, +90 532…, 532-111…) tek
 * biçime getirir: "5321112233" (10 hane, 5 ile başlar). Cep numarası değilse null.
 */
final class Phone
{
    public static function normalize(?string $raw): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $raw) ?? '';

        if (str_starts_with($digits, '0090')) {
            $digits = substr($digits, 4);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '90')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^5\d{9}$/', $digits) ? $digits : null;
    }

    /** "0532 *** ** 33": ekranda numarayı tam göstermeden hatırlatır. */
    public static function masked(string $phone): string
    {
        return '0'.substr($phone, 0, 3).' *** ** '.substr($phone, -2);
    }
}
