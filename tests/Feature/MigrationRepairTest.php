<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Canlıda (MyISAM varsayılanlı MySQL) 2026_12_17_000001 indeksi ekleyemeden yarıda kaldı: notifications
 * tablosu açıldı ama indeksi yok. Göç yeniden çalışınca tabloyu onarmalı.
 * (MySQL'deki InnoDB dönüşümü ayrıca 3399'daki geçici bir MySQL'de denendi; burada SQLite.)
 */
class MigrationRepairTest extends TestCase
{
    use RefreshDatabase;

    private function runMigration(string $file): void
    {
        $migration = require database_path('migrations/'.$file);
        $migration->up();
    }

    private function halfCreatedNotifications(): void
    {
        Schema::drop('notifications');
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_empty_half_created_notifications_table_is_rebuilt_with_its_index(): void
    {
        $this->halfCreatedNotifications();
        $this->assertFalse(Schema::hasIndex('notifications', ['notifiable_type', 'notifiable_id']));

        $this->runMigration('2026_12_17_000001_add_panel_redesign_and_notifications.php');

        $this->assertTrue(Schema::hasIndex('notifications', ['notifiable_type', 'notifiable_id']));
    }

    public function test_half_created_table_with_rows_keeps_them_and_gets_the_index(): void
    {
        $this->halfCreatedNotifications();
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => 'x', 'notifiable_type' => 'App\\Models\\User',
            'notifiable_id' => 1, 'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->runMigration('2026_12_17_000001_add_panel_redesign_and_notifications.php');

        $this->assertTrue(Schema::hasIndex('notifications', ['notifiable_type', 'notifiable_id']));
        $this->assertSame(1, DB::table('notifications')->count());
    }

    public function test_complete_tables_are_left_alone(): void
    {
        $this->runMigration('2026_12_17_000001_add_panel_redesign_and_notifications.php');

        $this->assertTrue(Schema::hasIndex('notifications', ['notifiable_type', 'notifiable_id']));
        $this->assertTrue(Schema::hasIndex('push_subscriptions', ['endpoint'], 'unique'));
    }

    public function test_innodb_conversion_does_nothing_outside_mysql(): void
    {
        $this->runMigration('2026_12_17_000000_convert_tables_to_innodb.php');

        $this->assertTrue(Schema::hasTable('users'));
    }
}
