<div>
    <header class="p-top">
        <div class="p-top__text"><span class="p-top__sub">{{ $today }}</span><h1 class="p-top__title">Merhaba, {{ $firstName }}</h1></div>
        <div class="p-top__actions">
            <a class="p-iconbtn" href="{{ route('panel.notifications') }}" aria-label="Bildirimler"><x-panel.icon name="bell" />@if ($unread > 0)<span class="p-dot"></span>@endif</a>
            <a class="p-avatar" href="{{ route('panel.account') }}" aria-label="Hesabım">{{ $user->initials }}</a>
        </div>
    </header>

    <div class="p-cols">
        <div>
            @if ($user->registersGroups())
                <section class="p-section" style="padding-top:14px">
                    <a class="p-cta" href="{{ route('panel.groups.create') }}">
                        <span class="p-cta__icon"><x-panel.icon name="plus" :size="24" /></span>
                        <span class="p-cta__text"><span class="p-cta__title">Yolcu ekle</span><span class="p-cta__sub">Tur seç, yolcuları gir. Araç otomatik ayarlanır.</span></span>
                        <x-panel.icon name="chev" :size="20" />
                    </a>
                </section>
            @endif

            @if ($guide)
                <section class="p-section">
                    <h2 class="p-eyebrow">Rehberi olduğun tur</h2>
                    <div class="p-card p-card--navy">
                        <div class="p-card__head">
                            <div style="display:flex;flex-direction:column;gap:5px;min-width:0"><span style="font-size:22px;font-weight:800;line-height:1.2">{{ $guide['tour']->title }}</span><span class="p-card__sub">{{ $guide['tour']->starts_at->translatedFormat('j F D · H:i') }}@if ($guide['tour']->meeting_point) · {{ $guide['tour']->meeting_point }}@endif</span></div>
                            <span class="p-pill">{{ $guide['when'] }}</span>
                        </div>
                        <div class="p-grid3">
                            <div class="p-glass"><span>Araç</span><strong>{{ $guide['vehicle'] }}</strong></div>
                            <div class="p-glass"><span>Yolcu</span><strong>{{ $guide['passengers'] }}</strong></div>
                            <div class="p-glass"><span>Grup</span><strong>{{ $guide['groups'] }}</strong></div>
                        </div>
                        <a class="p-btn p-btn--white p-btn--md" href="{{ route('panel.tours.rollcall', $guide['tour']) }}" style="border:0">Yolcu listesi ve yoklama<x-panel.icon name="arrow-r" :size="18" /></a>
                    </div>
                </section>
            @endif

            <section class="p-section p-grid2" style="padding-top:12px;display:grid">
                @if ($user->registersGroups())
                    <a class="p-stat" href="{{ route('panel.groups') }}"><span class="p-stat__label">Bu ay eklediğin</span><span class="p-stat__value">{{ $monthPassengers }} <small>yolcu</small></span><span class="p-stat__note">{{ $monthGroupCount }} grup</span></a>
                @endif
                <a class="p-stat" href="{{ route('panel.earnings') }}" @unless ($user->registersGroups()) style="grid-column:span 2" @endunless><span class="p-stat__label">Kazancın ({{ $monthName }})</span><span class="p-stat__value">{{ money_label($monthEarning) }}</span><span class="p-stat__note {{ $monthEarningTours ? 'is-ok' : '' }}">{{ $monthEarningTours ? $monthEarningTours.' turdan' : 'Bu ay henüz yok' }}</span></a>
            </section>

            <section class="p-section" style="padding-top:12px">
                <a class="p-row" href="{{ route('panel.links') }}"><span class="p-num p-num--sm p-num--soft"><x-panel.icon name="link" :size="16" /></span><span class="p-row__main"><span class="p-row__title">Kayıt linklerim</span><span class="p-row__meta">Tur için link oluştur, paylaş; gelen kaydı gör</span></span><x-panel.icon name="chev" :size="18" /></a>
            </section>

            @if (! $guide && ! $user->registersGroups())
                <section class="p-section">
                    <div class="p-empty"><x-panel.icon name="flag" :size="28" /><strong>Yaklaşan rehberlik yok</strong><p>Bir turda rehber olarak yazıldığında yolcu listesi ve yoklama burada açılır. Sana bildirim de gelir.</p></div>
                </section>
            @endif
        </div>

        <div>
            @if ($user->registersGroups())
                <section class="p-section">
                    <div class="p-sechead"><h2>Kayıt alan turlar</h2><span>{{ $openTours->count() }} tur</span></div>
                    @if ($openTours->isEmpty())
                        <div class="p-empty"><x-panel.icon name="calendar" :size="28" /><strong>Kayda açık tur yok</strong><p>Yeni tur açılınca burada görünür.</p></div>
                    @else
                        <div class="p-list">
                            @foreach ($openTours as $tour)
                                @php
                                    $left = $tour->seats_left;
                                    $leftClass = $left === null ? 'p-muted' : ($left <= 5 ? 'p-danger' : ($left <= 10 ? 'p-warn' : 'p-muted'));
                                @endphp
                                <a class="p-list__row" href="{{ route('panel.groups.create', ['tur' => $tour->id]) }}">
                                    <div class="p-list__main">
                                        <div class="p-list__line"><span class="p-list__title">{{ $tour->title }}</span><span class="p-small {{ $leftClass }}" style="font-weight:700;white-space:nowrap">{{ $left === null ? 'Araç yok' : ($left === 0 ? 'Doldu' : $left.' yer') }}</span></div>
                                        <div class="p-bar"><span style="width: {{ $tour->fill_percent ?? 0 }}%"></span></div>
                                        <span class="p-list__meta">{{ $tour->starts_at->translatedFormat('j M D') }} · {{ $tour->seats_taken }}{{ $tour->sale_limit ? '/'.$tour->sale_limit : '' }}</span>
                                    </div>
                                    <x-panel.icon name="chev" :size="18" class="p-list__chev" />
                                </a>
                            @endforeach
                        </div>
                    @endif
                </section>

                <section class="p-section">
                    <div class="p-sechead"><h2>Son eklediklerin</h2><a href="{{ route('panel.groups') }}">Tümü</a></div>
                    @forelse ($recent as $group)
                        <a class="p-row" href="{{ route('panel.groups', ['acik' => $group->id]) }}">
                            <span class="p-num">{{ $group->passenger_count }}</span>
                            <div class="p-row__main"><span class="p-row__title">{{ $group->name }} · {{ \Illuminate\Support\Str::limit($group->contact_name, 18) }}</span><span class="p-row__meta">{{ $group->departure?->title }} · {{ $group->created_at->isToday() ? 'bugün '.$group->created_at->format('H:i') : $group->created_at->diffForHumans() }}</span></div>
                            @if ($group->status === \App\Enums\GroupStatus::Cancelled)
                                <span class="p-tag p-tag--danger">İptal</span>
                            @elseif ($group->vehicle)
                                <span class="p-tag p-tag--ok">{{ $group->vehicle->shortLabel($siblings[$group->tour_departure_id] ?? null) }}</span>
                            @else
                                <span class="p-tag p-tag--warn">Araç bekliyor</span>
                            @endif
                        </a>
                    @empty
                        <div class="p-empty"><x-panel.icon name="users" :size="28" /><strong>Henüz grup eklemedin</strong><p>"Yolcu ekle" ile ilk grubunu kaydet.</p></div>
                    @endforelse
                </section>
            @endif
        </div>
    </div>
</div>
