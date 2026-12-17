<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Yeni panel + site tasarımı ve bildirim sistemi. Yalnız EKLEME yapar.
 *
 * - Yolcu yoklaması: rehber "bindi" işaretler (passengers.boarded_at/boarded_by).
 * - Katılım formu: başvuranın yanında getirdiği arkadaşlar ve biniş noktası.
 * - Tur sayfası: program, fiyata dahil olan/olmayanlar, gerekli belge.
 * - Kişi başına bildirim tercihleri, uygulama içi bildirim listesi ve Web Push abonelikleri.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('passengers', 'boarded_at')) {
            Schema::table('passengers', function (Blueprint $table) {
                $table->timestamp('boarded_at')->nullable()->after('notes');
                $table->foreignId('boarded_by')->nullable()->after('boarded_at')->constrained('users')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('reservation_requests', 'companions')) {
            Schema::table('reservation_requests', function (Blueprint $table) {
                $table->json('companions')->nullable()->after('people_count');   // [{name, phone}]
                $table->string('pickup_point', 150)->nullable()->after('companions');
            });
        }

        if (! Schema::hasColumn('tour_departures', 'program')) {
            Schema::table('tour_departures', function (Blueprint $table) {
                $table->json('program')->nullable()->after('description');      // [{time, title, text}]
                $table->json('included')->nullable()->after('program');         // ["Ulaşım", "Rehber"]
                $table->json('excluded')->nullable()->after('included');        // ["Öğle yemeği"]
                $table->string('requirements', 150)->nullable()->after('excluded'); // "Öğrenci kimliği"
            });
        }

        if (! Schema::hasColumn('users', 'notification_preferences')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('notification_preferences')->nullable()->after('permissions');
            });
        }

        // Önceki deneme indeksi ekleyemeden yarıda kaldıysa (MyISAM'da "key too long") tablo var ama indeksi yok.
        $this->repairHalfCreated('notifications', ['notifiable_type', 'notifiable_id']);
        $this->repairHalfCreated('push_subscriptions', ['endpoint'], unique: true);

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('push_subscriptions')) {
            Schema::create('push_subscriptions', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->morphs('subscribable', 'push_subscriptions_subscribable_morph_idx');
                $table->string('endpoint', 1024)->charset('ascii')->unique();
                $table->string('public_key')->nullable();
                $table->string('auth_token')->nullable();
                $table->string('content_encoding')->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Yarım kalmış tablo: boşsa silinir ve aşağıda baştan kurulur; doluysa eksik indeks eklenir.
     *
     * @param  list<string>  $columns
     */
    private function repairHalfCreated(string $table, array $columns, bool $unique = false): void
    {
        if (! Schema::hasTable($table) || Schema::hasIndex($table, $columns, $unique ? 'unique' : null)) {
            return;
        }

        if (DB::table($table)->doesntExist()) {
            Schema::drop($table);

            return;
        }

        Schema::table($table, fn (Blueprint $blueprint) => $unique ? $blueprint->unique($columns) : $blueprint->index($columns));
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('notifications');

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notification_preferences'));
        Schema::table('tour_departures', fn (Blueprint $table) => $table->dropColumn(['program', 'included', 'excluded', 'requirements']));
        Schema::table('reservation_requests', fn (Blueprint $table) => $table->dropColumn(['companions', 'pickup_point']));
        Schema::table('passengers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('boarded_by');
            $table->dropColumn('boarded_at');
        });
    }
};
