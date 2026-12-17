<?php

namespace App\Http\Controllers;

use App\Models\TourDeparture;
use App\Support\Site\TourCopy;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Tur sayfası: görsel, program, fiyata dahil olanlar, buluşma noktası, kalan yer.
 *
 * Yalnız sitede listelenen (yayında, kayda açık, tarihi gelmemiş) turlar açılır;
 * diğerleri 404 verir. Adres "/tur/{id}-{slug}" biçimindedir; başlık değişip eski
 * adresle gelinirse doğru adrese kalıcı (301) yönlendirilir.
 */
class TourController extends Controller
{
    public function show(int $tour, string $slug = ''): View|RedirectResponse
    {
        $departure = $this->find($tour);

        if ($slug !== $departure->slug) {
            return redirect()->to($departure->public_url, 301);
        }

        return view('tour', [
            'tour' => $departure,
            'metaTitle' => $departure->title.' · '.TourCopy::dateTile($departure),
            'metaDescription' => $departure->short_description ?: strip_tags((string) $departure->description),
            'canonical' => $departure->public_url,
            'ogImage' => $departure->image_url,
            'bodyClass' => 'page-tour',
        ]);
    }

    public function redirect(int $tour): RedirectResponse
    {
        return redirect()->to($this->find($tour)->public_url, 301);
    }

    private function find(int $id): TourDeparture
    {
        return TourDeparture::query()->bookable()->withSeatStats()->whereKey($id)->firstOrFail();
    }
}
