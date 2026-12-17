<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kayıt linkleri:
 * - `deleted_at`: personel linki silince yalnız listeden kalkar (ve kayıt almaz); linkten gelen
 *   talepler, gruplar ve komisyon durur.
 * - Süre artık saatlik: ayarlardaki `referral_link_days` (gün) varsa `referral_link_hours`'a
 *   (gün × 24) çevrilir ve eski satır silinir. Tekrar çalışmaya dayanıklı.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('referral_links', 'deleted_at')) {
            Schema::table('referral_links', fn (Blueprint $table) => $table->softDeletes());
        }

        if (! Schema::hasTable('settings')) {
            return;
        }

        $days = DB::table('settings')->where('key', 'referral_link_days')->value('value');

        if ($days !== null && trim((string) $days) !== '' && ! DB::table('settings')->where('key', 'referral_link_hours')->exists()) {
            DB::table('settings')->insert([
                'key' => 'referral_link_hours',
                'value' => (string) (max(1, (int) $days) * 24),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('settings')->where('key', 'referral_link_days')->delete();
        Cache::forget('site_settings');
    }

    public function down(): void
    {
        if (Schema::hasColumn('referral_links', 'deleted_at')) {
            Schema::table('referral_links', fn (Blueprint $table) => $table->dropSoftDeletes());
        }
    }
};
