{{--
    Ana sayfadaki tur kartı. TEK işaretleme, üç görünüm (CSS):
      - telefonda ilk tur büyük "öne çıkan" kart, diğerleri küçük görselli satır,
      - tablet/masaüstünde hepsi aynı ızgara kartı.
    Dolu tur tıklanmaz ve soluk görünür.
--}}
@use('App\Support\Site\TourCopy')
@php
    $variants = app(\App\Services\Media\ImageVariants::class);
    $featured = $featured ?? false;
    $relative = TourCopy::relativeDay($tour);
    $seats = TourCopy::seats($tour);
    $fill = TourCopy::fill($tour);
    $chip = $tour->is_full ? 'Doldu' : ($relative ?? ($tour->badge === 'Yeni' ? 'Yeni' : null));
    $tag = $tour->is_full ? 'div' : 'a';
@endphp
<article class="tour-card{{ $featured ? ' is-featured' : '' }}{{ $tour->is_full ? ' is-full' : '' }}">
    <{{ $tag }} class="tc-inner" @if (! $tour->is_full) href="{{ $tour->public_url }}" @endif>
        <div class="tc-media">
            <img src="{{ $variants->url($tour->image, 640, 480) ?? $tour->image_url }}" alt="{{ $tour->image_alt ?: $tour->title }}" loading="lazy" decoding="async" width="640" height="480">
            @if ($chip)
                <span class="tc-chip{{ $tour->is_full ? ' is-dark' : ($chip === 'Yeni' ? ' is-new' : '') }}">{{ $chip }}</span>
            @endif
            @if ($tour->badge && $chip !== $tour->badge)
                <span class="tc-badge">{{ $tour->badge }}</span>
            @endif
        </div>
        <div class="tc-body">
            <span class="tc-when" aria-hidden="true">{{ TourCopy::whenCaps($tour) }}</span>
            <div class="tc-head">
                <div class="tc-titles">
                    <h3 class="tc-title">{{ $tour->title }}@if ($tour->badge === 'Yeni')<span class="tc-new" aria-hidden="true">YENİ</span>@endif</h3>
                    <span class="tc-date tc-date-long">{{ TourCopy::whenLong($tour) }}</span>
                    <span class="tc-date tc-date-short">{{ TourCopy::when($tour) }}</span>
                </div>
                @if ($tour->price_label)
                    <div class="tc-price"><strong>{{ $tour->price_label }}</strong><small>kişi başı</small></div>
                @endif
            </div>
            <span class="tc-meta tone-{{ $seats['tone'] }}" aria-hidden="true">{{ collect([$tour->badge && $tour->badge !== 'Yeni' ? $tour->badge : null, $seats['label']])->filter()->implode(' · ') }}</span>
            @if ($fill)
                <div class="tc-seats">
                    <div class="bar"><span style="width: {{ $tour->fill_percent }}%"></span></div>
                    <div class="tc-seats-row"><span class="tone-{{ $seats['tone'] }}">{{ $seats['label'] }}</span><span>{{ $fill }}</span></div>
                </div>
            @endif
            <div class="tc-foot">
                <span class="tone-{{ $seats['tone'] }}">{{ $seats['label'] }}</span>
                <span class="tc-more">{{ $tour->is_full ? 'Bekleme listesi' : 'İncele →' }}</span>
            </div>
        </div>
        <span class="tc-price-chip" aria-hidden="true">{{ $tour->is_full ? 'Doldu' : ($tour->price_label ?? 'İncele') }}</span>
    </{{ $tag }}>
</article>
