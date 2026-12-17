@php $home = route('home'); @endphp
<div class="offcanvas offcanvas-end mobile-nav" tabindex="-1" id="mobileNav" aria-labelledby="mobileNavLabel">
    <div class="mnav-head">
        <span class="mnav-title" id="mobileNavLabel">Menü</span>
        <button type="button" class="icon-btn" data-bs-dismiss="offcanvas" aria-label="Menüyü kapat">@include('partials.icon', ['name' => 'close', 'stroke' => 2.2])</button>
    </div>
    <div class="mnav-body">
        <nav class="link-list" aria-label="Mobil menü">
            <a href="{{ $home }}">Ana sayfa @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2])</a>
            <a href="{{ $home }}#turlar" data-bs-dismiss="offcanvas">Yaklaşan turlar @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2])</a>
            <a href="{{ $home }}#nasil" data-bs-dismiss="offcanvas">Nasıl katılırım? @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2])</a>
            <a href="{{ route('join') }}">Katılım formu @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2])</a>
            @if (phone_login_enabled())
                <a href="{{ route('trip.index') }}">Yolculuğum (aracım nerede?) @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2])</a>
            @endif
            <a href="{{ route('contact') }}">İletişim @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2])</a>
            <a href="{{ route('jobs.create') }}">Ekibe katıl (iş başvurusu) @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2])</a>
        </nav>

        <div class="mnav-actions">
            @if (whatsapp_number())
                <a class="btn btn-sun btn-block" href="{{ whatsapp_url() }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => 'whatsapp'])WhatsApp'tan yaz</a>
            @endif
            @if (site_phone())
                <a class="btn btn-light btn-block" href="{{ phone_href() }}">@include('partials.icon', ['name' => 'phone'])Ara · {{ site_phone() }}</a>
            @endif
            @if (instagram_url())
                <a class="btn btn-light btn-block" href="{{ instagram_url() }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => 'instagram'])Instagram · {{ instagram_handle() }}</a>
            @endif
        </div>

        {{-- Uygulama olarak yükle: tarayıcı destekliyorsa görünür (resources/js/app.js → installPrompt). --}}
        <div class="install-card" data-install hidden>
            <span class="install-icon"><img src="{{ asset('images/brand/icon-192.png') }}" alt="" width="40" height="40" loading="lazy"></span>
            <span class="install-text">
                <strong>Telefonuna ekle</strong>
                <small data-install-hint>Turları tek dokunuşla aç.</small>
            </span>
            <button type="button" class="btn btn-navy btn-sm" data-install-button>Yükle</button>
        </div>
    </div>
</div>
