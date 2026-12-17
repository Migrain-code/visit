<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'site_name' => 'RTEÜ Geziyor',
            'site_tagline' => 'Keşfet · Tanış · Yaşa',
            'meta_title' => 'RTEÜ Geziyor | Rize Çıkışlı Öğrenci Turları',
            'meta_description' => 'Rize çıkışlı günübirlik öğrenci turları: Batum, Sümela, Ayder, Huser, Pokut ve Uzungöl. Haftalık rotalar, öğrenci dostu fiyatlar, profesyonel rehber.',
            'whatsapp_message' => 'Merhaba, {tur} hakkında bilgi almak istiyorum.',
            'address' => 'Rize',
            'instagram_handle' => 'rteugeziyor',
            'instagram_url' => '',

            'hero_title' => 'Bu haftanın',
            'hero_highlight' => 'rotaları.',
            'hero_subtitle' => 'Yeni yerler, yeni insanlar, unutulmaz anılar. Yerleşkeden kalkış, öğrenciye uygun fiyat.',
            'hero_cta_text' => 'Turları gör',
            'hero_note' => 'Daha fazla gör, daha fazla yaşa...',
            'hero_image' => 'site/hero.webp',

            'tours_title' => 'Takvimde ne var?',
            'tours_empty_text' => 'Yeni rotalar çok yakında. Instagram\'dan takipte kal!',

            'feature_1_title' => 'Güvenli ulaşım',
            'feature_1_text' => 'Belgeli araç, kayıtlı şoför, yolcu listesi.',
            'feature_2_title' => 'Grubun bölünmez',
            'feature_2_text' => 'Birlikte kaydolan arkadaşlar aynı araçta.',
            'feature_3_title' => 'Rehber yanında',
            'feature_3_text' => 'Her araçta bir sorumlu, rota boyunca.',
            'feature_4_title' => 'Yeni arkadaşlar',
            'feature_4_text' => 'Farklı bölümlerden öğrencilerle tanış.',

            'google_analytics_id' => '',
            'google_site_verification' => '',
            'map_embed' => '',
        ];

        foreach ($defaults as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        Setting::flush();
    }
}
