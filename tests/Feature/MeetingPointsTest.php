<?php

namespace Tests\Feature;

use App\Livewire\Panel\Groups\Form as GroupForm;
use App\Livewire\Panel\Tours\Form as TourForm;
use App\Models\TourDeparture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Tur başına birden çok buluşma noktası: panelde harita kodu ve yol tarifi bağlantısıyla girilir,
 * tur sayfasında haritasıyla görünür, katılım formunda ve Yolcu ekle'de biniş seçeneği olur.
 */
class MeetingPointsTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    private const IFRAME = '<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3012.5!2d40.5234567!3d41.0201234!5e0&amp;hl=tr" width="600" height="450" style="border:0;" allowfullscreen="" loading="lazy"></iframe>';

    private function tour(array $attributes = []): TourDeparture
    {
        return TourDeparture::create(array_merge([
            'title' => 'Uzungöl',
            'starts_at' => now()->addDays(9)->setTime(7, 0),
            'price' => 900,
            'meeting_point' => 'Zihni Derin Yerleşkesi önü',
        ], $attributes));
    }

    public function test_old_single_meeting_point_loads_as_one_row_and_stays_after_saving(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->admin());

        Livewire::test(TourForm::class, ['tour' => $tour])
            ->assertSet('meetingPoints', [['name' => 'Zihni Derin Yerleşkesi önü', 'time' => '', 'map' => '', 'link' => '']])
            ->call('save')->assertHasNoErrors();

        $tour->refresh();
        $this->assertSame('Zihni Derin Yerleşkesi önü', $tour->meeting_point);
        $this->assertSame([['name' => 'Zihni Derin Yerleşkesi önü', 'time' => null, 'map' => null, 'link' => null]], $tour->meeting_points);
    }

    public function test_several_points_with_map_code_and_directions_are_saved_in_order(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->admin());

        Livewire::test(TourForm::class, ['tour' => $tour])
            ->call('addMeetingPoint')
            ->call('addMeetingPoint')
            ->set('meetingPoints.0.time', '07:00')
            ->set('meetingPoints.1', ['name' => 'Çayeli · Sahil parkı', 'time' => '07:40', 'map' => '41.0905, 40.7302', 'link' => ''])
            ->set('meetingPoints.2', ['name' => 'Rize Merkez · Belediye önü', 'time' => '07:20', 'map' => self::IFRAME, 'link' => 'https://maps.app.goo.gl/AbC123'])
            ->call('moveMeetingPointUp', 2)                       // Rize Merkez, Çayeli'nden önce
            ->call('save')->assertHasNoErrors();

        $points = $tour->fresh()->meeting_points;

        $this->assertSame(['Zihni Derin Yerleşkesi önü', 'Rize Merkez · Belediye önü', 'Çayeli · Sahil parkı'], array_column($points, 'name'));
        $this->assertSame(['07:00', '07:20', '07:40'], array_column($points, 'time'));
        $this->assertStringStartsWith('https://www.google.com/maps/embed?pb=', $points[1]['map'], 'ham iframe değil, yalnız adresi saklanır');
        $this->assertStringNotContainsString('<iframe', $points[1]['map']);
        $this->assertSame('41.090500,40.730200', $points[2]['map']);
        $this->assertSame('https://maps.app.goo.gl/AbC123', $points[1]['link']);
        $this->assertSame('Zihni Derin Yerleşkesi önü', $tour->fresh()->meeting_point, 'ilk nokta ana kalkış yeri');

        // Site: her nokta, haritası ve yol tarifiyle.
        $html = $this->get($tour->public_url)->assertOk()->getContent();

        $this->assertStringContainsString('Buluşma noktaları', $html);
        $this->assertStringContainsString('src="https://www.google.com/maps/embed?pb=', $html);
        $this->assertStringContainsString('src="https://maps.google.com/maps?q=41.0905,40.7302&amp;z=16&amp;output=embed"', $html);
        $this->assertStringContainsString('href="https://maps.app.goo.gl/AbC123"', $html);
        $this->assertStringContainsString('href="https://www.google.com/maps/dir/?api=1&amp;destination=41.0905,40.7302"', $html);
        $this->assertStringContainsString('Alınış 07:20', $html);
    }

    public function test_bad_map_code_or_link_is_refused_and_nameless_rows_are_flagged(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->admin());

        Livewire::test(TourForm::class, ['tour' => $tour])
            ->set('meetingPoints.0.map', '<script>alert(1)</script>')
            ->set('meetingPoints.0.link', 'https://evil.example/maps')
            ->call('save')
            ->assertHasErrors(['meetingPoints.0.map', 'meetingPoints.0.link']);

        Livewire::test(TourForm::class, ['tour' => $tour])
            ->call('addMeetingPoint')
            ->set('meetingPoints.1.time', '08:00')
            ->call('save')
            ->assertHasErrors(['meetingPoints.1.name']);

        // Boş eklenen satır sessizce atılır (başka satırın saati olsa da).
        Livewire::test(TourForm::class, ['tour' => $tour])->set('meetingPoints.0.time', '07:00')->call('addMeetingPoint')->call('save')->assertHasNoErrors();
        $this->assertCount(1, $tour->fresh()->meeting_points);
    }

    public function test_tour_points_become_the_pickup_choices_on_the_site_and_in_the_panel(): void
    {
        $tour = $this->tour(['meeting_points' => [
            ['name' => 'Zihni Derin Yerleşkesi önü', 'time' => '07:00'],
            ['name' => 'Rize Merkez · Belediye önü', 'time' => '07:20'],
        ]]);
        $plain = $this->tour(['title' => 'Ayder', 'meeting_point' => null]);

        $this->get(route('join', ['tur' => $tour->id]))->assertOk()
            ->assertSee('value="Rize Merkez · Belediye önü"', false)
            ->assertDontSee('value="Çayeli"', false);

        // Noktası olmayan turda ayarlardaki biniş noktaları.
        $this->app->forgetScopedInstances();
        $this->get(route('join', ['tur' => $plain->id]))->assertOk()->assertSee('value="Çayeli"', false);

        $this->actingAs($this->registrar());
        Livewire::test(GroupForm::class)->set('tourId', $tour->id)
            ->assertSee('Rize Merkez · Belediye önü')
            ->assertDontSee('>Çayeli<', false);
    }

    public function test_contact_page_map_only_renders_google_embeds(): void
    {
        \App\Models\Setting::set('map_embed', self::IFRAME);
        \App\Models\Setting::flush();
        $this->get(route('contact'))->assertOk()->assertSee('src="https://www.google.com/maps/embed?pb=', false);

        \App\Models\Setting::set('map_embed', '<script>alert(1)</script><iframe src="https://evil.example/x"></iframe>');
        \App\Models\Setting::flush();
        $this->get(route('contact'))->assertOk()->assertDontSee('alert(1)', false)->assertDontSee('evil.example', false);
    }
}
