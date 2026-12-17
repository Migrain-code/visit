<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Yeni site tasarımı: eski VARSAYILAN metinler tasarımdaki metinlerle değişir.
 *
 * Yalnız değeri hâlâ eski varsayılan olan ayarlar güncellenir; panelden elle
 * değiştirilmiş bir metne dokunulmaz. Geri alındığında eski varsayılanlar döner
 * (yine yalnız yeni varsayılanda duranlar).
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> anahtar => [eski, yeni] */
    private array $copy = [
        'hero_title' => ['Bu Haftanın', 'Bu haftanın'],
        'hero_highlight' => ['Rotaları', 'rotaları.'],
        'hero_subtitle' => ['Yeni yerler, yeni insanlar, unutulmaz anılar seni bekliyor.', 'Yeni yerler, yeni insanlar, unutulmaz anılar. Yerleşkeden kalkış, öğrenciye uygun fiyat.'],
        'hero_cta_text' => ['Keşfetmeye Başla', 'Turları gör'],
        'tours_title' => ['Haftalık Turlar', 'Takvimde ne var?'],
        'feature_1_title' => ['Profesyonel Rehber', 'Güvenli ulaşım'],
        'feature_1_text' => ['Uzman kadro', 'Belgeli araç, kayıtlı şoför, yolcu listesi.'],
        'feature_2_title' => ['Konforlu Araçlar', 'Grubun bölünmez'],
        'feature_2_text' => ['Rahat ve güvenli', 'Birlikte kaydolan arkadaşlar aynı araçta.'],
        'feature_3_title' => ['Öğrenci Dostu Fiyat', 'Rehber yanında'],
        'feature_3_text' => ['En iyi deneyim', 'Her araçta bir sorumlu, rota boyunca.'],
        'feature_4_title' => ['Güvenli Organizasyon', 'Yeni arkadaşlar'],
        'feature_4_text' => ['Daima yanındayız', 'Farklı bölümlerden öğrencilerle tanış.'],
    ];

    public function up(): void
    {
        $this->swap(0, 1);
    }

    public function down(): void
    {
        $this->swap(1, 0);
    }

    private function swap(int $from, int $to): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        foreach ($this->copy as $key => $values) {
            DB::table('settings')->where('key', $key)->where('value', $values[$from])->update(['value' => $values[$to]]);
        }

        if (class_exists(\App\Models\Setting::class)) {
            \App\Models\Setting::flush();
        }
    }
};
