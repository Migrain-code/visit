<?php

namespace Tests\Unit;

use App\Support\Maps\MapLocation;
use PHPUnit\Framework\TestCase;

class MapLocationTest extends TestCase
{
    private const IFRAME = '<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3012.5!2d40.5234567!3d41.0201234!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x0%3A0x0!2zUml6ZQ!5e0!3m2!1str!2str!4v1700000000000&amp;hl=tr" width="600" height="450" style="border:0;" allowfullscreen="" loading="lazy"></iframe>';

    public function test_embed_code_gives_only_the_google_src(): void
    {
        $src = MapLocation::embedSrc(self::IFRAME);

        $this->assertStringStartsWith('https://www.google.com/maps/embed?pb=', $src);
        $this->assertStringContainsString('&hl=tr', $src, '&amp; çözülür');
        $this->assertSame($src, MapLocation::embedSrc($src), 'yalnız adres de olur');
        $this->assertSame('https://maps.google.com/maps?q=41.02,40.52&output=embed', MapLocation::embedSrc('https://maps.google.com/maps?q=41.02,40.52&output=embed'));
    }

    public function test_foreign_or_unsafe_embeds_are_rejected(): void
    {
        foreach ([
            '<iframe src="https://evil.example/maps/embed?pb=1"></iframe>',
            '<iframe src="http://www.google.com/maps/embed?pb=1"></iframe>',
            '<iframe src="javascript:alert(1)"></iframe>',
            'https://www.google.com/search?q=rize',
            'https://www.google.com/maps/place/Rize',          // yerleştirilemez sayfa
            '<script>alert(1)</script>',
            'Rize Merkez',
        ] as $input) {
            $this->assertNull(MapLocation::embedSrc($input), $input);
        }
    }

    public function test_coordinates_are_read_from_codes_links_and_plain_text(): void
    {
        $this->assertSame([41.0201234, 40.5234567], MapLocation::coordinates(self::IFRAME));
        $this->assertSame([41.02, 40.52], MapLocation::coordinates('41.02, 40.52'));
        $this->assertSame([41.0255, 40.5177], MapLocation::coordinates('https://www.google.com/maps/place/Rize/@41.0255,40.5177,17z'));
        $this->assertSame([41.0255, 40.5177], MapLocation::coordinates('https://www.google.com/maps/place/X/data=!3d41.0255!4d40.5177'));
        $this->assertSame([41.0255, 40.5177], MapLocation::coordinates('https://maps.google.com/?q=41.0255,40.5177'));
        $this->assertNull(MapLocation::coordinates('Rize Merkez'));
        $this->assertNull(MapLocation::coordinates('91.5, 40.5'));
    }

    public function test_only_map_service_links_are_accepted_for_directions(): void
    {
        foreach (['https://maps.app.goo.gl/AbC123', 'https://goo.gl/maps/xyz', 'https://www.google.com/maps/place/Rize', 'https://maps.apple.com/?q=Rize', 'https://yandex.com.tr/maps/-/CDabc'] as $ok) {
            $this->assertSame($ok, MapLocation::link($ok), $ok);
        }

        foreach (['http://maps.app.goo.gl/AbC', 'https://evil.example/maps', 'https://www.google.com/search?q=x', 'https://goo.gl/abc', 'javascript:alert(1)', 'https://maps.app.goo.gl/a b'] as $bad) {
            $this->assertNull(MapLocation::link($bad), $bad);
        }
    }

    public function test_directions_and_map_fall_back_sensibly(): void
    {
        // Bağlantı varsa o; yoksa koordinata; o da yoksa yer adına yol tarifi.
        $this->assertSame('https://maps.app.goo.gl/AbC123', MapLocation::directionsFor('https://maps.app.goo.gl/AbC123', self::IFRAME, 'Rize'));
        $this->assertSame('https://www.google.com/maps/dir/?api=1&destination=41.0201234,40.5234567', MapLocation::directionsFor(null, self::IFRAME, 'Rize'));
        $this->assertSame('https://www.google.com/maps/dir/?api=1&destination=Rize%20Merkez', MapLocation::directionsFor(null, null, 'Rize Merkez'));

        // Harita: kod; yoksa bağlantıdaki koordinat; o da yoksa harita yok.
        $this->assertStringStartsWith('https://www.google.com/maps/embed', MapLocation::embedFor(self::IFRAME, null));
        $this->assertSame('https://maps.google.com/maps?q=41.0255,40.5177&z=16&output=embed', MapLocation::embedFor(null, 'https://www.google.com/maps/place/Rize/@41.0255,40.5177,17z'));
        $this->assertNull(MapLocation::embedFor(null, 'https://maps.app.goo.gl/AbC123'));
    }
}
