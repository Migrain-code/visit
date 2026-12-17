/*
 * RTEÜ Geziyor service worker (site + panel).
 *
 * 1) Uygulama olarak yüklenebilmek için: çevrimdışıyken sayfa açılmazsa basit bir
 *    "bağlantı yok" ekranı gösterir. Sayfalar ÖNBELLEKTEN SUNULMAZ: panelde yolcu
 *    verisi var ve her zaman sunucudan taze gelmelidir.
 * 2) Bildirimler: sunucudan gelen push mesajını gösterir, dokununca ilgili sayfayı açar.
 */
const VERSION = 'geziyor-v2';
const OFFLINE_URL = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(VERSION)
            .then((cache) => cache.addAll([OFFLINE_URL, '/images/brand/icon-192.png']))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== VERSION).map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

// Yalnız sayfa gezintileri: ağ yoksa çevrimdışı ekranı. Diğer istekler tarayıcıya kalır.
self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate' || event.request.method !== 'GET') {
        return;
    }

    event.respondWith(
        fetch(event.request).catch(() => caches.match(OFFLINE_URL))
    );
});

self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch (e) {
        payload = { title: 'RTEÜ Geziyor', body: event.data ? event.data.text() : '' };
    }

    const title = payload.title || 'RTEÜ Geziyor';
    const options = {
        body: payload.body || '',
        icon: payload.icon || '/images/brand/icon-192.png',
        badge: payload.badge || '/images/brand/badge-96.png',
        tag: payload.tag || undefined,
        lang: 'tr',
        renotify: Boolean(payload.tag),
        data: payload.data || {},
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const raw = (event.notification.data && event.notification.data.url) || '/panel/bildirimler';
    let target;

    try {
        target = new URL(raw, self.location.origin);
    } catch (e) {
        target = new URL('/panel', self.location.origin);
    }

    // Yalnız kendi sitemizin adresleri açılır.
    if (target.origin !== self.location.origin) {
        target = new URL('/panel', self.location.origin);
    }

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            for (const client of clients) {
                if (client.url.startsWith(self.location.origin) && 'focus' in client) {
                    return client.focus().then((c) => (c && 'navigate' in c ? c.navigate(target.href) : null));
                }
            }

            return self.clients.openWindow(target.href);
        })
    );
});
