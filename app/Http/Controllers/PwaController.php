<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Uygulama bilgileri (PWA manifesti): tarayıcının "Ana ekrana ekle / Uygulamayı yükle"
 * önerisi bunlardan okunur. Site ve panel AYRI uygulamadır (farklı id ve başlangıç
 * adresi); ikisi de aynı service worker'ı (/sw.js) kullanır.
 */
class PwaController extends Controller
{
    public function site(): JsonResponse
    {
        return $this->manifest([
            'id' => '/',
            'name' => site_name(),
            'short_name' => Str::limit(site_name(), 12, ''),
            'description' => (string) setting('site_tagline', 'Keşfet · Tanış · Yaşa'),
            'start_url' => '/?kaynak=uygulama',
            'scope' => '/',
            'background_color' => '#f4f5f7',
        ]);
    }

    public function panel(): JsonResponse
    {
        return $this->manifest([
            'id' => '/panel',
            'name' => site_name().' Panel',
            'short_name' => 'Geziyor Panel',
            'description' => 'Yolcu kaydı, araçlar, yoklama ve kasa.',
            'start_url' => '/panel',
            'scope' => '/',
            'background_color' => '#0d2544',
            'shortcuts' => [
                ['name' => 'Yolcu ekle', 'url' => '/panel/yolcu-ekle', 'icons' => [['src' => asset('images/brand/icon-192.png'), 'sizes' => '192x192']]],
                ['name' => 'Turum (yoklama)', 'url' => '/panel/turum', 'icons' => [['src' => asset('images/brand/icon-192.png'), 'sizes' => '192x192']]],
            ],
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function manifest(array $overrides): JsonResponse
    {
        return response()->json($overrides + [
            'display' => 'standalone',
            'orientation' => 'portrait',
            'theme_color' => '#0d2544',
            'lang' => 'tr',
            'dir' => 'ltr',
            'icons' => [
                ['src' => asset('images/brand/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('images/brand/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('images/brand/icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
