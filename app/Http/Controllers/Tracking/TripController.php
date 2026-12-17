<?php

namespace App\Http\Controllers\Tracking;

use App\Services\Tracking\TrackFeed;
use App\Services\Tracking\TravelerTrips;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Yolculuğum (/yolculugum): yolcu telefonuna gelen kodla girer, kendi aracını haritada ve
 * buluşma noktasına tahmini varış süresini görür. Yalnız kendi grubunu görür; başka yolcunun
 * adı, telefonu ya da konumu gösterilmez.
 */
class TripController extends PhoneLoginController
{
    protected function purpose(): string
    {
        return 'trip';
    }

    protected function cookieName(): string
    {
        return 'gz_yolcu';
    }

    protected function cookieMinutes(): int
    {
        return 60 * 24 * 30;
    }

    protected function routePrefix(): string
    {
        return 'trip';
    }

    protected function known(string $phone): bool
    {
        return TravelerTrips::known($phone);
    }

    protected function copy(): array
    {
        return [
            'title' => 'Yolculuğum',
            'heading' => 'Aracın nerede?',
            'lead' => 'Kayıtta verdiğin telefon numarasını yaz; SMS ile gelen kodla gir. Aracının konumunu ve noktana kaç dakikada geleceğini buradan izlersin.',
            'icon' => 'map',
        ];
    }

    public function index(Request $request): View
    {
        $phone = $this->phone($request);

        if (! $phone) {
            return $this->loginView($request);
        }

        return view('tracking.trips', [
            'trips' => TravelerTrips::forPhone($phone),
            'phone' => $phone,
            'metaTitle' => 'Yolculuğum',
            'robots' => 'noindex, nofollow',
        ]);
    }

    public function location(Request $request, int $group): JsonResponse
    {
        $phone = $this->phone($request);
        abort_unless($phone, 401);

        $trip = TravelerTrips::find($phone, $group);
        abort_unless($trip, 404);

        return response()->json(TrackFeed::forTrip($trip))->header('Cache-Control', 'no-store, private');
    }
}
