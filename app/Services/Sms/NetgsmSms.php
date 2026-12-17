<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Netgsm OTP servisi (https://www.netgsm.com.tr/dokuman/ → OTP SMS).
 *
 * POST https://api.netgsm.com.tr/sms/rest/v2/otp, HTTP Basic (abone no + API alt kullanıcı şifresi),
 * gövde {msgheader, msg, no}. Başarıda code "00". OTP mesajı Türkçe karakter içeremez ve tek boydur
 * (en çok 155 karakter); hesapta OTP paketi tanımlı olmalıdır. Adres sabittir (kullanıcı girdisi yok).
 */
final class NetgsmSms implements SmsSender
{
    private const ENDPOINT = 'https://api.netgsm.com.tr/sms/rest/v2/otp';

    public function __construct(
        private readonly ?string $usercode,
        private readonly ?string $password,
        private readonly ?string $header,
    ) {}

    public function ready(): bool
    {
        return filled($this->usercode) && filled($this->password) && filled($this->header);
    }

    public function send(string $phone, string $message): bool
    {
        if (! $this->ready()) {
            return false;
        }

        try {
            $response = Http::withBasicAuth((string) $this->usercode, (string) $this->password)
                ->acceptJson()
                ->timeout(10)
                ->post(self::ENDPOINT, [
                    'msgheader' => (string) $this->header,
                    'msg' => Str::limit(Str::ascii($message), 155, ''),
                    'no' => $phone,
                ]);

            $code = (string) $response->json('code');

            if ($response->successful() && $code === '00') {
                return true;
            }

            Log::warning('Netgsm OTP gönderilemedi', ['status' => $response->status(), 'code' => $code, 'description' => $response->json('description')]);
        } catch (\Throwable $e) {
            Log::warning('Netgsm OTP hatası: '.$e->getMessage());
        }

        return false;
    }

    public function revealsCodes(): bool
    {
        return false;
    }
}
