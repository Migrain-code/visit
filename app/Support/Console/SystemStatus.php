<?php

namespace App\Support\Console;

use App\Support\DeploymentInfo;
use App\Support\Heartbeat;
use App\Support\Shell;
use App\Support\StorageLink;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sistem komutları ekranının durum bilgileri: zamanlayıcı ve kuyruk nabzı, cron satırları,
 * sunucudaki kodun sürümü, görsel bağlantısı (/panel/sistem).
 */
final class SystemStatus
{
    public static function queueHealthy(): bool
    {
        // "sync" bağlantısında işler istek içinde çalışır; işçiye gerek yoktur.
        return config('queue.default') === 'sync' || Heartbeat::healthy(Heartbeat::QUEUE);
    }

    /** Menüde uyarı gösterilsin mi? */
    public static function needsAttention(): bool
    {
        return ! (Heartbeat::healthy(Heartbeat::SCHEDULER) && self::queueHealthy());
    }

    /** @return array<string, mixed> */
    public static function health(): array
    {
        $connection = (string) config('queue.default');

        return [
            'scheduler_last' => Heartbeat::last(Heartbeat::SCHEDULER),
            'scheduler_ok' => Heartbeat::healthy(Heartbeat::SCHEDULER),
            'queue_last' => Heartbeat::last(Heartbeat::QUEUE),
            'queue_ok' => self::queueHealthy(),
            'queue_connection' => $connection,
            'pending_jobs' => self::countTable($connection === 'database' ? (string) config('queue.connections.database.table', 'jobs') : null),
            'failed_jobs' => self::countTable((string) config('queue.failed.table', 'failed_jobs')),
            'php_version' => PHP_VERSION,
            'php_ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
            'stale_minutes' => Heartbeat::STALE_AFTER_MINUTES,
        ];
    }

    /** @return array{php: string, schedule: string, queue: string} */
    public static function cronLines(): array
    {
        // Web isteğini çalıştıran PHP'nin klasöründeki "php" genellikle aynı sürümün
        // komut satırı sürümüdür (cPanel: /opt/cpanel/ea-php82/root/usr/bin/php).
        // Düz "php" yazmak hostingde çoğu zaman ESKİ bir sürümü çalıştırır.
        $php = PHP_BINDIR.DIRECTORY_SEPARATOR.'php';
        $base = Shell::quote(base_path());

        return [
            'php' => $php,
            'schedule' => "cd {$base} && {$php} artisan schedule:run >> /dev/null 2>&1",
            'queue' => "cd {$base} && {$php} artisan queue:work --stop-when-empty --max-time=55 --tries=3 >> /dev/null 2>&1",
        ];
    }

    /**
     * Sunucudaki kod ve derlenmiş dosyalar.
     *
     * Derlenmiş dosyalar koddan belirgin şekilde yeniyse kod güncellenmemiş demektir:
     * yeni JS/CSS eski sayfa şablonlarıyla çalışır, ikonlar kaybolur ve form bozulabilir.
     *
     * @return array{commit: ?string, code_at: ?Carbon, build_at: ?Carbon, mismatch: bool}
     */
    public static function deployment(): array
    {
        $info = app(DeploymentInfo::class);
        $codeAt = $info->codeUpdatedAt();
        $buildAt = $info->buildUploadedAt();

        return [
            'commit' => $info->shortCommit(),
            'code_at' => $codeAt,
            'build_at' => $buildAt,
            'mismatch' => $codeAt && $buildAt && $buildAt->greaterThan($codeAt->copy()->addMinutes(30)),
        ];
    }

    /** @return array{exists: bool, php: bool, cron: string} */
    public static function storageLink(): array
    {
        $link = app(StorageLink::class);

        return [
            'exists' => $link->exists(),
            'php' => $link->canCreateFromPhp(),
            'cron' => $link->cronCommand(),
        ];
    }

    private static function countTable(?string $table): ?int
    {
        if ($table === null || $table === '') {
            return null;
        }

        try {
            return DB::table($table)->count();
        } catch (Throwable) {
            return null;
        }
    }
}
