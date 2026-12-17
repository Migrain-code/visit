<?php

namespace App\Services\Sms;

/** Tek seferlik giriş kodu gibi kısa SMS'leri gönderen servis (Netgsm ya da geliştirmede günlük kaydı). */
interface SmsSender
{
    /** Gönderime hazır mı (anahtarlar girilmiş mi)? Hazır değilse kodla giriş kapalıdır. */
    public function ready(): bool;

    /** @param  string  $phone  10 haneli cep numarası (5xxxxxxxxx) */
    public function send(string $phone, string $message): bool;

    /** Geliştirme ortamında kod ekranda da gösterilir mi? (Canlıda asla.) */
    public function revealsCodes(): bool;
}
