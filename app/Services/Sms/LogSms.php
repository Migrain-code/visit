<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Geliştirme için: SMS gönderilmez, günlüğe yazılır ve kod ekranda gösterilir.
 * Canlı ortamda (APP_ENV=production) hazır SAYILMAZ: SMS anahtarı girilmeden kodla giriş açılmaz.
 */
final class LogSms implements SmsSender
{
    public function ready(): bool
    {
        return ! app()->isProduction();
    }

    public function send(string $phone, string $message): bool
    {
        Log::info('SMS (gönderilmedi, geliştirme): '.$message, ['phone' => substr($phone, 0, 3).'*****'.substr($phone, -2)]);

        return $this->ready();
    }

    public function revealsCodes(): bool
    {
        return $this->ready();
    }
}
