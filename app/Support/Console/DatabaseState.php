<?php

namespace App\Support\Console;

use Throwable;

/**
 * Veritabanı koddan geride mi? (Güncelleme çekildi ama "Veritabanını güncelle" henüz çalışmadı.)
 *
 * O arada panelin menüsü ve bildirim sayaçları yeni tabloları sorgular ve 500 verir; o zaman
 * "Veritabanını güncelle"ye ulaşmak da imkânsız olur. EnsurePanelAccess bu durumda yetkiliyi
 * Sistem komutları'na yönlendirir, düzen menüyü sorgulamadan çizer.
 *
 * Sonuç istek başına bir kez hesaplanır (bir glob + migrations tablosundan tek sorgu).
 */
final class DatabaseState
{
    private const KEY = 'panel.database-state.pending';

    /** Çalışmamış göç sayısı. Emin olunamazsa 0 (paneli boşuna kilitlemez). */
    public static function pendingCount(): int
    {
        if (! app()->bound(self::KEY)) {
            app()->instance(self::KEY, self::detect());
        }

        return app(self::KEY);
    }

    public static function pending(): bool
    {
        return self::pendingCount() > 0;
    }

    /** Göç çalıştıktan sonra aynı istekte yeniden ölçülsün. */
    public static function forget(): void
    {
        app()->forgetInstance(self::KEY);
    }

    private static function detect(): int
    {
        try {
            $migrator = app('migrator');

            if (! $migrator->repositoryExists()) {
                return 0;
            }

            $paths = array_merge([database_path('migrations')], $migrator->paths());
            $files = array_keys($migrator->getMigrationFiles($paths));

            return count(array_diff($files, $migrator->getRepository()->getRan()));
        } catch (Throwable) {
            return 0;
        }
    }
}
