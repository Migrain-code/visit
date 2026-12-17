@php
    $name = site_name();
    // "RTEÜ Geziyor" → küçük "RTEÜ" + büyük "GEZİYOR".
    $words = preg_split('/\s+/u', trim($name)) ?: [$name];
    $accentWord = count($words) > 1 ? array_pop($words) : null;
    $baseWord = implode(' ', $words);
    $home = route('home');
@endphp
<header class="site-header" id="siteHeader">
    <div class="wrap header-bar">
        <a class="brand" href="{{ $home }}" aria-label="{{ $name }} ana sayfa">
            @if (setting('logo'))
                <img class="brand-logo" src="{{ media_url(setting('logo')) }}" alt="{{ $name }}" width="180" height="56">
            @else
                <img class="brand-mark" src="{{ versioned_asset('images/brand/logo-mark.svg') }}" alt="" width="36" height="36">
                <span class="brand-text">
                    @if ($accentWord)
                        <span class="brand-top">{{ \App\Support\TurkishText::upper($baseWord) }}</span>
                        <span class="brand-name">{{ \App\Support\TurkishText::upper($accentWord) }}</span>
                    @else
                        <span class="brand-name">{{ \App\Support\TurkishText::upper($baseWord) }}</span>
                    @endif
                </span>
            @endif
        </a>

        <nav class="main-nav" aria-label="Ana menü">
            <a href="{{ $home }}#turlar">Turlar</a>
            <a href="{{ $home }}#nasil">Nasıl katılırım</a>
            <a class="{{ request()->routeIs('jobs.*') ? 'is-active' : '' }}" href="{{ route('jobs.create') }}">Ekibe katıl</a>
            @if (phone_login_enabled())
                <a class="{{ request()->routeIs('trip.*') ? 'is-active' : '' }}" href="{{ route('trip.index') }}">Yolculuğum</a>
            @endif
            <a class="nav-cta" href="{{ route('contact') }}">İletişim</a>
        </nav>

        <div class="header-actions">
            @if (instagram_url())
                <a class="icon-btn" href="{{ instagram_url() }}" target="_blank" rel="noopener" aria-label="Instagram">@include('partials.icon', ['name' => 'instagram'])</a>
            @endif
            <button class="icon-btn is-dark" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileNav" aria-controls="mobileNav" aria-label="Menüyü aç">
                @include('partials.icon', ['name' => 'menu', 'stroke' => 2])
            </button>
        </div>
    </div>
</header>

@include('partials.mobile-nav')
