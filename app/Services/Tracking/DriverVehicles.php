<?php

namespace App\Services\Tracking;

use App\Enums\DepartureStatus;
use App\Models\DepartureVehicle;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Şoförün telefonuyla eşleşen araçlar (/sofor).
 *
 * Turun aracında yazan şoför telefonu (departure_vehicles.driver_phone) giriş anahtarıdır:
 * araç eklerken filodan gelen ya da elle yazılan numara. Dönüşü dünden yeni, iptal edilmemiş
 * ve en geç 7 gün sonra kalkacak turlar listelenir.
 */
final class DriverVehicles
{
    public const DAYS_AHEAD = 7;

    public static function known(string $phone): bool
    {
        return self::ids($phone) !== [];
    }

    /** @return list<int> */
    public static function ids(string $phone): array
    {
        return self::query()
            ->get(['departure_vehicles.id', 'departure_vehicles.driver_phone'])
            ->filter(fn (DepartureVehicle $v) => Phone::normalize($v->driver_phone) === $phone)
            ->pluck('id')
            ->all();
    }

    /** @return Collection<int, DepartureVehicle> */
    public static function forPhone(string $phone): Collection
    {
        $ids = self::ids($phone);

        if ($ids === []) {
            return collect();
        }

        return DepartureVehicle::query()
            ->whereKey($ids)
            ->with(['departure', 'guide:id,name'])
            ->withOccupancy()
            ->get()
            ->sortBy(fn (DepartureVehicle $v) => $v->departure->starts_at->getTimestamp())
            ->values();
    }

    public static function find(string $phone, int $vehicleId): ?DepartureVehicle
    {
        return in_array($vehicleId, self::ids($phone), true)
            ? DepartureVehicle::query()->with('departure')->find($vehicleId)
            : null;
    }

    private static function query(): Builder
    {
        return DepartureVehicle::query()
            ->whereNotNull('driver_phone')
            ->whereHas('departure', fn (Builder $q) => $q
                ->where('status', '!=', DepartureStatus::Cancelled->value)
                ->where('starts_at', '<=', now()->addDays(self::DAYS_AHEAD))
                ->where(fn (Builder $q) => $q
                    ->where('ends_on', '>=', now()->subDay()->toDateString())
                    ->orWhere(fn (Builder $q) => $q->whereNull('ends_on')->where('starts_at', '>=', now()->subDay()->startOfDay()))));
    }
}
