<div>
    <header class="p-head">
        <a class="p-iconbtn" href="{{ route('panel.staff') }}" aria-label="Geri"><x-panel.icon name="arrow-l" /></a>
        <div class="p-head__text">
            <h1 class="p-head__title">{{ $target ? $target->name : 'Personel ekle' }}</h1>
            <span class="p-head__sub">{{ $roleName }}@if ($target && ! $target->is_active) · hesap kapalı @endif</span>
        </div>
    </header>

    <form wire:submit="save" novalidate>
        <div class="p-cols">
            <section class="p-section" style="padding-top:6px;gap:10px">
                <h2 class="p-eyebrow">Hesap</h2>
                <div class="p-card">
                    <label class="p-field"><span>Ad soyad</span>
                        <input class="p-input @error('name') is-invalid @enderror" type="text" wire:model.blur="name" maxlength="100" autocapitalize="words" autocomplete="off">
                        @error('name')<span class="p-error">{{ $message }}</span>@enderror
                    </label>
                    <label class="p-field"><span>E-posta <small>giriş için</small></span>
                        <input class="p-input @error('email') is-invalid @enderror" type="email" wire:model.blur="email" maxlength="150" autocomplete="off" autocapitalize="none" inputmode="email">
                        @error('email')<span class="p-error">{{ $message }}</span>@enderror
                    </label>
                    <div class="p-grid2 p-grid2--tight">
                        <label class="p-field"><span>Telefon</span>
                            <input class="p-input" type="tel" wire:model.blur="phone" maxlength="30" inputmode="tel" placeholder="05xx">
                        </label>
                        <label class="p-field"><span>Görev <small>isteğe bağlı</small></span>
                            <input class="p-input" type="text" wire:model.blur="title" maxlength="100" placeholder="Rehber">
                        </label>
                    </div>
                    <label class="p-field" x-data="{ show: false }"><span>{{ $target ? 'Yeni parola' : 'Parola' }} <small>{{ $target ? 'boşsa değişmez' : 'en az 8 karakter' }}</small></span>
                        <span style="position:relative;display:block">
                            <input class="p-input @error('password') is-invalid @enderror" :type="show ? 'text' : 'password'" type="password" wire:model.blur="password" maxlength="100" autocomplete="new-password" style="padding-right:48px">
                            <button type="button" class="p-iconbtn p-iconbtn--sm" style="position:absolute;right:6px;top:6px;border:0;background:transparent" x-on:click="show = !show" :aria-label="show ? 'Parolayı gizle' : 'Parolayı göster'"><x-panel.icon name="eye" :size="18" /></button>
                        </span>
                        @error('password')<span class="p-error">{{ $message }}</span>@enderror
                    </label>
                </div>
            </section>

            <section class="p-section" style="padding-top:6px;gap:10px">
                <h2 class="p-eyebrow">Yetkiler</h2>
                <div class="p-card p-card--focus" style="gap:16px">
                    <div style="display:flex;flex-direction:column;gap:4px">
                        <span style="font-size:17px;font-weight:800">{{ $name !== '' ? \Illuminate\Support\Str::of($name)->before(' ') : 'Bu kişi' }} ne yapabilsin?</span>
                        <span class="p-muted" style="font-size:13px;line-height:1.45">Hazır bir rol seç, gerekirse tek tek aç-kapat.</span>
                    </div>

                    @if ($canSuper)
                        <div class="p-toggle-row" style="padding:0">
                            <span class="p-toggle-row__text"><span class="p-toggle-row__title">Süper yönetici</span><span class="p-toggle-row__sub">Her şeyi yapar; yalnız süper yönetici verebilir.</span></span>
                            <label class="p-switch"><input type="checkbox" wire:model.live="isSuperAdmin" aria-label="Süper yönetici"><span></span></label>
                        </div>
                    @endif

                    @if ($isSuperAdmin)
                        <div class="p-note p-note--info"><x-panel.icon name="lock" :size="18" /><span>Süper yöneticide bütün yetkiler açıktır.@if ($isMe) Kendi süper yöneticiliğini kaldıramazsın. @endif</span></div>
                    @else
                        <div class="p-presets">
                            @foreach ($presets as $key => $p)
                                <button type="button" @class(['p-preset', 'is-on' => $current === $key]) wire:click="pickPreset('{{ $key }}')" aria-pressed="{{ $current === $key ? 'true' : 'false' }}">
                                    <span class="p-preset__name">{{ $p['name'] }}</span><span class="p-preset__hint">{{ $p['hint'] }}</span>
                                </button>
                            @endforeach
                        </div>

                        @foreach ($sections as $title => $items)
                            <div class="p-permgroup">
                                <span class="p-permgroup__title">{{ \App\Support\TurkishText::upper($title) }}</span>
                                @foreach ($items as $item)
                                    @php $on = in_array($item['value'], $permissions, true); @endphp
                                    <button type="button" class="p-perm" wire:click="togglePermission('{{ $item['value'] }}')" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" wire:key="perm-{{ $item['value'] }}">
                                        <span class="p-perm__text"><span class="p-perm__label">{{ $item['label'] }}</span><span class="p-perm__desc">{{ $item['desc'] }}</span></span>
                                        <span @class(['p-perm__track', 'is-on' => $on])><span></span></span>
                                    </button>
                                @endforeach
                            </div>
                        @endforeach
                    @endif

                    <div class="p-btnrow" style="--n:{{ $target && ! $isMe ? 2 : 1 }};grid-template-columns:{{ $target && ! $isMe ? '1.6fr 1fr' : '1fr' }}">
                        <button type="submit" class="p-btn p-btn--md" wire:loading.attr="disabled" wire:target="save"><x-panel.icon name="check" :size="18" />{{ $target ? 'Kaydet' : 'Personeli ekle' }}</button>
                        @if ($target && ! $isMe)
                            @if ($target->is_active)
                                <button type="button" class="p-btn p-btn--md p-btn--danger" wire:click="toggleActive" wire:confirm="{{ $target->name }} panele giremesin mi? Kayıtları ve kazancı korunur.">Hesabı kapat</button>
                            @else
                                <button type="button" class="p-btn p-btn--md p-btn--ghost" wire:click="toggleActive">Hesabı aç</button>
                            @endif
                        @endif
                    </div>
                </div>
            </section>
        </div>
    </form>
</div>
