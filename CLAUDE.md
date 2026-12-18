# RTEÜ Geziyor — devir notu (Claude için)

Bu dosya, projeye yeni bir Claude oturumunda devam edilsin diye yazıldı. Proje önce `~/Desktop/montaj`
(DOST MONTAJ) altyapısından "Visit Tur" olarak kuruldu, sonra **kökten sadeleştirilip** öğrenci
gezi topluluğu **RTEÜ Geziyor** için tek sayfalık site + mobil odaklı operasyon paneline dönüştürüldü.

Kullanıcı Türkçe yazar, kısa ve gündelik mesajlar atar. İşi baştan sona devretmeyi sever ("bitince
bana bildir"). Cevapları Türkçe ver.

---

## Kesin kurallar (ihlal etme)

- **Veritabanı paylaşımlı.** Yerel MySQL (`127.0.0.1`, `root`) kullanıcının başka projelerini de barındırır.
  Bu projenin veritabanı **`visit_tur`**. Hiçbir koşulda `migrate:fresh`, `migrate:refresh`, `migrate:reset`,
  `db:wipe` çalıştırma. Yalnız `php artisan migrate` (eklemeli) ve idempotent seeder'lar.
- **Testler yalnız bellek içi SQLite.** `tests/TestCase.php` bağlantı farklıysa testi durdurur.
  `php vendor/bin/phpunit` ile çalıştır.
- Yerel sunucu: **8010** (`php artisan serve --port=8010`); kullanıcı 8000'de de aynı projeyi açmış olabilir.
- **`~/Desktop/montaj` ayrı ve canlı bir projedir**, oraya yazma.
- Commit / push yalnız kullanıcı isteyince.

## Proje nedir (sadeleştirilmiş hâli)

**Site (Aralık 2026 yeniden tasarım):** ana sayfa (hero, en çok 10 tur kartı, nasıl katılırım, Instagram).
Hero sol paneli masaüstünde "A · Yayla yolu" manzarası (`partials/hero-scene`: güneş, bulut çizgileri, akan yol, eve
çıkan sarı nokta; telefonda gizli). "Nasıl katılırım?" = bento (`.bento-*`: büyük lacivert kart + `partials/bento-road`,
3 adım, fotoğraf kutusu + `fact_1_text` etiketi, altta 4 "neden" kartı; telefon/tablet 2, masaüstü 4 sütun). Süs
hareketleri `.scene-*` (hareket azaltmada durur). Seçim 18.12.2026: hero A + nasıl 5.
tur sayfası `/tur/{id}-{slug}` (`TourController`, program/dahil/hariç/gereksinim), katılım formu `/katil?tur=` (başvuran +
arkadaşlar `companions` + `pickup_point`, `contact.store`'a gider), `/iletisim`, `/is-basvurusu`.
**Katılım formunda kişi bilgileri** (`App\Support\Site\JoinFields`, Site ayarları → "Katılım formu" sekmesi, her alan
Zorunlu/İsteğe bağlı/Sorma; varsayılan TC + doğum tarihi + cinsiyet zorunlu, arkadaş telefonu isteğe bağlı): TC (yabancıysa
kutu → pasaport), doğum tarihi (GG.AA.YYYY, `data-date-mask`), cinsiyet; görünüm `partials/person-details`, kurallar
`StoreReservationRequest::personRules` (aynı TC formda tekrar edemez, hata tekrar edende). Başvuranınki
`reservation_requests.applicant` (json), arkadaşlarınki `companions[]` içinde; `ReservationRequest::people` hepsini verir,
"Gruba dönüştür" (`Groups\Form::fillFromRequest`) yolcu kartlarına doldurur. Talepler ekranında TC maskeli; e-postada
TC yok. Biniş: seçenek çipleri + "Listede yoksa yaz" (`pickup_other` seçimin önüne geçer). Testlerde yalnız ad soran
eski form için `TestCase::askOnlyNamesInJoinForm()`.
**Instagram bandı** (`App\Services\Instagram\InstagramFeed`): Site ayarları → Marka'daki "Instagram erişim anahtarı"
(`instagram_token`, tür `secret`: tarayıcıya hiç gitmez, boş kaydet = eskisi kalır, yalnız süper yönetici; "Şimdi çek",
"Anahtarı kaldır") ile `graph.instagram.com/me/media`'dan son 8 gönderi; görseller `public` diskte `instagram/`
(WebP, video → kapak), liste `instagram_feed` ayarında. `instagram:sync` saat başı :17 (`InProcess`), anahtar 7 günde bir
`refresh_access_token` ile yenilenir (60 gün geçerli). Hata `instagram_error`'a yazılır, eski gönderiler kalır; anahtar
log'a/mesaja yazılmaz (`safeMessage`). Anahtar yoksa/boşsa bant tur görsellerini gösterir. Tasarım kaynağı:
artifact tuvali (bkz. hafıza `redesign-plan`). Site metinleri `App\Support\Site\TourCopy`, ikonlar `partials/icon`.
Tur listesi/takvim/blog/galeri/SEO modülü vb. eskiden kaldırıldı; eski tabloları DB'de duruyor.

**PANEL (`/panel`, giriş `/giris`) — Livewire 4 tam sayfa bileşenleri. Filament 18.12.2026'da TAMAMEN kaldırıldı**
(paket, `app/Filament`, sağlayıcı, tema, `public/{js,css,fonts}/filament` yok; `livewire/livewire` artık doğrudan bağımlılık).
`app/Livewire/Panel/*` + `resources/views/livewire/panel/*`, düzen `layouts/panel.blade.php`, stil
`resources/scss/panel.scss` (kendi tasarım sistemi, `p-` önekli sınıflar), JS `resources/js/panel.js` (SW kaydı, push
aboneliği, `installApp`/`pushToggle` Alpine bileşenleri, `data-logout`, `data-share`). Rotalar `routes/panel.php`
(ara katman takma adı `panel.access`). Menü
`App\Support\Panel\Navigation` (yönetici: Pano·Turlar·+·Kasa·Daha fazla; personel: Ana sayfa·Gruplarım·+·Turum·Kazancım;
"Linklerim" yan menüde Para altında, telefonda Kazancım/Ana sayfa/Daha fazla'dan).
Ortak taban `PanelPage` (`page()`, `toast()`, `flash()`). Yolcu kaydı mantığı `App\Services\Groups\GroupSaver`.
Hazır roller `App\Support\Panel\StaffRoles`. Yoklama: `passengers.boarded_at/boarded_by`; araç rehberi yalnız kendi
aracını görür. `redirectGuestsTo` → `panel.login`.
**Eski `/admin` adresleri** `routes/web.php`'de yeni panele yönlenir (`/admin/login` → `/giris`, `/admin/*` →
`/panel`); `/admin/manifest.webmanifest`, `admin.manifest` (yolcu listesi) ve `admin.job-application.cv` rotaları
adlarıyla duruyor. Sistem komutları `/panel/sistem` (`Panel\SystemCommands`, onay penceresiyle; durum bilgisi
`App\Support\Console\SystemStatus`). **Araç geçmişi** Filo ekranında (`Panel\Fleet::history`, araç başına gittiği turlar,
yolcu/koltuk, ücret). Gruplar araması TC'yi de bulur. **Tur galerisi:** `tour_departures.gallery` (json, kapak hariç, en çok
`GALLERY_MAX`=30), `TourDeparture::slides` = kapak + galeri; formda `#[Locked] image/gallery` (istemci yol yazamaz),
yükleme `tours/gallery/` (WebP), kaydedince çıkarılanlar diskten silinir; sitede `[data-slider]` (scroll-snap +
`app.js sliders()`). **Öne çıkan turlar:** `is_featured` (BİRDEN ÇOK, en çok `TourDeparture::FEATURED_MAX`=6 yaklaşan tur;
`toggleFeatured()` yalnız kendi bayrağını çevirir, `featuredCount()`), Turlar listesinde 📌 (`Tours\Index::pin`,
`reorder` yetkisi; kartın içinde sağda yuvarlak düğme). Ana sayfa (`HomeController` → `featuredTours`): sağdaki büyük
görsel + kart sabitlenen turların slider'ı (`[data-hero-slider]`, `app.js heroSlider()`: 5,5 sn, ilerleme çubukları,
oklar, ←/→, kaydırma, üstüne gelince/sekme gizliyken durur, reduced-motion); telefonda görselin turu `hero-chip`.
Tek tur sabitliyse slider yok; hiç yoksa ayarlardaki `hero_image` + sıradaki tur. Göç
`2026_12_18_000001_add_gallery_and_featured_to_tour_departures`. Panel düzeninde ızgara yalnız `.p-app.has-side`
(misafir/giriş ekranı tam genişlik).

