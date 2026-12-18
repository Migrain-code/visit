import Offcanvas from 'bootstrap/js/dist/offcanvas';

// Bootstrap mobil menüsü data-* API'siyle çalışır (import edilmesi yeterli).
window.bootstrap = { Offcanvas };

document.addEventListener('DOMContentLoaded', () => {
    stickyHeader();
    backLinks();
    shareButtons();
    joinForm();
    fileInputs();
    installPrompt();
    recaptcha();
    sliders();
    heroSlider();
    tracking();
    resendTimer();
});

registerServiceWorker();

/*
 * Sayfa belli bir noktanın altına kaydırıldı mı?
 *
 * window.scrollY OKUNMAZ: Chrome bunu okurken düzeni yeniden hesaplamak zorunda kalıyor
 * (PageSpeed "zorunlu yeniden düzenleme"). Onun yerine sayfanın başından "offset" piksel
 * aşağıya görünmez bir işaret konur; tarayıcı işaretin ekrandan çıktığını kendisi bildirir.
 */
function onScrolledPast(offset, callback) {
    if (!('IntersectionObserver' in window)) return;

    const marker = document.createElement('div');
    marker.setAttribute('aria-hidden', 'true');
    marker.style.cssText = `position:absolute;top:${offset}px;left:0;width:1px;height:1px;pointer-events:none;`;
    document.body.prepend(marker);

    new IntersectionObserver(([entry]) => {
        // İşaret ekranın ÜSTÜNDEN çıktıysa kaydırılmış demektir (altından değil).
        callback(!entry.isIntersecting && entry.boundingClientRect.top < 0);
    }).observe(marker);
}

/* Üst barın gölgesi */
function stickyHeader() {
    const header = document.getElementById('siteHeader');
    if (!header) return;
    onScrolledPast(10, (past) => header.classList.toggle('is-sticky', past));
}

/*
 * "Geri" düğmeleri: siteden gelindiyse tarayıcı geçmişine döner (kaydırma yeri korunur),
 * doğrudan açıldıysa bağlantının kendi adresine gider.
 */
function backLinks() {
    document.querySelectorAll('[data-back]').forEach((link) => {
        link.addEventListener('click', (event) => {
            let sameSite = false;
            try {
                sameSite = document.referrer !== '' && new URL(document.referrer).origin === window.location.origin;
            } catch (e) {
                sameSite = false;
            }
            if (sameSite && window.history.length > 1) {
                event.preventDefault();
                window.history.back();
            }
        });
    });
}

/* Kısa bildirim ("Bağlantı kopyalandı") */
function toast(message) {
    const el = document.querySelector('[data-toast]');
    if (!el) return;
    el.textContent = message;
    el.hidden = false;
    clearTimeout(el._timer);
    el._timer = setTimeout(() => { el.hidden = true; }, 2400);
}

/* Paylaş: telefonda paylaşım menüsü, yoksa bağlantıyı kopyalar. */
function shareButtons() {
    document.querySelectorAll('[data-share]').forEach((button) => {
        button.addEventListener('click', async () => {
            const url = button.dataset.shareUrl || window.location.href;
            const title = button.dataset.shareTitle || document.title;

            if (navigator.share) {
                try {
                    await navigator.share({ title, url });
                } catch (e) {
                    // Kullanıcı vazgeçti: bir şey yapma.
                }
                return;
            }

            try {
                await navigator.clipboard.writeText(url);
                toast('Bağlantı kopyalandı');
            } catch (e) {
                window.prompt('Bağlantıyı kopyalayın:', url);
            }
        });
    });
}

/*
 * Katılım formu: "Arkadaş ekle" ile kart açılır, çarpı ile kapanır; alttaki çubuk
 * kişi sayısını ve toplam tutarı (kişi × fiyat) günceller. JS kapalıysa form yine
 * gönderilir; arkadaşlar not alanına yazılabilir.
 */
