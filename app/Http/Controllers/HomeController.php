<?php

namespace App\Http\Controllers;

use App\Models\TourDeparture;
use App\Services\Instagram\InstagramFeed;
use Illuminate\View\View;

/**
 * Ana sayfa: hero, kısa bilgiler, yaklaşan turlar (en çok 10), "Nasıl katılırım?" (bento:
 * 3 adım + fotoğraf + 4 "neden Geziyor" kartı) ve Instagram bandı. Metinler Site Ayarları'ndan değişir; boşsa
 * tasarımdaki varsayılanlar kullanılır.
 */
class HomeController extends Controller
{
    /** Ana sayfada aynı anda gösterilen en çok tur. */
    public const MAX_TOURS = 10;

    public function __invoke(): View
    {
        $all = app('site.tours');
        $tours = $all->take(self::MAX_TOURS)->values();
        // Panelde Turlar listesinden sabitlenen turlar (sitedeki sırayla); hero'da sırayla kayar.
        // Hiç yoksa hero kartında sıradaki tur, büyük görselde ayarlardaki görsel durur.
        $featured = $all->where('is_featured', true)->take(TourDeparture::FEATURED_MAX)->values();

        return view('home', [
            'tours' => $tours,
            'featuredTours' => $featured,
            'facts' => $this->facts(),
            'features' => $this->features(),
            'steps' => $this->steps(),
            // Instagram anahtarı girildiyse hesabın son gönderileri, değilse tur görselleri.
            'instagramPhotos' => collect(app(InstagramFeed::class)->photos(4))
                ->whenEmpty(fn () => $tours->pluck('image')->filter()->unique()->take(4)->values()),
            'metaTitle' => setting('meta_title', site_name().' | '.setting('site_tagline', 'Keşfet · Tanış · Yaşa')),
            'metaDescription' => setting('meta_description'),
            'canonical' => url('/'),
            'ogImage' => media_url($featured->first()?->image ?: setting('hero_image')),
        ]);
    }

    /** Hero altındaki üç kısa bilgi. @return array<int, array{icon: string, text: string}> */
    private function facts(): array
    {
        $defaults = [['pin', 'Yerleşkeden kalkış'], ['compass', 'Rehber eşliğinde'], ['wallet', 'Öğrenciye uygun fiyat']];

        return collect($defaults)->map(fn (array $item, int $i) => [
            'icon' => $item[0],
            'text' => (string) setting('fact_'.($i + 1).'_text', $item[1]),
        ])->all();
    }

    /**
     * "Nasıl katılırım?" bölümünün altındaki dört "neden Geziyor" kartı. Ayarlardan değiştirilebilir; boşsa varsayılanlar.
     *
     * @return array<int, array{icon: string, tone: string, title: string, text: string}>
     */
    private function features(): array
    {
        $defaults = [
            ['shield', 'sun', 'Güvenli ulaşım', 'Belgeli araç, kayıtlı şoför, yolcu listesi.'],
            ['users', 'sky', 'Grubun bölünmez', 'Birlikte kaydolan arkadaşlar aynı araçta.'],
            ['compass', 'sky', 'Rehber yanında', 'Her araçta bir sorumlu, rota boyunca.'],
            ['smile', 'sun', 'Yeni arkadaşlar', 'Farklı bölümlerden öğrencilerle tanış.'],
        ];

        return collect($defaults)->map(fn (array $item, int $i) => [
            'icon' => $item[0],
            'tone' => $item[1],
            'title' => (string) setting('feature_'.($i + 1).'_title', $item[2]),
            'text' => (string) setting('feature_'.($i + 1).'_text', $item[3]),
        ])->all();
    }

    /** "Nasıl katılırım?" adımları. @return array<int, array{title: string, text: string}> */
    private function steps(): array
    {
        return [
            ['title' => 'Turunu seç', 'text' => 'Tarihe, fiyata ve kalan yere bak.'],
            ['title' => 'Formu doldur', 'text' => 'Arkadaşlarını da aynı formda ekle; aynı araca binersiniz.'],
            ['title' => 'Kalkışta buluş', 'text' => 'Kalkıştan önce araç ve rehber bilgin telefonuna gelir.'],
        ];
    }
}