**PWA:** `/manifest.webmanifest` (site) ve `/panel/manifest.webmanifest` (panel; eski `/admin/manifest.webmanifest` de
buna gider), `PwaController`; `public/sw.js` (yalnız gezinmede ağ-önce + `offline.html`; push ve tıklama), simgeler
`public/images/brand/{icon-192,icon-512,icon-maskable-512,badge-96}.png`.

**Bildirimler (Web Push + veritabanı, KUYRUKTA, `afterCommit`):** `App\Notifications\PanelNotification` tabanı,
türler `App\Support\Notifications\NotificationType`, gönderim noktaları `App\Support\Notifications\Notify`.
Paket `laravel-notification-channels/webpush` (VAPID `.env`'de; `config/webpush.php` uç nokta izin listesi = SSRF
koruması). Abonelik `PushSubscription` (çıkışta, hesap kapanınca/silinince silinir). Kişi tercihi
`users.notification_preferences`. Kuyruk `routes/console.php`'de her dakika `queue:work --stop-when-empty`
(InProcess); rehber hatırlatması `tours:remind-guides` 20:00, `requests:remind-overdue` (24 saattir aranmamış talep,
09–21 saat başı, talep başına bir kez), `groups:remind-unpaid` 10:00 (kalkışa 3 gün kala ödemesi eksik grup),
`reports:daily-summary` 08:30 (raporları görene günlük özet; sessiz günde gitmez). Yeni grup kaydı →
`Notify::groupCreated` (GroupSaver). Tekrar önleme önbellek anahtarlarıyla (`notify:*`).
Kilit ekranı metninde kişisel veri YOK (`detail` yalnız panelde; grup adı da kişisel sayılır).

### Veri modeli — TUR = TARİHLİ TEK GEZİ

