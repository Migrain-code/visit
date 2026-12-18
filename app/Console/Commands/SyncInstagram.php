<?php

namespace App\Console\Commands;

use App\Services\Instagram\InstagramFeed;
use Illuminate\Console\Command;

/**
 * Ana sayfadaki Instagram bandı: hesabın son gönderilerini çeker (saat başı). Site
 * ayarlarında erişim anahtarı yoksa hiçbir şey yapmaz.
 */
class SyncInstagram extends Command
{
    protected $signature = 'instagram:sync';

    protected $description = 'Instagram hesabının son gönderilerini ana sayfa için çeker';

    public function handle(InstagramFeed $feed): int
    {
        if (! $feed->enabled()) {
            $this->line('Instagram erişim anahtarı girilmemiş; atlandı.');

            return self::SUCCESS;
        }

        $result = $feed->sync();
        $this->line($result['message']);

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
