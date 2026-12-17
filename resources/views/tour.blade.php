@extends('layouts.app')

@use('App\Support\Site\TourCopy')

@php
    $variants = app(\App\Services\Media\ImageVariants::class);
    $relative = TourCopy::relativeDay($tour);
    $seats = TourCopy::seats($tour);
    $fill = TourCopy::fill($tour);
    $included = array_values(array_filter((array) $tour->included, 'filled'));
    $excluded = array_values(array_filter((array) $tour->excluded, 'filled'));
    $program = $tour->program_items;
    $joinUrl = route('join', ['tur' => $tour->id]);
    $ctaLabel = $tour->is_full ? 'Bekleme listesine yaz' : 'Katılmak istiyorum';
    $heroImage = $variants->url($tour->image, 1200, 900) ?? $tour->image_url;
    $mobileImage = $variants->url($tour->image, 780, 760) ?? $heroImage;
    // Kapak + galeri: birden çok görsel varsa üstte kayan görseller (kaydır, ok, nokta).
    $slides = collect($tour->slides)->map(fn (string $path) => [
        'desktop' => $variants->url($path, 1200, 900) ?? media_url($path),
        'mobile' => $variants->url($path, 780, 760) ?? ($variants->url($path, 1200, 900) ?? media_url($path)),
    ])->filter(fn ($slide) => filled($slide['desktop']))->values();
    $alt = $tour->image_alt ?: $tour->title;
@endphp

