/*
 * Canlı takip (yalnız gerektiğinde iner: app.js / panel.js sayfada [data-track] ya da
 * [data-share-location] görürse içe aktarır).
 *
 * [data-track]           Harita + durum metni. data-src JSON'u 20 sn'de bir okunur
 *                        (sekme arka plandayken durur). Biçim: App\Services\Tracking\TrackFeed.
 * [data-share-location]  Konumu paylaş: watchPosition + 15 sn'de bir gönderim, ekran kilidi
 *                        (Wake Lock) açık tutulur. Sayfa yenilenirse izin verilmişse kendiliğinden sürer.
 *
 * Harita OpenStreetMap karolarıyla çizilir; işaretler divIcon (görsel dosyası gerekmez).
 * İşaret ve kart stilleri resources/scss/_track.scss'tedir (app.scss ve panel.scss içinde).
 */
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const BUS = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="15" rx="3"/><path d="M4 11h16M8 21v-3M16 21v-3"/></svg>';
const PIN = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><circle cx="12" cy="12" r="4"/></svg>';

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const clock = (date = new Date()) => date.toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' });

export function initTracking(root = document) {
    root.querySelectorAll('[data-track]:not([data-track-ready])').forEach(trackMap);
    root.querySelectorAll('[data-share-location]:not([data-share-ready])').forEach(shareLocation);
}

/* ------------------------------------------------------------------ harita */
function trackMap(el) {
    el.setAttribute('data-track-ready', '');

    const src = el.dataset.src;
    const every = Math.max(10, Number(el.dataset.poll || 20)) * 1000;
    const mapEl = el.querySelector('[data-track-map]');
    const statusEl = el.querySelector('[data-track-status]');
    const updatedEl = el.querySelector('[data-track-updated]');
    let map = null;
    let layer = null;
    let fittedFor = 0;
    let timer = null;
    let failures = 0;

    async function load() {
        if (!document.body.contains(el)) return stop();

        try {
            const res = await fetch(src, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });

            if (res.status === 401 || res.status === 403 || res.status === 404) {
                setStatus('Oturumun sona erdi. Sayfayı yenile.', 'warn');
                return stop();
            }
            if (!res.ok) throw new Error(String(res.status));

            failures = 0;
            render(await res.json());
        } catch (e) {
            failures += 1;
            if (updatedEl && failures > 1) updatedEl.textContent = 'Bağlantı yok; yeniden deneniyor…';
        }
    }

    function setStatus(text, tone) {
        if (!statusEl) return;
        statusEl.textContent = text;
        statusEl.dataset.tone = tone || 'muted';
    }

    function render(data) {
        if (data.status) setStatus(data.status.text, data.status.tone);
        if (updatedEl) updatedEl.textContent = `Güncellendi ${clock()}`;
        if (!mapEl) return;

        const vehicles = (data.vehicles || []).filter((v) => Number.isFinite(v.lat) && Number.isFinite(v.lng));
        const stops = (data.stops || []).filter((s) => Number.isFinite(s.lat) && Number.isFinite(s.lng));
        const points = [...vehicles, ...stops];

        if (!points.length) {
            mapEl.hidden = true;
            return;
        }

        const wasHidden = mapEl.hidden;
        mapEl.hidden = false;

        if (!map) {
            map = L.map(mapEl, { scrollWheelZoom: false, zoomControl: true, attributionControl: true });
            map.attributionControl.setPrefix(false);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
            }).addTo(map);
            layer = L.layerGroup().addTo(map);
        } else if (wasHidden) {
            map.invalidateSize();
        }

        layer.clearLayers();

        stops.forEach((stop) => {
            const icon = L.divIcon({
                className: 'trk-icon',
                html: `<span class="trk-stop${stop.mine ? ' is-mine' : ''}"><span>${stop.order ? escapeHtml(stop.order) : PIN}</span></span>`,
                iconSize: stop.mine ? [36, 36] : [30, 30],
                iconAnchor: stop.mine ? [18, 36] : [15, 30],
            });
            L.marker([stop.lat, stop.lng], { icon, keyboard: false, zIndexOffset: 100 })
                .bindTooltip(`${escapeHtml(stop.name)}${stop.time ? `<small>Alınış ${escapeHtml(stop.time)}</small>` : ''}`, { className: 'trk-tip', direction: 'top', offset: [0, stop.mine ? -34 : -28], permanent: stop.mine === true })
                .addTo(layer);
        });

        vehicles.forEach((vehicle) => {
            const icon = L.divIcon({
                className: 'trk-icon',
                html: `<span class="trk-bus${vehicle.mine ? ' is-mine' : ''}${vehicle.stale ? ' is-stale' : ''}">${BUS}</span>`,
                iconSize: [40, 40],
                iconAnchor: [20, 20],
            });
            L.marker([vehicle.lat, vehicle.lng], { icon, keyboard: false, zIndexOffset: 500 })
                .bindTooltip(`${escapeHtml(vehicle.label)}<small>${escapeHtml(vehicle.sub)}</small>`, { className: 'trk-tip', direction: 'top', offset: [0, -22], permanent: true })
                .addTo(layer);
        });

        // İlk çizimde ve yeni bir işaret eklendiğinde hepsini kadraja al; sonra kullanıcının
        // kaydırdığı görünüme dokunma.
        if (points.length > fittedFor) {
            fittedFor = points.length;
            if (points.length === 1) {
                map.setView([points[0].lat, points[0].lng], 15);
            } else {
                map.fitBounds(L.latLngBounds(points.map((p) => [p.lat, p.lng])), { padding: [44, 44], maxZoom: 15 });
            }
        }
    }

    function start() {
        if (timer) return;
        load();
        timer = setInterval(() => { if (!document.hidden) load(); }, every);
    }

    function stop() {
        clearInterval(timer);
        timer = null;
        document.removeEventListener('visibilitychange', onVisible);
    }

    function onVisible() {
        if (!document.hidden && timer) load();
    }

    document.addEventListener('visibilitychange', onVisible);
    start();
}

