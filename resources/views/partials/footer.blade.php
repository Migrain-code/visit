@php
    $phone = site_phone();
    $email = setting('email');
@endphp
<footer class="site-footer">
    <div class="wrap footer-grid">
        <div class="footer-about">
            <a class="footer-brand" href="{{ route('home') }}">
                <img src="{{ versioned_asset('images/brand/logo-mark.svg') }}" alt="" width="32" height="32" loading="lazy">
                <span>{{ site_name() }}</span>
            </a>
            <p>{{ setting('footer_text', 'Recep Tayyip Erdoğan Üniversitesi öğrencilerinin gezi topluluğu. Her hafta sonu yeni bir rota.') }}</p>
        </div>

        <nav class="link-list footer-links" aria-label="Alt menü">
            <a href="{{ route('contact') }}">İletişim @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2])</a>
            <a href="{{ route('jobs.create') }}">Ekibe katıl (iş başvurusu) @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2])</a>
            <a href="{{ route('join') }}">Katılım formu @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2])</a>
            @if (phone_login_enabled())
                <a href="{{ route('trip.index') }}">Yolculuğum @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2])</a>
            @endif
        </nav>

        @if ($phone || whatsapp_number() || $email || setting('address'))
            <ul class="footer-contact">
                @if ($phone)
                    <li>@include('partials.icon', ['name' => 'phone', 'size' => 18])<a href="{{ phone_href() }}">{{ $phone }}</a></li>
                @endif
                @if (whatsapp_number())
                    <li>@include('partials.icon', ['name' => 'whatsapp', 'size' => 18])<a href="{{ whatsapp_url() }}" target="_blank" rel="noopener">WhatsApp'tan yaz</a></li>
                @endif
                @if ($email)
                    <li>@include('partials.icon', ['name' => 'mail', 'size' => 18])<!--email_off--><a href="mailto:{{ $email }}">{{ $email }}</a><!--/email_off--></li>
                @endif
                @if (setting('address'))
                    <li>@include('partials.icon', ['name' => 'pin', 'size' => 18])<span>{{ setting('address') }}</span></li>
                @endif
            </ul>
        @endif
    </div>
    <div class="wrap footer-bottom">
        <span>© {{ date('Y') }} {{ site_name() }}<span class="only-desktop-inline"> · {{ setting('footer_short', 'Recep Tayyip Erdoğan Üniversitesi öğrenci gezi topluluğu') }}</span></span>
        <span class="only-mobile">Formlarla paylaştığın bilgiler yalnız sana dönüş yapmak için kullanılır.</span>
        <nav class="footer-nav only-desktop" aria-label="Alt bağlantılar">
            <a href="{{ route('contact') }}">İletişim</a>
            <a href="{{ route('jobs.create') }}">Ekibe katıl</a>
            <a href="{{ route('join') }}">Katılım formu</a>
            @if (phone_login_enabled())
                <a href="{{ route('trip.index') }}">Yolculuğum</a>
                <a href="{{ route('driver.index') }}">Şoför girişi</a>
            @endif
        </nav>
    </div>
</footer>
