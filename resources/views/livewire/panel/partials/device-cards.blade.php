{{-- Ana ekrana ekle + bu cihazda bildirim. Alpine bileşenleri resources/js/panel.js içinde. --}}
<div class="p-card" x-data="installApp" x-show="!installed" x-cloak wire:ignore>
    <div class="p-install">
        <span class="p-install__icon"><img src="{{ asset('images/brand/icon-192.png') }}" alt="" width="52" height="52"></span>
        <span style="flex:1;min-width:0;display:flex;flex-direction:column;gap:2px">
            <strong style="font-size:15px">Telefona uygulama olarak ekle</strong>
            <span class="p-muted" style="font-size:13px;line-height:1.4" x-show="!ios">Ana ekranda simgesi olur, tam ekran açılır.</span>
            <span class="p-muted" style="font-size:13px;line-height:1.4" x-show="ios">Safari'de <strong>Paylaş</strong> <x-panel.icon name="share" :size="13" /> → <strong>Ana Ekrana Ekle</strong>.</span>
        </span>
    </div>
    <button type="button" class="p-btn p-btn--sun p-btn--block p-btn--md" x-show="canPrompt" x-on:click="install"><x-panel.icon name="install" :size="18" />Ana ekrana ekle</button>
</div>

<div class="p-card" x-data="pushToggle" wire:ignore>
    <div class="p-toggle-row" style="padding:0">
        <span class="p-toggle-row__text">
            <span class="p-toggle-row__title">Bu cihazda bildirim</span>
            <span class="p-toggle-row__sub" x-show="support === 'ok'">Yeni talep, atama, yerleşim… telefonuna düşer.</span>
            <span class="p-toggle-row__sub" x-show="support === 'ios-install'" x-cloak>iPhone'da bildirim için önce siteyi <strong>Ana Ekrana Ekle</strong>, sonra oradan açıp burayı aç.</span>
            <span class="p-toggle-row__sub" x-show="support === 'denied'" x-cloak>Bildirim izni reddedilmiş. Tarayıcı ayarlarından bu siteye izin ver.</span>
            <span class="p-toggle-row__sub" x-show="support === 'unsupported'" x-cloak>Bu tarayıcı bildirimleri desteklemiyor.</span>
            <span class="p-toggle-row__sub" x-show="support === 'unconfigured'" x-cloak>Sunucuda bildirim anahtarları tanımlı değil (VAPID).</span>
        </span>
        <label class="p-switch" x-show="support === 'ok'">
            <input type="checkbox" :checked="enabled" :disabled="busy" x-on:change.prevent="toggle()" aria-label="Bu cihazda bildirim">
            <span></span>
        </label>
    </div>
    <button type="button" class="p-btn p-btn--ghost p-btn--sm" x-show="support === 'ok' && enabled" x-cloak x-on:click="test()" :disabled="busy"><x-panel.icon name="bell" :size="16" />Deneme bildirimi gönder</button>
</div>
