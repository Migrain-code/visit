@extends('layouts.app')

@section('content')
    <div class="wrap narrow otp-page trip-page">
        <section class="trip-hello">
            <div>
                <h1>Yolculuğum</h1>
                <p>{{ \App\Support\Phone::masked($phone) }} ile giriş yaptın.</p>
            </div>
            <form method="POST" action="{{ route('trip.logout') }}">
                @csrf
                <button type="submit" class="btn btn-light btn-sm">@include('partials.icon', ['name' => 'logout', 'size' => 16, 'stroke' => 2])Çıkış</button>
            </form>
        </section>

        @forelse ($trips as $trip)
            @php
                $tour = $trip['tour'];
                $vehicle = $trip['vehicle'];
                $stop = $trip['stop'];
                $point = collect($tour->meeting_point_list)->firstWhere('name', $stop['name'] ?? null);
                $people = $trip['people']->map(fn ($p) => trim($p->first_name.' '.mb_substr((string) $p->last_name, 0, 1).($p->last_name ? '.' : '')))->filter()->implode(', ');
            @endphp
            <article class="trip-card">
                <header class="trip-top">
                    <img src="{{ $tour->image_url }}" alt="" width="64" height="64" loading="lazy" decoding="async">
                    <div class="trip-top-text">
                        <strong>{{ $tour->title }}</strong>
                        <small>{{ \App\Support\Site\TourCopy::when($tour) }}</small>
                    </div>
                    @if ($trip['boarded'])
                        <span class="trip-badge is-ok">Araçtasın</span>
                    @elseif ($trip['live'])
                        <span class="trip-badge is-live">Canlı</span>
                    @endif
                </header>

                <dl class="trip-facts">
                    <div>
                        <dt>Buluşma noktan</dt>
                        <dd>{{ $stop['name'] ?? ($trip['pickup'] ?: 'Belirtilmedi') }}@if ($stop['time'] ?? null) · {{ $stop['time'] }}@endif</dd>
                    </div>
                    <div>
                        <dt>Araç</dt>
                        <dd>{{ $vehicle ? ($vehicle->plate ?: $vehicle->name) : 'Henüz atanmadı' }}</dd>
                    </div>
                    @if ($vehicle?->guide)
                        <div>
                            <dt>Rehber</dt>
                            <dd>{{ \Illuminate\Support\Str::before(trim($vehicle->guide->name).' ', ' ') }}</dd>
                        </div>
                    @endif
                    @if ($people !== '')
                        <div>
                            <dt>{{ $trip['people']->count() > 1 ? 'Kişiler' : 'Yolcu' }}</dt>
                            <dd>{{ $people }}</dd>
                        </div>
                    @endif
                </dl>

                @include('tracking.partials.map', [
                    'src' => route('trip.location', $trip['group']),
                    'feed' => \App\Services\Tracking\TrackFeed::forTrip($trip),
                    'big' => true,
                ])

                @if ($point['directions'] ?? null)
                    <a class="btn btn-light btn-block" href="{{ $point['directions'] }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => 'map'])Buluşma noktana yol tarifi</a>
                @endif
                <p class="form-note">Süre, aracın son konumuna ve hızına göre yaklaşık hesaplanır; trafikte değişebilir. Noktanda alınış saatinden 15 dk önce ol.</p>
            </article>
        @empty
            <section class="thanks">
                <div class="thanks-icon is-sun">@include('partials.icon', ['name' => 'calendar', 'size' => 34, 'stroke' => 2.2])</div>
                <h2>Yaklaşan yolculuk bulunamadı</h2>
                <p>Bu numara kayıtlı bir yolcuyla eşleşmedi ya da yolculuğun tamamlandı. Kayıtta farklı bir numara verdiysen o numarayla gir.</p>
                <div class="thanks-actions">
                    <a class="btn btn-sun btn-lg" href="{{ route('home') }}#turlar">Turlara göz at</a>
                </div>
            </section>
        @endforelse
    </div>
@endsection