function joinForm() {
    const form = document.querySelector('[data-join-form]');
    if (!form) return;

    const list = form.querySelector('[data-people]');
    const template = form.querySelector('[data-companion-template]');
    const addButton = form.querySelector('[data-add-person]');
    const limitNote = form.querySelector('[data-people-limit]');
    const countEl = form.querySelector('[data-people-count]');
    const totalEl = form.querySelector('[data-total]');
    const max = parseInt(addButton?.dataset.max || '20', 10);
    const money = new Intl.NumberFormat('tr-TR', { maximumFractionDigits: 2 });
    let nextIndex = list ? list.querySelectorAll('[data-person]').length : 0;

    const price = () => {
        const picked = form.querySelector('input[name="tour_departure_id"]:checked');
        const raw = picked ? picked.dataset.price : form.dataset.price;
        const value = parseFloat(raw || '');
        return Number.isFinite(value) ? value : null;
    };

    const refresh = () => {
        const companions = list ? list.querySelectorAll('[data-person]') : [];
        companions.forEach((card, i) => {
            const no = card.querySelector('[data-person-no]');
            if (no) no.textContent = String(i + 2);
        });

        const people = 1 + companions.length;
        if (countEl) countEl.textContent = `${people} kişi`;

        const unit = price();
        if (totalEl) totalEl.textContent = unit === null ? 'Kayıt' : `${money.format(unit * people)} ₺`;

        const full = companions.length >= max;
        if (addButton) addButton.disabled = full;
        if (limitNote) limitNote.hidden = !full;
    };

    addButton?.addEventListener('click', () => {
        if (!template || !list) return;
        if (list.querySelectorAll('[data-person]').length >= max) return;

        const html = template.innerHTML
            .replaceAll('__INDEX__', String(nextIndex++))
            .replaceAll('__NUMBER__', '');
        const holder = document.createElement('div');
        holder.innerHTML = html.trim();
        const card = holder.firstElementChild;
        list.appendChild(card);
        refresh();
        card.querySelector('input')?.focus();
    });

    list?.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-person]');
        if (!remove) return;
        remove.closest('[data-person]')?.remove();
        refresh();
        addButton?.focus();
    });

    form.addEventListener('change', (event) => {
        if (event.target.name === 'tour_departure_id') refresh();

        // Yabancı uyruklu: TC yerine pasaport alanı açılır.
        const foreign = event.target.closest?.('[data-foreign-toggle]');
        if (foreign) {
            const box = foreign.closest('[data-identity]');
            const tc = box?.querySelector('[data-identity-tc]');
            const passport = box?.querySelector('[data-identity-passport]');
            if (tc) tc.hidden = foreign.checked;
            if (passport) passport.hidden = !foreign.checked;
            (foreign.checked ? passport : tc)?.querySelector('input')?.focus();
        }
    });

    // Doğum tarihi "GG.AA.YYYY": noktalar yazarken kendiliğinden gelir (silerken karışmaz).
    form.addEventListener('input', (event) => {
        const input = event.target.closest?.('[data-date-mask]');
        if (!input || (event.inputType || '').startsWith('delete')) return;

        const iso = input.value.trim().match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
        if (iso) {
            input.value = `${iso[3].padStart(2, '0')}.${iso[2].padStart(2, '0')}.${iso[1]}`;
            return;
        }

        const digits = input.value.replace(/\D/g, '').slice(0, 8);
        let out = digits.slice(0, 2);
        if (digits.length > 2) out += `.${digits.slice(2, 4)}`;
        if (digits.length > 4) out += `.${digits.slice(4)}`;
        if (digits.length === 2 || digits.length === 4) out += '.';
        input.value = out;
    });

    refresh();
}

/* Özgeçmiş alanı: seçilen dosyanın adı görünür. */
function fileInputs() {
    document.querySelectorAll('[data-file-input]').forEach((input) => {
        const label = input.closest('label')?.querySelector('[data-file-name]');
        if (!label) return;
        const empty = label.textContent;
        input.addEventListener('change', () => {
            label.textContent = input.files && input.files[0] ? input.files[0].name : empty;
        });
    });
}

/*
 * Uygulama olarak yükleme (PWA). Service worker /sw.js'tedir; sayfaları önbelleğe
 * ALMAZ, yalnız çevrimdışı ekranı ve bildirimleri yönetir.
 */
/*
 * Tur sayfasındaki kayan görseller. Kaydırmayı tarayıcı yapar (scroll-snap: telefonda
 * parmakla kayar); burada yalnız oklar, noktalar, sayaç ve klavye bağlanır.
 */
function sliders() {
    document.querySelectorAll('[data-slider]').forEach((root) => {
        const track = root.querySelector('[data-slider-track]');
        if (!track) return;

        const total = track.children.length;
        const prev = root.querySelector('[data-slider-prev]');
        const next = root.querySelector('[data-slider-next]');
        const dots = [...root.querySelectorAll('[data-slider-dots] button')];
        const counter = root.querySelector('[data-slider-count]');
        const current = () => Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
        const go = (index) => {
            const target = Math.max(0, Math.min(total - 1, index));
            track.scrollTo({ left: target * track.clientWidth, behavior: 'smooth' });
        };

        let frame = 0;
        const update = () => {
            const index = current();
            dots.forEach((dot, i) => dot.setAttribute('aria-current', i === index ? 'true' : 'false'));
            if (counter) counter.textContent = `${index + 1} / ${total}`;
            if (prev) prev.disabled = index <= 0;
            if (next) next.disabled = index >= total - 1;
        };

        track.addEventListener('scroll', () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(update);
        }, { passive: true });
        prev?.addEventListener('click', () => go(current() - 1));
        next?.addEventListener('click', () => go(current() + 1));
        dots.forEach((dot, i) => dot.addEventListener('click', () => go(i)));
        track.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowRight') { event.preventDefault(); go(current() + 1); }
            if (event.key === 'ArrowLeft') { event.preventDefault(); go(current() - 1); }
        });

        update();
    });
}

