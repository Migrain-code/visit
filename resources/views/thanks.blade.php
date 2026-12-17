@extends('layouts.app')

@section('content')
    <div class="wrap narrow">
        <section class="thanks">
            <div class="thanks-icon">@include('partials.icon', ['name' => 'check', 'size' => 34, 'stroke' => 2.6])</div>
            <h1>{{ $heading }}</h1>
            <p>{{ $text }}</p>
            <div class="thanks-actions">
                <a class="btn btn-sun btn-lg" href="{{ route('home') }}">@include('partials.icon', ['name' => 'home'])Ana sayfa</a>
                @if (whatsapp_number())
                    <a class="btn btn-light btn-lg" href="{{ whatsapp_url() }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => 'whatsapp'])WhatsApp'tan yaz</a>
                @endif
            </div>
            @if (instagram_url())
                <a class="thanks-insta" href="{{ instagram_url() }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => 'instagram', 'size' => 18])Duyurular için {{ instagram_handle() }}</a>
            @endif
        </section>
    </div>
@endsection