Katalog/sefer ayrımı kaldırıldı. `App\Models\TourDeparture` (tablo `tour_departures`) artık **turun kendisidir**:
`title, image, badge, short_description, description, starts_at, ends_on, price, meeting_point, sort_order, status,
is_public, guide_id`. `tour_id` sütunu kaldı ama boş/kullanılmıyor (`tours` tablosu artık okunmaz). Sınıf adı
geçmişten kalma; panelde/sitede adı "Tur". Ana sayfa sırası `sort_order` (Turlar → "Sitedeki sıra").
Tur formu (`Panel\Tours\Form`) açıklamayı düz metin olarak düzenler: boş satır = paragraf, `• `/`- ` satırı = madde
listesi (`htmlToText`/`textToHtml`, kaydedince `<ul><li>` korunur). Rozetler `TourDeparture::BADGES`.

**Yolcu Ekle** (`Panel\Groups\Form`, kurallar `GroupSaver::rules`): tur seç → yolcu kartlarını gir (ad, soyad, TC, telefon, nereden
binecek, cinsiyet, doğum tarihi, not) → kaydet → bir **grup** olur. Ad boşsa `TourGroup::nextName()` "Grup 1, 2…" verir.
İletişim kişisi/telefonu ve biniş özeti **ilk yolcudan/yolculardan türer** (`TourGroup::refreshPassengerCount`).
`passengers.pickup_point` yolcu başına; "Nereden binecek" serbest metin + `datalist` önerileri (turun noktaları).
**Yaş yerine doğum tarihi:** `passengers.birth_date` (`App\Support\BirthDate`: `12.05.2004`, `12/5/2004`, `12052004`,
`2004-05-12` okur; 1900'den önce/gelecek tarih hatalı; formda `x-mask="99.99.9999"`). `age` sütunu eski kayıtlar için
durur (`Passenger::age_years`, `birth_label` "12.05.2004" ya da "21 yaş"). Göç `2026_12_22_000001_add_birth_date_and_join_details`
(`birth_date` + `reservation_requests.applicant`). Aynı TC formda iki satıra yazılamaz (`GroupSaver::notRepeated`; `distinct`
satır satır yazılan anahtarlarda ÇALIŞMAZ), aynı turda başka grupta da olamaz (`uniqueInDeparture`).

### Çekirdek kural: GRUP BÖLÜNMEZ

Araç ataması **grupta** (`tour_groups.departure_vehicle_id`). Dağıtım önceliği: (1) en çok yolcu, (2) **en az araç**
(22 yolcu 26'lık tek araca sığıyorsa oraya gider), eşitlikte en az koltuk, (3) araçları liste sırasıyla doldur.
Elle "Taşı" = sabitle; "Baştan dağıt" sabitlenenlere dokunmaz. Grup büyürse / araç küçülür ya da silinirse
gruplar araçtan çıkarılır (silinmez). Kalkışa 48 saat kala (`auto_allocate_hours`) `tours:allocate-upcoming` saat başı.

**Turun araçları** (`Panel\Tours\Vehicles`, `/panel/turlar/{id}/araclar`): "Araç ekle" (filodan seç → ad/koltuk/
plaka/şoför dolar; ücret, rehber, not, görevli koltuğu), düzenle (yerinde), kaldır (grupları bekleyenlere döner),
"Otomatik yerleştir" (keepExisting: true), "Baştan dağıt", "Taşı" (sabitler), "Geri al". Değiştirmek `allocate`
yetkisi ister; bütün yolcuyu gören diğerleri yalnız bakar. `departure_vehicles.cost` ve `guide_id` buradan girilir.

### Yetkiler (`app/Enums/Permission.php`) — rol yok, kişi başına kutu

`users.is_super_admin` + `users.permissions` (json). Yetkiler: `tours.manage`, `vehicles.manage`,
`allocation.manage`, `groups.create` (yalnız kendi girdiği grubu düzenler/siler), `groups.manage`, `requests.manage`
(iletişim talepleri + iş başvuruları), `commissions.manage`, `reports.view`, `users.manage`, `settings.manage`.
Yardımcılar `User` modelinde (`managesTours()`, `managesOperations()`, `registersGroups()`, `seesPassengers()`…).
**Bütün yolcu verisini görenler** (`Permission::passengerAccess`): tours.manage, allocation.manage, groups.manage,
reports.view, commissions.manage. **Yalnız `groups.create` olan personel sınırlıdır:** Turlar / Filo / Kasa menülerini görmez, Gruplar'da yalnız kendi girdiklerini görür (`TourGroup::scopeVisibleTo`), Yolcu
Ekle'de her açık turu seçebilir. **Yetkisiz hesap = rehber:** yalnız rehberi olduğu turları (turun `guide_id`'si ya da
bir aracının `guide_id`'si) ve kendi kazancını görür (`scopeVisibleTo`, `isGuideOf`, `seesTourList`). Eski `role` sütunu DB'de duruyor, kullanılmıyor.
Yetki yöneticisi süper yöneticiyi düzenleyemez; kimse kendini silemez. Testte kullanıcı değiştirmek için
`tests/TestCase::actingAs` oturumu sıfırlar.

### Komisyon ve kasa

- `tour_commissions` (tur × personel benzersiz, `amount`): tur ekranında **Komisyon** penceresi
  (`Panel\Tours\Show::openCommission/saveCommission`): "Tümüne uygula" + personel başına kutu; boş = silinir.
- Kazancım (`Panel\Earnings`): herkes yalnız kendininkini görür. Komisyonlar (`Panel\Commissions`): toplam,
  personele/tura göre, dönem ve kişi seçimi (`reports.view`).
- `tour_ledger_entries` (income/expense): tur ekranında **Gelir / gider** (`openLedger/saveLedger`) ve Kasa ekranında.
- **Kasa** (`Panel\Cash`): Gelir = kayıtlı yolcu × `price` + ekstra gelir; Gider = araç ücretleri + komisyon + ekstra
  gider; Kalan. Ay = turun kalkış tarihi. Toplamlar `TourDeparture::scopeWithFinanceStats` alt sorgularıyla.

### Buluşma noktaları

- `tour_departures.meeting_points` (json, en çok `TourDeparture::MEETING_POINTS_MAX`=10): `[{name, time, map, link}]`,
  sırası aracın uğrama sırası; `meeting_point` = ilk noktanın adı (yolcu listesi, hatırlatma, rehber ekranları okur).
  Boşsa eski tek satırlık `meeting_point` tek nokta sayılır (`meeting_point_list` erişimcisi; `embed` + `directions` hazır).
- Tur formu "3 · Buluşma noktaları": ad, alınış saati, **harita kodu** (Google "Haritayı yerleştir" iframe'i, adresi ya
  da koordinat) ve **yol tarifi bağlantısı** (Google/Apple/Yandex). `App\Support\Maps\MapLocation` doğrular; HAM HTML
  saklanmaz/basılmaz, yalnız Google yerleştirme adresi ya da "enlem,boylam" saklanır, iframe'i görünüm yazar.
  Yol tarifi yoksa koordinata, o da yoksa yer adına `maps/dir` açılır. İletişim sayfasındaki `map_embed` de aynı süzgeçten geçer.
- Biniş seçenekleri (`TourDeparture::pickup_options`): turun nokta adları; yoksa ayarlardaki `pickup_points()`.
  Katılım formu (tur seçiliyse) ve Yolcu ekle bunu kullanır.

### Kayıt linkleri

- `referral_links` (`code` = adın ilk kelimesi + 8 rakam, `user_id`, `tour_departure_id`, `clicks`). Adres
  `/katil?tur=9&ref=ahmet12345678` (`ReferralLink::url`). Ekran `Panel\Links` (`/panel/linkler`, `panel.links`): HERKES
  (rehber dahil) kayda açık tur için link oluşturur; personel yalnız kendininkini, **süper yönetici herkesinkini** görür
  (kişi süzgeci). Personel × tur başına tek geçerli link (`ReferralLink::forStaff`/`currentFor`); süresi ya da
  kontenjanı dolunca yenisi açılır. "Yeni link" bir pencere (`openCreate`, `renew` turu seçili açar): tur seçimi
  aranabilir `x-panel.combobox` (Alpine `panelCombo`, `panel.js`; Türkçe harf katlamalı arama, ok/Enter/Esc; dışa
  `$wire.entangle`), kontenjan kutusu + 5/10/20/50 hızlı seçim. Sekmeler "Geçerli" / "Biten".
- **Kontenjan:** `referral_links.quota` (personel girer, varsayılan `DEFAULT_QUOTA`=10, en çok `MAX_QUOTA`=500; boş =
  sınırsız, eski linkler). Talep sayısı kontenjana ulaşınca link biter (`endReason()`: closed/expired/full/staff,
  etiketi `END_LABELS`). Site: dolan link `referral-expired` görünümünde "kontenjanı doldu" der; gönderim
  `ContactController::store`'da `lockForUpdate` ile yeniden sayılır (aynı anda gelenler aşamaz), dolmuşsa normal forma
  döner (`StoreReservationRequest::linkEndedMessage`). Göç `2026_12_20_000001_add_quota_to_referral_links`.
- **Linkten gelenler:** karttaki "talep" kutusu `openRequests` penceresini açar (son 100 talep, durum, Ara/WhatsApp).
  Telefon yalnız talep yöneticisine ya da talep o kişiye atanmışsa görünür; başkasının linki açılamaz (`scope()`).
  Kart döngüsünde Livewire özelliğiyle aynı adlı değişken kullanma (`$quota` gölgeleme hatası yaşandı → `$cap`).
- **Silme (yumuşak, `deleted_at`):** karttaki çöp kutusu → onay penceresi (`confirmDelete/delete`, sahibi ya da süper
  yönetici). Link listeden kalkar ve kayıt almaz (sitede `removed` → "Bu bağlantı artık kullanılmıyor"); talepler, gruplar,
  komisyon (`referred_by`'dan hesaplanır) durur, üstteki toplamlar silinenleri de sayar ("silinen N link dahil").
  Site/talep/grup ilişkileri `withTrashed()`; `generateCode` silinenlerin kodunu da benzersiz sayar.
- **Süre (SAAT):** tabloda yok; `created_at + setting('referral_link_hours', 168)` (`ReferralLink::hours()`,
  `durationLabel()` "7 gün"/"36 saat", kalan süre "2 gün 5 saat / 5 saat / 40 dk kaldı", yukarı yuvarlanır) ve tur
  kalkınca/kayda kapanınca ya da sahibi kapatılınca biter (`isActive`). Ayar Site ayarları → Operasyon'da, `'super' => true`:
  yalnız süper yönetici kaydeder (`Settings::superOnlyKeys`). Değişince bütün linklere uygulanır. Eski `referral_link_days`
  göç `2026_12_21_000001` ile gün × 24 saate çevrildi.
- **Site:** geçerli ref → linkin turu açılır (`?tur=` yok sayılır), tarayıcı başına bir "açılma" (oturum anahtarı),
  form gizli `ref` taşır. Geçersiz/süresi dolmuş → `referral-expired` görünümü (200, noindex) + normal forma düğme.
  Gönderimde süresi dolmuşsa `StoreReservationRequest` hata + `redirect` = `/katil?tur=X` (girdiler korunur).
- **Talep:** `reservation_requests.referral_link_id/referred_by`, `assigned_to` = linkin sahibi, durum "Yeni" kalır.
  Sahibe `RequestAssigned` ("Linkinden yeni kayıt geldi", `fromLink`), yöneticilere `ReservationRequested` (sahip hariç).
  Gruba dönüşünce `GroupSaver` `tour_groups.referral_link_id/referred_by`'ı taşır ("Getiren: …").
- **Komisyon:** `tour_departures.referral_commission` (kişi başı; tur formunda yalnız `commissions.manage`). Ödemesi
  TAMAMLANAN (`TourGroup::scopeFullyPaid`: iptal değil, `total_price` dolu, ödenen ≥ tutar) gruplardaki yolcu ×
  oran → getirenin `tour_commissions` satırı. `referral_amount` linkten gelen kısımdır; yeniden hesapta
  `amount = amount − eski + yeni` (elle yazılan fark korunur). `App\Services\Referrals\ReferralCommission`: grup
  `saved/deleted` ve tur `updated` (oran değişince) olaylarında `DB::afterCommit` ile baştan hesaplar; artınca
  `CommissionWritten`. `refreshPassengerCount` sessiz kaydeder ama GroupSaver'daki `save()` olayı işlem bitince çalışır.
- Göç `2026_12_19_000001_add_referral_links`, testler `tests/Feature/ReferralLinkTest.php`.

### Canlı takip + SMS kodla giriş

- **Giriş:** `App\Services\Tracking\PhoneLogin` (6 haneli kod, 5 dk, 5 deneme, numaraya 60 sn'de bir / günde 6; önbellekte
  HMAC; kayıtsız numaraya SMS GİTMEZ ama yanıt aynıdır). Ortak akış `Http\Controllers\Tracking\PhoneLoginController`;
  `TripController` (`/yolculugum`, çerez `gz_yolcu` 30 gün) ve `DriverController` (`/sofor`, çerez `gz_sofor` 7 gün).
  Çerez şifreli, içinde yalnız normalize telefon (`App\Support\Phone`: "5321112233"). Panel hesabı açılmaz.
- **SMS:** `App\Services\Sms\SmsSender` → `NetgsmSms` (`SMS_DRIVER=netgsm`, OTP uç noktası, Basic auth, ASCII ≤155) ya
  da `LogSms` (yalnız production DEĞİLKEN hazır; kodu ekranda gösterir). `phone_login_enabled()` site bağlantılarını açar.
- **Eşleştirme:** yolcu = `passengers.phone` ya da `tour_groups.contact_phone` (`TravelerTrips`; iletişim kişisi bütün
  grubu görür); şoför = `departure_vehicles.driver_phone`, 7 gün içinde kalkan tur (`DriverVehicles`).
- **Konum:** `vehicle_positions` (`VehiclePosition`, MassPrunable 2 gün, `model:prune` 00:30). Yazan uçlar
  `driver.location` (şoför çerezi) ve `panel.location` (aracın/turun rehberi ya da `allocation.manage`,
  `Panel\LocationController::canShare`). Kurallar `Tracking::rules/receive`: pencere dışı 409, 8 sn'den sık yazılmaz,
  doğruluk > 1000 m yazılmaz. Pencere `Tracking::window`: ilk alınış (ya da kalkış) − 3 sa → dönüş günü sonu.
- **Tahmin:** `Tracking::etaFor` (mesafe × 1,3 ÷ son 10 dk hızı, 30–80 km/sa, yoksa 40; 10 dk'dan eski konumda süre yok;
  < 0,3 km "noktanda"; bindiyse "Araçtasın"). Noktanın koordinatı harita kodundan/bağlantıdan (`MapLocation::coordinates`).
- **Harita:** `TrackFeed` JSON (`trip.location/{group}`, `panel.tours.map.data`); `resources/js/track.js` (Leaflet + OSM,
  divIcon, 20 sn'de bir, sekme gizliyken durur; paylaşımda watchPosition + 15 sn + Wake Lock + localStorage ile süreklilik),
  app.js/panel.js yalnız `[data-track]`/`[data-share-location]` varsa içe aktarır (panelde MutationObserver). Stiller
  `_track.scss` (app.scss + panel.scss). Görünümler `resources/views/tracking/*`, panel `Panel\Tours\LiveMap`
  (`/panel/turlar/{id}/harita`, şoföre WhatsApp bağlantısı), Turum'da paylaşım kartı (`wire:ignore` + `wire:key`).
- Hız sınırları `otp`, `otp-verify`, `location` (`AppServiceProvider`; konumda kişi başına). Testler `tests/Feature/TrackingTest.php`.
- PWA sınırı: konum yalnız sayfa açıkken gider (arka plan yok). Yerel QA'da kod ekranda görünür, 60 sn bekleme sürer.

## Çalıştırma

```bash
cd ~/Desktop/projelerim/visit
php artisan serve --port=8010        # site: http://127.0.0.1:8010  panel: /panel (giriş /giris)
npm run build                        # SCSS/JS değişince (public/build depoya dahil)
php vendor/bin/phpunit               # 480 test, hepsi geçiyor
```

- **Yerel yönetici:** `admin@example.com` / `password` (süper yönetici). Canlıda zayıf parolayla hesap
  oluşturulmaz (`AdminUserSeeder`).
- Tohum: `AdminUserSeeder`, `ImageSeeder` (site/hero + tur görselleri), `SettingsSeeder` (RTEÜ Geziyor varsayılanları),
  `VehicleSeeder`, `TourSeeder` (6 örnek tur, önümüzdeki hafta sonlarına tarihli; tur varsa dokunmaz),
  `DemoOperationSeeder` (yalnız production değilken, ilk tura örnek gruplar).
- Yerel `visit_tur`'da eski Visit Tur seferleri hâlâ duruyor (Ayder, Uzungöl…): başlık ve fiyatları tur kayıtlarına
  kopyalandı. **1 numaralı tur (Ayder, 25.09.2026) örnek verilerle dolu:** 250 yolcu / 51 grup, 12 araç (plaka,
  şoför, ücret, ilk ikisinde rehber), 4 personel (elif@/kerem@/zeynep@/burak@ornek.test, parola `parola1234`),
  komisyonlar, kasa hareketleri, dağıtım yapılmış. Raporlar bu turla dolu görünür; kullanıcı isterse silinir.

## Teknik yığın

Laravel 12 · PHP 8.2 · Livewire 4 (panel) · MySQL · Vite 7 · Bootstrap 5 (yalnız reboot/grid/forms/buttons/modal/
offcanvas) + SCSS (site) · panel kendi SCSS'i (`panel.scss`; Tailwind yok) · Font Awesome 7 (`icons.scss`, engellemeyen yükleme) · font: Plus Jakarta Sans (@fontsource,
800 ağırlığı başlıklar için). Saat dilimi `Europe/Istanbul`. Cache/session/queue `database`.

## Dosya haritası

| Ne | Nerede |
| --- | --- |
| Tur (tarihli gezi) modeli, koltuk + kasa hesapları | `app/Models/TourDeparture.php` |
| Turlar (liste/özet/form, komisyon & kasa pencereleri) | `app/Livewire/Panel/Tours/{Index,Show,Form}.php` |
| Yolcu Ekle / gruplar | `app/Livewire/Panel/Groups/{Form,Index}.php`, `app/Services/Groups/GroupSaver.php` |
| Turun araçları + dağıtım | `app/Livewire/Panel/Tours/Vehicles.php` |
| Filo + araç geçmişi | `app/Livewire/Panel/Fleet.php` |
| Kasa / Komisyonlar / Kazancım | `app/Livewire/Panel/{Cash,Commissions,Earnings}.php` |
| Canlı takip + SMS giriş | `app/Services/Tracking/`, `app/Services/Sms/`, `app/Http/Controllers/Tracking/`, `app/Http/Controllers/Panel/LocationController.php`, `app/Livewire/Panel/Tours/LiveMap.php`, `resources/views/tracking/`, `resources/js/track.js`, `resources/scss/_track.scss` |
| Kayıt linkleri + link komisyonu | `app/Livewire/Panel/Links.php`, `resources/views/components/panel/combobox.blade.php`, `app/Models/ReferralLink.php`, `app/Services/Referrals/ReferralCommission.php`, `resources/views/referral-expired.blade.php` |
| Personel + yetkiler | `app/Livewire/Panel/Staff/`, `app/Support/Panel/StaffRoles.php`, `app/Enums/Permission.php`, `app/Policies/` |
| İletişim talepleri / iş başvuruları | `app/Livewire/Panel/{Requests,Applications}.php` |
| Dağıtım algoritması (saf) / kaydeden | `app/Services/Allocation/{VehicleAllocator,DepartureAllocator}.php` |
| Yolcu listesi (manifesto) + sütun seçimi (`ManifestController::COLUMNS`, `data-col`, seçim `localStorage` `manifest.hiddenColumns`, yazdırırken seçici gizli) | `app/Http/Controllers/ManifestController.php`, `resources/views/admin/manifest.blade.php`, `admin/partials/manifest-table.blade.php` |
| Katılım formu alanları / doğum tarihi / Instagram | `app/Support/Site/JoinFields.php`, `resources/views/partials/person-details.blade.php`, `app/Support/BirthDate.php`, `app/Services/Instagram/InstagramFeed.php`, `app/Console/Commands/SyncInstagram.php`, testler `tests/Feature/JoinFieldsAndPassengerDetailsTest.php` |
| Site denetleyicileri | `HomeController`, `ContactController`, `JobApplicationController` |
| Site görünümleri | `resources/views/{home,contact,job-application,thanks}.blade.php`, `partials/{header,mobile-nav,footer,tour-card,contact-form}` |
| Tema (renkler: lacivert `#0d2544`, güneş sarısı `#ffc530`, gök mavisi `#0d7de0`) | `resources/scss/_variables.scss`, `_theme.scss` |
| Marka (logo "Yayla yolu": sarı zemin, lacivert yayla, beyaz kıvrık yol, tepede ev; 17.12.2026) | `public/images/brand/{logo,logo-light,logo-mark}.svg`, `{icon-192,icon-512,icon-maskable-512,badge-96}.png`, `public/{apple-touch-icon.png,favicon.ico,favicon.svg}` (PNG/ICO Chrome ile SVG'den üretildi). Panelde `x-panel.logo` (`light` = koyu zemin: yayla beyaz, yol lacivert). Üst barda "RTEÜ" sarı etikette (`.brand-top`). Simge değişince `public/sw.js` `VERSION` artırılır |
| YENİ panel | `routes/panel.php`, `app/Livewire/Panel/`, `resources/views/livewire/panel/`, `resources/views/layouts/panel.blade.php`, `resources/scss/panel.scss`, `resources/js/panel.js`, `resources/views/components/panel/{icon,logo}.blade.php` |
| Bildirimler | `app/Notifications/`, `app/Support/Notifications/{Notify,NotificationType}.php`, `app/Http/Controllers/Panel/PushSubscriptionController.php`, `public/sw.js` |
| Göç: panel yeniden tasarım + bildirimler | `database/migrations/2026_12_17_000001_add_panel_redesign_and_notifications.php` |
| Panel komut listesi | `app/Support/Console/CommandCatalog.php` (SEO komutları kaldırıldı). "Test verilerini temizle" = `data:clear-operations` (`ClearOperationData`): yolcu, grup, tura atanan araç, komisyon, kasa hareketi siler; tur, personel, filo, ayarlar, talepler, başvurular kalır |
| Site ayarları | `app/Livewire/Panel/Settings.php` (`schema()`: marka/iletişim/Instagram/logo, ana sayfa, operasyon, katılım formu, SEO/analitik; alan türleri text/textarea/image/select/secret, `'super' => true` yalnız süper yönetici) |
| Göç: sadeleştirme + yetki + komisyon + kasa + iş başvurusu | `database/migrations/2026_09_23_000001_simplify_tours_and_add_finance.php` |
| Örnek tur verisi | `database/seeders/data/tours.php` |
| Kullanıcıya yönelik belge | `README.md` |

## Kullanıcının tasarım tercihleri

- **Marka yalnız "RTEÜ Geziyor".** Sitede/panelde "Recep Tayyip Erdoğan Üniversitesi" adı GEÇMEZ (üniversiteyle bağı yok,
  kullanıcı isteği 18.12.2026). Tanıtım metni: "Rize çıkışlı öğrenci gezileri".
- Referans: gönderdiği telefon mockup'ı (lacivert üst bar, sarı GEZİYOR, hero kartı, 2 sütun tur kartları,
  sarı fiyat düğmesi, 4'lü şerit, Instagram bandı). "Hata görmek istemiyorum": JS hatası, yatay taşma, kırık görsel
  bırakma; her değişiklikte telefon genişliğinde kontrol et (scratchpad'de puppeteer QA betiği kalıbı var:
  `/, /iletisim, /is-basvurusu` + panel sayfaları, 390px ve 1440px).
- Panel kendi tasarımında (artifact tuvali); telefonda alt sekme çubuğu şart.

## Barındırma bağlamı (montaj'dan öğrenilenler)

- cPanel + LiteSpeed + CloudLinux alt-php82 + Cloudflare. **Terminal yok.** Dağıtım: cPanel Git Version Control →
  "Update from Remote". `vendor/` elle yüklenir. `public/build` depoya dahil.
- Kapalı PHP fonksiyonları: `proc_open`, `pcntl_*`, `exec`, `symlink`, `escapeshellarg`, `highlight_file` →
  `function_exists` ile koru (`SharedHostingCompatibilityTest`).
- **Zamanlanmış görevler `InProcess::command()` ile** (`routes/console.php`); `Schedule::command()` proc_open
  ister, hostingde hiç çalışmaz. Kuyruk işçisi `App\Support\Queue\SharedHostingWorker`.
- "Önbellekleri oluştur" (`optimize`) taze uygulama başlatır; `CommandRunner::preserveApplicationState` panel
  isteğinin container'ını geri verir. `.env` değişince panelden "Tüm önbellekleri temizle" → "Önbellekleri oluştur".
- "Update from Remote → could not contact the remote repository" çoğu zaman sunucuda elle değiştirilmiş dosyadır.
- **Kod çekilip göç henüz çalışmadıysa** panel 500 vermez: `App\Support\Console\DatabaseState::pending()` (bekleyen
  göç) iken `EnsurePanelAccess` `settings.manage`'i `/panel/sistem`'e yönlendirir (uyarı + "Veritabanını güncelle"),
  diğerlerine 503 (`errors/503.blade.php`, düzensiz/DB'siz bağımsız sayfa); düzen menüyü/sayaçları sorgulamaz.
  Test `tests/Feature/Panel/PendingMigrationsTest.php`. Yeni göçler mümkünse tekrar çalışmaya dayanıklı yazılır.
- `composer.json` değişince canlıya `vendor/` gider (`composer install --no-dev -o --no-scripts` temiz kopyada);
  geçişte `bootstrap/cache/{packages,services}.php` silinir (kendiliğinden yeniden oluşur).
- MySQL için `DB_HOST=localhost`. cPanel `AddHandler application/x-httpd-alt-php82` satırı eklenmemeli.
- **Canlı MySQL'in varsayılan motoru MyISAM** (1000 bayt indeks sınırı, işlem/yabancı anahtar yok). Bu yüzden
  `config/database.php` `engine` = `DB_ENGINE` (varsayılan InnoDB), `AppServiceProvider` `Schema::defaultStringLength(191)`,
  `2026_12_17_000000_convert_tables_to_innodb` InnoDB olmayan tabloları çevirir. Yarıda kalan göç tekrar çalışabilmeli
  (`hasColumn/hasTable` korumaları; `2026_12_17_000001` yarım `notifications`/`push_subscriptions`'ı onarır).
  MySQL davranışını denemek için paylaşımlı sunucuya değil, scratchpad'de `mysqld --no-defaults --initialize-insecure`
  ile açılan geçici örneğe (`--port=3399 --default-storage-engine=MyISAM`) bağlan.
- İş başvurusu özgeçmişleri **özel diske** (`storage/app/private/job-applications`) yazılır; indirme
  `admin.job-application.cv` rotası (yetki denetimli).

## Açık işler

1. Git: depo `https://github.com/Migrain-code/visit.git` (`main`, doğrudan main'e). Buluşma noktaları, canlı takip +
   SMS giriş ve yeni logo 17.12.2026'da commit + push edildi. Sonraki commit'ler de yalnız kullanıcı isteyince
   (Co-Authored-By satırıyla). Canlıya `vendor/` YENİDEN yüklenmeli (webpush eklendi, Filament çıktı), sonra panelden "Veritabanını
   güncelle" + "Tüm önbellekleri temizle"; VAPID anahtarları canlı `.env`'e girilmeli. Sunucuda kalan
   `public/{js,css,fonts}/filament` klasörleri git ile silinir, elle yüklendiyse elle silinebilir.
2. Canlıda ilk kurulum yolu: panelde `db:seed` yasak. Seçenek: yerel `visit_tur`'u phpMyAdmin'e aktarmak ya da güvenli
   bir kurulum komutu. Kullanıcıya sor.
3. Gerçek içerik: logo, tur görselleri, fiyatlar, kalkış yeri, Instagram adresi, telefon/WhatsApp, KVKK metni.
4. Canlı `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, DB, `ADMIN_EMAIL/PASSWORD`, `MAIL_*`
   (talep/başvuru bildirimi), isteğe bağlı `RECAPTCHA_*`; SMS kodla giriş için `SMS_DRIVER=netgsm` + `NETGSM_USERCODE/
   PASSWORD/HEADER` (Netgsm'de OTP paketi + başlık; girilmezse /yolculugum ve /sofor kapalı, site bağlantısı görünmez).
5. Eski tablolar (`tours`, `tour_categories`, `provinces`, `districts`, blog/galeri/SEO) ve `users.role` sütunu
   DB'de duruyor; istenirse ayrı bir göçle düşürülür.

## Bilinen tuzaklar

- Panel testleri `tests/Feature/Panel/{PanelSmokeTest,PanelFeaturesTest}.php`; görünüm testlerinde `withoutVite()`.
- Livewire tam sayfa bileşeninde düzen açıkça `layouts.panel` verilmeli (varsayılan `layouts::app` SİTE düzenidir).
- Yerel `visit_tur`'daki turların tarihi geçmişte (Eylül–Ekim 2026): yeni panelin "yaklaşan" listeleri boş görünür.
  Tarayıcı QA'sı scratchpad'deki ayrı SQLite kopyasıyla yapıldı (`DB_CONNECTION=sqlite DB_DATABASE=… php artisan serve --port=8011`).

- TC doğrulaması yalnız 11 hane (`App\Rules\TcKimlikNo`); kontrol basamağı kullanıcı isteğiyle kapalı.

- `tour_groups.contact_name/contact_phone` NOT NULL → `TourGroup::creating` geçici değer yazar, yolcu kaydedilince eşitlenir.
- Grup sayısı yolcu satırlarından türer; test verisinde grup oluştururken gerçek yolcu satırı ekle.
- Livewire test yanıtı (`->call()` sonrası) JSON'dur: Türkçe karakterli `assertSeeInOrder` kaçışlı metne bakar;
  `$page->html()` alıp `SeeInOrder` kısıtıyla karşılaştır (`VehicleWizardTest`).
- Blade: `kelime@if` bitişik yazılırsa yönerge sayılmaz (e-posta sanılır) → araya boşluk koy.
- Ana sayfa `site.tours` scoped bağlama: testte iki istek arasında `$this->app->forgetScopedInstances()`.
- `TurkishText::upper()` kullan: `mb_strtoupper('Geziyor')` "GEZIYOR" verir.
- Ekran görüntüsü: `puppeteer-core` (scratchpad) + Chrome; panel için login formu `input[type=email]`,
  `input[type=password]`, `button[type=submit]`.
