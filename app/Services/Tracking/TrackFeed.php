<?php

namespace App\Services\Tracking;

use App\Models\DepartureVehicle;
use App\Models\TourDeparture;
use App\Support\Maps\MapLocation;

/**
 * Haritanın okuduğu JSON (resources/js/track.js):
 * {live, status: {text, tone}, vehicles: [{id, label, sub, lat, lng, stale, mine}], stops: [{name, time, lat, lng, mine, order}]}
 *
 * Yolcu yalnız kendi aracını ve kendi noktasını görür; panel bütün araçları ve noktaları.
 * Konumlar yalnız takip penceresi içindeyse gönderilir.
 */
final class TrackFeed
{
    public static function forTrip(array $trip): array
    {
        /** @var TourDeparture $tour */
        $tour = $trip['tour'];
        /** @var DepartureVehicle|null $vehicle */
        $vehicle = $trip['vehicle'];
        $stop = $trip['stop'];
        $live = Tracking::isLive($tour);

        $position = $vehicle && $live ? Tracking::latest($vehicle, $tour) : null;

        $status = match (true) {
            ! $live && now()->lt($trip['window'][0]) => ['text' => 'Canlı takip '.self::opensAt($trip['window'][0]).' açılır.', 'tone' => 'muted'],
            ! $live => ['text' => 'Bu yolculuk tamamlandı.', 'tone' => 'muted'],
            ! $vehicle => ['text' => 'Aracın henüz belli değil. Araçlar kalkıştan önce atanır; atanınca burada görünür.', 'tone' => 'muted'],
            default => Tracking::etaFor($position, $stop, $position ? Tracking::averageSpeed($vehicle) : null, $trip['boarded']),
        };

        return [
            'live' => $live,
            'status' => ['text' => $status['text'], 'tone' => $status['tone']],
            'minutes' => $status['minutes'] ?? null,
            'vehicles' => $position ? [self::vehicle($vehicle, $position, true)] : [],
            'stops' => $stop && $stop['lat'] !== null ? [[...$stop, 'mine' => true, 'order' => null]] : [],
        ];
    }

    public static function forTour(TourDeparture $tour): array
    {
        $vehicles = $tour->vehicles()->orderBy('sort_order')->orderBy('id')->get();
        $live = Tracking::isLive($tour);

        $stops = collect($tour->meeting_point_list)->values()->map(function (array $point, int $i) {
            $coords = MapLocation::coordinates($point['map']) ?? MapLocation::coordinates($point['link']);

            return $coords ? ['name' => $point['name'], 'time' => $point['time'], 'lat' => $coords[0], 'lng' => $coords[1], 'mine' => false, 'order' => $i + 1] : null;
        })->filter()->values()->all();

        $markers = $vehicles->map(function (DepartureVehicle $vehicle) use ($tour, $vehicles) {
            $position = Tracking::latest($vehicle, $tour);

            return $position ? self::vehicle($vehicle, $position, false, $vehicles) : null;
        })->filter()->values()->all();

        $sharing = collect($markers)->where('stale', false)->count();

        return [
            'live' => $live,
            'status' => [
                'text' => match (true) {
                    ! $live && now()->lt(Tracking::window($tour)[0]) => 'Canlı takip '.self::opensAt(Tracking::window($tour)[0]).' açılır.',
                    ! $live => 'Tur tamamlandı. Son konumlar 2 gün saklanır.',
                    $sharing === 0 => 'Henüz konum paylaşan araç yok.',
                    default => $sharing.' / '.$vehicles->count().' araç konum paylaşıyor.',
                },
                'tone' => $live && $sharing > 0 ? 'info' : 'muted',
            ],
            'minutes' => null,
            'vehicles' => $markers,
            'stops' => $stops,
        ];
    }

    private static function vehicle(DepartureVehicle $vehicle, $position, bool $mine, $siblings = null): array
    {
        $stale = $position->age > Tracking::STALE_AFTER;

        return [
            'id' => $vehicle->id,
            'label' => $mine ? ($vehicle->plate ?: $vehicle->name ?: 'Aracın') : $vehicle->shortLabel($siblings).($vehicle->plate ? ' · '.$vehicle->plate : ''),
            'sub' => ($stale ? 'Son konum ' : 'Konum ').Tracking::ago($position->age).($position->speed !== null && ! $stale ? ' · '.(int) round($position->speed).' km/sa' : ''),
            'lat' => $position->lat,
            'lng' => $position->lng,
            'stale' => $stale,
            'mine' => $mine,
        ];
    }

    private static function opensAt($at): string
    {
        $day = match (true) {
            $at->isToday() => 'bugün',
            $at->isTomorrow() => 'yarın',
            default => $at->translatedFormat('j F'),
        };

        return $day.' '.$at->format('H:i').' itibarıyla';
    }
}
