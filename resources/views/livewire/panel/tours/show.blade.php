<div>
    @php
        $waiting = $tour->unassigned_passengers;
        $isCancelled = $tour->status === \App\Enums\DepartureStatus::Cancelled;
        $canEdit = $user->can('update', $tour);
    @endphp

    {{-- Görsel başlık --}}
    <div style="position:relative;height:190px;background:#0d2544" class="p-tourcover">
        <img src="{{ $tour->image_url }}" alt="{{ $tour->title }}" style="width:100%;height:100%;object-fit:cover;opacity:.85" width="780" height="380">
        <div style="position:absolute;top:calc(14px + env(safe-area-inset-top));left:16px;right:16px;display:flex;justify-content:space-between;gap:8px">
            <a class="p-iconbtn p-iconbtn--white" href="{{ $user->seesPassengers() ? route('panel.tours') : route('panel.home') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
            @if ($canEdit)
                <a class="p-btn p-btn--white p-btn--sm" href="{{ route('panel.tours.edit', $tour) }}" style="height:44px;border:0;background:rgba(255,255,255,.94);font-size:14px"><x-panel.icon name="edit" :size="16" />Düzenle</a>
            @endif
        </div>
    </div>

    <section class="p-section" style="position:relative;margin-top:-28px;background:#f4f5f7;border-radius:26px 26px 0 0;padding-top:20px;gap:16px">
        <div class="p-card__head" style="padding:0 4px">
            <div style="display:flex;flex-direction:column;gap:4px;min-width:0">
                <h1 style="font-size:28px;font-weight:800;letter-spacing:-.02em;line-height:1.15">{{ $tour->title }}</h1>
                <span class="p-top__sub">{{ $tour->starts_at->translatedFormat('j F D · H:i') }}@if ($tour->price_label) · {{ $tour->price_label }}@endif</span>
            </div>
            @if ($isCancelled)
                <span class="p-pill" style="background:#fdecea;color:#c0392b">İptal</span>
            @elseif ($tour->is_public && $tour->status === \App\Enums\DepartureStatus::Open && ! $tour->is_past)
                <span class="p-pill p-pill--ok"><span style="width:7px;height:7px;border-radius:50%;background:#18a058"></span>Sitede</span>
            @else
                <span class="p-pill p-pill--soft">{{ $tour->is_past ? 'Geçmiş' : ($tour->status === \App\Enums\DepartureStatus::Closed ? 'Kayıt kapalı' : 'Sitede değil') }}</span>
            @endif
        </div>

        {{-- Koltuk --}}
        <div class="p-card p-card--pad" style="gap:14px">
            <div class="p-grid3">
                <div style="display:flex;flex-direction:column;gap:2px"><span style="font-size:24px;font-weight:800">{{ $tour->seats_taken }}</span><span class="p-small p-muted" style="font-weight:600">yolcu</span></div>
                <div style="display:flex;flex-direction:column;gap:2px"><span style="font-size:24px;font-weight:800">{{ $tour->sale_limit ?? '—' }}</span><span class="p-small p-muted" style="font-weight:600">{{ $tour->quota !== null ? 'kontenjan' : 'koltuk' }}</span></div>
                <div style="display:flex;flex-direction:column;gap:2px"><span style="font-size:24px;font-weight:800;color:#b4570a">{{ $tour->seats_left ?? '—' }}</span><span class="p-small p-muted" style="font-weight:600">boş</span></div>
            </div>
            <div class="p-bar p-bar--lg"><span style="width: {{ $tour->fill_percent ?? 0 }}%"></span></div>
            @if ($tour->sale_limit !== null && $tour->seats_taken > $tour->sale_limit)
                <span class="p-small p-danger" style="font-weight:700">Kapasite aşıldı: araç ekle ya da kontenjanı artır.</span>
            @elseif ($waiting > 0)
                <span class="p-small p-warn" style="font-weight:700">{{ $waiting }} yolcu araç bekliyor</span>
            @elseif ($groupCount > 0)
                <span class="p-small p-ok" style="font-weight:700">{{ $groupCount }} grubun hepsi bir araca yerleşti</span>
            @else
                <span class="p-small p-muted">Henüz kayıt yok.</span>
            @endif
        </div>

        {{-- Sekmeler --}}
        <div class="p-seg p-seg--sm" style="background:#e8ebef;padding:4px;border-radius:14px">
            <button type="button" @class(['is-on' => $tab === 'ozet']) wire:click="setTab('ozet')">Özet</button>
            <button type="button" @class(['is-on' => $tab === 'gruplar']) wire:click="setTab('gruplar')">Gruplar {{ $groupCount }}</button>
            <a href="{{ route('panel.tours.vehicles', $tour) }}">Araçlar</a>
            @if ($user->viewsReports())
                <button type="button" @class(['is-on' => $tab === 'kasa']) wire:click="setTab('kasa')">Kasa</button>
            @endif
        </div>

        @if ($tab === 'ozet')
            {{-- Hızlı işler --}}
            <div class="p-actions">
                @can('create', \App\Models\TourGroup::class)
                    <a class="p-action" href="{{ route('panel.groups.create', ['tur' => $tour->id]) }}" style="background:#ffc530;border-color:#ffc530;font-weight:800"><x-panel.icon name="plus" :size="22" />Yolcu ekle</a>
                @endcan
                <a class="p-action" href="{{ route('panel.tours.vehicles', $tour) }}"><x-panel.icon name="bus" :size="22" />Araçlar</a>
                <a class="p-action" href="{{ route('panel.tours.map', $tour) }}"><x-panel.icon name="map" :size="22" />Canlı harita</a>
                <a class="p-action" href="{{ route('admin.manifest', $tour) }}" target="_blank" rel="noopener"><x-panel.icon name="clipboard" :size="22" />Yolcu listesi</a>
                @can('commission', $tour)
                    <button type="button" class="p-action" wire:click="openCommission"><x-panel.icon name="user-plus" :size="22" />Komisyon</button>
                @endcan
                @can('ledger', $tour)
                    <button type="button" class="p-action" wire:click="openLedger('expense')"><x-panel.icon name="wallet" :size="22" />Gelir / gider</button>
                @endcan
                <button type="button" class="p-action" data-share="{{ $tour->public_url }}" data-share-title="{{ $tour->title }}"><x-panel.icon name="share" :size="22" />Paylaş</button>
            </div>

            @if ($user->viewsReports())
                <button type="button" class="p-card p-card--pad" wire:click="setTab('kasa')" style="text-align:left;gap:14px;width:100%">
                    <div class="p-row-between" style="width:100%"><span style="font-size:16px;font-weight:800">Kasa</span><span class="p-small" style="color:#0a5fb0;font-weight:700">Ayrıntı</span></div>
                    @include('livewire.panel.tours.partials.finance', ['tour' => $tour])
                </button>
            @endif

            <div class="p-list" style="padding:6px 18px">
                @forelse ($vehicles as $vehicle)
                    <div class="p-list__row" style="padding:12px 0">
                        <span class="p-num p-num--soft"><x-panel.icon name="bus" /></span>
                        <div class="p-row__main"><span style="font-size:14px;font-weight:700">{{ $vehicle->plate ?: $vehicle->name }} · {{ $vehicle->seat_count }} koltuk</span><span class="p-row__meta">{{ collect([$vehicle->driver_name ? 'Şoför '.$vehicle->driver_name : null, $vehicle->cost !== null && $user->viewsReports() ? money_label($vehicle->cost) : null, $vehicle->occupied_seats.'/'.$vehicle->usable_seats.' dolu'])->filter()->implode(' · ') }}</span></div>
                        @if ($vehicle->driver_phone)
                            <a class="p-iconbtn p-iconbtn--sm" style="background:#e6f5ec;color:#137a43" href="tel:{{ preg_replace('/[^0-9+]/', '', $vehicle->driver_phone) }}" aria-label="Şoförü ara"><x-panel.icon name="phone" :size="16" /></a>
                        @endif
                    </div>
                @empty
                    <div class="p-list__row" style="padding:12px 0"><span class="p-num p-num--soft"><x-panel.icon name="bus" /></span><div class="p-row__main"><span style="font-size:14px;font-weight:700">Araç eklenmedi</span><span class="p-row__meta">Araçlar sayfasından filodan seç</span></div></div>
                @endforelse
                @foreach ($guides as $guide)
                    <div class="p-list__row" style="padding:12px 0">
                        <span class="p-num p-num--navy" style="font-size:13px">{{ $guide->initials }}</span>
                        <div class="p-row__main"><span style="font-size:14px;font-weight:700">{{ $guide->name }}</span><span class="p-row__meta">Rehber</span></div>
                    </div>
                @endforeach
                @foreach ($tour->meeting_point_list as $point)
                    <div class="p-list__row" style="padding:12px 0">
                        <span class="p-num p-num--soft"><x-panel.icon name="pin" /></span>
                        <div class="p-row__main"><span style="font-size:14px;font-weight:700">{{ $point['name'] }}</span><span class="p-row__meta">{{ $loop->first ? 'Ana kalkış noktası' : 'Buluşma noktası' }}@if ($point['time']) · {{ $point['time'] }}@endif</span></div>
                        @if ($point['directions'])<a class="p-link" href="{{ $point['directions'] }}" target="_blank" rel="noopener">Yol tarifi</a>@endif
                    </div>
                @endforeach
            </div>

            @if ($canEdit)
                <label class="p-card" style="flex-direction:row;align-items:center;justify-content:space-between;gap:12px;padding:16px 18px;border-radius:20px">
                    <span style="display:flex;flex-direction:column;gap:2px"><span style="font-size:15px;font-weight:700">Sitede göster</span><span class="p-small p-muted">Kapatırsan kayıt formu bu turu göstermez</span></span>
                    <span class="p-switch"><input type="checkbox" @checked($tour->is_public) wire:click="togglePublic" @disabled($isCancelled) aria-label="Sitede göster"><span></span></span>
                </label>

                @if ($isCancelled)
                    <button type="button" class="p-btn p-btn--white" wire:click="reopenTour">Turu yeniden aç</button>
                @else
                    <button type="button" class="p-btn" style="background:transparent;color:#c0392b;height:48px;font-size:14px;font-weight:700"
                            wire:click="cancelTour" wire:confirm="Tur iptal edilsin mi? Siteden kaldırılır; gruplar ve yolcular silinmez.">Turu iptal et</button>
                @endif
            @endif
        @elseif ($tab === 'gruplar')
            <div class="p-row-between" style="padding:0 4px">
                <span class="p-eyebrow" style="margin:0">{{ $groupCount }} grup · {{ $tour->seats_taken }} yolcu</span>
                <a class="p-link" href="{{ route('admin.manifest', $tour) }}" target="_blank" rel="noopener">Yolcu listesi</a>
            </div>
            <div class="p-stack">
                @php $siblings = $vehicles; @endphp
                @forelse ($groups as $group)
                    <a class="p-row" href="{{ route('panel.groups', ['tur' => $tour->id, 'acik' => $group->id]) }}" wire:key="g-{{ $group->id }}">
                        <span class="p-num">{{ $group->passenger_count }}</span>
                        <span class="p-row__main"><span class="p-row__title">{{ $group->name }} · {{ \Illuminate\Support\Str::limit($group->contact_name, 20) }}</span><span class="p-row__meta">{{ $group->pickup_point ?: 'Biniş noktası yok' }}{{ $group->status === \App\Enums\GroupStatus::Pending ? ' · Opsiyon' : '' }}</span></span>
                        @if ($group->status === \App\Enums\GroupStatus::Cancelled)
                            <span class="p-tag p-tag--danger">İptal</span>
                        @elseif ($group->vehicle)
                            <span class="p-tag p-tag--ok">{{ $group->vehicle->shortLabel($siblings) }}@if ($group->is_pinned) · sabit @endif</span>
                        @else
                            <span class="p-tag p-tag--warn">Araç bekliyor</span>
                        @endif
                    </a>
                @empty
                    <div class="p-empty"><x-panel.icon name="users" :size="28" /><strong>Bu turda grup yok</strong><p>Yolcu ekleyince gruplar burada görünür.</p></div>
                @endforelse
            </div>
        @elseif ($tab === 'kasa')
            <div class="p-card p-card--pad" style="gap:14px">
                <span style="font-size:16px;font-weight:800">Kasa</span>
                @include('livewire.panel.tours.partials.finance', ['tour' => $tour])
            </div>

            <div class="p-sechead"><h2>Ekstra hareketler</h2>
                @can('ledger', $tour)<button type="button" class="p-link" wire:click="openLedger('expense')">+ Hareket</button>@endcan
            </div>
            <div class="p-list">
                @forelse ($ledger as $entry)
                    <div class="p-list__row" wire:key="l-{{ $entry->id }}">
                        <span class="p-num {{ $entry->is_income ? '' : 'p-num--soft' }}" style="{{ $entry->is_income ? 'background:#e6f5ec;color:#137a43' : '' }}"><x-panel.icon :name="$entry->is_income ? 'plus' : 'minus'" :size="18" /></span>
                        <div class="p-row__main"><span class="p-row__title">{{ $entry->title }}</span><span class="p-row__meta">{{ $entry->type_label }} · {{ $entry->entry_date?->translatedFormat('j M') }}</span></div>
                        <strong class="{{ $entry->is_income ? 'p-ok' : '' }}" style="white-space:nowrap">{{ $entry->is_income ? '+' : '−' }} {{ money_label($entry->amount) }}</strong>
                        @can('ledger', $tour)
                            <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="deleteLedger({{ $entry->id }})" wire:confirm="Bu hareket silinsin mi?" aria-label="Sil"><x-panel.icon name="trash" :size="15" /></button>
                        @endcan
                    </div>
                @empty
                    <div class="p-list__row p-muted p-small">Ekstra gelir ya da gider yok (yakıt, giriş ücreti, sponsor…).</div>
                @endforelse
            </div>

            <div class="p-sechead"><h2>Komisyonlar</h2>
                @can('commission', $tour)<button type="button" class="p-link" wire:click="openCommission">Düzenle</button>@endcan
            </div>
            <div class="p-list">
                @forelse ($commissionRows as $row)
                    <div class="p-list__row"><span class="p-avatar p-avatar--xs p-avatar--soft">{{ $row->user?->initials }}</span><span style="flex:1;min-width:0;display:flex;flex-direction:column"><span class="p-row__title">{{ $row->user?->name }}</span>@if ((float) $row->referral_amount > 0)<span class="p-row__meta">{{ money_label($row->referral_amount) }} kayıt linkinden</span>@endif</span><strong>{{ money_label($row->amount) }}</strong></div>
                @empty
                    <div class="p-list__row p-muted p-small">Bu tur için komisyon yazılmadı.</div>
                @endforelse
            </div>
        @endif
    </section>

    {{-- Komisyon penceresi --}}
    @if ($showCommission)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="com-title" x-data x-on:keydown.escape.window="$wire.set('showCommission', false)">
            <div class="p-sheet__backdrop" wire:click="$set('showCommission', false)"></div>
            <form class="p-sheet__panel" wire:submit="saveCommission">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="com-title">Komisyon · {{ $tour->title }}</h2><p class="p-sheet__sub">Boş bırakılan ya da 0 yazılan kişinin komisyonu silinir. Kişiye bildirim gider.@if ((float) $tour->referral_commission > 0) Kayıt linki komisyonu (kişi başı {{ money_label($tour->referral_commission) }}) ödeme tamamlanınca kendiliğinden eklenir.@endif</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="$set('showCommission', false)" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                <div class="p-row-between" style="gap:8px">
                    <span class="p-input-suffix" style="flex:1"><input class="p-input" type="text" inputmode="decimal" placeholder="Herkese aynı tutar" wire:model="commissionAll" aria-label="Tümüne uygulanacak tutar"><span>₺</span></span>
                    <button type="button" class="p-btn p-btn--sm p-btn--ghost" style="height:48px" wire:click="applyCommissionToAll">Tümüne uygula</button>
                </div>
                <div class="p-list" style="padding:0 14px">
                    @foreach ($staff as $member)
                        <div class="p-list__row" style="padding:10px 0" wire:key="c-{{ $member->id }}">
                            <span class="p-avatar p-avatar--xs p-avatar--soft">{{ $member->initials }}</span>
                            <span style="flex:1;min-width:0;display:flex;flex-direction:column"><span class="p-row__title">{{ $member->name }}</span><span class="p-row__meta">{{ $member->title ?: $member->role_label }}@if (isset($referralShares[$member->id])) · {{ money_label($referralShares[$member->id]) }} linkten dahil @endif</span></span>
                            <span class="p-input-suffix" style="width:130px"><input class="p-input @error('commissions.'.$member->id) is-invalid @enderror" type="text" inputmode="decimal" placeholder="0" wire:model="commissions.{{ $member->id }}" aria-label="{{ $member->name }} komisyonu" style="height:44px"><span>₺</span></span>
                        </div>
                    @endforeach
                </div>
                <div class="p-sheet__actions">
                    <button type="button" class="p-btn p-btn--ghost" wire:click="$set('showCommission', false)">Vazgeç</button>
                    <button type="submit" class="p-btn"><x-panel.icon name="check" :size="18" />Kaydet</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Gelir / gider penceresi --}}
    @if ($showLedger)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="led-title" x-data x-on:keydown.escape.window="$wire.set('showLedger', false)">
            <div class="p-sheet__backdrop" wire:click="$set('showLedger', false)"></div>
            <form class="p-sheet__panel" wire:submit="saveLedger">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="led-title">Kasa hareketi</h2><p class="p-sheet__sub">{{ $tour->title }} · yakıt, giriş ücreti, sponsor desteği…</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="$set('showLedger', false)" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                <div class="p-seg">
                    <button type="button" @class(['is-on' => $ledgerType === 'expense']) wire:click="$set('ledgerType', 'expense')">Gider</button>
                    <button type="button" @class(['is-on' => $ledgerType === 'income']) wire:click="$set('ledgerType', 'income')">Gelir</button>
                </div>
                <label class="p-field"><span>Açıklama</span>
                    <input class="p-input @error('ledgerTitle') is-invalid @enderror" type="text" placeholder="{{ $ledgerType === 'income' ? 'Örn. sponsor desteği' : 'Örn. müze giriş ücreti' }}" wire:model="ledgerTitle" maxlength="150">
                    @error('ledgerTitle')<span class="p-error">{{ $message }}</span>@enderror
                </label>
                <div class="p-grid2 p-grid2--tight">
                    <label class="p-field"><span>Tutar</span>
                        <span class="p-input-suffix"><input class="p-input @error('ledgerAmount') is-invalid @enderror" type="text" inputmode="decimal" placeholder="0" wire:model="ledgerAmount"><span>₺</span></span>
                        @error('ledgerAmount')<span class="p-error">{{ $message }}</span>@enderror
                    </label>
                    <label class="p-field"><span>Tarih</span><input class="p-input" type="date" wire:model="ledgerDate"></label>
                </div>
                <div class="p-sheet__actions">
                    <button type="button" class="p-btn p-btn--ghost" wire:click="$set('showLedger', false)">Vazgeç</button>
                    <button type="submit" class="p-btn"><x-panel.icon name="check" :size="18" />Ekle</button>
                </div>
            </form>
        </div>
    @endif
</div>
