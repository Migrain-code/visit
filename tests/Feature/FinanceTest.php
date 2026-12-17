<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Livewire\Panel\Tours\Show as TourShow;
use App\Models\TourCommission;
use App\Models\TourDeparture;
use App\Models\TourGroup;
use App\Models\TourLedgerEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/**
 * Komisyon ve kasa: personel kazancı, tur başına gelir-gider, raporlar.
 */
class FinanceTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected bool $seed = true;

    private function tour(array $attributes = []): TourDeparture
    {
        return TourDeparture::create(array_merge([
            'title' => 'Batum',
            'starts_at' => now()->addDays(10)->setTime(7, 0),
            'price' => 1000,
        ], $attributes));
    }

    private function passengers(TourDeparture $tour, int $count): TourGroup
    {
        $group = TourGroup::create(['tour_departure_id' => $tour->getKey()]);

        for ($i = 0; $i < $count; $i++) {
            $group->passengers()->create(['first_name' => 'Yolcu', 'last_name' => (string) $i]);
        }

        return $group->refresh();
    }

    /** Ayın belli bir günü (ay sınırına düşen tarihler testi oynatmasın). */
    private function day(int $monthsBack, int $day): \Illuminate\Support\Carbon
    {
        return now()->startOfMonth()->subMonths($monthsBack)->addDays($day - 1)->setTime(8, 0);
    }

    // ---------- Komisyon ----------

    public function test_commission_sheet_writes_amounts_per_staff_and_apply_all_fills_everyone(): void
    {
        $this->actingAs($this->admin());

        $tour = $this->tour();
        $ali = $this->staff([], ['name' => 'Ali Rehber']);
        $veli = $this->staff([], ['name' => 'Veli Şoför']);
        $ayse = $this->staff([], ['name' => 'Ayşe Organizasyon']);

        $page = Livewire::test(TourShow::class, ['tour' => $tour])->call('openCommission');

        // "Tümüne uygula" her personelin kutusunu doldurur.
        $page->set('commissionAll', '500')->call('applyCommissionToAll');
        $this->assertSame(['500'], array_values(array_unique(array_map('strval', $page->get('commissions')))));

        // Kutular tek tek de değişir: Ali 750, Veli 500, geri kalanlar boş (komisyon yok).
        $page->set('commissions', array_map(fn () => null, $page->get('commissions')))
            ->set('commissions.'.$ali->id, '750')
            ->set('commissions.'.$veli->id, '500')
            ->call('saveCommission')
            ->assertHasNoErrors();

        $this->assertSame([$ali->id => 750.0, $veli->id => 500.0], $tour->commissions()->orderBy('user_id')->pluck('amount', 'user_id')->map(fn ($a) => (float) $a)->all());
        $this->assertSame(1250.0, $tour->fresh()->commission_total);

        // Tekrar açınca kayıtlı tutarlar gelir; Veli'yi boşaltmak komisyonunu siler, Ali'ninki güncellenir.
        $page = Livewire::test(TourShow::class, ['tour' => $tour])->call('openCommission')
            ->assertSet('commissions.'.$ali->id, '750');
        $page->set('commissions.'.$ali->id, '800')
            ->set('commissions.'.$veli->id, '')
            ->set('commissions.'.$ayse->id, '300')
            ->call('saveCommission')
            ->assertHasNoErrors();

        $this->assertSame([$ali->id => 800.0, $ayse->id => 300.0], $tour->commissions()->orderBy('user_id')->pluck('amount', 'user_id')->map(fn ($a) => (float) $a)->all());

        // Geçersiz tutar kaydedilmez.
        Livewire::test(TourShow::class, ['tour' => $tour])->call('openCommission')
            ->set('commissions.'.$ali->id, 'abc')
            ->call('saveCommission')
            ->assertHasErrors('commissions.'.$ali->id);
        $this->assertSame(800.0, (float) $tour->commissions()->where('user_id', $ali->id)->value('amount'));
    }

    public function test_only_the_commission_permission_can_write_commissions(): void
    {
        $tour = $this->tour();
        $staff = $this->staff([]);

        $this->actingAs($this->operations());
        Livewire::test(TourShow::class, ['tour' => $tour])
            ->assertDontSee('wire:click="openCommission"', false)
            ->call('openCommission')
            ->assertForbidden();

        $this->actingAs($this->staff([Permission::CommissionsManage, Permission::ToursManage]));
        Livewire::test(TourShow::class, ['tour' => $tour])
            ->assertSee('wire:click="openCommission"', false)
            ->call('openCommission')
            ->set('commissions.'.$staff->id, '400')
            ->call('saveCommission')
            ->assertHasNoErrors();

        $this->assertSame(400.0, (float) $tour->commissions()->where('user_id', $staff->id)->value('amount'));
    }

    public function test_staff_sees_only_their_own_earnings(): void
    {
        $me = $this->guide(['name' => 'Ben']);
        $other = $this->guide(['name' => 'Başkası']);

        $a = $this->tour(['title' => 'Batum', 'starts_at' => $this->day(0, 3)]);
        $b = $this->tour(['title' => 'Uzungöl', 'starts_at' => $this->day(0, 12)]);
        $old = $this->tour(['title' => 'Ayder', 'starts_at' => $this->day(1, 10)]);

        TourCommission::create(['tour_departure_id' => $a->id, 'user_id' => $me->id, 'amount' => 500]);
        TourCommission::create(['tour_departure_id' => $b->id, 'user_id' => $me->id, 'amount' => 350]);
        TourCommission::create(['tour_departure_id' => $old->id, 'user_id' => $me->id, 'amount' => 120]);
        TourCommission::create(['tour_departure_id' => $a->id, 'user_id' => $other->id, 'amount' => 999]);

        $this->actingAs($me);

        // Bu ay: iki tur, 850 ₺. Başkasının komisyonu hiç görünmez.
        $html = $this->get(route('panel.earnings'))->assertOk()->getContent();
        $this->assertStringContainsString('850 ₺', $html);
        $this->assertStringContainsString('Batum', $html);
        $this->assertStringContainsString('Uzungöl', $html);
        $this->assertStringNotContainsString('Ayder', $html, 'geçen ayın turu bu ayda görünmez');
        $this->assertStringNotContainsString('999 ₺', $html, 'başkasının komisyonu görünmemeli');

        $html = $this->get(route('panel.earnings', ['donem' => 'tumu']))->assertOk()->getContent();
        $this->assertStringContainsString('970 ₺', $html);
        $this->assertStringContainsString('Ayder', $html);
        $this->assertStringNotContainsString('999 ₺', $html);
    }

    public function test_commission_report_sums_by_tour_and_staff_with_filters(): void
    {
        $ali = $this->guide(['name' => 'Ali Rehber']);
        $veli = $this->guide(['name' => 'Veli Şoför']);
        $batum = $this->tour(['title' => 'Batum', 'starts_at' => $this->day(1, 10)]);
        $uzungol = $this->tour(['title' => 'Uzungöl', 'starts_at' => $this->day(0, 5)]);

        TourCommission::create(['tour_departure_id' => $batum->id, 'user_id' => $ali->id, 'amount' => 500]);
        TourCommission::create(['tour_departure_id' => $batum->id, 'user_id' => $veli->id, 'amount' => 700]);
        TourCommission::create(['tour_departure_id' => $uzungol->id, 'user_id' => $ali->id, 'amount' => 400]);

        $this->actingAs($this->staff([Permission::ReportsView]));

        $html = $this->get(route('panel.commissions', ['donem' => 'tumu']))->assertOk()->getContent();
        $this->assertStringContainsString('1.600 ₺', $html);
        $this->assertStringContainsString('Ali Rehber', $html);
        $this->assertStringContainsString('Veli Şoför', $html);

        // Kişiye göre: yalnız Ali'nin iki komisyonu.
        $html = $this->get(route('panel.commissions', ['donem' => 'tumu', 'kisi' => $ali->id, 'gorunum' => 'tur']))->assertOk()->getContent();
        $this->assertStringContainsString('900 ₺', $html);
        $this->assertStringNotContainsString('1.600 ₺', $html);
        $this->assertStringNotContainsString('Veli Şoför · ', $html);

        // Döneme göre: bu ay yalnız Uzungöl.
        $html = $this->get(route('panel.commissions', ['donem' => 'bu', 'gorunum' => 'tur']))->assertOk()->getContent();
        $this->assertStringContainsString('Uzungöl', $html);
        $this->assertStringNotContainsString('Batum', $html);
    }

    // ---------- Kasa ----------

    public function test_tour_finance_adds_up_revenue_vehicles_commissions_and_extras(): void
    {
        $tour = $this->tour(['price' => 1000]);
        $this->passengers($tour, 20);
        $cancelled = $this->passengers($tour, 5);
        $cancelled->update(['status' => 'cancelled']);

        $tour->vehicles()->create(['name' => 'Otobüs', 'seat_count' => 30, 'cost' => 9000]);
        $tour->vehicles()->create(['name' => 'Minibüs', 'seat_count' => 19, 'cost' => 4000]);
        TourCommission::create(['tour_departure_id' => $tour->id, 'user_id' => $this->guide()->id, 'amount' => 1500]);
        TourLedgerEntry::create(['tour_departure_id' => $tour->id, 'type' => 'income', 'title' => 'Sponsor', 'amount' => 2000]);
        TourLedgerEntry::create(['tour_departure_id' => $tour->id, 'type' => 'expense', 'title' => 'Öğle yemeği', 'amount' => 3000]);

        $fresh = TourDeparture::query()->withFinanceStats()->findOrFail($tour->id);

        $this->assertSame(20000.0, $fresh->passenger_revenue, 'iptal edilen grup gelire girmez');
        $this->assertSame(2000.0, $fresh->extra_income);
        $this->assertSame(22000.0, $fresh->total_income);
        $this->assertSame(13000.0, $fresh->vehicle_cost);
        $this->assertSame(1500.0, $fresh->commission_total);
        $this->assertSame(3000.0, $fresh->extra_expense);
        $this->assertSame(17500.0, $fresh->total_expense);
        $this->assertSame(4500.0, $fresh->net);

        // Alt sorgusuz erişim de aynı sonucu verir.
        $this->assertSame(4500.0, $tour->fresh()->net);
    }

    public function test_ledger_sheet_adds_extra_income_and_expense(): void
    {
        $this->actingAs($this->staff([Permission::ReportsView, Permission::ToursManage]));

        $tour = $this->tour();

        Livewire::test(TourShow::class, ['tour' => $tour])
            ->call('openLedger', 'expense')
            ->set('ledgerTitle', 'Müze girişi')
            ->set('ledgerAmount', '1.250,50')
            ->call('saveLedger')
            ->assertHasNoErrors()
            ->call('openLedger', 'income')
            ->set('ledgerTitle', 'Sponsor')
            ->set('ledgerAmount', '500')
            ->set('ledgerDate', '')
            ->call('saveLedger')
            ->assertHasNoErrors()
            ->call('openLedger', 'expense')
            ->set('ledgerTitle', 'Tutarsız')
            ->call('saveLedger')
            ->assertHasErrors('ledgerAmount');

        $this->assertSame(1250.5, $tour->fresh()->extra_expense);
        $this->assertSame(500.0, $tour->fresh()->extra_income);
        $this->assertNotNull(TourLedgerEntry::where('title', 'Sponsor')->value('entry_date'), 'tarih boşsa bugün yazılır');
        $this->assertNull(TourLedgerEntry::where('title', 'Tutarsız')->first());

        // Rapor yetkisi olmayan kasa hareketi göremez / ekleyemez.
        $this->actingAs($this->operations());
        Livewire::test(TourShow::class, ['tour' => $tour])->call('openLedger', 'expense')->assertForbidden();
    }

    public function test_cash_report_lists_tours_with_totals_by_month(): void
    {
        $profitable = $this->tour(['title' => 'Kârlı Tur', 'price' => 1000, 'starts_at' => $this->day(1, 10)]);
        $this->passengers($profitable, 30);
        $profitable->vehicles()->create(['name' => 'Otobüs', 'seat_count' => 46, 'cost' => 10000]);

        $loss = $this->tour(['title' => 'Zararlı Tur', 'price' => 500, 'starts_at' => $this->day(0, 3)]);
        $this->passengers($loss, 4);
        $loss->vehicles()->create(['name' => 'Minibüs', 'seat_count' => 19, 'cost' => 5000]);
        TourCommission::create(['tour_departure_id' => $loss->id, 'user_id' => $this->guide()->id, 'amount' => 300]);

        $this->actingAs($this->staff([Permission::ReportsView]));

        $html = $this->get(route('panel.cash', ['donem' => 'tumu']))->assertOk()->getContent();
        $this->assertStringContainsString('Kârlı Tur', $html);
        $this->assertStringContainsString('Zararlı Tur', $html);
        // Tur başına kalan tabloda ₺ işaretsiz yazılır; zarar eksiyle.
        $this->assertStringContainsString('>20.000</td>', $html);   // 30 × 1000 − 10000
        $this->assertStringContainsString('>-3.300</td>', $html);   // 4 × 500 − 5000 − 300

        // Ay seçimi turun kalkış tarihine göredir.
        $html = $this->get(route('panel.cash', ['donem' => 'bu']))->assertOk()->getContent();
        $this->assertStringContainsString('Zararlı Tur', $html);
        $this->assertStringNotContainsString('Kârlı Tur', $html);

        $html = $this->get(route('panel.cash', ['donem' => 'onceki']))->assertOk()->getContent();
        $this->assertStringContainsString('Kârlı Tur', $html);
        $this->assertStringNotContainsString('Zararlı Tur', $html);
    }

    public function test_reports_need_the_reports_permission(): void
    {
        $this->actingAs($this->operations());

        $this->get(route('panel.cash'))->assertForbidden();
        $this->get(route('panel.commissions'))->assertForbidden();

        // Tur ekranındaki kasa sekmesi de gizlidir.
        $tour = $this->tour();
        $this->get(route('panel.tours.show', $tour))->assertOk()->assertDontSee("setTab('kasa')", false);

        $this->actingAs($this->staff([Permission::ReportsView, Permission::ToursManage]));
        $this->get(route('panel.tours.show', $tour))->assertOk()->assertSee("setTab('kasa')", false);
    }
}
