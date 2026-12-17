<div>
    <header class="p-top">
        <div class="p-top__text"><span class="p-top__sub">Paylaş, kaydı sen getir</span><h1 class="p-top__title">{{ $isSuper ? 'Kayıt linkleri' : 'Linklerim' }}</h1></div>
        @if ($tours->isNotEmpty())
            <div class="p-top__actions">
                <button type="button" class="p-btn p-btn--sun p-btn--md" wire:click="openCreate"><x-panel.icon name="plus" :size="18" />Yeni link</button>
            </div>
        @endif
    </header>

    <section class="p-section" style="padding-top:6px;max-width:760px">
        @if ($tours->isEmpty())
            <div class="p-note"><x-panel.icon name="info" :size="18" /><span>Şu an kayda açık tur yok. Yeni tur açılınca buradan link oluşturabilirsin.</span></div>
        @endif

        <div class="p-card p-card--navy">
            <div style="display:flex;flex-direction:column;gap:6px;min-width:0">
                <span style="font-size:13px;color:rgba(255,255,255,.72);font-weight:600">{{ $isSuper && ! $staffId ? 'Linklerden gelen komisyon (herkes)' : 'Linklerden gelen komisyon' }}</span>
                <span style="font-size:34px;font-weight:800;letter-spacing:-.02em;line-height:1">{{ money_label($totals['earned']) }}</span>
                <span style="font-size:13px;color:rgba(255,255,255,.72)">Ödemesi tamamlanan {{ $totals['paid'] }} yolcu{{ $deletedCount > 0 ? ' · silinen '.$deletedCount.' link dahil' : '' }}</span>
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
            <button type="button" role="tab" aria-selected="{{ $tab === 'dolan' ? 'true' : 'false' }}" @class(['is-on' => $tab === 'dolan']) wire:click="$set('tab', 'dolan')">Biten ({{ $expiredCount }})</button>
        </div>

        @forelse ($shown as $link)
            @php
                $tour = $link->departure;
                $rate = (float) ($tour?->referral_commission ?? 0);
                $share = 'Birlikte gidelim! '.$tour?->title.' için kayıt: '.$link->url;
                $isMine = (int) $link->user_id === (int) auth()->id();
                $cap = $link->quota;
                $used = (int) $link->requests_count;
            @endphp
            <article @class(['p-card', 'p-card--focus' => $link->id === $highlightId]) wire:key="link-{{ $link->id }}">
                <div class="p-card__head">
                    <div style="display:flex;flex-direction:column;gap:3px;min-width:0">
                        <span class="p-card__title">{{ $tour?->title ?? 'Silinmiş tur' }}</span>
                        <span class="p-card__sub">{{ $tour?->starts_at?->translatedFormat('j M D') }}@if ($isSuper) · {{ $isMine ? 'Sen' : $link->user?->name }}@endif</span>
                    </div>
                    <div class="p-card__tools">
                        <span @class(['p-tag', 'p-tag--ok' => $link->is_active, 'p-tag--warn' => $link->end_reason === 'full'])>{{ $link->is_active ? $link->remaining_label : $link->end_label }}</span>
                        <button type="button" class="p-iconbtn p-iconbtn--sm p-iconbtn--quiet" wire:click="confirmDelete({{ $link->id }})" aria-label="{{ $tour?->title }} linkini sil"><x-panel.icon name="trash" :size="16" /></button>
                    </div>
                </div>

                <div class="p-linkbox">
                    <span class="p-linkbox__url">{{ preg_replace('#^https?://#', '', $link->url) }}</span>
                    @if ($link->is_active)
                        <button type="button" class="p-iconbtn p-iconbtn--sm" data-copy="{{ $link->url }}" aria-label="Linki kopyala"><x-panel.icon name="copy" :size="16" /></button>
                    @endif
                </div>

                @if ($cap)
                    <div style="display:flex;flex-direction:column;gap:6px">
                        <div class="p-row-between p-small"><span class="p-muted">Kontenjan</span><strong>{{ min($used, $cap) }} / {{ $cap }} talep{{ $link->is_active ? ' · '.max(0, $cap - $used).' yer kaldı' : '' }}</strong></div>
                        <div @class(['p-quota', 'is-full' => $used >= $cap]) role="progressbar" aria-valuemin="0" aria-valuemax="{{ $cap }}" aria-valuenow="{{ min($used, $cap) }}" aria-label="Kontenjan"><i style="width:{{ min(100, round($used / $cap * 100)) }}%"></i></div>
                    </div>
                @endif

                <div class="p-linkstats">
                    <div><strong>{{ $link->clicks }}</strong><span>açılma</span></div>
                    @if ($used > 0)
                        <button type="button" wire:click="openRequests({{ $link->id }})" aria-label="{{ $tour?->title }} linkinden gelen {{ $used }} talebi gör">
                            <strong>{{ $used }}<x-panel.icon name="chev" :size="16" /></strong><span>talep · {{ (int) $link->request_people }} kişi</span>
                        </button>
                    @else
                        <div><strong>0</strong><span>talep</span></div>
                    @endif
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
                    <strong>Biten link yok</strong><p>Süresi ya da kontenjanı dolan, turu kalkan linkler burada durur; istatistikleri kaybolmaz.</p>
                @else
                    <strong>Geçerli link yok</strong><p>"Yeni link"e dokun, tur seç; WhatsApp ya da Instagram'da paylaş.</p>
                @endif
            </div>
        @endforelse

        <div class="p-note"><x-panel.icon name="info" :size="18" /><span>Linkten gelen talep "Talepler"de sana atanmış görünür ve bildirim gelir. Talep gruba dönüşünce grup senin getirdiğin kayıt olur. Komisyon, grubun ödemesi tamamlanınca kendiliğinden yazılır; Kazancım'da görünür.</span></div>
    </section>

    {{-- Yeni link --}}
    @if ($creating)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="link-title" x-data x-on:keydown.escape.window="$wire.closeCreate()">
            <div class="p-sheet__backdrop" wire:click="closeCreate"></div>
            <form class="p-sheet__panel" wire:submit="create">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="link-title">Yeni link</h2><p class="p-sheet__sub">Linkten gelen talep sana düşer; grubun ödemesi tamamlanınca turun link komisyonu sana yazılır. Linkler {{ $duration }} geçerli.</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="closeCreate" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>

                <div class="p-field"><span id="link-tour-label">Tur</span>
                    <x-panel.combobox model="tourId" :options="$tourOptions" placeholder="Tur seç" search="Tur ara…" empty="Bu adla kayda açık tur yok" :invalid="$errors->has('tourId')" labelledby="link-tour-label" />
                    @error('tourId')<span class="p-error">{{ $message }}</span>@enderror
                </div>

                <label class="p-field"><span>Talep kontenjanı</span>
                    <span class="p-input-suffix"><input class="p-input @error('quota') is-invalid @enderror" type="number" inputmode="numeric" min="1" max="{{ $maxQuota }}" step="1" wire:model="quota"><span>talep</span></span>
                    <span class="p-help">Bu linkten en çok kaç talep gelsin? Dolunca link kendiliğinden kapanır; istersen aynı tur için yenisini açarsın.</span>
                    @error('quota')<span class="p-error">{{ $message }}</span>@enderror
                </label>
                <div class="p-quickpick" role="group" aria-label="Hızlı kontenjan">
                    @foreach ([5, 10, 20, 50] as $pick)
                        <button type="button" @class(['p-chip', 'is-active' => (string) $quota === (string) $pick]) wire:click="$set('quota', '{{ $pick }}')">{{ $pick }}</button>
                    @endforeach
                </div>

                <div class="p-sheet__actions">
                    <button type="button" class="p-btn p-btn--ghost" wire:click="closeCreate">Vazgeç</button>
                    <button type="submit" class="p-btn p-btn--sun" wire:loading.attr="disabled" wire:target="create"><x-panel.icon name="link" :size="18" />Link oluştur</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Link silme onayı --}}
    @if ($deleting)
        <div class="p-sheet" role="alertdialog" aria-modal="true" aria-labelledby="del-title" aria-describedby="del-text" x-data x-on:keydown.escape.window="$wire.cancelDelete()">
            <div class="p-sheet__backdrop" wire:click="cancelDelete"></div>
            <div class="p-sheet__panel">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="del-title">Link silinsin mi?</h2><p class="p-sheet__sub">{{ $deleting->departure?->title ?? 'Silinmiş tur' }} · {{ preg_replace('#^https?://#', '', $deleting->url) }}</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="cancelDelete" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                <div class="p-note" id="del-text"><x-panel.icon name="info" :size="18" /><span>Link listenden kalkar ve artık kayıt almaz; açan kişi "bağlantı kullanılmıyor" sayfasını görür. Bu linkle gelen <strong>{{ (int) $deleting->requests_count }} talep</strong>, <strong>{{ (int) $deleting->passenger_total }} kayıtlı yolcu</strong> ve komisyonun olduğu gibi kalır.</span></div>
                <div class="p-sheet__actions">
                    <button type="button" class="p-btn p-btn--ghost" wire:click="cancelDelete">Vazgeç</button>
                    <button type="button" class="p-btn p-btn--danger" wire:click="delete" wire:loading.attr="disabled" wire:target="delete"><x-panel.icon name="trash" :size="18" />Linki sil</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Linkten gelen talepler --}}
    @if ($openLink)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="req-title" x-data x-on:keydown.escape.window="$wire.closeRequests()">
            <div class="p-sheet__backdrop" wire:click="closeRequests"></div>
            <div class="p-sheet__panel">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="req-title">Linkten gelen talepler</h2><p class="p-sheet__sub">{{ $openLink->departure?->title }} · {{ $linkRequests->count() }} talep · {{ (int) $openLink->request_people }} kişi{{ $openLink->quota ? ' · kontenjan '.$openLink->quota : '' }}</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="closeRequests" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>

                <div class="p-reqlist">
                    @foreach ($linkRequests as $r)
                        @php
                            $state = match ($r->status) {
                                \App\Models\ReservationRequest::STATUS_NEW => ['Yeni', 'p-tag--info'],
                                \App\Models\ReservationRequest::STATUS_CONTACTED => ['Arandı', 'p-tag--warn'],
                                \App\Models\ReservationRequest::STATUS_RESERVED => ['Kayıt oldu', 'p-tag--ok'],
                                default => ['Olumsuz', 'p-tag--danger'],
                            };
                            // Telefon yalnız talebi yönetene ya da talep kendisine atanmışsa görünür.
                            $showContact = $seesAllRequests || (int) $r->assigned_to === (int) auth()->id();
                            $phone = $showContact ? phone_digits($r->phone) : '';
                            $wa = $phone !== '' ? 'https://wa.me/'.ltrim($phone, '+').'?text='.rawurlencode('Merhaba '.\Illuminate\Support\Str::of($r->name)->before(' ').', '.site_name().'\'dan yazıyorum, '.$openLink->departure?->title.' turu için.') : null;
                        @endphp
                        <div class="p-reqrow" wire:key="lr-{{ $r->id }}">
                            <div class="p-reqrow__top">
                                <div class="p-reqrow__name"><strong>{{ $r->name }}</strong><span>{{ (int) $r->people_count }} kişi · {{ $r->created_at->diffForHumans() }}@if ($showContact && $r->phone) · {{ $r->phone }}@endif</span></div>
                                <span class="p-tag {{ $state[1] }}">{{ $state[0] }}</span>
                            </div>
                            @if ($phone !== '' && in_array($r->status, ['new', 'contacted'], true))
                                <div class="p-reqrow__actions">
                                    <a class="p-btn p-btn--sm p-btn--ghost" href="tel:{{ $phone }}"><x-panel.icon name="phone" :size="16" />Ara</a>
                                    <a class="p-btn p-btn--sm p-btn--ghost" href="{{ $wa }}" target="_blank" rel="noopener"><x-panel.icon name="whatsapp" :size="16" />WhatsApp</a>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="p-sheet__actions">
                    <button type="button" class="p-btn p-btn--ghost" wire:click="closeRequests">Kapat</button>
                    @if ($opensRequests)
                        <a class="p-btn" href="{{ route('panel.requests') }}"><x-panel.icon name="msg" :size="18" />Taleplere git</a>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
