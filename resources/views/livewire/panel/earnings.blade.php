<div>
    <header class="p-top">
        <div class="p-top__text"><span class="p-top__sub">Komisyon ve rehberlik</span><h1 class="p-top__title">Kazancım</h1></div>
    </header>

    <section class="p-section" style="padding-top:6px;max-width:760px">
        <div class="p-seg" role="tablist" aria-label="Dönem">
            @foreach ($labels as $key => $label)
                <button type="button" role="tab" aria-selected="{{ $period === $key ? 'true' : 'false' }}" @class(['is-on' => $period === $key]) wire:click="$set('period', '{{ $key }}')">{{ $label }}</button>
            @endforeach
        </div>

        <div class="p-card p-card--navy">
            <div class="p-row-between" style="align-items:flex-end">
                <div style="display:flex;flex-direction:column;gap:6px;min-width:0">
                    <span style="font-size:13px;color:rgba(255,255,255,.72);font-weight:600">{{ $period === 'tumu' ? 'Toplam kazanç' : $labels[$period].' toplamı' }}</span>
                    <span style="font-size:34px;font-weight:800;letter-spacing:-.02em;line-height:1">{{ money_label($total) }}</span>
                </div>
                <div class="p-bars" style="width:150px;height:64px;flex-shrink:0" aria-label="Son üç ay">
                    @foreach ($months as $m)
                        <div @class(['p-bars__col', 'is-now' => $m['is_now']]) title="{{ $m['label'] }}: {{ money_label($m['total']) }}">
                            <div class="p-bars__bar" style="height: {{ $m['height'] }}%"></div><span class="p-bars__label">{{ $m['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="p-grid2 p-grid2--tight">
                <div class="p-glass"><span>Tur</span><strong>{{ $selected->count() }}</strong></div>
                <div class="p-glass"><span>Eklediğin yolcu</span><strong>{{ $passengerTotal }}</strong></div>
            </div>
        </div>
    </section>

    <section class="p-section" style="max-width:760px">
        <h2 class="p-eyebrow">Turlara göre</h2>
        @if ($selected->isEmpty())
            <div class="p-empty"><x-panel.icon name="wallet" :size="28" /><strong>Bu dönemde kazanç yok</strong><p>Yönetici tur bitince tutarı girer; girildiğinde sana bildirim gelir.</p></div>
        @else
            <div class="p-list">
                @foreach ($selected as $c)
                    @php
                        $tour = $c->departure;
                        $stats = $groupCounts[$tour->id] ?? null;
                        $isGuide = (int) $tour->guide_id === (int) auth()->id();
                        $meta = collect([$tour->starts_at->translatedFormat('j M'), $isGuide ? 'rehber' : null, $stats ? $stats->groups_count.' grup' : null])->filter()->implode(' · ');
                    @endphp
                    <div class="p-list__row" wire:key="c-{{ $c->id }}">
                        <img src="{{ $tour->image_url }}" alt="" width="44" height="44" loading="lazy" style="width:44px;height:44px;border-radius:12px;object-fit:cover;flex-shrink:0;background:#e8eaee">
                        <span style="flex:1;min-width:0;display:flex;flex-direction:column;gap:2px">
                            <span class="p-row__title">{{ $tour->title }}</span>
                            <span class="p-row__meta">{{ $meta }}@if ((float) $c->referral_amount > 0) · {{ money_label($c->referral_amount) }} kayıt linkinden @endif @if ($c->note) · {{ $c->note }}@endif</span>
                        </span>
                        <strong class="p-nowrap" style="font-size:15px">{{ money_label($c->amount) }}</strong>
                    </div>
                @endforeach
            </div>
        @endif
        <a class="p-row" href="{{ route('panel.links') }}"><span class="p-num p-num--sm p-num--soft"><x-panel.icon name="link" :size="16" /></span><span class="p-row__main"><span class="p-row__title">Kayıt linklerim</span><span class="p-row__meta">Tur için link oluştur, paylaş; linkinden gelen kayıt ödenince komisyon yazılır</span></span><x-panel.icon name="chev" :size="18" /></a>
        <div class="p-note"><x-panel.icon name="info" :size="18" /><span>Tutarları yönetici tur bitince girer; kayıt linkinden gelen komisyon ödeme tamamlanınca kendiliğinden yazılır. Bir yanlışlık görürsen yöneticine yaz.</span></div>
    </section>
</div>
