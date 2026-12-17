<?php

namespace App\Services\Tracking;

use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Telefona tek seferlik kodla giriş (yolcu: /yolculugum, şoför: /sofor).
 *
 * - Kod 6 hanelidir, 5 dakika geçerlidir, en çok 5 kez denenir; önbellekte yalnız HMAC özeti durur.
 * - Aynı numaraya 60 saniyede bir, günde en çok 6 kod gider (SMS ücretli; kötüye kullanıma karşı).
 * - Kayıtlı OLMAYAN numaraya SMS gitmez ama yanıt aynıdır: numaranın kayıtlı olup olmadığı
 *   dışarıdan anlaşılmaz.
 */
final class PhoneLogin
{
    public const CODE_TTL = 300;

    public const RESEND_AFTER = 60;

    public const MAX_ATTEMPTS = 5;

    public const DAILY_LIMIT = 6;

    public function __construct(private readonly SmsSender $sms) {}

    public function ready(): bool
    {
        return $this->sms->ready();
    }

    /**
     * @param  bool  $known  numara bu girişe kayıtlı mı (yolcu/şoför)
     * @return array{status: 'sent'|'wait'|'limit'|'failed', wait: int, code: ?string} code yalnız geliştirmede dolu
     */
    public function request(string $purpose, string $phone, bool $known): array
    {
        $wait = $this->secondsUntilResend($purpose, $phone);

        if ($wait > 0) {
            return ['status' => 'wait', 'wait' => $wait, 'code' => null];
        }

        $dayKey = 'otp-day:'.$this->key($phone).':'.now()->format('Ymd');

        if ((int) Cache::get($dayKey, 0) >= self::DAILY_LIMIT) {
            return ['status' => 'limit', 'wait' => 0, 'code' => null];
        }

        Cache::put($this->waitKey($purpose, $phone), now()->addSeconds(self::RESEND_AFTER)->getTimestamp(), self::RESEND_AFTER);
        Cache::put($dayKey, (int) Cache::get($dayKey, 0) + 1, now()->endOfDay());

        if (! $known) {
            return ['status' => 'sent', 'wait' => self::RESEND_AFTER, 'code' => null];
        }

        $code = (string) random_int(100000, 999999);

        Cache::put($this->codeKey($purpose, $phone), ['hash' => $this->hash($purpose, $phone, $code), 'attempts' => 0], self::CODE_TTL);

        $message = Str::ascii(site_name()).' giris kodun: '.$code.'. Kodu kimseyle paylasma.';

        if (! $this->sms->send($phone, $message)) {
            Cache::forget($this->codeKey($purpose, $phone));
            Cache::forget($this->waitKey($purpose, $phone));

            return ['status' => 'failed', 'wait' => 0, 'code' => null];
        }

        return ['status' => 'sent', 'wait' => self::RESEND_AFTER, 'code' => $this->sms->revealsCodes() ? $code : null];
    }

    public function verify(string $purpose, string $phone, string $code): bool
    {
        $key = $this->codeKey($purpose, $phone);
        $entry = Cache::get($key);

        if (! is_array($entry)) {
            return false;
        }

        $entry['attempts']++;

        if ($entry['attempts'] > self::MAX_ATTEMPTS) {
            Cache::forget($key);

            return false;
        }

        if (hash_equals($entry['hash'], $this->hash($purpose, $phone, preg_replace('/\D/', '', $code) ?? ''))) {
            Cache::forget($key);

            return true;
        }

        Cache::put($key, $entry, self::CODE_TTL);

        return false;
    }

    public function secondsUntilResend(string $purpose, string $phone): int
    {
        return max(0, (int) Cache::get($this->waitKey($purpose, $phone), 0) - now()->getTimestamp());
    }

    private function hash(string $purpose, string $phone, string $code): string
    {
        return hash_hmac('sha256', $purpose.'|'.$phone.'|'.$code, (string) config('app.key'));
    }

    private function codeKey(string $purpose, string $phone): string
    {
        return 'otp:'.$purpose.':'.$this->key($phone);
    }

    private function waitKey(string $purpose, string $phone): string
    {
        return 'otp-wait:'.$purpose.':'.$this->key($phone);
    }

    /** Önbellek tablosunda numara açık yazılmasın. */
    private function key(string $phone): string
    {
        return substr(hash_hmac('sha256', $phone, (string) config('app.key')), 0, 32);
    }
}
