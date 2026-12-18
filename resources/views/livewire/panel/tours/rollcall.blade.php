<div>
    <header style="background:#0d2544;color:#fff;padding:calc(14px + env(safe-area-inset-top)) 16px 22px;display:flex;flex-direction:column;gap:18px" class="p-rollhead">
        <div class="p-row-between">
            <a class="p-iconbtn p-iconbtn--glass" href="{{ route('panel.home') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
            <span class="p-pill">{{ $when }}</span>
        </div>
        <div style="display:flex;flex-direction:column;gap:4px;padding:0 4px">
            <h1 style="font-size:26px;font-weight:800;letter-spacing:-.01em;line-height:1.2">{{ $tour->title }}{{ $vehicle ? ' · '.$vehicle->shortLabel($vehicles->count() === $tour->vehicles()->count() ? $vehicles : null) : '' }}</h1>
            <span style="font-size:13px;color:rgba(255,255,255,.74)">{{ $tour->starts_at->translatedFormat('j F') }}@if ($tour->meeting_point) · {{ $tour->meeting_point }}@endif</span>
        </div>
        @if ($vehicle)
            <div style="display:flex;align-items:center;gap:12px;padding:12px;border-radius:18px;background:rgba(255,255,255,.08)">
                <span style="width:44px;height:44px;border-radius:13px;background:#fff;color:#0d2544;display:flex;align-items:center;justify-content:center;flex-shrink:0"><x-panel.icon name="bus-front" :size="22" /></span>
                <div style="flex:1;display:flex;flex-direction:column;gap:2px;min-width:0"><span style="font-size:15px;font-weight:800;letter-spacing:.04em">{{ $vehicle->plate ?: $vehicle->name }}</span><span style="font-size:12px;color:rgba(255,255,255,.74)">{{ $vehicle->driver_name ? 'Şoför '.$vehicle->driver_name.' · ' : '' }}{{ $vehicle->seat_count }} koltuk</span></div>
                @if ($vehicle->driver_phone)
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $vehicle->driver_phone) }}" aria-label="Şoförü ara" style="width:44px;height:44px;border-radius:13px;background:#3ccf7e;color:#0d2544;display:flex;align-items:center;justify-content:center;flex-shrink:0"><x-panel.icon name="phone" /></a>
                @endif
            </div>
        @endif
        @if ($vehicles->count() > 1 || ($seesAll && $waitingCount > 0))
            <div class="p-scroller p-scroller--inset" style="padding:0">
                @foreach ($vehicles as $v)
                    <button type="button" class="p-chip" style="{{ $vehicle && $vehicle->id === $v->id ? 'background:#ffc530;border-color:#ffc530;color:#0d2544;font-weight:800' : 'background:rgba(255,255,255,.08);border-color:transparent;color:#fff' }}" wire:click="pickVehicle({{ $v->id }})">{{ $loop->iteration }}. {{ $v->plate ?: $v->kind }} · {{ $v->occupied_seats }}</button>
                @endforeach
                @if ($seesAll && $waitingCount > 0)
                    <button type="button" class="p-chip" style="{{ ! $vehicle ? 'background:#ffc530;border-color:#ffc530;color:#0d2544;font-weight:800' : 'background:rgba(255,255,255,.08);border-color:transparent;color:#fff' }}" wire:click="pickVehicle(null)">Araçsız · {{ $waitingCount }} grup</button>
                @endif
            </div>
        @endif
    </header>

    <div class="p-cols">
        <div>
            <section class="p-section" style="padding-top:16px">
                <div class="p-card p-card--pad">
                    <div class="p-row-between" style="align-items:baseline"><span style="font-size:16px;font-weight:800">Yoklama</span><span style="font-size:22px;font-weight:800">{{ $boarded }} <span style="font-size:14px;color:#5b6678;font-weight:600">/ {{ $total }} bindi</span></span></div>
                    <div class="p-bar p-bar--lg p-bar--ok"><span style="width: {{ $pct }}%"></span></div>
                    <span class="p-small p-muted">{{ $total ? 'Yolcuya dokun, bindi olarak işaretlensin.' : ($vehicle ? 'Bu araçta henüz yolcu yok.' : 'Gösterilecek yolcu yok.') }}</span>
                </div>
            </section>
            @if ($canShare)
                <section class="p-section" style="padding-top:12px" wire:ignore wire:key="share-{{ $vehicle->id }}">
                    @include('tracking.partials.share', ['url' => route('panel.location'), 'vehicle' => $vehicle, 'live' => $live, 'opensAt' => $opensAt])
                </section>
            @endif
            <section class="p-section" style="padding-top:12px">
                <a class="p-btn p-btn--white p-btn--block" href="{{ route('panel.tours.map', $tour) }}"><x-panel.icon name="map" :size="18" />Canlı harita</a>
            </section>
            <section class="p-section p-hidden-mobile" style="padding-top:12px">
                <a class="p-btn p-btn--white p-btn--block" href="{{ route('admin.manifest', $tour) }}" target="_blank" rel="noopener"><x-panel.icon name="download" :size="18" />Yolcu listesini indir (PDF)</a>
            </section>
        </div>

        <div>
            <section class="p-section" style="padding-top:16px">
                @foreach ($groups as $group)
                    <div class="p-card p-card--flat" wire:key="rg-{{ $group->id }}">
                        <div class="p-row-between" style="padding:14px 16px;background:#fafbfc;border-bottom:1px solid #edf0f3">
                            <div style="display:flex;flex-direction:column;gap:2px;min-width:0"><span style="font-size:15px;font-weight:800">{{ $group->name }}</span><span class="p-small p-muted">{{ $group->passenger_count }} kişi{{ $group->pickup_point ? ' · '.$group->pickup_point : '' }}</span></div>
                            @if ($group->contact_phone && $group->contact_phone !== '-')
                                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $group->contact_phone) }}" aria-label="Grup sorumlusunu ara" style="width:40px;height:40px;border-radius:12px;background:#e6f5ec;color:#137a43;display:flex;align-items:center;justify-content:center;flex-shrink:0"><x-panel.icon name="phone" :size="18" /></a>
                            @endif
                        </div>
                        <div style="padding:4px 8px">
                            @foreach ($group->passengers as $p)
                                <button type="button" @class(['p-roll', 'is-on' => $p->boarded_at]) wire:click="toggle({{ $p->id }})" wire:key="rp-{{ $p->id }}" aria-pressed="{{ $p->boarded_at ? 'true' : 'false' }}">
                                    <span class="p-roll__box">@if ($p->boarded_at)<x-panel.icon name="check" :size="16" />@endif</span>
                                    <span class="p-roll__main"><span class="p-roll__name">{{ $p->full_name }}</span><span class="p-roll__sub">{{ collect([$p->pickup_point, $p->gender?->short(), $p->age_years !== null ? $p->age_years.' yaş' : null, $p->notes])->filter()->implode(' · ') ?: '—' }}</span></span>
                                    <span class="p-roll__state">{{ $p->boarded_at ? 'Bindi '.$p->boarded_at->format('H:i') : 'Bekleniyor' }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <a class="p-btn p-btn--white p-btn--block p-only-mobile" href="{{ route('admin.manifest', $tour) }}" target="_blank" rel="noopener" style="height:52px"><x-panel.icon name="download" :size="18" />Yolcu listesini indir (PDF)</a>
            </section>
        </div>
    </div>
</div>
