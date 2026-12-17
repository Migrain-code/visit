{{-- Tur kasası dökümü: yolcu geliri − araç − komisyon ± ekstra = kalan. --}}
<div style="display:flex;flex-direction:column;gap:10px;font-size:14px;width:100%">
    <div class="p-row-between"><span class="p-muted">Yolcu geliri ({{ $tour->seats_taken }} × {{ $tour->price_label ?? '0 ₺' }})</span><span style="font-weight:700">{{ money_label($tour->passenger_revenue) }}</span></div>
    @if ($tour->extra_income > 0)
        <div class="p-row-between"><span class="p-muted">Ekstra gelir</span><span style="font-weight:700">+ {{ money_label($tour->extra_income) }}</span></div>
    @endif
    <div class="p-row-between"><span class="p-muted">Araç ücreti</span><span style="font-weight:700">− {{ money_label($tour->vehicle_cost) }}</span></div>
    <div class="p-row-between"><span class="p-muted">Komisyonlar</span><span style="font-weight:700">− {{ money_label($tour->commission_total) }}</span></div>
    <div class="p-row-between"><span class="p-muted">Ekstra gider</span><span style="font-weight:700">− {{ money_label($tour->extra_expense) }}</span></div>
    <div class="p-row-between" style="padding-top:10px;border-top:1px solid #edf0f3;font-size:16px"><span style="font-weight:800">Kalan</span><span style="font-weight:800" class="{{ $tour->net >= 0 ? 'p-ok' : 'p-danger' }}">{{ money_label($tour->net) }}</span></div>
</div>