/* ------------------------------------------------------- konum paylaşma */
function shareLocation(el) {
    el.setAttribute('data-share-ready', '');

    const url = el.dataset.url;
    const vehicle = Number(el.dataset.vehicle);
    const csrf = el.dataset.csrf || document.querySelector('meta[name="csrf-token"]')?.content || '';
    const key = `gz-share-${vehicle}`;
    const startBtn = el.querySelector('[data-share-start]');
    const stopBtn = el.querySelector('[data-share-stop]');
    const titleEl = el.querySelector('[data-share-title]');
    const statusEl = el.querySelector('[data-share-status]');
    const EVERY = 15000;

    let watchId = null;
    let timer = null;
    let fix = null;
    let fixAt = 0;
    let sentFixAt = 0;
    let sending = false;
    let wakeLock = null;

    const store = {
        get: () => { try { return localStorage.getItem(key) === '1'; } catch (e) { return false; } },
        set: (on) => { try { on ? localStorage.setItem(key, '1') : localStorage.removeItem(key); } catch (e) { /* gizli sekme */ } },
    };

    function ui(state, title, status) {
        el.classList.toggle('is-on', state === 'on');
        el.classList.toggle('is-error', state === 'error');
        if (startBtn) startBtn.hidden = state === 'on';
        if (stopBtn) stopBtn.hidden = state !== 'on';
        if (title && titleEl) titleEl.textContent = title;
        if (status !== undefined && statusEl) statusEl.textContent = status;
    }

    async function keepAwake() {
        if (!('wakeLock' in navigator) || document.hidden || wakeLock) return;
        try {
            wakeLock = await navigator.wakeLock.request('screen');
            wakeLock.addEventListener('release', () => { wakeLock = null; });
        } catch (e) {
            wakeLock = null;
        }
    }

    function start() {
        if (watchId !== null) return;
        if (!('geolocation' in navigator)) {
            ui('error', 'Konum alınamıyor', 'Bu tarayıcı konum vermiyor. Chrome ya da Safari ile aç.');
            return;
        }

        watchId = navigator.geolocation.watchPosition(onFix, onError, { enableHighAccuracy: true, maximumAge: 5000, timeout: 30000 });
        timer = setInterval(flush, EVERY);
        store.set(true);
        keepAwake();
        ui('on', 'Konum paylaşılıyor', 'Konum bekleniyor…');
    }

    function stop(state = 'off', title = 'Konum paylaşılmıyor', status = 'Yola çıkınca "Konumu paylaş"a dokun.') {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        clearInterval(timer);
        timer = null;
        wakeLock?.release?.().catch(() => {});
        wakeLock = null;
        store.set(false);
        ui(state, title, status);
    }

    function onFix(position) {
        fix = position.coords;
        fixAt = Date.now();
        if (Date.now() - sentFixAt > EVERY) flush();
    }

    function onError(error) {
        if (error.code === 1) {
            stop('error', 'Konum izni yok', 'Tarayıcı ayarlarından bu siteye konum izni ver, sonra yeniden dene.');
        } else if (error.code === 2) {
            ui('on', 'Konum paylaşılıyor', 'Konum alınamıyor. Telefonun konum (GPS) ayarı açık mı?');
        }
        // 3 = zaman aşımı: izleme sürer, yeni konum gelince gönderilir.
    }

    async function flush() {
        if (!document.body.contains(el)) return stop();
        if (!fix || sending || fixAt <= sentFixAt) return;

        sending = true;
        const coords = fix;
        const at = fixAt;

        try {
            const res = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({
                    vehicle,
                    lat: coords.latitude,
                    lng: coords.longitude,
                    accuracy: Number.isFinite(coords.accuracy) ? Math.round(coords.accuracy) : null,
                    speed: Number.isFinite(coords.speed) && coords.speed >= 0 ? coords.speed : null,
                    heading: Number.isFinite(coords.heading) && coords.heading >= 0 ? coords.heading : null,
                }),
            });
            const data = await res.json().catch(() => ({}));

            if (res.status === 409) return stop('off', 'Paylaşım kapalı', data.message || 'Konum paylaşımı yalnız yolculuk günü açıktır.');
            if (res.status === 419) return stop('error', 'Sayfayı yenile', 'Oturum yenilenmeli: sayfayı yenileyip yeniden başlat.');
            if (res.status === 401 || res.status === 403) return stop('error', 'Giriş gerekli', 'Oturumun kapanmış. Sayfayı yenileyip yeniden gir.');
            if (!res.ok) throw new Error(String(res.status));

            sentFixAt = at;
            if (data.reason === 'accuracy') {
                ui('on', 'Konum paylaşılıyor', data.message);
            } else {
                ui('on', 'Konum paylaşılıyor', `Son gönderim ${clock()} · ±${Math.round(coords.accuracy || 0)} m. Ekranı açık tut.`);
            }
        } catch (e) {
            ui('on', 'Konum paylaşılıyor', 'İnternet yok; bağlantı gelince gönderilecek.');
        } finally {
            sending = false;
        }
    }

    startBtn?.addEventListener('click', start);
    stopBtn?.addEventListener('click', () => stop());

    document.addEventListener('visibilitychange', () => {
        if (document.hidden || watchId === null) return;
        keepAwake();
        flush();
    });

    // Sayfa yenilendiyse ve izin zaten verilmişse paylaşım kendiliğinden sürer.
    if (store.get() && el.dataset.live === '1') {
        const resume = () => start();
        if (navigator.permissions?.query) {
            navigator.permissions.query({ name: 'geolocation' }).then((p) => (p.state === 'granted' ? resume() : stop())).catch(() => stop());
        } else {
            stop();
        }
    }
}
