{{--
    Konumu paylaş kartı (resources/js/track.js). Parametreler:
    $url      konumun gönderileceği adres (şoför: driver.location, panel: panel.location)
    $vehicle  turun aracı (DepartureVehicle)
    $live     takip penceresi açık mı
    $opensAt  pencere ne zaman açılır (Carbon)
--}}
<div class="trk-share" data-share-location data-url="{{ $url }}" data-vehicle="{{ $vehicle->id }}" data-csrf="{{ csrf_token() }}" data-live="{{ $live ? '1' : '0' }}">
    <div class="trk-share__head">
        <span class="trk-share__dot" aria-hidden="true"></span>
        <div class="trk-share__text">
            <strong data-share-title>{{ $live ? 'Konum paylaşılmıyor' : 'Paylaşım henüz kapalı' }}</strong>
            <small data-share-status role="status" aria-live="polite">
                @if ($live)
                    Yola çıkınca "Konumu paylaş"a dokun. Yolcular aracın noktalarına ne zaman geleceğini görür.
                @else
                    Konum paylaşımı {{ $opensAt->isToday() ? 'bugün' : ($opensAt->isTomorrow() ? 'yarın' : $opensAt->translatedFormat('j F')) }} {{ $opensAt->format('H:i') }} itibarıyla açılır.
                @endif
            </small>
        </div>
    </div>
    @if ($live)
        <button type="button" class="trk-share__btn" data-share-start>@include('partials.icon', ['name' => 'locate', 'size' => 20, 'stroke' => 2.2])Konumu paylaş</button>
        <button type="button" class="trk-share__btn is-stop" data-share-stop hidden>Paylaşımı durdur</button>
        <p class="trk-share__hint">Bu sayfa açık kalmalı: telefon kilitlenir ya da başka uygulamaya geçersen paylaşım duraklar, sayfaya dönünce sürer. Navigasyon için ayrı bir telefon kullanman en iyisi.</p>
    @endif
</div>
