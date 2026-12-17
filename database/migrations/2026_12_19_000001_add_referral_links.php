<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personelin kayıt linkleri (/katil?tur=9&ref=ahmet12345678).
 *
 * - referral_links: kim, hangi tur için, kaç kez açıldı. Süre ayarlardan (referral_link_days)
 *   hesaplanır; tabloda tutulmaz, süper yönetici değiştirince bütün linklere uygulanır.
 * - Linkten gelen talep ve ondan açılan grup linki ve getiren personeli taşır.
 * - Tur başına "link komisyonu (kişi başı)"; ödemesi tamamlanan gruplar için getirene yazılır.
 *   tour_commissions.referral_amount, tutarın linkten gelen kısmıdır (elle yazılanı ezmemek için).
 *
 * Yalnız tablo/sütun ekler; mevcut veriye dokunmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('referral_links')) {
            Schema::create('referral_links', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('tour_departure_id')->constrained('tour_departures')->cascadeOnDelete();
                $table->unsignedInteger('clicks')->default(0);
                $table->timestamps();

                $table->index(['user_id', 'tour_departure_id']);
            });
        }

        Schema::table('reservation_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('reservation_requests', 'referral_link_id')) {
                $table->foreignId('referral_link_id')->nullable()->after('source')->constrained('referral_links')->nullOnDelete();
            }

            if (! Schema::hasColumn('reservation_requests', 'referred_by')) {
                $table->foreignId('referred_by')->nullable()->after('referral_link_id')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('tour_groups', function (Blueprint $table) {
            if (! Schema::hasColumn('tour_groups', 'referral_link_id')) {
                $table->foreignId('referral_link_id')->nullable()->after('reservation_request_id')->constrained('referral_links')->nullOnDelete();
            }

            if (! Schema::hasColumn('tour_groups', 'referred_by')) {
                $table->foreignId('referred_by')->nullable()->after('referral_link_id')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('tour_departures', function (Blueprint $table) {
            if (! Schema::hasColumn('tour_departures', 'referral_commission')) {
                $table->decimal('referral_commission', 10, 2)->nullable()->after('price');
            }
        });

        Schema::table('tour_commissions', function (Blueprint $table) {
            if (! Schema::hasColumn('tour_commissions', 'referral_amount')) {
                $table->decimal('referral_amount', 10, 2)->default(0)->after('amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tour_commissions', function (Blueprint $table) {
            if (Schema::hasColumn('tour_commissions', 'referral_amount')) {
                $table->dropColumn('referral_amount');
            }
        });

        Schema::table('tour_departures', function (Blueprint $table) {
            if (Schema::hasColumn('tour_departures', 'referral_commission')) {
                $table->dropColumn('referral_commission');
            }
        });

        foreach (['tour_groups', 'reservation_requests'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (Schema::hasColumn($name, 'referred_by')) {
                    $table->dropConstrainedForeignId('referred_by');
                }

                if (Schema::hasColumn($name, 'referral_link_id')) {
                    $table->dropConstrainedForeignId('referral_link_id');
                }
            });
        }

        Schema::dropIfExists('referral_links');
    }
};
