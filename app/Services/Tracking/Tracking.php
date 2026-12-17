<?php

namespace App\Services\Tracking;

use App\Enums\DepartureStatus;
use App\Models\DepartureVehicle;
use App\Models\TourDeparture;
use App\Models\VehiclePosition;
use App\Support\Maps\MapLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * Canlı takip kuralları: ne zaman açık, konum nasıl yazılır, varış süresi nasıl tahmin edilir.
 *
 * Paylaşım ve takip turun ilk alınış saatinden 3 saat önce açılır, dönüş gününün sonunda kapanır.
 * Varış tahmini kaba bir hesaptır: kuş uçuşu mesafe × 1,3 (yol payı) ÷ aracın son 10 dakikadaki
 * ortalama hızı (30–80 km/sa arasına sıkıştırılır; veri yoksa 40). Ekranda "yaklaşık" yazar.
 */
final class Tracking
{
    public const OPEN_BEFORE_HOURS = 3;

    /** Konum en sık bu kadar saniyede bir yazılır (telefon daha sık gönderse de). */
    public const MIN_INTERVAL = 8;

    /** Bundan eski konum "eski" sayılır, süre tahmini yapılmaz. */
    public const STALE_AFTER = 600;

    public const ROAD_FACTOR = 1.3;

    /** Bundan kötü doğrulukta (metre) gelen konum yazılmaz: süre tahminini bozar. */
    public const MAX_ACCURACY = 1000;

