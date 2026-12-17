{{-- Tur satırı (Pano, Turlar): küçük görsel, doluluk çubuğu, durum. --}}
@php
    /** @var \App\Models\TourDeparture $tour */
    $waiting = $tour->unassigned_passengers;
    $state = match (true) {
        $tour->status === \App\Enums\DepartureStatus::Cancelled => ['İptal', 'p-danger'],
        $tour->status === \App\Enums\DepartureStatus::Completed => ['Tamamlandı', 'p-muted'],
        $tour->sale_limit !== null && $tour->seats_taken > $tour->sale_limit => ['Kapasite aşıldı', 'p-danger'],
        $waiting > 0 => [$waiting.' bekliyor', 'p-warn'],
        $tour->is_full => ['Doldu', ''],
        $tour->capacity === 0 && $tour->seats_taken > 0 => ['Araç yok', 'p-warn'],
        $tour->status === \App\Enums\DepartureStatus::Closed => ['Kayıt kapalı', 'p-muted'],
        $tour->seats_taken === 0 => ['Kayıt alıyor', 'p-muted'],
        default => ['Herkes yerleşti', 'p-ok'],
    };
    $vehicleCount = $tour->vehicles_count ?? $tour->vehicles()->count();
@endphp
<a class="p-row" href="{{ route($waiting > 0 && auth()->user()->managesOperations() ? 'panel.tours.vehicles' : 'panel.tours.show', $tour) }}" style="padding:12px;border-radius:20px">
    <img src="{{ $tour->image_url }}" alt="" width="52" height="52" loading="lazy" style="width:52px;height:52px;border-radius:14px;object-fit:cover;flex-shrink:0;background:#e8eaee">
    <div class="p-row__main" style="gap:6px">
        <div class="p-row-between"><span class="p-ellipsis" style="font-size:15px;font-weight:800">@if ($tour->is_featured)<span class="p-featured" title="Ana sayfada öne çıkan"><x-panel.icon name="pushpin" :size="12" /><span class="p-featured__text">Öne çıkan</span></span>@endif{{ $tour->title }}</span><span class="p-small p-muted p-nowrap" style="font-weight:700">{{ $tour->starts_at->translatedFormat('j M D') }}</span></div>
        <div class="p-bar"><span style="width: {{ $tour->fill_percent ?? 0 }}%"></span></div>
        <div class="p-row-between p-small"><span class="p-muted">{{ $tour->seats_taken }}{{ $tour->sale_limit ? '/'.$tour->sale_limit : '' }} · {{ $vehicleCount }} araç</span><span class="{{ $state[1] }}" style="font-weight:700">{{ $state[0] }}</span></div>
    </div>
</a>
