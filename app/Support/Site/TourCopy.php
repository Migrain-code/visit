<?php

namespace App\Support\Site;

use App\Models\TourDeparture;
use App\Support\TurkishText;

/**
 * Sitedeki tur kartı ve tur sayfasının kısa metinleri: "Bu cumartesi",
 * "Son 10 yer", "20 ARA · PAZ · 08:00". Hepsi tek yerde, kart ve sayfa aynı dili konuşsun.
 */
final class TourCopy
{
    /** "Bugün", "Yarın", "Bu cumartesi"; bir haftadan uzaksa null. */
    public static function relativeDay(TourDeparture $tour): ?string
    {
        if (! $tour->starts_at) {
            return null;
        }

        $days = (int) now()->startOfDay()->diffInDays($tour->starts_at->copy()->startOfDay(), false);

        return match (true) {
            $days < 0 => null,
            $days === 0 => 'Bugün',
            $days === 1 => 'Yarın',
            $days <= 6 => 'Bu '.mb_strtolower($tour->starts_at->translatedFormat('l'), 'UTF-8'),
            default => null,
        };
    }

    /**
     * Kalan yer: metin ve renk tonu (warn: turuncu, muted: gri, full: doldu).
     *
     * @return array{label: string, tone: string}
     */
    public static function seats(TourDeparture $tour): array
    {
        $left = $tour->seats_left;

        return match (true) {
            $left === null => ['label' => 'Kayıtlar açık', 'tone' => 'muted'],
            $tour->is_full => ['label' => 'Kontenjan doldu', 'tone' => 'full'],
            $left <= 5 => ['label' => 'Doluyor · '.$left.' yer kaldı', 'tone' => 'warn'],
            $left <= 10 => ['label' => 'Son '.$left.' yer', 'tone' => 'warn'],
            default => ['label' => $left.' yer var', 'tone' => 'muted'],
        };
    }

    /** "36 / 46 dolu"; kontenjan bilinmiyorsa null. */
    public static function fill(TourDeparture $tour): ?string
    {
        return $tour->sale_limit ? min($tour->seats_taken, $tour->sale_limit).' / '.$tour->sale_limit.' dolu' : null;
    }

    /** Liste satırı: "20 ARA · PAZ · 08:00" */
    /** Kısa gün adı: Carbon "Cts" verir, Türkçede yaygın olan "Cmt". */
    public static function shortDay(\Carbon\CarbonInterface $date): string
    {
        return ['Paz', 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt'][$date->dayOfWeek];
    }

    public static function whenCaps(TourDeparture $tour): string
    {
        if (! $tour->starts_at) {
            return '';
        }

        return TurkishText::upper($tour->starts_at->translatedFormat('j M').' · '.self::shortDay($tour->starts_at)).' · '.$tour->starts_at->format('H:i');
    }

    /** Kart: "19 Aralık Cmt · 07:00" */
    public static function when(TourDeparture $tour): string
    {
        return $tour->starts_at ? $tour->starts_at->translatedFormat('j F').' '.self::shortDay($tour->starts_at).' · '.$tour->starts_at->format('H:i') : '';
    }

    /** Öne çıkan kart: "19 Aralık Cumartesi · 07:00 · Günübirlik" */
    public static function whenLong(TourDeparture $tour): string
    {
        return $tour->starts_at
            ? $tour->starts_at->translatedFormat('j F l').' · '.$tour->starts_at->format('H:i').' · '.$tour->duration_label
            : '';
    }

    /** Tur sayfası "Tarih" kutusu: tek gün "19 Aralık Cmt", çok gün "19 - 20 Aralık". */
    public static function dateTile(TourDeparture $tour): string
    {
        if (! $tour->starts_at) {
            return '';
        }

        if ($tour->ends_on && ! $tour->ends_on->isSameDay($tour->starts_at)) {
            return $tour->starts_at->isSameMonth($tour->ends_on)
                ? $tour->starts_at->format('j').' - '.$tour->ends_on->translatedFormat('j F')
                : $tour->starts_at->translatedFormat('j M').' - '.$tour->ends_on->translatedFormat('j M');
        }

        return $tour->starts_at->translatedFormat('j F').' '.self::shortDay($tour->starts_at);
    }
}
