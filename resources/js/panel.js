/*
 * Panel betikleri: uygulama olarak yükleme (PWA), Web Push aboneliği, çıkış.
 * Alpine Livewire ile birlikte gelir; buradaki bileşenler "alpine:init"te tanıtılır.
 */

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
const vapidKey = () => document.querySelector('meta[name="vapid-public-key"]')?.content || '';

// ---------------------------------------------------------------- service worker
let registrationPromise = null;

function registration() {
    if (!('serviceWorker' in navigator)) {
        return Promise.resolve(null);
    }

    registrationPromise ??= navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => null);

    return registrationPromise;
}

window.addEventListener('load', () => { registration(); });

// ---------------------------------------------------------------- push
function urlBase64ToUint8Array(base64) {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4);
    const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));

    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
}

const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

function pushSupport() {
    if (!vapidKey()) return 'unconfigured';
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        // iPhone'da bildirim yalnız "Ana Ekrana Ekle" ile açılan uygulamada çalışır.
        return isIos() && !isStandalone() ? 'ios-install' : 'unsupported';
    }
    if (Notification.permission === 'denied') return 'denied';

    return 'ok';
}

async function currentSubscription() {
    const reg = await registration();

    return reg ? reg.pushManager.getSubscription() : null;
}

async function send(method, url, body) {
    const response = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(body),
        credentials: 'same-origin',
    });

    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        throw new Error(data.message || 'İstek başarısız oldu.');
    }

    return response.json().catch(() => ({}));
}

async function subscribe() {
    const permission = await Notification.requestPermission();

    if (permission !== 'granted') {
        throw new Error('Bildirim izni verilmedi. Tarayıcı ayarlarından izin verebilirsin.');
    }

    const reg = await registration();

    if (!reg) throw new Error('Bu tarayıcı bildirimleri desteklemiyor.');

    await navigator.serviceWorker.ready;

    let sub = await reg.pushManager.getSubscription();

    sub ??= await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(vapidKey()) });

    const json = sub.toJSON();
    const encoding = (PushManager.supportedContentEncodings || ['aes128gcm']).includes('aes128gcm') ? 'aes128gcm' : 'aesgcm';

    return send('POST', document.body.dataset.pushSubscribe, { endpoint: json.endpoint, keys: json.keys, contentEncoding: encoding });
}

async function unsubscribe() {
    const sub = await currentSubscription();

    if (!sub) return null;

    const endpoint = sub.endpoint;

    await sub.unsubscribe().catch(() => {});

    return send('DELETE', document.body.dataset.pushSubscribe, { endpoint });
}

function toast(message, type = 'ok') {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message, type } }));
}

// ---------------------------------------------------------------- yükleme (PWA)
let deferredPrompt = null;

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredPrompt = event;
    window.dispatchEvent(new CustomEvent('pwa-installable'));
});

window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    window.dispatchEvent(new CustomEvent('pwa-installed'));
});

