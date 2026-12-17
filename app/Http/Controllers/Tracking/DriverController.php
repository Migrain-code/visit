<?php

namespace App\Http\Controllers\Tracking;

use App\Enums\GroupStatus;
use App\Models\DepartureVehicle;
use App\Models\Passenger;
use App\Services\Tracking\DriverVehicles;
use App\Services\Tracking\Tracking;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Şoför girişi (/sofor): turun aracına yazılan şoför telefonuyla, SMS koduyla girilir.
 * Şoför aracının duraklarını görür ve konumunu paylaşır; yolcu adı/telefonu görmez.
 */
class DriverController extends PhoneLoginController
{
    protected function purpose(): string
    {
        return 'driver';
    }

    protected function cookieName(): string
    {
        return 'gz_sofor';
    }

    protected function cookieMinutes(): int
    {
        return 60 * 24 * 7;
    }

    protected function routePrefix(): string
    {
        return 'driver';
    }

    protected function known(string $phone): bool
    {
        return DriverVehicles::known($phone);
    }

    protected function copy(): array
    {
        return [
            'title' => 'Şoför girişi',
            'heading' => 'Şoför girişi',
            'lead' => 'Araca yazılan telefon numaranı gir; SMS ile gelen kodla gir. Yolculuk günü konumunu paylaşırsan yolcular aracın ne zaman geleceğini görür.',
            'icon' => 'bus',
        ];
    }

    public function index(Request $request): View
    {
        $phone = $this->phone($request);

        if (! $phone) {
            return $this->loginView($request);
        }

        $cards = DriverVehicles::forPhone($phone)->map(fn (DepartureVehicle $vehicle) => [
            'vehicle' => $vehicle,
            'tour' => $vehicle->departure,
            'live' => Tracking::isLive($vehicle->departure),
            'opensAt' => Tracking::window($vehicle->departure)[0],
            'stops' => $this->stops($vehicle),
        ]);

        return view('tracking.driver', [
            'cards' => $cards,
            'masked' => Phone::masked($phone),
            'metaTitle' => 'Şoför',
            'robots' => 'noindex, nofollow',
        ]);
    }

    /**
     * Aracın durakları, uğrama sırasıyla: her noktada kaç yolcu binecek (yalnız sayı).
     * Turun noktalarında olmayan biniş yerleri sona eklenir.
     *
     * @return list<array{name: string, time: ?string, directions: ?string, count: int}>
     */
    private function stops(DepartureVehicle $vehicle): array
    {
        $counts = [];

        Passenger::query()
            ->join('tour_groups', 'tour_groups.id', '=', 'passengers.tour_group_id')
            ->where('tour_groups.departure_vehicle_id', $vehicle->getKey())
            ->where('tour_groups.status', '!=', GroupStatus::Cancelled->value)
            ->get(['passengers.pickup_point as own', 'tour_groups.pickup_point as fallback'])
            ->each(function ($row) use (&$counts) {
                $name = trim((string) ($row->own ?: $row->fallback));
                $key = mb_strtolower($name);
                $counts[$key] ??= ['name' => $name, 'count' => 0];
                $counts[$key]['count']++;
            });

        $stops = collect($vehicle->departure->meeting_point_list)->map(function (array $point) use (&$counts) {
            $key = mb_strtolower($point['name']);
            $count = $counts[$key]['count'] ?? 0;
            unset($counts[$key]);

            return ['name' => $point['name'], 'time' => $point['time'], 'directions' => $point['directions'], 'count' => $count];
        });

        foreach ($counts as $extra) {
            $stops->push(['name' => $extra['name'] !== '' ? $extra['name'] : 'Biniş yeri yazılmamış', 'time' => null, 'directions' => null, 'count' => $extra['count']]);
        }

        return $stops->values()->all();
    }

    public function location(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        abort_unless($phone, 401);

        $data = $request->validate(Tracking::rules());
        $vehicle = DriverVehicles::find($phone, (int) $data['vehicle']);
        abort_unless($vehicle, 403);

        return Tracking::receive($vehicle, $data, 'driver');
    }
}