    /** Telefondan gelen konumun kuralları (şoför ve panel aynı). */
    public static function rules(): array
    {
        return [
            'vehicle' => ['required', 'integer'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'speed' => ['nullable', 'numeric', 'min:0', 'max:150'],
            'heading' => ['nullable', 'numeric', 'min:0', 'max:360'],
        ];
    }

    /** Doğrulanmış konumu alır: pencere kapalıysa 409, çok sık ya da bulanıksa yazmadan döner. */
    public static function receive(DepartureVehicle $vehicle, array $data, string $source): JsonResponse
    {
        $tour = $vehicle->departure;

        if (! $tour || ! self::isLive($tour)) {
            return response()->json(['saved' => false, 'reason' => 'closed', 'message' => 'Konum paylaşımı yalnız yolculuk günü açıktır.'], 409);
        }

        if (isset($data['accuracy']) && (float) $data['accuracy'] > self::MAX_ACCURACY) {
            return response()->json(['saved' => false, 'reason' => 'accuracy', 'message' => 'Konum net değil; açık alanda GPS\'in oturmasını bekle.']);
        }

        $saved = self::record($vehicle, $data, $source);

        return response()->json(['saved' => $saved, 'reason' => $saved ? null : 'often', 'at' => now()->format('H:i')]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function window(TourDeparture $tour): array
    {
        $start = $tour->starts_at->copy();

        foreach ($tour->meeting_point_list as $point) {
            if ($point['time'] && preg_match('/^(\d{1,2}):(\d{2})$/', $point['time'], $m)) {
                $at = $tour->starts_at->copy()->setTime((int) $m[1], (int) $m[2]);
                $start = $at->lt($start) ? $at : $start;
            }
        }

        $end = ($tour->ends_on ?? $tour->starts_at)->copy()->endOfDay();

        return [$start->subHours(self::OPEN_BEFORE_HOURS), $end];
    }

    public static function isLive(TourDeparture $tour): bool
    {
        if ($tour->status === DepartureStatus::Cancelled) {
            return false;
        }

        [$from, $until] = self::window($tour);

        return now()->between($from, $until);
    }

    /**
     * Telefondan gelen konumu yazar. Çok sık gelenler atlanır.
     *
     * @param  array{lat: float, lng: float, accuracy?: ?float, speed?: ?float, heading?: ?float}  $fix  speed m/sn (tarayıcının verdiği gibi)
     */
    public static function record(DepartureVehicle $vehicle, array $fix, string $source): bool
    {
        $last = $vehicle->positions()->latest('recorded_at')->first();

        if ($last && $last->recorded_at->gt(now()->subSeconds(self::MIN_INTERVAL))) {
            return false;
        }

        $vehicle->positions()->create([
            'lat' => round((float) $fix['lat'], 7),
            'lng' => round((float) $fix['lng'], 7),
            'accuracy' => isset($fix['accuracy']) ? (int) min(65000, max(0, round((float) $fix['accuracy']))) : null,
            'speed' => isset($fix['speed']) && $fix['speed'] !== null ? round(min(999, max(0, (float) $fix['speed'] * 3.6)), 1) : null,
            'heading' => isset($fix['heading']) && $fix['heading'] !== null ? ((int) round((float) $fix['heading'])) % 360 : null,
            'source' => $source,
            'recorded_at' => now(),
        ]);

        return true;
    }

    /** Takip penceresindeki son konum; pencere kapalıysa ya da konum yoksa null. */
    public static function latest(DepartureVehicle $vehicle, TourDeparture $tour): ?VehiclePosition
    {
        [$from] = self::window($tour);

        return $vehicle->positions()->where('recorded_at', '>=', $from)->latest('recorded_at')->first();
    }

    /** Aracın son 10 dakikadaki ortalama hızı (km/sa); yeterli veri yoksa null. */
    public static function averageSpeed(DepartureVehicle $vehicle): ?float
    {
        $points = $vehicle->positions()->where('recorded_at', '>=', now()->subMinutes(10))->orderBy('recorded_at')->get(['lat', 'lng', 'recorded_at']);

        if ($points->count() < 2) {
            return null;
        }

        $seconds = $points->first()->recorded_at->diffInSeconds($points->last()->recorded_at);

        if ($seconds < 60) {
            return null;
        }

        $km = 0.0;

        for ($i = 1; $i < $points->count(); $i++) {
            $km += self::distanceKm($points[$i - 1]->lat, $points[$i - 1]->lng, $points[$i]->lat, $points[$i]->lng);
        }

        return $km / ($seconds / 3600);
    }

    /** Buluşma noktasının koordinatı (harita kodundan ya da yol tarifi bağlantısından). */
    public static function stopFor(TourDeparture $tour, ?string $pickup): ?array
    {
        $points = $tour->meeting_point_list;
        $point = collect($points)->first(fn (array $p) => $pickup !== null && mb_strtolower(trim($p['name'])) === mb_strtolower(trim($pickup)))
            ?? ($pickup === null || $pickup === '' ? ($points[0] ?? null) : null);

        if (! $point) {
            return null;
        }

        $coords = MapLocation::coordinates($point['map']) ?? MapLocation::coordinates($point['link']);

        return ['name' => $point['name'], 'time' => $point['time'], 'lat' => $coords[0] ?? null, 'lng' => $coords[1] ?? null];
    }

    /**
     * Yolcuya gösterilecek durum metni ve (varsa) dakika tahmini.
     *
     * @return array{text: string, minutes: ?int, km: ?float, tone: string}
     */
    public static function etaFor(?VehiclePosition $position, ?array $stop, ?float $speed, bool $boarded): array
    {
        if ($boarded) {
            return ['text' => 'Araçtasın. İyi yolculuklar!', 'minutes' => null, 'km' => null, 'tone' => 'ok'];
        }

        if (! $position) {
            return ['text' => 'Araç henüz konum paylaşmıyor. Şoför yola çıkınca burada görünür.', 'minutes' => null, 'km' => null, 'tone' => 'muted'];
        }

        if ($position->age > self::STALE_AFTER) {
            return ['text' => 'Aracın son konumu '.self::ago($position->age).' alındı; süre tahmini için güncel konum bekleniyor.', 'minutes' => null, 'km' => null, 'tone' => 'warn'];
        }

        if (! $stop || $stop['lat'] === null) {
            return ['text' => 'Araç haritada. Buluşma noktanın konumu girilmediği için süre hesaplanamıyor.', 'minutes' => null, 'km' => null, 'tone' => 'muted'];
        }

        $km = self::distanceKm($position->lat, $position->lng, $stop['lat'], $stop['lng']) * self::ROAD_FACTOR;

        if ($km < 0.3) {
            return ['text' => 'Araç noktanda ya da çok yakın.', 'minutes' => 0, 'km' => round($km, 1), 'tone' => 'ok'];
        }

        $kmh = $speed === null ? 40.0 : min(80.0, max(30.0, $speed));
        $minutes = max(1, (int) round($km / $kmh * 60));

        return ['text' => 'Araç noktana yaklaşık '.self::duration($minutes).' uzaklıkta (~'.number_format($km, 1, ',', '.').' km).', 'minutes' => $minutes, 'km' => round($km, 1), 'tone' => 'info'];
    }

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** "12 dk", "1 sa 5 dk" */
    public static function duration(int $minutes): string
    {
        return $minutes < 60 ? $minutes.' dk' : intdiv($minutes, 60).' sa'.($minutes % 60 ? ' '.($minutes % 60).' dk' : '');
    }

    /** "az önce", "3 dk önce" */
    public static function ago(int $seconds): string
    {
        return $seconds < 60 ? 'az önce' : (intdiv($seconds, 60) < 60 ? intdiv($seconds, 60).' dk önce' : intdiv($seconds, 3600).' sa önce');
    }
}
