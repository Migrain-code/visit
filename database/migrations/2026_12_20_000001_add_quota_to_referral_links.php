<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kayıt linki kontenjanı: personel linki oluştururken "bu linkten en çok kaç talep gelsin" der.
 * Dolunca link kapanır. Boş = sınırsız (bu sütundan önce açılan linkler). Tekrar çalışmaya dayanıklı.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('referral_links', 'quota')) {
            return;
        }

        Schema::table('referral_links', function (Blueprint $table) {
            $table->unsignedSmallInteger('quota')->nullable()->after('tour_departure_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('referral_links', 'quota')) {
            Schema::table('referral_links', fn (Blueprint $table) => $table->dropColumn('quota'));
        }
    }
};
