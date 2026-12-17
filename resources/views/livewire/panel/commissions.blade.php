<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ route('panel.cash') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text"><h1 class="p-head__title">Komisyon raporu</h1><span class="p-head__sub">Tur kalkış tarihine göre</span></div>
    </header>

    <section class="p-section" style="padding-top:4px;max-width:760px">
        <div class="p-seg" role="tablist" aria-label="Dönem">
            @foreach ($periods as $key => $p)
                <button type="button" role="tab" @class(['is-on' => $period === $key]) wire:click="$set('period', '{{ $key }}')">{{ $p['label'] }}</button>
            @endforeach
        </div>
        <select class="p-input" wire:model.live="staff" aria-label="Personel">
            <option value="">Tüm personel</option>
            @foreach ($staffOptions as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
        </select>

        <div class="p-card p-card--navy" style="flex-direction:row;justify-content:space-between;align-items:flex-end">
            <div style="display:flex;flex-direction:column;gap:6px">
                <span style="font-size:13px;color:rgba(255,255,255,.72);font-weight:600">Toplam komisyon</span>
                <span style="font-size:34px;font-weight:800;letter-spacing:-.02em;line-height:1">{{ money_label($total) }}</span>
            </div>
            <span style="font-size:12px;color:rgba(255,255,255,.72);font-weight:700;text-align:right">{{ $byStaff->count() }} kişi<br>{{ $byTour->count() }} tur</span>
        </div>

        <div class="p-seg p-seg--sm">
            <button type="button" @class(['is-on' => $view === 'kisi']) wire:click="$set('view', 'kisi')">Personele göre</button>
            <button type="button" @class(['is-on' => $view === 'tur']) wire:click="$set('view', 'tur')">Tura göre</button>
        </div>

        @if ($byStaff->isEmpty())
            <div class="p-empty"><x-panel.icon name="percent" :size="28" /><strong>Bu dönemde komisyon yok</strong><p>Tur sayfasındaki "Komisyon" ile girilir.</p></div>
        @elseif ($view === 'tur')
            <div class="p-list">
                @foreach ($byTour as $row)
                    <a class="p-list__row" href="{{ $row['tour'] ? route('panel.tours.show', ['tour' => $row['tour'], 'sekme' => 'kasa']) : '#' }}" wire:key="t-{{ $loop->index }}">
                        <span style="flex:1;min-width:0;display:flex;flex-direction:column;gap:2px">
                            <span class="p-row__title">{{ $row['tour']?->title ?? '-' }} <span class="p-muted" style="font-weight:600">· {{ $row['tour']?->starts_at?->translatedFormat('j M') }}</span></span>
                            <span class="p-row__meta" style="white-space:normal">{{ $row['people'] }}</span>
                        </span>
                        <strong class="p-nowrap">{{ money_label($row['total']) }}</strong>
                    </a>
                @endforeach
            </div>
        @else
            <div class="p-list">
                @foreach ($byStaff as $row)
                    <div class="p-list__row" wire:key="s-{{ $row['id'] }}" style="flex-direction:column;align-items:stretch;gap:8px">
                        <div class="p-row-between"><span class="p-row__title">{{ $row['name'] }}</span><strong class="p-nowrap">{{ money_label($row['total']) }}</strong></div>
                        <div class="p-row-between p-small"><div class="p-bar" style="flex:1"><span style="width: {{ round($row['total'] / $max * 100) }}%"></span></div><span class="p-muted p-nowrap">{{ $row['count'] }} tur</span></div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
