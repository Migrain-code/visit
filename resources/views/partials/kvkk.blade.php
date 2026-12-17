{{-- KVKK onay kutusu + kısa aydınlatma metni (Site Ayarları → kvkk_text ile değiştirilebilir). --}}
@php
    $kvkkText = setting('kvkk_text', 'Ad, telefon ve form bilgilerin yalnız '.($purpose ?? 'talebine dönüş yapmak').' ve seninle iletişim kurmak amacıyla '.site_name().' tarafından işlenir; üçüncü kişilerle paylaşılmaz. Bilgilerinin silinmesini istediğinde bize yazman yeterli.');
@endphp
<div class="form-section kvkk">
    <label class="check @error('kvkk') is-invalid @enderror">
        <input type="checkbox" name="kvkk" value="1" @checked(old('kvkk')) required>
        <span><strong>KVKK aydınlatma metnini</strong> okudum; bilgilerimin {{ $purpose ?? 'talebime dönüş yapılması için' }} kullanılmasını kabul ediyorum.</span>
    </label>
    <details class="kvkk-text">
        <summary>Aydınlatma metnini oku</summary>
        <p>{{ $kvkkText }}</p>
    </details>
    @error('kvkk')<p class="field-error">{{ $message }}</p>@enderror
</div>
