<div>
    <header class="p-top">
        <div class="p-top__text"><span class="p-top__sub">{{ auth()->user()->name }}</span><h1 class="p-top__title">Daha fazla</h1></div>
        <a class="p-iconbtn" href="{{ route('panel.account') }}" aria-label="Hesabım"><x-panel.icon name="user" /></a>
    </header>

    <div class="p-cols">
        <div>
            <section class="p-section" style="padding-top:8px">
                <div class="p-grid2 p-grid2--tight">
                    @foreach ($shortcuts as [$label, $icon, $url, $badge, $tone])
                        <a class="p-shortcut" href="{{ $url }}">
                            <span @class(['p-shortcut__icon', 'is-info' => $tone === 'info' && $badge > 0])><x-panel.icon :name="$icon" :size="18" /></span>
                            <span class="p-shortcut__label">{{ $label }}</span>
                            @if ($badge > 0)<span class="p-shortcut__badge">{{ $badge }}</span>@endif
                        </a>
                    @endforeach
                </div>
            </section>

            @if ($team->isNotEmpty())
                <section class="p-section">
                    <div class="p-sechead"><h2>Ekip</h2><a class="p-link" href="{{ route('panel.staff.create') }}">+ Personel ekle</a></div>
                    <div class="p-list">
                        @foreach ($team as $member)
                            <a class="p-list__row" href="{{ route('panel.staff.edit', $member) }}">
                                <span @class(['p-avatar p-avatar--sm', 'p-avatar--soft' => ! $member->isSuperAdmin()])>{{ $member->initials }}</span>
                                <span style="flex:1;min-width:0;display:flex;flex-direction:column;gap:2px">
                                    <span class="p-row__title">{{ $member->name }}@if ($member->is(auth()->user())) <span class="p-muted" style="font-weight:600">(sen)</span>@endif</span>
                                    <span class="p-row__meta">{{ $roleLabel($member) }}</span>
                                </span>
                                <x-panel.icon name="chev" :size="18" class="p-muted" />
                            </a>
                        @endforeach
                        @if ($teamCount > $team->count())
                            <a class="p-list__row p-link" href="{{ route('panel.staff') }}" style="justify-content:center">Tüm ekip ({{ $teamCount }})</a>
                        @endif
                    </div>
                </section>
            @endif
        </div>

        <div>
            <section class="p-section" style="padding-top:8px">
                @include('livewire.panel.partials.device-cards')
                <a class="p-row" href="{{ route('panel.account') }}"><span class="p-num p-num--sm p-num--soft"><x-panel.icon name="user" :size="16" /></span><span class="p-row__main"><span class="p-row__title">Hesabım</span><span class="p-row__meta">Parola, bildirim türleri, cihazlar</span></span><x-panel.icon name="chev" :size="18" /></a>
                @if (auth()->user()->managesSettings())
                    <a class="p-row" href="{{ route('panel.system') }}"><span class="p-num p-num--sm p-num--soft"><x-panel.icon name="settings" :size="16" /></span><span class="p-row__main"><span class="p-row__title">Sistem komutları</span><span class="p-row__meta">Önbellek, bakım, otomatik görevler</span></span><x-panel.icon name="chev" :size="18" /></a>
                @endif
                <button type="button" class="p-btn p-btn--danger p-btn--block p-btn--md" data-logout><x-panel.icon name="logout" :size="18" />Çıkış yap</button>
            </section>
        </div>
    </div>
</div>
