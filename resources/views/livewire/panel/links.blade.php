<div>
    <header class="p-top">
        <div class="p-top__text"><span class="p-top__sub">Paylaş, kaydı sen getir</span><h1 class="p-top__title">{{ $isSuper ? 'Kayıt linkleri' : 'Linklerim' }}</h1></div>
    </header>

    <section class="p-section" style="padding-top:6px;max-width:760px">
        <form class="p-card" wire:submit="create">
            <div class="p-card__head">
                <div style="display:flex;flex-direction:column;gap:4px;min-width:0">
                    <h2 class="p-card__title">Yeni link</h2>
                    <p class="p-card__sub" style="margin:0">Tur seç, linki paylaş. Linkten gelen talep sana düşer; grubun ödemesi tamamlanınca turun link komisyonu sana yazılır. Linkler {{ $days }} gün geçerli.</p>
                </div>
                <span class="p-num p-num--sm p-num--soft"><x-panel.icon name="link" :size="18" /></span>
            </div>
            @if ($tours->isEmpty())
                <p class="p-muted p-small" style="margin:0">Şu an kayda açık tur yok. Yeni tur açılınca buradan link oluşturabilirsin.</p>
            @else
                <label class="p-field"><span>Tur</span>
                    <select class="p-input @error('tourId') is-invalid @enderror" wire:model="tourId">
                        <option value="">Tur seç</option>
                        @foreach ($tours as $tour)
                            <option value="{{ $tour->id }}">{{ $tour->title }} · {{ $tour->starts_at->translatedFormat('j M') }}{{ (float) $tour->referral_commission > 0 ? ' · kişi başı '.money_label($tour->referral_commission) : '' }}{{ in_array($tour->id, $toursWithLink, true) ? ' · linkin var' : '' }}</option>
                        @endforeach
                    </select>
                    @error('tourId')<span class="p-error">{{ $message }}</span>@enderror
                </label>
                <button type="submit" class="p-btn p-btn--sun p-btn--block" wire:loading.attr="disabled" wire:target="create"><x-panel.icon name="link" :size="18" />Link oluştur</button>
            @endif
        </form>

        <div class="p-card p-card--navy">
            <div style="display:flex;flex-direction:column;gap:6px;min-width:0">
                <span style="font-size:13px;color:rgba(255,255,255,.72);font-weight:600">{{ $isSuper && ! $staffId ? 'Linklerden gelen komisyon (herkes)' : 'Linklerden gelen komisyon' }}</span>
                <span style="font-size:34px;font-weight:800;letter-spacing:-.02em;line-height:1">{{ money_label($totals['earned']) }}</span>
                <span style="font-size:13px;color:rgba(255,255,255,.72)">Ödemesi tamamlanan {{ $totals['paid'] }} yolcu</span>
            </div>
            <div class="p-grid3">
                <div class="p-glass"><span>Açılma</span><strong>{{ $totals['clicks'] }}</strong></div>
                <div class="p-glass"><span>Talep</span><strong>{{ $totals['requests'] }}</strong></div>
                <div class="p-glass"><span>Kayıtlı yolcu</span><strong>{{ $totals['passengers'] }}</strong></div>
            </div>
        </div>
    </section>

    <section class="p-section" style="max-width:760px">
        @if ($isSuper && $staff->isNotEmpty())
            <label class="p-field"><span>Personel</span>
                <select class="p-input" wire:model.live="staffId">
                    <option value="">Herkes</option>
                    @foreach ($staff as $member)
                        <option value="{{ $member->id }}">{{ $member->name }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        <div class="p-seg" role="tablist" aria-label="Link durumu">
            <button type="button" role="tab" aria-selected="{{ $tab === 'gecerli' ? 'true' : 'false' }}" @class(['is-on' => $tab === 'gecerli']) wire:click="$set('tab', 'gecerli')">Geçerli ({{ $activeCount }})</button>
            <button type="button" role="tab" aria-selected="{{ $tab === 'dolan' ? 'true' : 'false' }}" @class(['is-on' => $tab === 'dolan']) wire:click="$set('tab', 'dolan')">Süresi dolan ({{ $expiredCount }})</button>
        </div>

        @forelse ($shown as $link)
            @php
                $tour = $link->departure;
                $rate = (float) ($tour?->referral_commission ?? 0);
                $share = 'Birlikte gidelim! '.$tour?->title.' için kayıt: '.$link->url;
                $isMine = (int) $link->user_id === (int) auth()->id();
            @endphp
            <article @class(['p-card', 'p-card--focus' => $link->id === $highlightId]) wire:key="link-{{ $link->id }}">
                <div class="p-card__head">
                    <div style="display:flex;flex-direction:column;gap:3px;min-width:0">
                        <span class="p-card__title">{{ $tour?->title ?? 'Silinmiş tur' }}</span>
                        <span class="p-card__sub">{{ $tour?->starts_at?->translatedFormat('j M D') }}@if ($isSuper) · {{ $isMine ? 'Sen' : $link->user?->name }}@endif</span>
                    </div>
                    <span @class(['p-tag', 'p-tag--ok' => $link->is_active])>{{ $link->is_active ? $link->remaining_label : 'Süresi doldu' }}</span>
                </div>

                <div class="p-linkbox">
                    <span class="p-linkbox__url">{{ preg_replace('#^https?://#', '', $link->url) }}</span>
                    @if ($link->is_active)
                        <button type="button" class="p-iconbtn p-iconbtn--sm" data-copy="{{ $link->url }}" aria-label="Linki kopyala"><x-panel.icon name="copy" :size="16" /></button>
                    @endif
                </div>

                <div class="p-linkstats">
                    <div><strong>{{ $link->clicks }}</strong><span>açılma</span></div>
                    <div><strong>{{ $link->requests_count }}</strong><span>talep · {{ (int) $link->request_people }} kişi</span></div>
                    <div><strong>{{ (int) $link->passenger_total }}</strong><span>kayıtlı yolcu</span></div>
                    <div><strong>{{ (int) $link->paid_passengers }}</strong><span>ödemesi tamam</span></div>
                </div>

                <div class="p-kv"><span>{{ $rate > 0 ? 'Komisyon · kişi başı '.money_label($rate) : 'Bu turda link komisyonu yok' }}</span><strong>{{ money_label($link->earned) }}</strong></div>

                @if ($link->is_active && $isMine)
                    <div class="p-btnrow" style="--n:3">
                        <button type="button" class="p-btn p-btn--sm p-btn--ghost" data-copy="{{ $link->url }}"><x-panel.icon name="copy" :size="16" />Kopyala</button>
                        <button type="button" class="p-btn p-btn--sm p-btn--ghost" data-share="{{ $link->url }}" data-share-title="{{ $tour?->title }}"><x-panel.icon name="share" :size="16" />Paylaş</button>
                        <a class="p-btn p-btn--sm p-btn--ghost" href="https://wa.me/?text={{ rawurlencode($share) }}" target="_blank" rel="noopener"><x-panel.icon name="whatsapp" :size="16" />WhatsApp</a>
                    </div>
                @elseif (! $link->is_active && $isMine && $tours->contains('id', $link->tour_departure_id) && ! in_array($link->tour_departure_id, $toursWithLink, true))
                    <button type="button" class="p-btn p-btn--sm p-btn--ghost" wire:click="renew({{ $link->tour_departure_id }})"><x-panel.icon name="refresh" :size="16" />Bu tur için yeni link</button>
                @endif
            </article>
        @empty
            <div class="p-empty">
                <x-panel.icon name="link" :size="28" />
                @if ($tab === 'dolan')
                    <strong>Süresi dolan link yok</strong><p>Süresi biten ya da turu kalkan linkler burada durur; istatistikleri kaybolmaz.</p>
                @else
                    <strong>Geçerli link yok</strong><p>Yukarıdan bir tur seçip link oluştur; WhatsApp ya da Instagram'da paylaş.</p>
                @endif
            </div>
        @endforelse

        <div class="p-note"><x-panel.icon name="info" :size="18" /><span>Linkten gelen talep "Talepler"de sana atanmış görünür ve bildirim gelir. Talep gruba dönüşünce grup senin getirdiğin kayıt olur. Komisyon, grubun ödemesi tamamlanınca kendiliğinden yazılır; Kazancım'da görünür.</span></div>
    </section>
</div>
