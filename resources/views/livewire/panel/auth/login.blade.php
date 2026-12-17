<div class="p-login">
    <div class="p-login__top">
        <div class="p-login__brand">
            <x-panel.logo :size="44" light />
            <span><strong>RTEÜ <em>GEZİYOR</em></strong><small>Ekip paneli</small></span>
        </div>
        <div style="display:flex;flex-direction:column;gap:8px">
            <h1 class="p-login__title">Ekip girişi</h1>
            <p class="p-login__lead">Turları, yolcuları ve kazancını tek yerden takip et.</p>
        </div>
        <ul class="p-login__points">
            <li><span><x-panel.icon name="user-plus" :size="18" /></span>Yolcu kaydı ve gruplar</li>
            <li><span><x-panel.icon name="bus" :size="18" /></span>Araç dağıtımı ve yoklama</li>
            <li><span><x-panel.icon name="bell" :size="18" /></span>Talepler ve anlık bildirimler</li>
            <li><span><x-panel.icon name="wallet" :size="18" /></span>Kasa ve kazanç</li>
        </ul>
    </div>

    <div class="p-login__card">
        <form class="p-login__inner" wire:submit="login" x-data="{ show: false }">
            @if (session('status'))
                <div class="p-note"><x-panel.icon name="info" :size="18" /><span>{{ session('status') }}</span></div>
            @endif

            <label class="p-field">
                <span>E-posta</span>
                <input class="p-input @error('email') is-invalid @enderror" type="email" wire:model="email" autocomplete="username" inputmode="email" autocapitalize="none" required autofocus>
                @error('email')<span class="p-error">{{ $message }}</span>@enderror
            </label>

            <label class="p-field">
                <span>Parola</span>
                <span class="p-pass">
                    <input class="p-input @error('password') is-invalid @enderror" :type="show ? 'text' : 'password'" type="password" wire:model="password" autocomplete="current-password" required>
                    <button type="button" x-on:click="show = !show" :aria-label="show ? 'Parolayı gizle' : 'Parolayı göster'" aria-label="Parolayı göster">
                        <x-panel.icon name="eye" x-show="!show" />
                        <x-panel.icon name="eye-off" x-show="show" x-cloak />
                    </button>
                </span>
                @error('password')<span class="p-error">{{ $message }}</span>@enderror
            </label>

            <label class="p-checkline" style="font-weight:500;color:#3d4757"><input type="checkbox" wire:model="remember">Beni hatırla</label>

            <button class="p-btn p-btn--block" type="submit" style="height:56px;font-size:16px;margin-top:4px" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="login">Giriş yap</span>
                <span wire:loading wire:target="login">Giriş yapılıyor…</span>
                <x-panel.icon name="arrow-r" :size="18" />
            </button>

            <div class="p-login__tip">
                <span><x-panel.icon name="mobile" :size="18" /></span>
                <span>Paylaş → <b>Ana ekrana ekle</b> ile uygulama gibi aç.</span>
            </div>
        </form>
    </div>
</div>
