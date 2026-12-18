<div>
    <header class="p-top">
        <div class="p-top__text"><h1 class="p-top__title">{{ $title }}</h1><span class="p-top__sub">{{ $totalGroups }} grup · {{ $totalPassengers }} yolcu{{ $past ? ' · geçmiş turlar' : '' }}</span></div>
        @can('create', \App\Models\TourGroup::class)
            <a class="p-iconbtn p-iconbtn--dark" href="{{ route('panel.groups.create', $tourId ? ['tur' => $tourId] : []) }}" aria-label="Yolcu ekle"><x-panel.icon name="plus" /></a>
        @endcan
    </header>

    <section class="p-section" style="padding-top:12px">
        <label class="p-searchbox">
            <x-panel.icon name="search" :size="18" />
            <input class="p-input p-input--search" type="search" placeholder="Ad, telefon, TC ya da grup ara" aria-label="Ara" wire:model.live.debounce.350ms="search">
        </label>
        <div class="p-scroller p-scroller--inset">
            <button type="button" @class(['p-chip', 'is-active' => ! $tourId]) wire:click="filterTour(null)">Tümü · {{ $chips->sum('count') }}</button>
            @foreach ($chips as $chip)
                <button type="button" @class(['p-chip', 'is-active' => $tourId === $chip['id']]) wire:click="filterTour({{ $chip['id'] }})" wire:key="chip-{{ $chip['id'] }}">{{ \Illuminate\Support\Str::limit($chip['title'], 22) }} · {{ $chip['count'] }}</button>
            @endforeach
            <button type="button" @class(['p-chip', 'is-active' => $past]) wire:click="$toggle('past')">{{ $past ? 'Yaklaşanlar' : 'Geçmiş' }}</button>
        </div>
    </section>

    <section class="p-section" style="padding-top:18px;gap:10px">
        @forelse ($sections as $section)
            <span class="p-eyebrow" @if (! $loop->first) style="padding-top:14px" @endif>{{ \App\Support\TurkishText::upper($section['tour']?->title) }} · {{ \App\Support\TurkishText::upper($section['tour']?->starts_at?->translatedFormat('j F')) }}</span>
            <div class="p-deskgrid">
            @foreach ($section['groups'] as $group)
                @php
                    $isOpen = $openId === $group->id;
                    $vehicleLabel = $group->vehicle?->shortLabel($siblings[$group->tour_departure_id] ?? null);
                    $balance = $group->balance;
                    $payment = match (true) {
                        $group->status === \App\Enums\GroupStatus::Cancelled => ['İptal edildi', 'is-warn'],
                        $balance === null => [$group->paid_amount > 0 ? money_label($group->paid_amount).' alındı' : 'Ödeme takibi yok', ''],
                        $balance <= 0.009 => ['Ödendi', 'is-ok'],
                        default => [money_label($balance).' kaldı', 'is-warn'],
                    };
                @endphp
                @if ($isOpen)
                    <div class="p-card p-card--flat p-card--focus" wire:key="group-{{ $group->id }}" style="grid-column:1/-1">
                        <button type="button" class="p-card__body" wire:click="toggle({{ $group->id }})" style="border:0;background:transparent;text-align:left;width:100%" aria-expanded="true">
                            <div class="p-card__head" style="width:100%">
                                <div style="display:flex;flex-direction:column;gap:3px;min-width:0"><span class="p-card__title">{{ $group->name }}</span><span class="p-card__sub">{{ $group->contact_name }}@if ($group->contact_phone && $group->contact_phone !== '-') · {{ $group->contact_phone }}@endif</span></div>
                                @if ($group->status === \App\Enums\GroupStatus::Cancelled)
                                    <span class="p-tag p-tag--danger">İptal</span>
                                @elseif ($vehicleLabel)
                                    <span class="p-tag p-tag--ok">{{ $vehicleLabel }}@if ($group->is_pinned) · sabit @endif</span>
                                @else
                                    <span class="p-tag p-tag--warn">Araç bekliyor</span>
                                @endif
                            </div>
                            <div class="p-tags">
                                <span class="p-tag p-tag--chip">{{ $group->passenger_count }} kişi</span>
                                @if ($group->pickup_point)<span class="p-tag p-tag--chip">{{ \Illuminate\Support\Str::limit($group->pickup_point, 28) }}</span>@endif
                                @if ($group->status === \App\Enums\GroupStatus::Pending)<span class="p-tag p-tag--info p-tag--chip">Opsiyon</span>@endif
                                <span @class(['p-tag p-tag--chip', 'p-tag--warn' => $payment[1] === 'is-warn', 'p-tag--ok' => $payment[1] === 'is-ok'])>{{ $payment[0] }}</span>
                                @if ($group->referred_by)<span class="p-tag p-tag--info p-tag--chip" title="Kayıt linkinden geldi"><x-panel.icon name="link" :size="12" />Getiren: {{ $group->referrer?->name ?? 'silinmiş personel' }}</span>@endif
                            </div>
                        </button>
                        <div class="p-people">
                            @foreach ($group->passengers as $p)
                                <div @class(['p-person', 'is-lead' => $loop->first])>
                                    <span class="p-avatar p-avatar--xs {{ $loop->first ? 'p-avatar--sun' : 'p-avatar--soft' }}">{{ \App\Support\TurkishText::upper(mb_substr($p->first_name, 0, 1).mb_substr($p->last_name, 0, 1)) }}</span>
                                    <span class="p-person__name">{{ $p->full_name }}</span>
                                    <span class="p-person__meta">{{ collect([$p->gender?->short(), $p->age_years !== null ? $p->age_years.' yaş' : null])->filter()->implode(' · ') ?: '—' }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="p-btnrow" style="padding:12px 16px 16px">
                            @if ($group->contact_phone && $group->contact_phone !== '-')
                                <a class="p-btn p-btn--sm p-btn--ok" href="tel:{{ preg_replace('/[^0-9+]/', '', $group->contact_phone) }}"><x-panel.icon name="phone" :size="16" />Ara</a>
                            @else
                                <span class="p-btn p-btn--sm p-btn--ghost" aria-disabled="true" style="opacity:.5">Telefon yok</span>
                            @endif
                            @can('update', $group)
                                <a class="p-btn p-btn--sm p-btn--ghost" href="{{ route('panel.groups.edit', $group) }}">Düzenle</a>
                                <button type="button" class="p-btn p-btn--sm p-btn--ghost" wire:click="openPayment({{ $group->id }})">Ödeme al</button>
                            @endcan
                        </div>
                    </div>
                @else
                    <button type="button" class="p-row" wire:click="toggle({{ $group->id }})" wire:key="group-{{ $group->id }}" aria-expanded="false">
                        <span class="p-num">{{ $group->passenger_count }}</span>
                        <span class="p-row__main"><span class="p-row__title">{{ $group->name }} · {{ \Illuminate\Support\Str::limit($group->contact_name, 18) }}</span><span class="p-row__meta {{ $payment[1] }}">{{ $payment[0] }}</span>@if ($group->referred_by)<span class="p-row__meta">Getiren: {{ $group->referrer?->name ?? 'silinmiş personel' }}</span>@endif</span>
                        @if ($group->status === \App\Enums\GroupStatus::Cancelled)
                            <span class="p-tag p-tag--danger">İptal</span>
                        @elseif ($vehicleLabel)
                            <span class="p-tag p-tag--ok">{{ $vehicleLabel }}</span>
                        @else
                            <span class="p-tag p-tag--warn">Araç bekliyor</span>
                        @endif
                    </button>
                @endif
            @endforeach
            </div>
        @empty
            <div class="p-empty">
                <x-panel.icon name="users" :size="28" />
                <strong>{{ $search !== '' ? 'Aramaya uyan grup yok' : 'Burada henüz grup yok' }}</strong>
                <p>{{ $search !== '' ? 'Başka bir ad ya da telefon dene.' : 'Yolcu ekleyince gruplar tura göre burada listelenir.' }}</p>
            </div>
        @endforelse
    </section>

    @if ($paymentGroup)
        <div class="p-sheet" role="dialog" aria-modal="true" aria-labelledby="pay-title" x-data x-on:keydown.escape.window="$wire.closePayment()">
            <div class="p-sheet__backdrop" wire:click="closePayment"></div>
            <form class="p-sheet__panel" wire:submit="savePayment">
                <div class="p-sheet__grip"></div>
                <div class="p-sheet__head">
                    <div><h2 class="p-sheet__title" id="pay-title">Ödeme al · {{ $paymentGroup->name }}</h2><p class="p-sheet__sub">{{ $paymentGroup->contact_name }} · {{ $paymentGroup->passenger_count }} kişi</p></div>
                    <button type="button" class="p-iconbtn p-iconbtn--sm" wire:click="closePayment" aria-label="Kapat"><x-panel.icon name="x" :size="16" /></button>
                </div>
                <div class="p-card" style="background:#f8f9fb">
                    <div class="p-kv"><span>Toplam</span><strong>{{ $paymentGroup->total_price !== null ? money_label($paymentGroup->total_price) : '—' }}</strong></div>
                    <div class="p-kv"><span>Alınan</span><strong>{{ money_label($paymentGroup->paid_amount) }}</strong></div>
                    @if ($paymentGroup->balance !== null)
                        <div class="p-kv"><span>Kalan</span><strong class="{{ $paymentGroup->balance > 0 ? 'p-warn' : 'p-ok' }}">{{ money_label(max(0, $paymentGroup->balance)) }}</strong></div>
                    @endif
                </div>
                <label class="p-field"><span>Alınan tutar</span>
                    <span class="p-input-suffix"><input class="p-input @error('paymentAmount') is-invalid @enderror" type="text" inputmode="decimal" placeholder="0" wire:model="paymentAmount" autofocus><span>₺</span></span>
                    @error('paymentAmount')<span class="p-error">{{ $message }}</span>@enderror
                </label>
                <div class="p-sheet__actions">
                    <button type="button" class="p-btn p-btn--ghost" wire:click="closePayment">Vazgeç</button>
                    <button type="submit" class="p-btn"><x-panel.icon name="check" :size="18" />Ödemeyi ekle</button>
                </div>
            </form>
        </div>
    @endif
</div>
