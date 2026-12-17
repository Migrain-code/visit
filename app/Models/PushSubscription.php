<?php

namespace App\Models;

use NotificationChannels\WebPush\PushSubscription as BasePushSubscription;

/**
 * Bir kullanıcının bir tarayıcıdaki Web Push aboneliği (telefon, bilgisayar...).
 *
 * Push servisi 404/410 döndürünce paket kaydı kendisi siler; çıkışta, hesap kapatılınca
 * ya da silinince de aboneliği biz sileriz (App\Support\Notifications\PushSubscriptions).
 */
class PushSubscription extends BasePushSubscription
{
    protected $fillable = ['endpoint', 'public_key', 'auth_token', 'content_encoding', 'user_agent'];

    /** Adres izin verilen bir tarayıcı push servisine mi gidiyor? (SSRF koruması) */
    public static function endpointAllowed(?string $endpoint): bool
    {
        if (! is_string($endpoint) || strlen($endpoint) > self::ENDPOINT_MAX_LENGTH) {
            return false;
        }

        $parts = parse_url($endpoint);

        if (($parts['scheme'] ?? null) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }

        $host = strtolower($parts['host']);

        foreach ((array) config('webpush.allowed_hosts', []) as $allowed) {
            $allowed = strtolower((string) $allowed);

            if (str_starts_with($allowed, '*.')) {
                if (str_ends_with($host, substr($allowed, 1))) {
                    return true;
                }
            } elseif ($host === $allowed) {
                return true;
            }
        }

        return false;
    }

    /** "iPhone", "Android", "Bilgisayar" — Hesabım ekranında hangi cihazların abone olduğunu gösterir. */
    public function getDeviceLabelAttribute(): string
    {
        $agent = (string) $this->user_agent;

        return match (true) {
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iPhone / iPad',
            str_contains($agent, 'Android') => 'Android telefon',
            $agent === '' => 'Bilinmeyen cihaz',
            default => 'Bilgisayar',
        };
    }
}
