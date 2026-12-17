@extends('layouts.app')

@section('content')
    <div class="wrap narrow">
        <section class="page-head">
            <span class="eyebrow">BİZE ULAŞ</span>
            <h1>İletişim</h1>
            <p>Turlara katılmak, bilgi almak ya da soru sormak için yaz. Aynı gün içinde dönüş yapıyoruz.</p>
        </section>

        @if (site_phone() || whatsapp_number() || instagram_url() || setting('email'))
            <section class="channel-grid" aria-label="Doğrudan ulaşın">
                @if (site_phone())
                    <a class="channel" href="{{ phone_href() }}">
                        <span class="channel-icon">@include('partials.icon', ['name' => 'phone'])</span>
                        <span class="channel-text"><strong>Ara</strong><small>{{ site_phone() }}</small></span>
                    </a>
                @endif
                @if (whatsapp_number())
                    <a class="channel" href="{{ whatsapp_url() }}" target="_blank" rel="noopener">
                        <span class="channel-icon is-green">@include('partials.icon', ['name' => 'whatsapp'])</span>
                        <span class="channel-text"><strong>WhatsApp</strong><small>Hemen yaz</small></span>
                    </a>
                @endif
                @if (instagram_url())
                    <a class="channel" href="{{ instagram_url() }}" target="_blank" rel="noopener">
                        <span class="channel-icon is-dark">@include('partials.icon', ['name' => 'instagram'])</span>
                        <span class="channel-text"><strong>Instagram</strong><small>{{ instagram_handle() }}</small></span>
                    </a>
                @endif
                @if (setting('email'))
                    <a class="channel" href="mailto:{{ setting('email') }}">
                        <span class="channel-icon is-sky">@include('partials.icon', ['name' => 'mail'])</span>
                        <span class="channel-text"><strong>E-posta</strong><!--email_off--><small>{{ setting('email') }}</small><!--/email_off--></span>
                    </a>
                @endif
            </section>
        @endif

        <a class="row-card join-hint" href="{{ route('join', array_filter(['tur' => $selectedTour?->id])) }}">
            <span class="row-icon is-sun">@include('partials.icon', ['name' => 'users', 'size' => 22])</span>
            <span class="row-text"><strong>Arkadaşlarınla mı geliyorsun?</strong><small>Katılım formunda hepinizi tek seferde kaydet; aynı araçta oturursunuz.</small></span>
            @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2, 'class' => 'row-chevron'])
        </a>

        <section class="form-section">
            <h2 class="form-title is-lg">Bize yaz</h2>
            @include('partials.contact-form', ['selectedTour' => $selectedTour ?? null])
        </section>

        @php $mapSrc = \App\Support\Maps\MapLocation::embedFor(setting('map_embed'), null); @endphp
        @if (setting('address') || $mapSrc)
            <section class="form-section">
                <h2 class="form-title">Neredeyiz?</h2>
                @if (setting('address'))
                    <p class="form-lead">{{ setting('address') }}</p>
                @endif
                @if ($mapSrc)
                    {{-- Ham HTML basılmaz: yalnız Google yerleştirme adresi alınır. --}}
                    <div class="map-embed"><iframe src="{{ $mapSrc }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Harita" allowfullscreen></iframe></div>
                @endif
            </section>
        @endif
    </div>
@endsection
