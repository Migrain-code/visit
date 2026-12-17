<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\DepartureVehicle;
use App\Models\TourDeparture;
use App\Models\User;
use App\Services\Tracking\TrackFeed;
use App\Services\Tracking\Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Panelden konum: rehber kendi aracının konumunu paylaşır (Turum ekranı), turu görenler
 * canlı haritayı okur (Turlar → tur → Canlı harita).
 */
class LocationController extends Controller
{
    /** Bu aracın konumunu paylaşabilir mi: aracın rehberi, turun rehberi ya da operasyon yetkilisi. */
    public static function canShare(User $user, DepartureVehicle $vehicle): bool
    {
        return (int) $vehicle->guide_id === (int) $user->getKey()
            || (int) $vehicle->departure?->guide_id === (int) $user->getKey()
            || $user->managesOperations();
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(Tracking::rules());
        $vehicle = DepartureVehicle::query()->with('departure')->findOrFail((int) $data['vehicle']);

        abort_unless(self::canShare($request->user(), $vehicle), 403);

        return Tracking::receive($vehicle, $data, 'guide');
    }

    public function tour(Request $request, TourDeparture $tour): JsonResponse
    {
        abort_unless($request->user()->can('view', $tour), 403);

        return response()->json(TrackFeed::forTour($tour))->header('Cache-Control', 'no-store, private');
    }
}
