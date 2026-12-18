<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ route('panel.more') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text"><h1 class="p-head__title">Site ayarları</h1><span class="p-head__sub">Metinler, görseller, iletişim</span></div>
        <a class="p-iconbtn" href="{{ route('home') }}" target="_blank" rel="noopener" aria-label="Siteyi aç"><x-panel.icon name="globe" /></a>
    </header>

    <form wire:submit="save" novalidate>
        <section class="p-section" style="padding-top:4px;max-width:760px">
            <div class="p-scroller p-scroller--inset" role="tablist">
                @foreach ($schema as $key => $section)
                    <button type="button" role="tab" @class(['p-chip', 'is-active' => $tab === $key]) wire:click="$set('tab', '{{ $key }}')">{{ $section['label'] }}</button>
                @endforeach
            </div>

            <div class="p-card">
                <div class="p-formgrid">
                    @foreach ($schema[$tab]['fields'] as $key => $field)
                        @php $type = $field['type'] ?? 'text'; $model = 'data.'.$key; $readonly = ($field['super'] ?? false) && ! auth()->user()->isSuperAdmin(); @endphp
                        @if ($type === 'image')
                            @php
                                $uploadProp = $uploads[$key];
                                $upload = $this->{$uploadProp};
                                $preview = $upload && method_exists($upload, 'temporaryUrl') ? rescue(fn () => $upload->temporaryUrl(), null, false) : (filled($data[$key] ?? null) ? media_url($data[$key]) : null);
                            @endphp
                            <div class="p-field" style="grid-column:1/-1" wire:key="f-{{ $key }}"><span>{{ $field['label'] }}</span>
                                <label @class(['p-upload p-upload--drop', 'has-image' => $preview])>
                                    @if ($preview)
                                        <img src="{{ $preview }}" alt="" style="{{ $key === 'logo' ? 'object-fit:contain;height:110px;background:#0d2544;padding:16px' : '' }}">
                                    @else
                                        <x-panel.icon name="image" :size="26" /><strong>Görsel seç</strong><small>JPG, PNG veya WebP</small>
                                    @endif
                                    <input type="file" accept="image/jpeg,image/png,image/webp" wire:model="{{ $uploadProp }}" class="sr-only">
                                </label>
                                <div wire:loading wire:target="{{ $uploadProp }}" class="p-help">Yükleniyor…</div>
                                @if ($preview)<button type="button" class="p-link" style="align-self:flex-start" wire:click="removeImage('{{ $key }}')">Görseli kaldır</button>@endif
                                @if (! empty($field['help']))<span class="p-help">{{ $field['help'] }}</span>@endif
                                @error($uploadProp)<span class="p-error">{{ $message }}</span>@enderror
                            </div>
                        @else
                            <label class="p-field" style="{{ ($field['half'] ?? false) ? '' : 'grid-column:1/-1' }}" wire:key="f-{{ $key }}"><span>{{ $field['label'] }}</span>
                                @if ($type === 'secret')
                                    <input class="p-input @error($model) is-invalid @enderror" type="password" wire:model.blur="{{ $model }}" @disabled($readonly) maxlength="{{ $field['max'] ?? 1000 }}" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="{{ ($secretsSet[$key] ?? false) ? '•••••••• kayıtlı (değiştirmek için yenisini yapıştır)' : 'Anahtarı buraya yapıştır' }}">
                                    @if ($key === \App\Services\Instagram\InstagramFeed::TOKEN && ($secretsSet[$key] ?? false))
                                        <span class="p-help" style="display:flex;flex-wrap:wrap;gap:6px 14px;align-items:center">
                                            <span>{{ $instagramStatus }}</span>
                                            <button type="button" class="p-link" wire:click="syncInstagram" wire:loading.attr="disabled" wire:target="syncInstagram">Şimdi çek</button>
                                            @unless ($readonly)<button type="button" class="p-link" style="color:#c0392b" wire:click="forgetInstagram" wire:confirm="Instagram anahtarı kaldırılsın mı? Bantta yeniden tur görselleri görünür.">Anahtarı kaldır</button>@endunless
                                        </span>
                                    @endif
                                @elseif ($type === 'select')
                                    <select class="p-input @error($model) is-invalid @enderror" wire:model="{{ $model }}" @disabled($readonly)>
                                        @foreach ($field['options'] as $value => $optionLabel)
                                            <option value="{{ $value }}">{{ $optionLabel }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($type === 'textarea')
                                    <textarea class="p-input @error($model) is-invalid @enderror" rows="{{ $key === 'pickup_points' ? 6 : 3 }}" wire:model.blur="{{ $model }}" maxlength="{{ $field['max'] ?? 1000 }}" placeholder="{{ $field['placeholder'] ?? '' }}"></textarea>
                                @else
                                    <input class="p-input @error($model) is-invalid @enderror" type="{{ $type }}" wire:model.blur="{{ $model }}" @disabled($readonly) @if ($type !== 'number') maxlength="{{ $field['max'] ?? 255 }}" @endif placeholder="{{ $field['placeholder'] ?? '' }}" @if ($type === 'number') inputmode="numeric" min="{{ $field['min'] ?? 0 }}" max="{{ $field['max'] ?? 9999 }}" @endif @if (in_array($type, ['email', 'url'], true)) autocapitalize="none" @endif>
                                @endif
                                @if (! empty($field['help']))<span class="p-help">{{ $field['help'] }}</span>@endif
                                @error($model)<span class="p-error">{{ $message }}</span>@enderror
                            </label>
                        @endif
                    @endforeach
                </div>
            </div>

            <a class="p-row" href="{{ route('panel.system') }}"><span class="p-num p-num--sm p-num--soft"><x-panel.icon name="settings" :size="16" /></span><span class="p-row__main"><span class="p-row__title">Sistem komutları</span><span class="p-row__meta">Önbellek, bakım, otomatik görevler, test verisi</span></span>@if (\App\Support\Console\SystemStatus::needsAttention())<span class="p-tag p-tag--danger">Cron çalışmıyor</span>@endif<x-panel.icon name="chev" :size="18" /></a>
        </section>

        <div class="p-sticky">
            <div class="p-sticky__inner">
                <button type="submit" class="p-btn p-btn--sun p-btn--block" wire:loading.attr="disabled" wire:target="save,logoUpload,heroUpload">
                    <x-panel.icon name="check" :size="18" /><span wire:loading.remove wire:target="save">Kaydet</span><span wire:loading wire:target="save">Kaydediliyor…</span>
                </button>
            </div>
        </div>
    </form>
</div>