/*
 * Ana sayfa hero'su: panelde sabitlenen turlar sırayla kayar (görsel + kart + telefondaki
 * çip birlikte değişir). Üstteki çizgiler süreyi gösterir; fare üstündeyken, sekme
 * gizliyken ve "hareketi azalt" açıkken kendiliğinden geçmez. Oklar, klavye ve telefonda
 * yana kaydırma da çalışır. Tek tur varsa hiç başlamaz.
 */
function heroSlider() {
    const root = document.querySelector('[data-hero-slider]');
    if (!root) return;

    const slides = [...root.querySelectorAll('[data-hero-slide]')];
    const total = slides.length;
    if (total < 2) return;

    const cards = [...root.querySelectorAll('[data-hero-card]')];
    const chips = [...root.querySelectorAll('[data-hero-chip]')];
    const bars = [...root.querySelectorAll('[data-hero-bar]')];
    const interval = Number(root.dataset.interval) || 5500;
    const still = window.matchMedia('(prefers-reduced-motion: reduce)');
    let index = 0;
    let elapsed = 0;
    let hovering = false;
    let last = performance.now();

    const paint = () => {
        bars.forEach((bar, n) => {
            const progress = n < index ? 1 : n > index ? 0 : (still.matches ? 1 : Math.min(1, elapsed / interval));
            bar.style.setProperty('--p', progress.toFixed(3));
        });
    };

    const show = (target) => {
        index = (target + total) % total;
        elapsed = 0;
        slides.forEach((el, n) => el.classList.toggle('is-active', n === index));
        [cards, chips].forEach((list) => list.forEach((el, n) => { el.hidden = n !== index; }));
        paint();
    };

    const loop = (now) => {
        const step = Math.min(100, now - last);
        last = now;
        if (!hovering && !still.matches && !document.hidden) {
            elapsed += step;
            if (elapsed >= interval) show(index + 1);
        }
        paint();
        requestAnimationFrame(loop);
    };

    root.querySelector('[data-hero-prev]')?.addEventListener('click', () => show(index - 1));
    root.querySelector('[data-hero-next]')?.addEventListener('click', () => show(index + 1));
    root.addEventListener('mouseenter', () => { hovering = true; });
    root.addEventListener('mouseleave', () => { hovering = false; });
    root.addEventListener('focusin', () => { hovering = true; });
    root.addEventListener('focusout', () => { hovering = false; });
    root.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowRight') show(index + 1);
        if (event.key === 'ArrowLeft') show(index - 1);
    });

    // Telefonda yana kaydırma: dikey kaydırmaya dokunulmaz, yalnız belirgin yatay hareket sayılır.
    let startX = null;
    let startY = 0;
    root.addEventListener('touchstart', (event) => {
        startX = event.touches[0].clientX;
        startY = event.touches[0].clientY;
    }, { passive: true });
    root.addEventListener('touchend', (event) => {
        if (startX === null) return;
        const dx = event.changedTouches[0].clientX - startX;
        const dy = event.changedTouches[0].clientY - startY;
        startX = null;
        if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.5) show(index + (dx < 0 ? 1 : -1));
    }, { passive: true });

    paint();
    requestAnimationFrame(loop);
}

function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) return;
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

/*
 * "Telefonuna ekle" kartı (mobil menüde): Android/Chrome yükleme önerisini yakalar;
 * iPhone Safari'de "Paylaş → Ana Ekrana Ekle" tarifini gösterir. Zaten uygulama olarak
 * açıldıysa hiç görünmez. Açılır pencere yok.
 */
