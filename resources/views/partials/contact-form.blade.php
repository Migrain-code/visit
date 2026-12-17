{{--
    İletişim formu (genel soru ya da tur talebi). Koltuk AYIRMAZ: panele "İletişim Talebi"
    olarak düşer, personel arayıp kaydı açar. Arkadaşlarla kayıt için: katılım formu (/katil).
--}}
@php
    $selTour = old('tour_departure_id', $selectedTour?->id ?? '');
    $formId = $formId ?? 'contactForm';
@endphp
<div class="form-card" id="{{ $anchor ?? 'form' }}">
    @if ($errors->any())
        <div class="alert-card" role="alert">
            @include('partials.icon', ['name' => 'info'])
            <div>
                <strong>Formda eksik ya da hatalı alanlar var.</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('contact.store') }}" data-contact-form data-recaptcha id="{{ $formId }}" novalidate>
        @csrf
        <input type="hidden" name="form" value="contact">
        <input type="hidden" name="page_url" value="{{ url()->current() }}">
        <div class="d-none" aria-hidden="true"><label>Web sitesi<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

        <div class="field-grid">
            <label class="field is-wide">
                <span class="field-label">Ad soyad</span>
                <input type="text" class="input @error('name') is-invalid @enderror" id="{{ $formId }}-name" name="name" value="{{ old('name') }}" required maxlength="100" autocomplete="name">
                @error('name')<span class="field-error">{{ $message }}</span>@enderror
            </label>
            <label class="field">
                <span class="field-label">Telefon</span>
                <input type="tel" class="input @error('phone') is-invalid @enderror" id="{{ $formId }}-phone" name="phone" value="{{ old('phone') }}" placeholder="05xx xxx xx xx" required maxlength="30" autocomplete="tel" inputmode="tel">
                @error('phone')<span class="field-error">{{ $message }}</span>@enderror
            </label>
            <label class="field">
                <span class="field-label">E-posta <span class="field-optional">(isteğe bağlı)</span></span>
                <input type="email" class="input @error('email') is-invalid @enderror" id="{{ $formId }}-email" name="email" value="{{ old('email') }}" maxlength="150" autocomplete="email" inputmode="email">
                @error('email')<span class="field-error">{{ $message }}</span>@enderror
            </label>
            <label class="field is-wide-md">
                <span class="field-label">Tur</span>
                <select class="input @error('tour_departure_id') is-invalid @enderror" id="{{ $formId }}-tour" name="tour_departure_id">
                    <option value="">Genel bilgi almak istiyorum</option>
                    @foreach ($formTours as $tour)
                        @continue($tour->is_full)
                        <option value="{{ $tour->id }}" @selected((string) $selTour === (string) $tour->id)>{{ $tour->title }} · {{ \App\Support\Site\TourCopy::dateTile($tour) }}@if ($tour->price_label) · {{ $tour->price_label }}@endif</option>
                    @endforeach
                </select>
                @error('tour_departure_id')<span class="field-error">{{ $message }}</span>@enderror
            </label>
            <label class="field">
                <span class="field-label">Kişi sayısı</span>
                <input type="number" class="input @error('people_count') is-invalid @enderror" id="{{ $formId }}-people" name="people_count" value="{{ old('people_count', 1) }}" min="1" max="60" inputmode="numeric" required>
                @error('people_count')<span class="field-error">{{ $message }}</span>@enderror
            </label>
            <label class="field is-wide">
                <span class="field-label">Mesajın</span>
                <textarea class="input @error('message') is-invalid @enderror" id="{{ $formId }}-message" name="message" rows="4" maxlength="2000" placeholder="Örn: 3 arkadaş katılmak istiyoruz, nereden bineceğiz?">{{ old('message') }}</textarea>
                @error('message')<span class="field-error">{{ $message }}</span>@enderror
            </label>
        </div>

        @include('partials.kvkk')

        <div class="form-section">
            @include('partials.recaptcha')
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-sun btn-lg">Gönder @include('partials.icon', ['name' => 'arrow-right', 'size' => 18, 'stroke' => 2.2])</button>
            @if (whatsapp_number())
                <a class="btn btn-light btn-lg" href="{{ whatsapp_url($selectedTour?->title) }}" target="_blank" rel="noopener">@include('partials.icon', ['name' => 'whatsapp'])WhatsApp'tan yaz</a>
            @endif
        </div>
    </form>
</div>
