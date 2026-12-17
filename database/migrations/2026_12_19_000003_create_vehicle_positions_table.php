<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı araç konumu: şoför (/sofor, SMS koduyla) ya da araç rehberi (panel → Turum) tur günü
 * konum paylaşınca 15 saniyede bir satır yazılır. Yolcu kendi aracını /yolculugum'da görür.
 *
 * Konum kişisel veridir: kayıtlar 2 gün sonra kendiliğinden silinir (VehiclePosition::prunable,
 * routes/console.php → model:prune). Yalnız yeni tablo ekler.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vehicle_positions')) {
            return;
        }

        Schema::create('vehicle_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('departure_vehicle_id')->constrained('departure_vehicles')->cascadeOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->unsignedSmallInteger('accuracy')->nullable();   // metre
            $table->decimal('speed', 5, 1)->nullable();              // km/sa
            $table->unsignedSmallInteger('heading')->nullable();     // derece
            $table->string('source', 20)->default('driver');         // driver | guide
            $table->timestamp('recorded_at')->index();

            $table->index(['departure_vehicle_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_positions');
    }
};