// ---------------------------------------------------------------- Alpine bileşenleri
document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    // Aranabilir seçim kutusu (x-panel.combobox). Türkçe karakterler aramada eşit sayılır:
    // "sumela" → "Sümela", "istanbul" → "İstanbul", "ayder" → "AYDER".
    const fold = (text) => String(text ?? '')
        .toLocaleLowerCase('tr')
        .replace(/ı/g, 'i')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .trim();

    Alpine.data('panelCombo', (options, value) => ({
        options,
        value,
        open: false,
        query: '',
        active: 0,

        init() {
            this.$watch('query', () => { this.active = 0; });
        },

        get selected() {
            return this.options.find((option) => this.isSelected(option)) || null;
        },

        get results() {
            const words = fold(this.query).split(/\s+/).filter(Boolean);
            if (words.length === 0) return this.options;

            return this.options.filter((option) => {
                const haystack = fold(`${option.label} ${option.hint || ''} ${option.badge || ''}`);
                return words.every((word) => haystack.includes(word));
            });
        },

        isSelected(option) {
            return this.value !== null && this.value !== undefined && String(option.value) === String(this.value);
        },

        toggle() {
            this.open ? this.close() : this.show();
        },

        show() {
            this.query = '';
            this.open = true;
            this.active = Math.max(0, this.results.findIndex((option) => this.isSelected(option)));
            this.$nextTick(() => {
                this.$refs.search?.focus({ preventScroll: true });
                this.scrollToActive();
            });
        },

        close(focusButton = false) {
            if (!this.open) return;
            this.open = false;
            if (focusButton) this.$refs.button?.focus();
        },

        move(step) {
            const count = this.results.length;
            if (count === 0) return;
            this.active = (this.active + step + count) % count;
            this.$nextTick(() => this.scrollToActive());
        },

        scrollToActive() {
            this.$refs.list?.querySelector('.is-active')?.scrollIntoView({ block: 'nearest' });
        },

        pick(option) {
            this.value = String(option.value);
            this.close(true);
        },

        pickActive() {
            const option = this.results[this.active];
            if (option) this.pick(option);
        },
    }));

    // "Bildirimleri aç" anahtarı (Hesabım, Ana sayfa kartı)
    Alpine.data('pushToggle', () => ({
        support: 'checking',
        enabled: false,
        busy: false,

        async init() {
            this.support = pushSupport();

            if (this.support === 'ok') {
                const sub = await currentSubscription().catch(() => null);
                this.enabled = Boolean(sub) && Notification.permission === 'granted';
            }
        },

        async toggle() {
            if (this.busy) return;
            this.busy = true;

            try {
                if (this.enabled) {
                    await unsubscribe();
                    this.enabled = false;
                    toast('Bu cihazda bildirimler kapatıldı.');
                } else {
                    await subscribe();
                    this.enabled = true;
                    toast('Bildirimler açıldı. Deneme bildirimi gönderebilirsin.');
                }
            } catch (error) {
                this.support = pushSupport();
                toast(error.message || 'Bildirim ayarlanamadı.', 'error');
            } finally {
                this.busy = false;
            }
        },

        async test() {
            if (this.busy) return;
            this.busy = true;

            try {
                await send('POST', document.body.dataset.pushTest, {});
                toast('Deneme bildirimi gönderildi. Birkaç saniye içinde gelir.');
            } catch (error) {
                toast(error.message || 'Gönderilemedi.', 'error');
            } finally {
                this.busy = false;
            }
        },
    }));

    // "Uygulamayı yükle" kartı
    Alpine.data('installApp', () => ({
        canPrompt: Boolean(deferredPrompt),
        installed: isStandalone(),
        ios: isIos(),

        init() {
            window.addEventListener('pwa-installable', () => { this.canPrompt = true; });
            window.addEventListener('pwa-installed', () => { this.installed = true; this.canPrompt = false; });
        },

        async install() {
            if (!deferredPrompt) return;

            deferredPrompt.prompt();
            const choice = await deferredPrompt.userChoice.catch(() => null);
            deferredPrompt = null;
            this.canPrompt = false;

            if (choice && choice.outcome === 'accepted') {
                this.installed = true;
            }
        },
    }));
});

// ---------------------------------------------------------------- çıkış
// Çıkışta bu cihazın push aboneliği de silinir (ortak telefonda bildirim başkasına düşmesin).
document.addEventListener('click', async (event) => {
    const trigger = event.target.closest('[data-logout]');

    if (!trigger) return;

    event.preventDefault();

    const form = document.getElementById('p-logout');

    if (!form) return;

    try {
        const sub = await currentSubscription();

        if (sub) {
            form.querySelector('input[name="push_endpoint"]').value = sub.endpoint;
            await sub.unsubscribe().catch(() => {});
        }
    } catch (e) {
        // Abonelik okunamazsa çıkış yine yapılır.
    }

    form.submit();
});

// ---------------------------------------------------------------- kopyala
document.addEventListener('click', async (event) => {
    const trigger = event.target.closest('[data-copy]');

    if (!trigger) return;

    event.preventDefault();

    try {
        await navigator.clipboard.writeText(trigger.dataset.copy);
        toast('Link kopyalandı.');
    } catch (e) {
        window.prompt('Linki kopyala:', trigger.dataset.copy);
    }
});

// ---------------------------------------------------------------- paylaş
document.addEventListener('click', async (event) => {
    const trigger = event.target.closest('[data-share]');

    if (!trigger) return;

    event.preventDefault();

    const data = { title: trigger.dataset.shareTitle || document.title, url: trigger.dataset.share };

    if (navigator.share) {
        await navigator.share(data).catch(() => {});

        return;
    }

    try {
        await navigator.clipboard.writeText(data.url);
        toast('Bağlantı kopyalandı.');
    } catch (e) {
        window.prompt('Bağlantıyı kopyala:', data.url);
    }
});

// ---------------------------------------------------------------- canlı takip
// Harita ve konum paylaşımı ayrı bir dosyadadır (Leaflet ~150 KB): yalnız o ekranlarda iner.
// Livewire ekranı yeniden çizince yeni gelen öğeler de bağlanır.
const TRACK_SELECTOR = '[data-track]:not([data-track-ready]), [data-share-location]:not([data-share-ready])';
let trackModule = null;
let trackQueued = false;

function bindTracking() {
    trackQueued = false;
    if (!document.querySelector(TRACK_SELECTOR)) return;
    trackModule ??= import('./track.js');
    trackModule.then((m) => m.initTracking()).catch(() => toast('Harita yüklenemedi. Sayfayı yenile.', 'danger'));
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindTracking);
} else {
    bindTracking();
}

new MutationObserver(() => {
    if (trackQueued) return;
    trackQueued = true;
    setTimeout(bindTracking, 60);
}).observe(document.documentElement, { childList: true, subtree: true });
