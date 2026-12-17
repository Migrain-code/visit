@extends('layouts.app')

@section('content')
    <div class="wrap narrow">
        <section class="thanks">
            <div class="thanks-icon is-sun">@include('partials.icon', ['name' => ($full ?? false) ? 'users' : 'clock', 'size' => 34, 'stroke' => 2.2])</div>
            <h1>{{ ($full ?? false) ? 'Bu bağlantının kontenjanı doldu' : 'Bu bağlantının süresi doldu' }}</h1>
            <p>
                {{ ($full ?? false) ? 'Bu davet bağlantısından alınabilecek kayıtlar tamamlandı.' : 'Davet bağlantısı artık geçerli değil.' }}
                @if ($tour)
                    <strong>{{ $tour->title }}</strong> için kaydını katılım formundan yine gönderebilirsin.
                @else
                    Kayda açık turlarımıza katılım formundan göz atabilirsin.
                @endif
            </p>
            <div class="thanks-actions">
                <a class="btn btn-sun btn-lg" href="{{ $tour ? route('join', ['tur' => $tour->id]) : route('join') }}">Katılım formuna git @include('partials.icon', ['name' => 'arrow-right', 'size' => 18, 'stroke' => 2.2])</a>
                <a class="btn btn-light btn-lg" href="{{ route('home') }}">@include('partials.icon', ['name' => 'home'])Ana sayfa</a>
            </div>
        </section>
    </div>
@endsection
