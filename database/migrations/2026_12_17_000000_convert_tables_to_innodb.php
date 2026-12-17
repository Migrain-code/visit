<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Bu veritabanındaki InnoDB olmayan (MyISAM/Aria) tabloları InnoDB'ye çevirir. Veriye dokunmaz.
 *
 * Neden: bazı paylaşımlı hostinglerde sunucu varsayılanı MyISAM. MyISAM'da indeks sınırı 1000 bayttır
 * (utf8mb4 morphs indeksi sığmaz), işlem (transaction) ve yabancı anahtar da yoktur. Sonraki göçler yeni
 * tablolarını InnoDB açar (config/database.php `engine`); InnoDB bir tablo MyISAM bir tabloya yabancı
 * anahtar bağlayamaz, o yüzden bu göç onlardan ÖNCE çalışır. Zaten InnoDB olan veritabanında hiçbir şey yapmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        $connection = Schema::getConnection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $tables = $connection->select(
            "select TABLE_NAME as name from information_schema.TABLES
             where TABLE_SCHEMA = database() and TABLE_TYPE = 'BASE TABLE'
               and ENGINE is not null and ENGINE <> 'InnoDB'"
        );

        foreach ($tables as $table) {
            $connection->statement('alter table `'.str_replace('`', '``', $table->name).'` engine = InnoDB');
        }
    }

    public function down(): void
    {
        // Geri dönüş yok: InnoDB'den MyISAM'a çevirmek işlem ve yabancı anahtar desteğini kaldırır.
    }
};
