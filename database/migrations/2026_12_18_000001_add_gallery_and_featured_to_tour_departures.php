<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tur galerisi (kapak görselinin yanında istenen kadar görsel, tur sayfasında kayar)
 * ve ana sayfadaki "öne çıkan tur" işareti (panelde Turlar listesinden sabitlenir).
 *
 * Yalnız sütun ekler; mevcut veriye dokunmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_departures', function (Blueprint $table) {
            if (! Schema::hasColumn('tour_departures', 'gallery')) {
                $table->json('gallery')->nullable()->after('image_alt');
            }

            if (! Schema::hasColumn('tour_departures', 'is_featured')) {
                $table->boolean('is_featured')->default(false)->after('is_public')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('tour_departures', function (Blueprint $table) {
            if (Schema::hasColumn('tour_departures', 'is_featured')) {
                $table->dropIndex(['is_featured']);
                $table->dropColumn('is_featured');
            }

            if (Schema::hasColumn('tour_departures', 'gallery')) {
                $table->dropColumn('gallery');
            }
        });
    }
};
