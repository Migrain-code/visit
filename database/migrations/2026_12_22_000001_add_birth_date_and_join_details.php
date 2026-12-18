<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - `passengers.birth_date`: yolcu kaydında yaş yerine doğum tarihi (eski `age` sütunu eski
 *   kayıtlar için durur; doğum tarihi girilen yolcuda yaş ondan hesaplanır).
 * - `reservation_requests.applicant`: katılım formunda başvuranın panelde istenen ek bilgileri
 *   (TC/pasaport, doğum tarihi, cinsiyet). Arkadaşlarınki `companions` içinde durur.
 * Tekrar çalışmaya dayanıklı.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('passengers', 'birth_date')) {
            Schema::table('passengers', fn (Blueprint $table) => $table->date('birth_date')->nullable()->after('age'));
        }

        if (! Schema::hasColumn('reservation_requests', 'applicant')) {
            Schema::table('reservation_requests', fn (Blueprint $table) => $table->json('applicant')->nullable()->after('companions'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('passengers', 'birth_date')) {
            Schema::table('passengers', fn (Blueprint $table) => $table->dropColumn('birth_date'));
        }

        if (Schema::hasColumn('reservation_requests', 'applicant')) {
            Schema::table('reservation_requests', fn (Blueprint $table) => $table->dropColumn('applicant'));
        }
    }
};
