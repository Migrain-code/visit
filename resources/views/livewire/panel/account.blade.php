<div>
    <header class="p-top">
        <div class="p-top__text"><span class="p-top__sub">{{ $roleLabel }}</span><h1 class="p-top__title">Hesabım</h1></div>
        <a class="p-iconbtn" href="{{ route('panel.notifications') }}" aria-label="Bildirimler"><x-panel.icon name="bell" />@if (auth()->user()->unreadNotifications()->exists())<span class="p-dot"></span>@endif</a>
    </header>

    <div class="p-cols">
        <div>
            <section class="p-section" style="padding-top:8px">
                @include('livewire.panel.partials.device-cards')
            </section>

            <section class="p-section">
                <h2 class="p-eyebrow">Hangi bildirimler gelsin?</h2>
                <div class="p-card" style="gap:0;padding-top:4px;padding-bottom:4px">
                    @foreach ($types as $type)
                        @php $on = $prefs[$type->value] ?? true; @endphp
                        <button type="button" class="p-perm" style="{{ $loop->last ? 'border-bottom:0' : '' }}" wire:click="togglePref('{{ $type->value }}')" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" wire:key="pref-{{ $type->value }}">
                            <span class="p-perm__text"><span class="p-perm__label">{{ $type->label() }}</span><span class="p-perm__desc">{{ $type->description() }}</span></span>
                            <span @class(['p-perm__track', 'is-on' => $on])><span></span></span>
                        </button>
                    @endforeach
                </div>
                <p class="p-help" style="padding:0 4px;margin:0">Kapattığın tür telefona gelmez ama paneldeki Bildirimler listesinde yine görünür.</p>

                @if ($devices->isNotEmpty())
                    <h2 class="p-eyebrow" style="margin-top:8px">Bildirim alan cihazlar</h2>
                    <div class="p-list">
                        @foreach ($devices as $device)
                            <div class="p-list__row" wire:key="d-{{ $device->id }}">
                                <span class="p-num p-num--sm p-num--soft"><x-panel.icon name="mobile" :size="16" /></span>
                                <span style="flex:1;min-width:0;display:flex;flex-direction:column;gap:2px"><span class="p-row__title">{{ $device->device_label }}</span><span class="p-row__meta">{{ $device->created_at?->diffForHumans() }} eklendi</span></span>
                                <button type="button" class="p-link" style="color:#c0392b" wire:click="removeDevice({{ $device->id }})" wire:confirm="Bu cihaza bildirim gönderilmesin mi?">Kaldır</button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        <div>
            <section class="p-section" style="padding-top:8px">
                <h2 class="p-eyebrow">Bilgilerim</h2>
                <form class="p-card" wire:submit="saveProfile">
                    <label class="p-field"><span>Ad soyad</span>
                        <input class="p-input @error('name') is-invalid @enderror" type="text" wire:model="name" maxlength="100" autocapitalize="words">
                        @error('name')<span class="p-error">{{ $message }}</span>@enderror
                    </label>
                    <label class="p-field"><span>Telefon</span><input class="p-input" type="tel" wire:model="phone" maxlength="30" inputmode="tel"></label>
                    <div class="p-kv"><span>E-posta</span><strong class="p-ellipsis">{{ auth()->user()->email }}</strong></div>
                    <button type="submit" class="p-btn p-btn--md"><x-panel.icon name="check" :size="18" />Kaydet</button>
                </form>
            </section>

            <section class="p-section">
                <h2 class="p-eyebrow">Parola</h2>
                <form class="p-card" wire:submit="savePassword">
                    <label class="p-field"><span>Mevcut parola</span>
                        <input class="p-input @error('currentPassword') is-invalid @enderror" type="password" wire:model="currentPassword" autocomplete="current-password">
                        @error('currentPassword')<span class="p-error">{{ $message }}</span>@enderror
                    </label>
                    <label class="p-field"><span>Yeni parola <small>en az 8 karakter</small></span>
                        <input class="p-input @error('newPassword') is-invalid @enderror" type="password" wire:model="newPassword" autocomplete="new-password">
                        @error('newPassword')<span class="p-error">{{ $message }}</span>@enderror
                    </label>
                    <label class="p-field"><span>Yeni parola (tekrar)</span>
                        <input class="p-input" type="password" wire:model="newPasswordConfirmation" autocomplete="new-password">
                    </label>
                    <button type="submit" class="p-btn p-btn--ghost p-btn--md"><x-panel.icon name="lock" :size="18" />Parolayı değiştir</button>
                </form>

                <button type="button" class="p-btn p-btn--danger p-btn--block p-btn--md" data-logout><x-panel.icon name="logout" :size="18" />Çıkış yap</button>
            </section>
        </div>
    </div>
</div>
