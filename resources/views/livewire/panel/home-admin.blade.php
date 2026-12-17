<div>
    <header class="p-top">
        <div class="p-top__text"><span class="p-top__sub">Yönetim · {{ $today }}</span><h1 class="p-top__title">Pano</h1></div>
        <div class="p-top__actions">
            @if ($user->managesRequests())
                <a class="p-iconbtn" href="{{ route('panel.requests') }}" aria-label="Talepler">
                    <x-panel.icon name="msg" />
                    @if ($newRequests > 0)<span style="position:absolute;top:-4px;right:-4px;min-width:20px;height:20px;padding:0 5px;border-radius:10px;background:#e0452b;color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;border:2px solid #f4f5f7">{{ $newRequests }}</span>@endif
                </a>
            @endif
            <a class="p-iconbtn" href="{{ route('panel.notifications') }}" aria-label="Bildirimler">
                <x-panel.icon name="bell" />@if ($user->unreadNotifications()->exists())<span class="p-dot"></span>@endif
            </a>
            <a class="p-avatar p-avatar--sun" href="{{ route('panel.account') }}" aria-label="Hesabım">{{ $user->initials }}</a>
        </div>
    </header>

    <div class="p-cols">
        <div>
            @if ($attention->isNotEmpty())
                <section class="p-section" style="padding-top:14px;gap:8px">
                    <h2 class="p-eyebrow" style="margin-bottom:2px">Seni bekleyenler</h2>
                    @foreach ($attention as $item)
                        <a class="p-row" href="{{ $item['url'] }}" @if ($item['tone'] === 'warn') style="border-color:#f2d9a6" @elseif ($item['tone'] === 'danger') style="border-color:#f3c9c3" @endif>
                            <span class="p-num" style="{{ match ($item['tone']) { 'warn' => 'background:#fff1d6;color:#8a4b00', 'danger' => 'background:#fdecea;color:#c0392b', default => '' } }}"><x-panel.icon :name="$item['icon']" /></span>
                            <div class="p-row__main"><span class="p-row__title" style="font-size:14px">{{ $item['title'] }}</span><span class="p-row__meta">{{ $item['sub'] }}</span></div>
                            <x-panel.icon name="chev" :size="18" class="p-muted" />
                        </a>
                    @endforeach
                </section>
            @elseif ($user->seesPassengers())
                <section class="p-section" style="padding-top:14px">
                    <div class="p-note p-note--ok"><x-panel.icon name="check" :size="18" /><span>Bekleyen iş yok: herkes araçlarına yerleşmiş, yeni talep yok.</span></div>
                </section>
            @endif

            @if ($user->seesPassengers())
                <section class="p-section">
                    <div class="p-sechead">
                        <h2>Turlar</h2>
                        @can('create', \App\Models\TourDeparture::class)<a href="{{ route('panel.tours.create') }}">+ Yeni tur</a>@endcan
                    </div>
                    <div class="p-stack">
                        @forelse ($tours as $tour)
                            @include('livewire.panel.partials.tour-row', ['tour' => $tour])
                        @empty
                            <div class="p-empty"><x-panel.icon name="calendar" :size="28" /><strong>Yaklaşan tur yok</strong><p>Yeni bir tur açınca burada doluluğu ve araç durumu görünür.</p>
                                @can('create', \App\Models\TourDeparture::class)<a class="p-btn p-btn--sm" href="{{ route('panel.tours.create') }}"><x-panel.icon name="plus" :size="16" />Yeni tur</a>@endcan
                            </div>
                        @endforelse
                    </div>
                </section>
            @endif
        </div>

        <div>
            <section class="p-section p-grid2" style="padding-top:22px;display:grid">
                @if ($kasa)
                    <a href="{{ route('panel.cash') }}" class="p-card p-card--navy" style="grid-column:span 2;flex-direction:row;justify-content:space-between;align-items:flex-end;gap:12px">
                        <div style="display:flex;flex-direction:column;gap:6px;min-width:0">
                            <span style="font-size:13px;color:rgba(255,255,255,.72);font-weight:600">{{ $kasa['month'] }} · kasada kalan</span>
                            <span style="font-size:34px;font-weight:800;letter-spacing:-.02em;line-height:1">{{ money_label($kasa['net']) }}</span>
                            <span style="font-size:12px;color:#8fe0b3;font-weight:700">Gelir {{ money_label($kasa['income']) }} · Gider {{ money_label($kasa['expense']) }}</span>
                        </div>
                        <span class="p-iconbtn p-iconbtn--glass" style="width:40px;height:40px;border-radius:12px;color:#ffc530"><x-panel.icon name="arrow-r" :size="18" /></span>
                    </a>
                @endif
                @if ($user->seesPassengers())
                    <div class="p-stat"><span class="p-stat__label">Kayıtlı yolcu</span><span class="p-stat__value">{{ $passengers }}</span><span class="p-stat__note">{{ $tours->where('seats_taken', '>', 0)->count() }} turda · {{ $groupsCount }} grup</span></div>
                    <div class="p-stat"><span class="p-stat__label">Boş koltuk</span><span class="p-stat__value">{{ $emptySeats }}</span><span class="p-stat__note">atanan araçlarda</span></div>
                    @if ($waiting > 0)
                        <div class="p-stat" style="grid-column:span 2"><span class="p-stat__label">Araç bekleyen</span><span class="p-stat__value p-warn">{{ $waiting }} <small>yolcu</small></span><span class="p-stat__note">{{ $waitingTours }}</span></div>
                    @endif
                @endif
            </section>

            @if ($activity->isNotEmpty())
                <section class="p-section">
                    <h2 class="p-eyebrow">Son kayıtlar</h2>
                    <div class="p-list">
                        @foreach ($activity as $row)
                            <div class="p-list__row" style="font-size:13px">
                                <span class="p-avatar p-avatar--xs p-avatar--soft">{{ $row['initials'] }}</span>
                                <span style="flex:1;min-width:0;line-height:1.4">{!! $row['html'] !!}</span>
                                <span class="p-small p-muted p-nowrap">{{ $row['at']?->isToday() ? $row['at']->format('H:i') : $row['at']?->diffForHumans(short: true) }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if (! $user->seesPassengers())
                <section class="p-section">
                    <div class="p-stack">
                        @if ($user->managesRequests())
                            <a class="p-row" href="{{ route('panel.requests') }}"><span class="p-num"><x-panel.icon name="msg" /></span><span class="p-row__main"><span class="p-row__title">Talepler</span><span class="p-row__meta">Siteden gelen katılım talepleri</span></span><x-panel.icon name="chev" :size="18" class="p-muted" /></a>
                        @endif
                        @if ($user->managesUsers())
                            <a class="p-row" href="{{ route('panel.staff') }}"><span class="p-num"><x-panel.icon name="user" /></span><span class="p-row__main"><span class="p-row__title">Personel</span><span class="p-row__meta">Ekip ve yetkiler</span></span><x-panel.icon name="chev" :size="18" class="p-muted" /></a>
                        @endif
                        @if ($user->managesSettings())
                            <a class="p-row" href="{{ route('panel.settings') }}"><span class="p-num"><x-panel.icon name="sliders" /></span><span class="p-row__main"><span class="p-row__title">Site ayarları</span><span class="p-row__meta">Ana sayfa, iletişim, biniş noktaları</span></span><x-panel.icon name="chev" :size="18" class="p-muted" /></a>
                        @endif
                    </div>
                </section>
            @endif
        </div>
    </div>
</div>
