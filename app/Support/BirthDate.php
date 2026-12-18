<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Closure;

/**
 * Doğum tarihi: formda "GG.AA.YYYY" yazılır (panelde maskeli, sitede noktalar kendiliğinden
 * gelir). Elle yazılan "12/05/2004", "12-5-2004", "12052004" ve "2004-05-12" de kabul edilir.
 * Gelecekteki ve 1900'den önceki tarihler geçersizdir.
 */
final class BirthDate
{
    public static function parse(mixed $value): ?CarbonImmutable
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[.\/\-\s](\d{1,2})[.\/\-\s](\d{4})$/', $value, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{2})(\d{2})(\d{4})$/', $value, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        if (! checkdate($month, $day, $year) || $year < 1900) {
            return null;
        }

        $date = CarbonImmutable::create($year, $month, $day)->startOfDay();

        return $date->isFuture() ? null : $date;
    }

    /** Formda gösterilen biçim: "12.05.2004". */
    public static function format(mixed $date): string
    {
        if ($date instanceof \DateTimeInterface) {
            return $date->format('d.m.Y');
        }

        return ($parsed = self::parse($date)) ? $parsed->format('d.m.Y') : '';
    }

    /** Veritabanına yazılan biçim: "2004-05-12" (boş/geçersizse null). */
    public static function toDate(mixed $value): ?string
    {
        return self::parse($value)?->toDateString();
    }

    /** Doğrulama kuralı: boş değer geçer (zorunluluk ayrıca "required" ile istenir). */
    public static function rule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (trim((string) $value) !== '' && self::parse($value) === null) {
                $fail('Doğum tarihini GG.AA.YYYY biçiminde yaz (örn. 12.05.2004).');
            }
        };
    }
}
