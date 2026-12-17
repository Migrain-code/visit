@extends('layouts.app')

@section('content')
    <div class="wrap narrow otp-page trip-page">
        <section class="trip-hello">
            <div>
                <h1>Şoför</h1>
                <p>{{ $masked }} ile giriş yaptın.</p>
            </div>
            <form method="POST" action="{{ route('driver.logout') }}">
                @csrf
                <button type="submit" class="btn btn-light btn-sm">@include('partials.icon', ['name' => 'logout', 'size' => 16, 'stroke' => 2])Çıkış</button>
            </form>
        </section>

        @forelse ($cards as $card)
            @php
                $vehicle = $card['vehicle'];
                $tour = $card['tour'];
            @endphp
            <article class="trip-card">
                <header class="trip-top">
                    <span class="trip-top-icon">@include('partials.icon', ['name' => 'bus', 'size' => 26, 'stroke' => 2])</span>
                    <div class="trip-top-text">
                        <strong>{{ $tour->title }}</strong>
                        <small>{{ \App\Support\Site\TourCopy::when($tour) }} · {{ $vehicle->plate ?: $vehicle->name }}</small>
                    </div>
                    @if ($card['live'])
                        <span class="trip-badge is-live">Bugün</span>
                    @endif
                </header>

                @include('tracking.partials.share', [
                    'url' => route('driver.location'),
                    'vehicle' => $vehicle,
                    'live' => $card['live'],
                    'opensAt' => $card['opensAt'],
                ])

                <div class="stop-list">
                    <span class="stop-list-title">Duraklar · {{ $vehicle->occupied_seats }} yolcu</span>
                    @forelse ($card['stops'] as $stop)
                        <div class="stop-row">
                            <span class="stop-no">{{ $loop->iteration }}</span>
                            <div class="stop-text">
                                <strong>{{ $stop['name'] }}</strong>
                                <small>{{ collect([$stop['time'] ? 'Alınış '.$stop['time'] : null, $stop['count'] ? $stop['count'].' yolcu binecek' : 'Bu araçtan binen yok'])->filter()->implode(' · ') }}</small>
                            </div>
                            @if ($stop['directions'])
                                <a class="btn btn-light btn-sm" href="{{ $stop['directions'] }}" target="_blank" rel="noopener">Yol tarifi</a>
                            @endif
                        </div>
                    @empty
                        <p class="form-note">Bu tur için buluşma noktası girilmedi.</p>
                    @endforelse
                </div>
            </article>
        @empty
            <section class="thanks">
                <div class="thanks-icon is-sun">@include('partials.icon', ['name' => 'bus', 'size' => 34, 'stroke' => 2.2])</div>
                <h2>Önümüzdeki günlerde aracın görünmüyor</h2>
                <p>Bu numara 7 gün içinde kalkacak bir turun aracına şoför olarak yazılmamış. Numaran değiştiyse tur ekibine haber ver.</p>
            </section>
        @endforelse
    </div>
@endsection