@push('head')
    <script type="application/ld+json">{!! json_encode(array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'TouristTrip',
        'name' => $tour->title,
        'description' => $tour->short_description,
        'image' => $tour->image_url,
        'url' => $tour->public_url,
        'provider' => ['@type' => 'Organization', 'name' => site_name(), 'url' => url('/')],
        'offers' => $tour->price !== null ? [
            '@type' => 'Offer',
            'price' => (float) $tour->price,
            'priceCurrency' => 'TRY',
            'availability' => $tour->is_full ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
            'url' => $joinUrl,
        ] : null,
    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

@section('content')
    <article class="tour-page">
        {{-- Görsel: telefonda tam genişlik, geri ve paylaş düğmeleri üstünde --}}
        <div class="tour-hero" @if ($slides->count() > 1) data-slider @endif>
            @if ($slides->count() > 1)
                <div class="tour-slides" data-slider-track tabindex="0" role="region" aria-roledescription="carousel" aria-label="{{ $tour->title }} görselleri">
                    @foreach ($slides as $i => $slide)
                        <figure class="tour-slide" role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} / {{ $slides->count() }}">
                            <picture>
                                <source media="(max-width: 767.98px)" srcset="{{ $slide['mobile'] }}">
                                <img src="{{ $slide['desktop'] }}" alt="{{ $i === 0 ? $alt : $alt.' · '.($i + 1) }}" width="1200" height="900" decoding="async" @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif>
                            </picture>
                        </figure>
                    @endforeach
                </div>
                <button class="tour-slide-nav is-prev" type="button" data-slider-prev aria-label="Önceki görsel">@include('partials.icon', ['name' => 'chevron-left', 'stroke' => 2.2])</button>
                <button class="tour-slide-nav is-next" type="button" data-slider-next aria-label="Sonraki görsel">@include('partials.icon', ['name' => 'chevron-right', 'stroke' => 2.2])</button>
                @if ($slides->count() <= 12)
                    <div class="tour-dots" data-slider-dots>
                        @foreach ($slides as $i => $slide)
                            <button type="button" aria-label="{{ $i + 1 }}. görsel" aria-current="{{ $i === 0 ? 'true' : 'false' }}"></button>
                        @endforeach
                    </div>
                @endif
                <span class="tour-count" data-slider-count aria-hidden="true">1 / {{ $slides->count() }}</span>
            @else
                <picture>
                    <source media="(max-width: 767.98px)" srcset="{{ $mobileImage }}">
                    <img src="{{ $heroImage }}" alt="{{ $alt }}" width="1200" height="900" fetchpriority="high" decoding="async">
                </picture>
            @endif
            <div class="tour-hero-shade"></div>
            <div class="tour-hero-bar">
                <a class="icon-btn is-glass" href="{{ route('home') }}#turlar" data-back aria-label="Geri">@include('partials.icon', ['name' => 'arrow-left', 'stroke' => 2])</a>
                <button class="icon-btn is-glass" type="button" data-share data-share-title="{{ $tour->title }}" data-share-url="{{ $tour->public_url }}" aria-label="Paylaş">@include('partials.icon', ['name' => 'share', 'stroke' => 2])</button>
            </div>
        </div>

        <div class="wrap tour-layout">
            <div class="tour-main">
                {{-- Başlık kartı --}}
                <section class="tour-sheet">
                    <div class="chips">
                        @if ($tour->is_full)
                            <span class="chip is-dark">Doldu</span>
                        @elseif ($relative)
                            <span class="chip is-sun">{{ $relative }}</span>
                        @endif
                        @if ($tour->badge)
                            <span class="chip">{{ $tour->badge }}</span>
                        @endif
                        <span class="chip">{{ $tour->duration_label }}</span>
                    </div>
                    <div class="tour-titles">
                        <h1>{{ $tour->title }}</h1>
                        @if ($tour->short_description)
                            <p class="lead">{{ $tour->short_description }}</p>
                        @endif
                    </div>

                    <div class="info-grid">
                        <div class="info-tile">
                            @include('partials.icon', ['name' => 'calendar'])
                            <span><small>Tarih</small><strong>{{ TourCopy::dateTile($tour) }}</strong></span>
                        </div>
                        <div class="info-tile">
                            @include('partials.icon', ['name' => 'clock'])
                            <span><small>Kalkış</small><strong>{{ $tour->starts_at->format('H:i') }}</strong></span>
                        </div>
                        <div class="info-tile">
                            @include('partials.icon', ['name' => 'pulse'])
                            <span><small>Süre</small><strong>{{ $tour->duration_label }}</strong></span>
                        </div>
                        @if (filled($tour->requirements))
                            <div class="info-tile">
                                @include('partials.icon', ['name' => 'doc'])
                                <span><small>Gerekli</small><strong>{{ $tour->requirements }}</strong></span>
                            </div>
                        @endif
                    </div>

                    <div class="seat-card">
                        <div class="seat-row">
                            <strong class="tone-{{ $seats['tone'] }}">{{ $seats['label'] }}</strong>
                            @if ($fill)
                                <span>{{ $fill }}</span>
                            @endif
                        </div>
                        @if ($fill)
                            <div class="bar is-lg"><span style="width: {{ $tour->fill_percent }}%"></span></div>
                        @endif
                        <small>Arkadaşlarınla tek formda kaydolursan aynı araçta oturursunuz.</small>
                    </div>
                </section>

                @if ($program !== [])
                    <section class="tour-section" data-section="program">
                        <h2>Program</h2>
                        <div class="list-card program">
                            @foreach ($program as $item)
                                <div class="program-row">
                                    <span class="program-time">{{ $item['time'] ?: '—' }}</span>
                                    <span class="program-text"><strong>{{ $item['title'] }}</strong>@if ($item['text'])<small>{{ $item['text'] }}</small>@endif</span>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if ($included !== [] || $excluded !== [])
                    <section class="tour-section" data-section="included">
                        <h2>Fiyata dahil</h2>
                        <ul class="incl-list">
                            @foreach ($included as $item)
                                <li><span class="incl-icon is-yes">@include('partials.icon', ['name' => 'check', 'size' => 16, 'stroke' => 2.4])</span>{{ $item }}</li>
                            @endforeach
                            @foreach ($excluded as $item)
                                <li class="is-no"><span class="incl-icon is-no">@include('partials.icon', ['name' => 'close', 'size' => 16, 'stroke' => 2.4])</span>{{ $item }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if (filled(strip_tags((string) $tour->description)))
                    <section class="tour-section">
                        <h2>Tur hakkında</h2>
                        <div class="prose-card content-prose">{!! $tour->description !!}</div>
                    </section>
                @endif

                @php $points = $tour->meeting_point_list; @endphp
                @if ($points !== [])
                    <section class="tour-section" data-section="meeting">
                        <h2>{{ count($points) > 1 ? 'Buluşma noktaları' : 'Buluşma noktası' }}</h2>
                        <div class="meet-list">
                            @foreach ($points as $point)
                                @php $time = $point['time'] ?? ($loop->first ? $tour->starts_at->format('H:i') : null); @endphp
                                <div class="meet-card">
                                    @if ($point['embed'])
                                        <div class="meet-map has-embed"><iframe src="{{ $point['embed'] }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="{{ $point['name'] }} haritası" allowfullscreen></iframe></div>
                                    @elseif ($loop->first)
                                        <div class="meet-map" aria-hidden="true"><span class="meet-pin">@include('partials.icon', ['name' => 'pin', 'size' => 22, 'stroke' => 2])</span></div>
                                    @endif
                                    <div class="meet-body">
                                        @if (! $point['embed'] && ! $loop->first)
                                            <span class="meet-dot">@include('partials.icon', ['name' => 'pin', 'size' => 18, 'stroke' => 2])</span>
                                        @endif
                                        <span class="meet-text"><strong>{{ $point['name'] }}</strong><small>{{ $time ? ($point['time'] ? 'Alınış '.$time : 'Kalkış '.$time).' · 15 dk önce orada ol' : 'Saat kayıt sırasında bildirilir' }}</small></span>
                                        @if ($point['directions'])
                                            <a class="btn btn-soft btn-sm" href="{{ $point['directions'] }}" target="_blank" rel="noopener">Yol tarifi</a>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if (whatsapp_number())
                    <section class="tour-section">
                        <a class="row-card" href="{{ whatsapp_url($tour->title) }}" target="_blank" rel="noopener">
                            <span class="row-icon is-green">@include('partials.icon', ['name' => 'chat', 'size' => 22])</span>
                            <span class="row-text"><strong>Sorun mu var?</strong><small>WhatsApp'tan yaz, hemen dönelim</small></span>
                            @include('partials.icon', ['name' => 'chevron-right', 'size' => 18, 'stroke' => 2, 'class' => 'row-chevron'])
                        </a>
                    </section>
                @endif
            </div>

            {{-- Masaüstü: sağda yapışkan kayıt kartı --}}
            <aside class="tour-aside" aria-label="Kayıt">
                <div class="book-card">
                    @if ($tour->price_label)
                        <div class="book-price"><strong>{{ $tour->price_label }}</strong><small>kişi başı</small></div>
                    @endif
                    <div class="seat-row">
                        <strong class="tone-{{ $seats['tone'] }}">{{ $seats['label'] }}</strong>
                        @if ($fill)
                            <span>{{ $fill }}</span>
                        @endif
                    </div>
                    @if ($fill)
                        <div class="bar is-lg"><span style="width: {{ $tour->fill_percent }}%"></span></div>
                    @endif
                    <a class="btn btn-navy btn-lg btn-block" href="{{ $joinUrl }}">{{ $ctaLabel }}<span class="sun-icon">@include('partials.icon', ['name' => 'arrow-right', 'size' => 18, 'stroke' => 2.2])</span></a>
                    @if (whatsapp_number())
                        <a class="btn btn-light btn-block" href="{{ whatsapp_url($tour->title) }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => 'whatsapp'])WhatsApp'tan sor</a>
                    @endif
                    <small class="book-note">Kayıt koltuk ayırmaz; seni arayıp kesinleştiririz.</small>
                </div>
            </aside>
        </div>

        {{-- Telefon: yapışkan alt çubuk --}}
        <div class="sticky-bar tour-bar">
            <div class="sticky-bar-inner">
                @if ($tour->price_label)
                    <div class="sticky-sum"><strong>{{ $tour->price_label }}</strong><small>kişi başı</small></div>
                @endif
                <a class="btn btn-navy btn-lg" href="{{ $joinUrl }}">{{ $ctaLabel }}<span class="sun-icon">@include('partials.icon', ['name' => 'arrow-right', 'size' => 18, 'stroke' => 2.2])</span></a>
            </div>
        </div>
    </article>

    <div class="toast-msg" role="status" aria-live="polite" data-toast hidden></div>
@endsection
