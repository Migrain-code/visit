{{--
    Canlı harita (resources/js/track.js). Parametreler:
    $src     JSON adresi (App\Services\Tracking\TrackFeed)
    $feed    ilk durum (sayfa açılır açılmaz görünsün; JS gelmezse de yazı durur)
    $tall    büyük harita (panel)
--}}
<div class="trk" data-track data-src="{{ $src }}" data-poll="{{ $poll ?? 20 }}">
    <div class="trk-status{{ ($big ?? false) ? ' is-big' : '' }}" data-track-status data-tone="{{ $feed['status']['tone'] ?? 'muted' }}" role="status" aria-live="polite">{{ $feed['status']['text'] ?? 'Yükleniyor…' }}</div>
    <div class="trk-map{{ ($tall ?? false) ? ' is-tall' : '' }}" data-track-map hidden aria-label="Araç haritası"></div>
    <small class="trk-updated" data-track-updated></small>
</div>
