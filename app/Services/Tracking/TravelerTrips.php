<?php

namespace App\Services\Tracking;

use App\Enums\DepartureStatus;
use App\Enums\GroupStatus;
use App\Models\Passenger;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Yolcunun telefon numarasıyla eşleşen yolculukları (/yolculugum).
 *
 * Numara yolcu satırında (passengers.phone) ya da grubun iletişim telefonunda geçiyorsa o grup
 * görünür. İletişim kişisi bütün grubu, yalnız kendi satırıyla eşleşen yolcu yalnız kendini görür.
 * Yalnız dönüşü dünden yeni, iptal edilmemiş turlar sayılır. Telefonlar farklı biçimlerde
 * yazılabildiği için eşleştirme PHP'de, Phone::normalize ile yapılır.
 */
final class TravelerTrips
{
    public static function known(string $phone): bool
    {
        return self::matches($phone) !== [];
    }

    /** @return array<int, array{contact: bool, passengers: list<int>}> grup id → eşleşme */
    public static function matches(string $phone): array
    {
        $tourIds = self::activeTourIds();

        if ($tourIds === []) {
            return [];
        }

        $matches = [];

        $groups = TourGroup::query()
            ->whereIn('tour_departure_id', $tourIds)
            ->where('status', '!=', GroupStatus::Cancelled->value)
            ->get(['id', 'contact_phone']);

        foreach ($groups as $group) {
            if (Phone::normalize($group->contact_phone) === $phone) {
                $matches[$group->id] = ['contact' => true, 'passengers' => []];
            }
        }

        $passengers = Passenger::query()
            ->whereIn('tour_group_id', $groups->pluck('id'))
            ->whereNotNull('phone')
            ->get(['id', 'tour_group_id', 'phone']);

        foreach ($passengers as $passenger) {
            if (Phone::normalize($passenger->phone) === $phone) {
                $matches[$passenger->tour_group_id] ??= ['contact' => false, 'passengers' => []];
                $matches[$passenger->tour_group_id]['passengers'][] = $passenger->id;
            }
        }

        return $matches;
    }

    /**
     * Ekranda gösterilecek yolculuklar, kalkışa göre sıralı.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function forPhone(string $phone): Collection
    {
        $matches = self::matches($phone);

        if ($matches === []) {
            return collect();
        }

        return TourGroup::query()
            ->whereKey(array_keys($matches))
            ->with(['departure', 'vehicle.guide:id,name', 'passengers'])
            ->get()
            ->map(fn (TourGroup $group) => self::trip($group, $matches[$group->id]))
            ->sortBy(fn (array $trip) => $trip['tour']->starts_at->getTimestamp())
            ->values();
    }

    /** Tek yolculuk; numara bu grupla eşleşmiyorsa null. */
    public static function find(string $phone, int $groupId): ?array
    {
        $matches = self::matches($phone);

        if (! isset($matches[$groupId])) {
            return null;
        }

        $group = TourGroup::query()->with(['departure', 'vehicle.guide:id,name', 'passengers'])->find($groupId);

        return $group ? self::trip($group, $matches[$groupId]) : null;
    }

    /** @param  array{contact: bool, passengers: list<int>}  $match */
    private static function trip(TourGroup $group, array $match): array
    {
        $tour = $group->departure;
        $people = $match['contact']
            ? $group->passengers
            : $group->passengers->whereIn('id', $match['passengers'])->values();

        $pickup = $people->pluck('pickup_point')->filter()->first() ?? $group->pickup_point;

        return [
            'group' => $group,
            'tour' => $tour,
            'vehicle' => $group->vehicle,
            'people' => $people,
            'pickup' => $pickup,
            'stop' => Tracking::stopFor($tour, $pickup),
            'boarded' => $people->isNotEmpty() && $people->every(fn (Passenger $p) => $p->boarded_at !== null),
            'live' => Tracking::isLive($tour),
            'window' => Tracking::window($tour),
        ];
    }

    /** @return list<int> */
    private static function activeTourIds(): array
    {
        return TourDeparture::query()
            ->where('status', '!=', DepartureStatus::Cancelled->value)
            ->where(fn (Builder $q) => $q
                ->where('ends_on', '>=', now()->subDay()->toDateString())
                ->orWhere(fn (Builder $q) => $q->whereNull('ends_on')->where('starts_at', '>=', now()->subDay()->startOfDay())))
            ->pluck('id')
            ->all();
    }
}
