<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ $seesAll ? route('panel.tours.show', $tour) : route('panel.my-tour') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text"><h1 class="p-head__title">Canlı harita</h1><span class="p-head__sub">{{ $tour->title }} · {{ $tour->starts_at->translatedFormat('j F D') }}</span></div>
    </header>

    <div class="p-cols">
        <div>
            <section class="p-section" style="padding-top:6px" wire:ignore>
                @include('tracking.partials.map', [
                    'src' => route('panel.tours.map.data', $tour),
                    'feed' => \App\Services\Tracking\TrackFeed::forTour($tour),
                    'tall' => true,
                ])
            </section>
        </div>

        <div>
            <section class="p-section" style="padding-top:6px" wire:poll.30s.visible>
                <span class="p-eyebrow" style="margin:0 4px">Araçlar</span>
                <div class="p-list" style="padding:4px 16px">
                    @forelse ($rows as $row)
                        @php $v = $row['vehicle']; $p = $row['position']; @endphp
                        <div class="p-list__row" wire:key="lm-{{ $v->id }}">
                            <span class="p-num {{ $p && ! $row['stale'] ? 'p-num--navy' : 'p-num--soft' }}"><x-panel.icon name="bus" /></span>
                            <div class="p-row__main">
                                <span style="font-size:14px;font-weight:700">{{ $row['label'] }}{{ $v->plate ? ' · '.$v->plate : '' }}</span>
                                <span class="p-row__meta">
                                    @if ($p)
                                        {{ $row['stale'] ? 'Son konum' : 'Konum' }} {{ \App\Services\Tracking\Tracking::ago($p->age) }} · {{ $p->source === 'guide' ? 'rehberden' : 'şoförden' }}
                                    @else
                                        Konum yok
                                    @endif
                                    · {{ $row['boarded'] }}/{{ $v->occupied_seats }} bindi
                                </span>
                            </div>
                            @if ($row['whatsapp'])
                                <a class="p-btn p-btn--sm p-btn--ok" href="{{ $row['whatsapp'] }}" target="_blank" rel="noopener" style="height:36px;font-size:12px"><x-panel.icon name="whatsapp" :size="16" />Şoföre gönder</a>
                            @endif
                        </div>
                    @empty
                        <div class="p-list__row"><span class="p-num p-num--soft"><x-panel.icon name="bus" /></span><div class="p-row__main"><span style="font-size:14px;font-weight:700">Araç yok</span><span class="p-row__meta">Önce tura araç ekle.</span></div></div>
                    @endforelse
                </div>
                <div class="p-note p-note--muted">
                    <x-panel.icon name="info" :size="18" />
                    <span>Konumu şoför <strong>{{ str_replace(['https://', 'http://'], '', route('driver.index')) }}</strong> adresinden (araçta yazan telefonuyla, SMS koduyla) ya da araç rehberi Turum ekranından paylaşır. Takip ilk alınıştan 3 saat önce açılır ({{ $opensAt->translatedFormat('j F H:i') }}), dönüş günü sonunda kapanır; konumlar 2 gün sonra silinir.</span>
                </div>
            </section>
        </div>
    </div>
</div>