function installPrompt() {
    const card = document.querySelector('[data-install]');
    if (!card) return;

    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (standalone) return;

    const button = card.querySelector('[data-install-button]');
    const hint = card.querySelector('[data-install-hint]');
    let deferred = null;

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferred = event;
        card.hidden = false;
    });

    window.addEventListener('appinstalled', () => { card.hidden = true; });

    const ua = window.navigator.userAgent;
    const isIos = /iPhone|iPad|iPod/.test(ua) || (ua.includes('Macintosh') && 'ontouchend' in document);
    const isSafari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS/.test(ua);

    if (isIos && isSafari) {
        card.hidden = false;
        if (hint) hint.textContent = 'Safari\'de Paylaş düğmesine, sonra "Ana Ekrana Ekle"ye dokun.';
        if (button) button.hidden = true;
    }

    button?.addEventListener('click', async () => {
        if (!deferred) return;
        deferred.prompt();
        try {
            await deferred.userChoice;
        } catch (e) {
            // yok say
        }
        deferred = null;
        card.hidden = true;
    });
}

/*
 * reCAPTCHA — İSTEĞE BAĞLI yükleme.
 *
 * Google betiği sayfa açılışında yüklenmez (~700 KB, 1 sn'den fazla işlemci). Ziyaretçi
 * forma dokununca iner; form doldurulurken hazır olur.
 *
 * v3: jeton GÖNDERİM ANINDA alınır. Jeton iki dakikada geçersizleşir; sayfa açılışında
 *     alınsaydı formu yavaş dolduran kullanıcının jetonu çoktan ölmüş olurdu.
 * v2: kutucuk görünür olmalı; form ekrana yaklaşınca yüklenir.
 *
 * Betik yüklenemezse form OLDUĞU GİBİ gönderilir; kullanıcı üçüncü taraf bir betiğe
 * rehin kalmaz. Sunucu kendi politikasına göre karar verir.
 */
function recaptcha() {
    const cfg = window.__recaptcha;
    if (!cfg || !cfg.siteKey) return;

    // Şablon "src" göndermese bile adres anahtardan üretilir: derlenmiş dosyalar ile
    // şablonların farklı sürümde kaldığı bir dağıtımda form jetonsuz gidip reddedilmesin.
    const version = cfg.version || 'v3';
    const src = cfg.src || (version === 'v2'
        ? 'https://www.google.com/recaptcha/api.js'
        : `https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(cfg.siteKey)}`);

    const forms = document.querySelectorAll('form[data-recaptcha]');
    if (!forms.length) return;

    let loading = null;
    const load = () => loading || (loading = new Promise((resolve, reject) => {
        if (window.grecaptcha && window.grecaptcha.execute) {
            resolve();
            return;
        }
        const script = document.createElement('script');
        script.src = src;
        script.async = true;
        script.onload = resolve;
        script.onerror = reject;
        document.head.appendChild(script);
    }));
    const warmUp = () => load().catch(() => {});

    forms.forEach((form) => {
        ['focusin', 'pointerdown', 'touchstart'].forEach((ev) => form.addEventListener(ev, warmUp, { once: true, passive: true }));

        if (version === 'v2') {
            if ('IntersectionObserver' in window) {
                const observer = new IntersectionObserver((entries) => {
                    if (entries.some((entry) => entry.isIntersecting)) {
                        observer.disconnect();
                        warmUp();
                    }
                }, { rootMargin: '300px' });
                observer.observe(form);
            } else {
                warmUp();
            }
            return;
        }

        const field = form.querySelector('input[name="g-recaptcha-response"]');
        if (!field) return;

        let tokenReady = false;

        form.addEventListener('submit', (event) => {
            if (tokenReady) return;                       // ikinci tur: gerçekten gönder
            event.preventDefault();

            const send = () => { tokenReady = true; form.requestSubmit(); };

            load()
                .then(() => new Promise((resolve) => window.grecaptcha.ready(resolve)))
                .then(() => window.grecaptcha.execute(cfg.siteKey, { action: cfg.action }))
                .then((token) => { field.value = token; })
                .catch(() => {})
                .finally(send);
        });
    });
}

/*
 * Yolculuğum / Şoför: harita ve konum paylaşımı ayrı dosyadadır (Leaflet); yalnız bu
 * sayfalarda iner.
 */
function tracking() {
    if (!document.querySelector('[data-track], [data-share-location]')) return;
    import('./track.js').then((m) => m.initTracking()).catch(() => {});
}

/* Kod ekranı: "Yeni kod (42 sn)" geri sayımı; süre bitince düğme açılır. */
function resendTimer() {
    const button = document.querySelector('[data-resend]');
    if (!button) return;

    let left = Number(button.dataset.wait || 0);
    if (left <= 0) return;

    const tick = setInterval(() => {
        left -= 1;
        if (left <= 0) {
            clearInterval(tick);
            button.disabled = false;
            button.textContent = 'Yeni kod gönder';
        } else {
            button.textContent = `Yeni kod (${left} sn)`;
        }
    }, 1000);
}
