<?php

namespace App\Support\Maps;

/**
 * Panelde yapıştırılan harita bilgisini güvenli biçime çevirir.
 *
 * - Harita kodu: Google Haritalar → Paylaş → "Haritayı yerleştir" iframe kodu ya da yalnız adresi.
 *   Sayfaya HAM HTML basılmaz: yalnız Google'ın yerleştirme adresi (src) alınır, iframe'i biz yazarız.
 * - Yol tarifi: Google / Apple / Yandex Haritalar paylaşım bağlantısı.
 * - Biri boşsa diğerindeki koordinattan türetilir; ikisi de yoksa yer adıyla yol tarifi açılır.
 */
final class MapLocation
{
    /** Yol tarifi bağlantısında kabul edilen alan adları. */
    private const LINK_HOSTS = [
        'google.com', 'www.google.com', 'maps.google.com', 'google.com.tr', 'www.google.com.tr', 'maps.google.com.tr',
        'maps.app.goo.gl', 'goo.gl', 'maps.apple.com', 'yandex.com', 'yandex.com.tr', 'yandex.ru',
    ];

    /** Yerleştirme (iframe) için kabul edilen Google alan adları. */
    private const EMBED_HOSTS = ['www.google.com', 'google.com', 'maps.google.com', 'www.google.com.tr', 'maps.google.com.tr'];

    /** iframe kodundan ya da adresten Google yerleştirme adresi; tanınmazsa null. */
    public static function embedSrc(?string $input): ?string
    {
        $input = trim((string) $input);

        if ($input === '') {
            return null;
        }

        if (preg_match('/\ssrc\s*=\s*["\']([^"\']+)["\']/i', $input, $m)) {
            $input = $m[1];
        }

        $url = html_entity_decode(trim($input), ENT_QUOTES | ENT_HTML5);

        if (strlen($url) > 2000 || preg_match('/[\s<>"\']/', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! in_array(strtolower($parts['host'] ?? ''), self::EMBED_HOSTS, true)) {
            return null;
        }

        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        $isEmbed = str_starts_with($path, '/maps/embed') || ($path === '/maps' && ($query['output'] ?? null) === 'embed');

        return $isEmbed ? $url : null;
    }

    /** Paylaşım bağlantısı harita servislerinden biriyse kendisi; değilse null. */
    public static function link(?string $input): ?string
    {
        $url = trim((string) $input);

        if ($url === '' || strlen($url) > 500 || preg_match('/[\s<>"\']/', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https') {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '/';

        if (! in_array($host, self::LINK_HOSTS, true)) {
            return null;
        }

        // google.com ve goo.gl'de yalnız harita adresleri (başka Google sayfası değil).
        if (in_array($host, ['google.com', 'www.google.com', 'google.com.tr', 'www.google.com.tr'], true) && ! str_starts_with($path, '/maps')) {
            return null;
        }

        if ($host === 'goo.gl' && ! str_starts_with($path, '/maps')) {
            return null;
        }

        if (str_starts_with($host, 'yandex.') && ! str_starts_with($path, '/maps')) {
            return null;
        }

        return $url;
    }

    /**
     * Metindeki enlem/boylam: "41.02, 40.52", ".../@41.02,40.52,17z", "?q=41.02,40.52",
     * yerleştirme kodundaki "!2d<boylam>!3d<enlem>" ya da yer adresindeki "!3d<enlem>!4d<boylam>".
     *
     * @return array{0: float, 1: float}|null [enlem, boylam]
     */
    public static function coordinates(?string $input): ?array
    {
        $text = html_entity_decode(trim((string) $input), ENT_QUOTES | ENT_HTML5);
        $num = '(-?\d{1,3}\.\d{3,})';

        $found = match (true) {
            (bool) preg_match('/^\s*(-?\d{1,3}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $text, $m) => [$m[1], $m[2]],
            (bool) preg_match('/!3d'.$num.'!4d'.$num.'/', $text, $m) => [$m[1], $m[2]],
            (bool) preg_match('/!2d'.$num.'!3d'.$num.'/', $text, $m) => [$m[2], $m[1]],
            (bool) preg_match('/@'.$num.','.$num.'/', $text, $m) => [$m[1], $m[2]],
            (bool) preg_match('/[?&](?:q|query|destination|ll|daddr)=(?:loc:)?'.$num.'(?:,|%2C)\s*'.$num.'/i', $text, $m) => [$m[1], $m[2]],
            default => null,
        };

        if (! $found) {
            return null;
        }

        [$lat, $lng] = [(float) $found[0], (float) $found[1]];

        return abs($lat) <= 90 && abs($lng) <= 180 ? [$lat, $lng] : null;
    }

    /** Sayfadaki harita: yapıştırılan kod; yoksa bağlantıdaki koordinattan. */
    public static function embedFor(?string $embed, ?string $link): ?string
    {
        if ($src = self::embedSrc($embed)) {
            return $src;
        }

        $coords = self::coordinates($embed) ?? self::coordinates($link);

        return $coords ? 'https://maps.google.com/maps?q='.$coords[0].','.$coords[1].'&z=16&output=embed' : null;
    }

    /** "Yol tarifi" düğmesi: bağlantı; yoksa koordinata, o da yoksa yer adına yol tarifi. */
    public static function directionsFor(?string $link, ?string $embed, string $name): ?string
    {
        if ($url = self::link($link)) {
            return $url;
        }

        $coords = self::coordinates($embed) ?? self::coordinates($link);

        if ($coords) {
            return 'https://www.google.com/maps/dir/?api=1&destination='.$coords[0].','.$coords[1];
        }

        return trim($name) !== '' ? 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode(trim($name)) : null;
    }
}
