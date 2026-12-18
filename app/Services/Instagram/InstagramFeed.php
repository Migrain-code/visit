<?php

namespace App\Services\Instagram;

use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Ana sayfadaki Instagram bandı için hesabın son gönderileri (resmî Instagram API with
 * Instagram Login). Site ayarlarına bir erişim anahtarı yapıştırılır (Meta geliştirici
 * panelinde "Generate token", 60 gün geçerli); `instagram:sync` saatte bir son gönderileri
 * çeker, görselleri kendi diskine WebP olarak indirir (Instagram'ın adresleri süreli) ve
 * anahtarı haftada bir yeniler. Anahtar yoksa ya da çekim olmazsa site tur görsellerini gösterir.
 *
 * Anahtar hiçbir yere yazdırılmaz: hata mesajında, logda ve panel formunda görünmez.
 */
class InstagramFeed
{
    public const TOKEN = 'instagram_token';

    private const FEED = 'instagram_feed';

    private const SYNCED_AT = 'instagram_synced_at';

    private const ERROR = 'instagram_error';

    private const REFRESHED_AT = 'instagram_token_refreshed_at';

    private const API = 'https://graph.instagram.com';

    /** Ana sayfada en çok kaç gönderi tutulur. */
    public const LIMIT = 8;

    private const DIRECTORY = 'instagram';

    public function enabled(): bool
    {
        return filled($this->token());
    }

    /** @return array<int, array{id: string, path: string, permalink: ?string, caption: ?string, timestamp: ?string}> */
    public function posts(): array
    {
        $posts = json_decode((string) setting(self::FEED, '[]'), true);

        return is_array($posts) ? array_values(array_filter($posts, fn ($post) => is_array($post) && filled($post['path'] ?? null))) : [];
    }

    /** @return array<int, string> diskteki görsel yolları (ana sayfa bandı) */
    public function photos(int $limit = self::LIMIT): array
    {
        return array_slice(array_column($this->posts(), 'path'), 0, $limit);
    }

    /** Panelde gösterilen kısa durum: "Son çekim 18.12 14:05 · 8 gönderi" ya da hata. */
    public function status(): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        if (filled($error = setting(self::ERROR))) {
            return 'Son deneme başarısız: '.$error;
        }

        $synced = setting(self::SYNCED_AT);

        return $synced
            ? 'Son çekim '.Carbon::parse($synced)->format('d.m H:i').' · '.count($this->posts()).' gönderi'
            : 'Henüz çekilmedi (saat başı kendiliğinden çekilir).';
    }

    /**
     * Son gönderileri çeker ve görselleri indirir. Başarısızlıkta eski liste durur.
     *
     * @return array{ok: bool, count: int, message: string}
     */
    public function sync(): array
    {
        $token = $this->token();

        if ($token === null) {
            return ['ok' => false, 'count' => 0, 'message' => 'Instagram erişim anahtarı girilmemiş.'];
        }

        $this->refreshTokenIfDue($token);
        $token = $this->token() ?? $token;

        try {
            $response = Http::timeout(15)->acceptJson()->get(self::API.'/me/media', [
                'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp',
                'limit' => 20,
                'access_token' => $token,
            ]);
        } catch (Throwable) {
            return $this->fail('Instagram\'a bağlanılamadı.');
        }

        if (! $response->successful()) {
            $error = (string) ($response->json('error.message') ?? 'HTTP '.$response->status());

            return $this->fail($this->safeMessage($error, $token));
        }

        $posts = [];

        foreach ((array) $response->json('data', []) as $item) {
            if (count($posts) >= self::LIMIT) {
                break;
            }

            $id = preg_replace('/\D/', '', (string) ($item['id'] ?? ''));
            $type = (string) ($item['media_type'] ?? '');
            $url = $type === 'VIDEO' ? ($item['thumbnail_url'] ?? null) : ($item['media_url'] ?? null);

            if ($id === '' || ! is_string($url) || ! str_starts_with($url, 'https://')) {
                continue;
            }

            $path = $this->existingImage($id) ?? $this->download($id, $url);

            if ($path === null) {
                continue;
            }

            $permalink = (string) ($item['permalink'] ?? '');

            $posts[] = [
                'id' => $id,
                'path' => $path,
                'permalink' => str_starts_with($permalink, 'https://www.instagram.com/') ? $permalink : null,
                'caption' => filled($item['caption'] ?? null) ? mb_substr((string) $item['caption'], 0, 140) : null,
                'timestamp' => $item['timestamp'] ?? null,
            ];
        }

        if ($posts === [] && $this->posts() !== []) {
            return $this->fail('Gönderi bulunamadı ya da görseller indirilemedi.');
        }

        $this->cleanup(array_column($posts, 'path'));

        Setting::set(self::FEED, json_encode($posts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        Setting::set(self::SYNCED_AT, now()->toIso8601String());
        Setting::set(self::ERROR, null);
        Setting::flush();

        return ['ok' => true, 'count' => count($posts), 'message' => count($posts).' gönderi alındı.'];
    }

    /** Anahtar kaldırılınca: liste ve indirilen görseller silinir (site tur görsellerine döner). */
    public function forget(): void
    {
        foreach ([self::TOKEN, self::FEED, self::SYNCED_AT, self::ERROR, self::REFRESHED_AT] as $key) {
            Setting::set($key, null);
        }
        Setting::flush();
        $this->cleanup([]);
    }

    /** Yeni anahtar yapıştırılınca: yenileme sayacı sıfırlanır (60 günlük süre baştan başlar). */
    public function tokenChanged(): void
    {
        Setting::set(self::REFRESHED_AT, now()->toIso8601String());
        Setting::set(self::ERROR, null);
        Setting::flush();
    }

    private function token(): ?string
    {
        $token = trim((string) setting(self::TOKEN, ''));

        return $token !== '' ? $token : null;
    }

    /**
     * Uzun ömürlü anahtar 60 gün geçerlidir ve yenilenebilir (en az 24 saatlik olmalı).
     * Haftada bir yenilenir; yenileme olmazsa eski anahtarla devam edilir.
     */
    private function refreshTokenIfDue(string $token): void
    {
        $last = setting(self::REFRESHED_AT);

        if ($last && Carbon::parse($last)->gt(now()->subDays(7))) {
            return;
        }

        try {
            $response = Http::timeout(15)->acceptJson()->get(self::API.'/refresh_access_token', [
                'grant_type' => 'ig_refresh_token',
                'access_token' => $token,
            ]);
        } catch (Throwable) {
            return;
        }

        $fresh = (string) $response->json('access_token', '');

        if ($response->successful() && $fresh !== '') {
            Setting::set(self::TOKEN, $fresh);
            Setting::set(self::REFRESHED_AT, now()->toIso8601String());
            Setting::flush();
        }
    }

    private function existingImage(string $id): ?string
    {
        foreach (['webp', 'jpg'] as $extension) {
            $path = self::DIRECTORY.'/'.$id.'.'.$extension;

            if (Storage::disk('public')->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    private function download(string $id, string $url): ?string
    {
        try {
            $response = Http::timeout(20)->get($url);
        } catch (Throwable) {
            return null;
        }

        $bytes = $response->successful() ? $response->body() : '';

        if ($bytes === '' || strlen($bytes) > 12 * 1024 * 1024 || @getimagesizefromstring($bytes) === false) {
            return null;
        }

        $webp = $this->toWebp($bytes);
        $path = self::DIRECTORY.'/'.$id.($webp !== null ? '.webp' : '.jpg');
        Storage::disk('public')->put($path, $webp ?? $bytes, ['visibility' => 'public']);

        return $path;
    }

    /** Uzun kenarı 900 px'e indirip WebP'ye çevirir; GD yoksa null (orijinal saklanır). */
    private function toWebp(string $bytes): ?string
    {
        if (! function_exists('imagewebp') || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        try {
            $image = @imagecreatefromstring($bytes);

            if ($image === false) {
                return null;
            }

            $width = imagesx($image);
            $height = imagesy($image);
            $edge = max($width, $height);

            if ($edge > 900) {
                $scaled = imagescale($image, (int) round($width * 900 / $edge), (int) round($height * 900 / $edge));
                imagedestroy($image);
                $image = $scaled ?: null;
            }

            if (! $image) {
                return null;
            }

            ob_start();
            $ok = imagewebp($image, null, 80);
            $binary = (string) ob_get_clean();
            imagedestroy($image);

            return $ok && $binary !== '' ? $binary : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Listede olmayan indirilmiş görselleri siler. @param array<int, string> $keep */
    private function cleanup(array $keep): void
    {
        $disk = Storage::disk('public');

        foreach ($disk->files(self::DIRECTORY) as $file) {
            if (! in_array($file, $keep, true)) {
                $disk->delete($file);
            }
        }
    }

    /** @return array{ok: bool, count: int, message: string} */
    private function fail(string $message): array
    {
        Setting::set(self::ERROR, mb_substr($message, 0, 200));
        Setting::flush();
        Log::warning('Instagram çekimi başarısız: '.$message);

        return ['ok' => false, 'count' => count($this->posts()), 'message' => $message];
    }

    /** API hata metninde anahtar geçerse gizlenir; süresi dolan anahtar için anlaşılır mesaj. */
    private function safeMessage(string $message, string $token): string
    {
        $message = str_replace($token, '•••', $message);

        if (str_contains(strtolower($message), 'session has expired') || str_contains(strtolower($message), 'access token')) {
            return 'Erişim anahtarı geçersiz ya da süresi dolmuş. Meta geliştirici panelinden yeni anahtar alıp ayarlara yapıştır.';
        }

        return mb_substr($message, 0, 160);
    }
}
