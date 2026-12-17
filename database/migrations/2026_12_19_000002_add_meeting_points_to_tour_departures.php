<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tur başına birden çok buluşma noktası: ad, alınış saati, harita (Google yerleştirme adresi ya da
 * koordinat) ve yol tarifi bağlantısı. `meeting_point` ilk noktanın adı olarak kalır (yolcu listesi,
 * hatırlatmalar). Boşsa eski tek satırlık `meeting_point` kullanılır; mevcut veriye dokunulmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_departures', function (Blueprint $table) {
            if (! Schema::hasColumn('tour_departures', 'meeting_points')) {
                $table->json('meeting_points')->nullable()->after('meeting_point');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tour_departures', function (Blueprint $table) {
            if (Schema::hasColumn('tour_departures', 'meeting_points')) {
                $table->dropColumn('meeting_points');
            }
        });
    }
};
