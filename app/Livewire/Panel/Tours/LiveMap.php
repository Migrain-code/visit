<?php

namespace App\Livewire\Panel\Tours;

use App\Enums\GroupStatus;
use App\Http\Controllers\Panel\LocationController;
use App\Livewire\Panel\PanelPage;
use App\Models\DepartureVehicle;
use App\Models\Passenger;
use App\Models\TourDeparture;
use App\Services\Tracking\Tracking;
use App\Support\Phone;
use Livewire\Attributes\Locked;

/**
 * Canlı harita: turun bütün araçlarının son konumu ve buluşma noktaları.
 *
 * Harita resources/js/track.js ile çizilir ve 20 sn'de bir /panel/turlar/{id}/harita/veri'yi
 * okur; liste (son konum zamanı, binen yolcu) Livewire ile 30 sn'de bir yenilenir.
 * Şoföre "konum paylaş" bağlantısı WhatsApp ile gönderilir (şoför telefonu araçta yazılıysa).
 */
class LiveMap extends PanelPage
{
    #[Locked]
    public int $tourId;

    public function mount(TourDeparture $tour): void
    {
        $this->authorize('view', $tour);
        $this->tourId = $tour->getKey();
    }

    public function render()
    {
        $tour = TourDeparture::query()->findOrFail($this->tourId);
        $this->authorize('view', $tour);

        $user = $this->user();
        $vehicles = $tour->vehicles()->withOccupancy()->with('guide:id,name')->orderBy('sort_order')->orderBy('id')->get();
        $seesAll = $user->seesPassengers() || (int) $tour->guide_id === (int) $user->getKey();

        if (! $seesAll) {
            $vehicles = $vehicles->where('guide_id', $user->getKey())->values();
        }

        $boarded = Passenger::query()
            ->join('tour_groups', 'tour_groups.id', '=', 'passengers.tour_group_id')
            ->where('tour_groups.tour_departure_id', $tour->getKey())
            ->where('tour_groups.status', '!=', GroupStatus::Cancelled->value)
            ->whereNotNull('passengers.boarded_at')
            ->selectRaw('tour_groups.departure_vehicle_id as vehicle_id, count(*) as total')
            ->groupBy('tour_groups.departure_vehicle_id')
            ->pluck('total', 'vehicle_id');

        $rows = $vehicles->map(function (DepartureVehicle $vehicle) use ($tour, $boarded, $vehicles, $user) {
            $position = Tracking::latest($vehicle, $tour);
            $phone = Phone::normalize($vehicle->driver_phone);

            return [
                'vehicle' => $vehicle,
                'label' => $vehicle->shortLabel($vehicles),
                'position' => $position,
                'stale' => $position && $position->age > Tracking::STALE_AFTER,
                'boarded' => (int) ($boarded[$vehicle->id] ?? 0),
                'canShare' => LocationController::canShare($user, $vehicle),
                'whatsapp' => $phone && $user->managesOperations()
                    ? 'https://wa.me/90'.$phone.'?text='.rawurlencode('Merhaba, '.$tour->title.' turunda aracın konumunu paylaşman için '.route('driver.index').' adresine gir. Telefon numaranla gelen kodla girişi yapıp "Konumu paylaş"a dokunman yeterli.')
                    : null,
            ];
        });

        [$opensAt, $closesAt] = Tracking::window($tour);

        return $this->page('livewire.panel.tours.live-map', [
            'tour' => $tour,
            'rows' => $rows,
            'live' => Tracking::isLive($tour),
            'opensAt' => $opensAt,
            'closesAt' => $closesAt,
            'seesAll' => $seesAll,
        ], 'Canlı harita · '.$tour->title);
    }
}
