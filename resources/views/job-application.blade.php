@extends('layouts.app')

@section('content')
    <div class="wrap narrow">
        <section class="page-head">
            <span class="eyebrow">İŞ BAŞVURUSU</span>
            <h1>Ekibe katıl</h1>
            <p>Ekibimizde yer almak ister misin? Rehberlik, şoförlük, organizasyon ya da sosyal medya için başvurunu bırak; sana dönelim.</p>
        </section>

        <div class="form-card">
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

            <form method="POST" action="{{ route('jobs.store') }}" enctype="multipart/form-data" data-recaptcha id="jobForm" novalidate>
                @csrf
                <div class="d-none" aria-hidden="true"><label>Web sitesi<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                <div class="field-grid">
                    <label class="field is-wide">
                        <span class="field-label">Ad soyad</span>
                        <input type="text" class="input @error('name') is-invalid @enderror" id="job-name" name="name" value="{{ old('name') }}" required maxlength="100" autocomplete="name">
                        @error('name')<span class="field-error">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">
                        <span class="field-label">Telefon</span>
                        <input type="tel" class="input @error('phone') is-invalid @enderror" id="job-phone" name="phone" value="{{ old('phone') }}" placeholder="05xx xxx xx xx" required maxlength="30" autocomplete="tel" inputmode="tel">
                        @error('phone')<span class="field-error">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">
                        <span class="field-label">E-posta <span class="field-optional">(isteğe bağlı)</span></span>
                        <input type="email" class="input @error('email') is-invalid @enderror" id="job-email" name="email" value="{{ old('email') }}" maxlength="150" autocomplete="email" inputmode="email">
                        @error('email')<span class="field-error">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">
                        <span class="field-label">Doğum tarihi</span>
                        <input type="date" class="input @error('birth_date') is-invalid @enderror" id="job-birth" name="birth_date" value="{{ old('birth_date') }}" max="{{ now()->subYears(16)->toDateString() }}">
                        @error('birth_date')<span class="field-error">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">
                        <span class="field-label">Başvurduğun görev</span>
                        <select class="input @error('position') is-invalid @enderror" id="job-position" name="position">
                            <option value="">Seç</option>
                            @foreach ($positions as $position)
                                <option value="{{ $position }}" @selected(old('position') === $position)>{{ $position }}</option>
                            @endforeach
                        </select>
                        @error('position')<span class="field-error">{{ $message }}</span>@enderror
                    </label>
                    <label class="field is-wide">
                        <span class="field-label">Kendinden bahset</span>
                        <textarea class="input @error('message') is-invalid @enderror" id="job-message" name="message" rows="4" maxlength="2000" placeholder="Bölümün, deneyimlerin, hangi günler müsait olduğun...">{{ old('message') }}</textarea>
                        @error('message')<span class="field-error">{{ $message }}</span>@enderror
                    </label>
                    <div class="field is-wide">
                        <span class="field-label">Özgeçmiş <span class="field-optional">(isteğe bağlı)</span></span>
                        <label class="file-drop @error('cv') is-invalid @enderror">
                            <input type="file" id="job-cv" name="cv" accept=".pdf,.doc,.docx" data-file-input>
                            <span class="file-icon">@include('partials.icon', ['name' => 'upload'])</span>
                            <span class="file-text"><strong data-file-name>Dosya seç</strong><small>PDF ya da Word, en fazla 5 MB.</small></span>
                        </label>
                        @error('cv')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                </div>

                @include('partials.kvkk', ['purpose' => 'başvurumun değerlendirilmesi için'])

                <div class="form-section">
                    @include('partials.recaptcha')
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-sun btn-lg btn-block">Başvuruyu gönder @include('partials.icon', ['name' => 'arrow-right', 'size' => 18, 'stroke' => 2.2])</button>
                </div>
            </form>
        </div>
    </div>
@endsection
