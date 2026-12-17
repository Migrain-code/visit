@php
    /** @var \App\Models\User|null $panelUser */
    $panelUser = auth()->user();
    // Veritabanı güncellenmeyi beklerken menü ve sayaçlar yeni tabloları sorgulamaz (Sistem komutları açılabilsin).
    $menuReady = $panelUser && ! \App\Support\Console\DatabaseState::pending();
    $tabs = $menuReady ? \App\Support\Panel\Navigation::tabs($panelUser) : [];
    $sidebar = $menuReady ? \App\Support\Panel\Navigation::sidebar($panelUser) : [];
    $unread = $menuReady ? $panelUser->unreadNotifications()->count() : 0;
    $flashToast = session('toast');
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Panel · '.site_name() }}</title>
    <meta name="theme-color" content="#0d2544">
    <link rel="manifest" href="{{ route('panel.manifest') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Geziyor Panel">
    <link rel="icon" href="{{ versioned_asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ versioned_asset('images/brand/logo-mark.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ versioned_asset('apple-touch-icon.png') }}">
    @if (\App\Support\Notifications\Notify::pushConfigured())
        <meta name="vapid-public-key" content="{{ config('webpush.vapid.public_key') }}">
    @endif
    @vite(['resources/scss/panel.scss', 'resources/js/panel.js'])
</head>
<body class="p-body {{ ($hideTabs ?? false) ? 'has-sticky' : 'has-tabs' }}"
      data-push-subscribe="{{ route('panel.push.subscribe') }}"
      data-push-test="{{ route('panel.push.test') }}">
<a class="p-skip" href="#p-main">İçeriğe geç</a>

<div @class(['p-app', 'has-side' => $panelUser, 'is-guest' => ! $panelUser])>
    @if ($panelUser)
        <aside class="p-side" aria-label="Panel menüsü">
            <a class="p-side__brand" href="{{ route('panel.home') }}">
                <x-panel.logo :size="36" />
                <span><strong>RTEÜ <em>GEZİYOR</em></strong><small>Panel</small></span>
            </a>

            @if ($menuReady && $panelUser->registersGroups())
                <a class="p-btn p-btn--sun p-side__cta" href="{{ route('panel.groups.create') }}"><x-panel.icon name="plus" :size="18" />Yolcu ekle</a>
            @endif

            <nav class="p-side__nav">
                @foreach ($sidebar as $section => $items)
                    <span class="p-side__label">{{ $section }}</span>
                    @foreach ($items as $item)
                        <a href="{{ route($item['route']) }}" @class(['p-side__link', 'is-active' => request()->routeIs(...$item['active'])])>
                            <x-panel.icon :name="$item['icon']" :size="19" />{{ $item['label'] }}
                        </a>
                    @endforeach
                @endforeach
            </nav>

            <div class="p-side__foot">
                <a class="p-side__me" href="{{ route('panel.account') }}">
                    <span class="p-avatar p-avatar--sm">{{ $panelUser->initials }}</span>
                    <span><strong>{{ $panelUser->name }}</strong><small>{{ $panelUser->role_label }}</small></span>
                </a>
                <a class="p-iconbtn" href="{{ route('panel.notifications') }}" aria-label="Bildirimler">
                    <x-panel.icon name="bell" />@if ($unread > 0)<span class="p-dot"></span>@endif
                </a>
            </div>
        </aside>
    @endif

    <main id="p-main" class="p-main">
        {{ $slot }}
    </main>
</div>

@if ($panelUser && ! ($hideTabs ?? false) && $tabs !== [])
    <nav class="p-tabs" aria-label="Ana menü" style="--tabs: {{ count($tabs) }}">
        @foreach ($tabs as $tab)
            @if ($tab['plus'] ?? false)
                <a class="p-tab p-tab--plus" href="{{ route($tab['route']) }}" aria-label="{{ $tab['label'] }}"><span><x-panel.icon name="plus" :size="24" /></span></a>
            @else
                <a @class(['p-tab', 'is-active' => $tab['is_active'] ?? false]) href="{{ route($tab['route']) }}" @if ($tab['is_active'] ?? false) aria-current="page" @endif>
                    <x-panel.icon :name="$tab['icon']" :size="22" :stroke="($tab['is_active'] ?? false) ? 2 : 1.8" />{{ $tab['label'] }}
                </a>
            @endif
        @endforeach
    </nav>
@endif

{{-- Kısa bildirimler: Livewire "toast" olayı ya da yönlendirme sonrası oturum mesajı. --}}
<div class="p-toasts" aria-live="polite"
     x-data="{ items: [], push(e) { const id = Date.now() + Math.random(); this.items.push({ id, message: e.message, type: e.type || 'ok' }); setTimeout(() => this.items = this.items.filter(i => i.id !== id), e.type === 'error' ? 6000 : 3500); } }"
     x-init="@if ($flashToast) push(@js($flashToast)) @endif"
     x-on:toast.window="push($event.detail)">
    <template x-for="item in items" :key="item.id">
        <div class="p-toast" :class="'p-toast--' + item.type" x-text="item.message" x-transition.opacity></div>
    </template>
</div>

@if ($panelUser)
    <form id="p-logout" method="POST" action="{{ route('panel.logout') }}" class="p-hidden">
        @csrf
        <input type="hidden" name="push_endpoint" value="">
    </form>
@endif
</body>
</html>
