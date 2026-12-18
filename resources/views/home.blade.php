@extends('layouts.app')

@use('App\Support\Site\TourCopy')

@section('content')
    @php
        $variants = app(\App\Services\Media\ImageVariants::class);
        $featuredTours = $featuredTours ?? collect();
        // Sabit tur yoksa kartta sıradaki (dolmamış) tur durur, büyük görsel ayarlardakidir.
        $heroCards = $featuredTours->isNotEmpty()
            ? $featuredTours
            : collect([$tours->first(fn ($tour) => ! $tour->is_full) ?? $tours->first()])->filter()->values();
        $cardLabel = $featuredTours->isNotEmpty() ? 'Öne çıkan tur' : 'Sıradaki tur';
        $sliding = $featuredTours->count() > 1;
        $openCount = $tours->reject->is_full->count();
        $months = $tours->map(fn ($tour) => $tour->starts_at?->translatedFormat('F'))->filter()->unique()->values();
        $monthRange = $months->count() > 1 ? $months->first().' – '.$months->last() : $months->first();
        // "Nasıl katılırım?" fotoğraf kutusu: turlardan biri (yoksa hero görseli).
        $howImage = $tours->pluck('image')->filter()->last() ?: setting('hero_image');
    @endphp

    {{-- ================= Hero ================= --}}
    <div class="wrap">
        <section @class(['hero', 'has-slides' => $sliding]) aria-label="Öne çıkan" @if ($sliding) data-hero-slider data-interval="5500" aria-roledescription="carousel" @endif>
            <div class="hero-media">
                {{-- Sabitlenen turların kapakları sırayla kayar; hiç sabit tur yoksa ayarlardaki görsel. --}}
                @forelse ($featuredTours as $tour)
                    <x-bg-picture class="hero-slide{{ $loop->first ? ' is-active' : '' }}" data-hero-slide :path="$tour->image ?: setting('hero_image')" :fallback="asset('images/placeholder.svg')" :mobile="[720, 1000]" :widths="[1000, 1600]" :priority="$loop->first" />
                @empty
                    <x-bg-picture :path="setting('hero_image')" :fallback="asset('images/placeholder.svg')" :mobile="[720, 1000]" :widths="[1000, 1600]" :priority="true" />
                @endforelse
                @if ($sliding)
                    <div class="hero-bars" aria-hidden="true">
                        @foreach ($featuredTours as $tour)
                            <span class="hero-bar" data-hero-bar><i></i></span>
                        @endforeach
                    </div>
                    <div class="hero-arrows">
                        <button type="button" class="hero-arrow" data-hero-prev aria-label="Önceki tur">@include('partials.icon', ['name' => 'chevron-left', 'size' => 20, 'stroke' => 2.2])</button>
                        <button type="button" class="hero-arrow" data-hero-next aria-label="Sonraki tur">@include('partials.icon', ['name' => 'chevron-right', 'size' => 20, 'stroke' => 2.2])</button>
                    </div>
                @endif
                @foreach ($heroCards as $card)
                    <a class="hero-next" href="{{ $card->public_url }}" data-hero-card @if (! $loop->first) hidden @endif>
                        <img src="{{ $variants->url($card->image, 160, 160) ?? $card->image_url }}" alt="" width="60" height="60" loading="lazy" decoding="async">
                        <span class="hero-next-text">
                            <small>{{ $cardLabel }}{{ ($rel = TourCopy::relativeDay($card)) ? ' · '.$rel : '' }}</small>
                            <strong>{{ $card->title }}@if ($card->price_label) · {{ $card->price_label }}@endif</strong>
                        </span>
                        @if ($sliding)
                            <span class="hero-next-count">{{ $loop->iteration }} / {{ $heroCards->count() }}</span>
                        @endif
                        <span class="hero-next-go">@include('partials.icon', ['name' => 'arrow-right', 'size' => 18, 'stroke' => 2.2])</span>
                    </a>
                @endforeach
            </div>
            <div class="hero-copy">
                @include('partials.hero-scene')
                <span class="hero-pill"><span class="dot"></span>{{ $openCount > 0 ? 'Kayıtlar açık · '.$openCount.' tur' : 'Yeni rotalar yakında' }}</span>
                <div class="hero-text">
                    {{-- Telefonda büyük görselin hangi tura ait olduğu: görselle birlikte değişir. --}}
                    @foreach ($featuredTours as $tour)
                        <a class="hero-chip" href="{{ $tour->public_url }}" data-hero-chip @if (! $loop->first) hidden @endif>
                            <small>Öne çıkan</small><span>{{ $tour->title }}@if ($tour->price_label) · {{ $tour->price_label }}@endif</span>@include('partials.icon', ['name' => 'chevron-right', 'size' => 16, 'stroke' => 2.4])
                        </a>
                    @endforeach
                    <span class="eyebrow is-sun">{{ setting('site_tagline', 'Keşfet · Tanış · Yaşa') }}</span>
                    <h1 class="hero-title">
                        {{ setting('hero_title', 'Bu haftanın') }}@if (setting('hero_highlight', 'rotaları.'))<br><em>{{ setting('hero_highlight', 'rotaları.') }}</em>@endif
                    </h1>
                    @if ($subtitle = setting('hero_subtitle', 'Yeni yerler, yeni insanlar, unutulmaz anılar. Yerleşkeden kalkış, öğrenciye uygun fiyat.'))
                        <p class="hero-sub">{{ $subtitle }}</p>
                    @endif
                </div>
                <div class="hero-actions">
                    <a class="btn btn-sun btn-lg hero-cta" href="#turlar">{{ setting('hero_cta_text', 'Turları gör') }}@include('partials.icon', ['name' => 'arrow-down', 'size' => 18, 'stroke' => 2.2])</a>
                    @if (whatsapp_number())
                        <a class="btn btn-glass btn-lg hero-wa" href="{{ whatsapp_url() }}" target="_blank" rel="noopener" aria-label="WhatsApp ile yaz">@include('partials.icon', ['name' => 'whatsapp', 'size' => 22])<span>WhatsApp</span></a>
                    @endif
                </div>
            </div>
        </section>

        {{-- ================= Kısa bilgiler ================= --}}
        <section class="facts" aria-label="Kısaca">
            @foreach ($facts as $fact)
                <div class="fact">
                    @include('partials.icon', ['name' => $fact['icon']])
                    <span>{{ $fact['text'] }}</span>
                </div>
            @endforeach
        </section>

        {{-- ================= Turlar ================= --}}
        <section class="section tours-section" id="turlar">
            <div class="section-head">
                <div>
                    <span class="eyebrow">YAKLAŞAN TURLAR</span>
                    <h2>{{ setting('tours_title', 'Takvimde ne var?') }}</h2>
                </div>
                @if ($tours->isNotEmpty())
                    <span class="section-count"><span class="only-desktop">{{ $monthRange }} · </span>{{ $tours->count() }} tur</span>
                @endif
            </div>

            @if ($tours->isNotEmpty())
                <div class="tour-list">
                    @foreach ($tours as $tour)
                        @include('partials.tour-card', ['tour' => $tour, 'featured' => $loop->first])
                    @endforeach
                </div>
            @else
                <div class="empty-card">
                    @include('partials.icon', ['name' => 'compass', 'size' => 32])
                    <p>{{ setting('tours_empty_text', 'Yeni rotalar çok yakında. Instagram\'dan takipte kal!') }}</p>
                    @if (instagram_url())
                        <a class="btn btn-sun" href="{{ instagram_url() }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => 'instagram'])Takip et · {{ instagram_handle() }}</a>
                    @endif
                </div>
            @endif
        </section>

        {{-- ================= Nasıl katılırım (bento: adımlar + neden Geziyor) ================= --}}
        <section class="section" id="nasil" aria-labelledby="nasil-title">
            <div class="bento">
                <div class="bento-hero">
                    @include('partials.bento-road')
                    <div class="bento-head">
                        <span class="eyebrow is-sun">3 ADIMDA</span>
                        <h2 id="nasil-title">Nasıl katılırım?</h2>
                    </div>
                    <a class="btn btn-sun btn-lg" href="{{ route('join') }}">Hemen kaydol @include('partials.icon', ['name' => 'arrow-right', 'size' => 18, 'stroke' => 2.2])</a>
                </div>

                @foreach ($steps as $step)
                    <div class="bento-step{{ $loop->first ? ' is-sun' : '' }}">
                        <span class="bento-no" aria-hidden="true">{{ $loop->iteration }}</span>
                        <span class="bento-text"><strong><span class="visually-hidden">{{ $loop->iteration }}. adım: </span>{{ $step['title'] }}</strong><span>{{ $step['text'] }}</span></span>
                    </div>
                @endforeach

                <div class="bento-photo">
                    <x-bg-picture :path="$howImage" :fallback="asset('images/placeholder.svg')" :mobile="[400, 440]" :widths="[640]" />
                    @if ($facts[0]['text'] ?? null)
                        <span class="bento-chip">@include('partials.icon', ['name' => $facts[0]['icon'], 'size' => 15, 'stroke' => 2])<span>{{ $facts[0]['text'] }}</span></span>
                    @endif
                </div>

                @foreach ($features as $feature)
                    <div class="bento-feature">
                        <span class="bento-icon tone-{{ $feature['tone'] }}">@include('partials.icon', ['name' => $feature['icon']])</span>
                        <span class="bento-text"><strong>{{ $feature['title'] }}</strong><span>{{ $feature['text'] }}</span></span>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- ================= Instagram ================= --}}
        @if (instagram_url())
            <section class="section">
                <a class="insta-card" href="{{ instagram_url() }}" target="_blank" rel="noopener">
                    <div class="insta-head">
                        <span class="insta-icon">@include('partials.icon', ['name' => 'instagram', 'size' => 22])</span>
                        <span class="insta-text">
                            <strong>{{ instagram_handle() }}</strong>
                            <small class="only-mobile">Gezilerden kareler</small>
                            <small class="only-desktop">Gezilerden kareler, duyurular ve son dakika yerler.</small>
                        </span>
                        <span class="insta-follow"><span class="only-mobile">Takip et</span><span class="only-desktop">Instagram'da takip et</span></span>
                    </div>
                    @if ($instagramPhotos->isNotEmpty())
                        <div class="insta-grid">
                            @foreach ($instagramPhotos as $photo)
                                <img src="{{ $variants->url($photo, 320, 320) ?? media_url($photo) }}" alt="" width="320" height="320" loading="lazy" decoding="async">
                            @endforeach
                        </div>
                    @endif
                </a>
            </section>
        @endif
    </div>
@endsection
