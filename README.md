# RTEÜ Geziyor

Rize çıkışlı öğrenci turları için web sitesi ve telefondan kullanılan ekip paneli. İkisi de tarayıcıdan
telefona **uygulama olarak eklenebilir** (PWA). Panel, kuyrukla çalışan **anlık bildirim** (Web Push) gönderir.

## Site

- **Ana sayfa (`/`):** üst görsel ve "Öne çıkan tur" kartı (panelde sabitlenen tur: büyük görsel de onun kapağı olur; yoksa ayarlardaki üst görsel ve sıradaki tur), en çok 10 tur kartı, nasıl katılırım, Instagram bandı.
- **Tur sayfası (`/tur/{id}-{ad}`):** kapak + galeri görselleri üstte kayar (telefonda parmakla, masaüstünde oklarla), program, dahil olanlar/olmayanlar, buluşma yeri, "Katıl".
- **Katılım formu (`/katil?tur=ID`):** başvuran + yanında getirdiği arkadaşlar + biniş noktası → panelde "Talepler".
- **İletişim (`/iletisim`)**, **Ekibe katıl (`/is-basvurusu`)**: form + özgeçmiş → panelde "İş başvuruları".
- **Yolculuğum (`/yolculugum`):** yolcu kayıtta verdiği telefon numarasına gelen SMS koduyla girer; turunu, aracını,
  buluşma noktasını, haritada aracının yerini ve "Araç noktana yaklaşık 12 dk uzaklıkta" tahminini görür. Yalnız kendi
  grubunu görür (grup sorumlusu bütün grubu, diğer yolcu yalnız kendini).
- **Şoför girişi (`/sofor`):** turun aracına yazılan şoför telefonuyla, SMS koduyla girilir. Şoför durakları (saat ve
  binecek yolcu SAYISI, isim yok) ve yol tarifini görür, yolculuk günü **"Konumu paylaş"** ile aracın konumunu gönderir.

## Panel (`/panel`, giriş `/giris`)

Telefonda alt sekme çubuğu, masaüstünde yan menü. Herkes yalnız yetkisi olan ekranları görür.

| Ekran | Ne yapar |
| --- | --- |
| **Pano** | "Seni bekleyenler" (araçsız yolcu, aşılan kontenjan, yeni talep/başvuru, girilmemiş komisyon), ayın kasası, turlar, son kayıtlar. Personelde "Merhaba" ekranı + rehberi olduğu tur. |
| **Turlar** | Yaklaşan / geçmiş / iptal; "Sitedeki sıra" ile ana sayfa sırası; 📌 ile bir turu ana sayfada **öne çıkar** (aynı anda bir tur, listede en üstte). Tur sayfası: özet, gruplar, kasa; komisyon ve gelir/gider girişi; sitede göster/gizle; iptal. Yeni tur / düzenle formu (program, dahil olanlar, kapak görseli + en çok 30 galeri görseli: sırala, kapak yap, kaldır; **buluşma noktaları**: her biri için ad, alınış saati, Google Haritalar yerleştirme kodu ve yol tarifi bağlantısı, en çok 10 nokta; tur sayfasında haritasıyla görünür, katılım formunda "Nereden bineceksiniz?" seçeneği olur). |
| **Araçlar** (tur içinde) | Filodan araç ekle (plaka, şoför, ücret, rehber), "Otomatik yerleştir", "Baştan dağıt", "Geri al", grubu başka araca taşı. |
| **Yoklama / Turum** | Rehber kendi aracındaki yolcuları "bindi" diye işaretler; tur rehberi ve yöneticiler hepsini görür. Araç rehberi buradan da **konum paylaşabilir** (şoför paylaşmıyorsa). |
| **Canlı harita** (`/panel/turlar/{id}/harita`) | Turun bütün araçlarının son konumu (kimden, kaç dk önce, kaçı bindi) ve buluşma noktaları; şoföre "konum paylaş" bağlantısını WhatsApp'tan gönder. Tur özetinden, Araçlar'dan ve Turum'dan açılır. |
| **Yolcu ekle** | Turu seç, yolcu kartlarını gir → grup olur. Talepten açılınca ("Gruba dönüştür") başvuran ve arkadaşları hazır gelir. |
| **Gruplar** | Arama (ad, telefon, TC, grup), tur filtresi, açılır kart (Ara · Düzenle · Ödeme al). Kayıt personeli yalnız kendi girdiklerini görür. |
| **Talepler** | Yeni / Arandı / Kayıt oldu; Ara · WhatsApp'tan yaz · **Gruba dönüştür**; personele ata (bildirim gider), not. |
| **İş başvuruları** | Durum, not, özgeçmiş indirme. |
| **Kasa / Komisyonlar / Kazancım** | Ay ay gelir-gider-kalan; personele ve tura göre komisyon; herkesin kendi kazancı. |
| **Linklerim / Kayıt linkleri** (`/panel/linkler`) | Her personel kayda açık bir tur için kendi kayıt linkini oluşturur (`/katil?tur=9&ref=ahmet12345678`), kopyalar, WhatsApp'tan paylaşır; kaç kez açıldığını, gelen talebi, kayıtlı ve ödemesi tamamlanan yolcuyu, kazandığı link komisyonunu görür. Süper yönetici herkesin linkini görür. Linkten gelen talep linkin sahibine atanır; grubun ödemesi tamamlanınca turdaki "Link komisyonu (kişi başı)" × yolcu kadar komisyon ona kendiliğinden yazılır. Link süresi Site ayarları → Operasyon'da (yalnız süper yönetici); süresi dolan link "Bu bağlantının süresi doldu" sayfası açar, oradan normal katılım formuna geçilir. |
| **Personel** | Hazır roller (Rehber · Kayıt personeli · Operasyon · Yönetici) + tek tek yetki anahtarları; hesabı kapat/aç. |
| **Araç filosu / Site ayarları** | Kalıcı araç listesi ve her aracın **geçmişi** (gittiği turlar, yolcu/koltuk, ücret); marka, iletişim, ana sayfa metinleri, biniş noktaları, KVKK, SEO. |
| **Sistem komutları** (`/panel/sistem`) | Cron ve kuyruk durumu, cron satırları, sunucudaki kod sürümü; onaylı komutlar (veritabanını güncelle, önbellekler, hatırlatmalar, test verisini temizle…) ve son çalıştırmaların çıktısı. |
| **Bildirimler / Hesabım** | Bildirim listesi; bu cihazda bildirimi aç, türlere göre kapat, ana ekrana ekle, parola. |

Eski Filament paneli kaldırıldı. `/admin` adresleri yeni panele yönlenir (`/admin/login` → `/giris`); telefona eskiden
eklenen panel simgesi de `/panel`'i açar.

**Kural:** bir grup asla iki araca bölünmez; araç taşmaz. Kalkışa 48 saat kala bekleyen gruplar otomatik yerleşir.

## Bildirimler

Her bildirim panelin Bildirimler listesine yazılır; kişi bu cihazda bildirimi açtıysa telefona da gider.
Gönderim **kuyrukla** yapılır (`jobs` tablosu): zamanlayıcı her dakika `queue:work --stop-when-empty` çalıştırır.
Kilit ekranındaki metin kişisel veri içermez; ad gibi ayrıntılar yalnız panelde görünür.
Herkes Hesabım'dan türleri tek tek kapatabilir.

| Bildirim | Kime | Ne zaman |
| --- | --- | --- |
| Yeni katılım talebi | Talepleri yöneten | Siteden katılım/iletişim formu gelince |
| Yeni iş başvurusu | Talepleri yöneten | Ekibe katıl formu gelince |
| Talep bana atandı | Atanan personel | Talepler → Personele ata; kayıt linkinden talep gelince linkin sahibine ("Linkinden yeni kayıt geldi") |
| Rehber olarak atandım | Rehber | Turda ya da araçta rehber seçilince |
| Kalkıştan önceki akşam hatırlatma | Tur ve araç rehberleri | Her akşam 20:00, ertesi gün kalkan tur varsa |
| Kalkış yaklaşırken araçsız yolcu | Araç atayan | Kalkışa 48 saat kala yerleşemeyen grup varsa |
| Grup araca sığmadı | Araç atayan | Grup büyüyüp aracına sığmayınca |
| Girdiğim gruplar araca yerleşti | Grubu giren personel | Yerleştirmeden sonra, tek özet |
| Tur doldu / kontenjan aşıldı | Turları yöneten | Kayıtla koltuk bitince ya da aşılınca |
| Bana komisyon yazıldı | Personel | Tur sayfasında komisyon girilince; linkten gelen grubun ödemesi tamamlanınca |
| 24 saattir aranmamış talep | Talepleri yöneten (+ atanan) | 09:00–21:00 saat başı, talep başına bir kez |
| Yeni grup kaydı | Grupları yöneten (giren hariç) | Panelde grup kaydedilince |
| Ödemesi eksik grup | Grupları yöneten + grubu giren | Kalkışa 3 gün kala her sabah 10:00 |
| Günlük özet | Raporları gören (yönetici) | Her sabah 08:30; söylenecek bir şey yoksa gitmez |

Zamanlanmış hatırlatmalar elle de çalıştırılabilir: `tours:remind-guides`, `requests:remind-overdue`,
`groups:remind-unpaid`, `reports:daily-summary` (`--force` aynı gün yeniden gönderir). Panelde
Sistem komutları'nda da var.

iPhone'da bildirim için site önce Safari'den **Ana Ekrana Ekle** ile eklenmeli (iOS 16.4+).

## Kurulum (yerel)

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate   # DB: visit_tur
php artisan webpush:vapid                           # bildirim anahtarları .env'e yazılır
php artisan migrate && php artisan db:seed
php artisan storage:link
npm run build
php artisan serve --port=8010
```

Yönetici: `admin@example.com` / `password` (yalnız yerelde). Testler: `php vendor/bin/phpunit`.

## Canlı (cPanel, terminalsiz)

Kod GitHub'dan "Update from Remote" ile çekilir; `vendor/` elle yüklenir (yeni paket:
`laravel-notification-channels/webpush`); `public/build` depoya dahildir.
`.env`'de `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` (https'li gerçek adres), DB, `ADMIN_EMAIL`/`ADMIN_PASSWORD`,
`MAIL_*` ve `VAPID_SUBJECT` / `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY`.
**SMS kodu (Yolculuğum / Şoför):** Netgsm'de **OTP SMS paketi** ve onaylı bir **başlık** gerekir. Netgsm panelinde bir
API alt kullanıcısı açılır (gerekirse sunucunun IP'si izin listesine yazılır), `.env`'e `SMS_DRIVER=netgsm`,
`NETGSM_USERCODE` (abone numarası), `NETGSM_PASSWORD` (alt kullanıcı şifresi), `NETGSM_HEADER` (başlık) girilir,
sonra panelden "Tüm önbellekleri temizle" → "Önbellekleri oluştur". Bunlar girilmeden canlıda kodla giriş kapalıdır ve
sitede "Yolculuğum" bağlantısı görünmez. Bir numaraya 60 sn'de bir, günde en çok 6 kod gider; kayıtsız numaraya SMS gitmez.

**Canlı takip ne zaman çalışır:** turun ilk alınış saatinden 3 saat önce açılır, dönüş günü sonunda kapanır. Konum
yalnız paylaşan telefonda sayfa AÇIKKEN gider (tarayıcı uygulaması arka planda konum gönderemez; ekran açık tutulur).
Süre tahmini kuş uçuşu mesafe × 1,3 ÷ aracın son 10 dk'daki ortalama hızıdır (30–80 km/sa); buluşma noktasında
harita kodu ya da koordinat yoksa süre hesaplanamaz. Konumlar 2 gün sonra her gece silinir. Harita OpenStreetMap'tir.

Cron satırını eski paneldeki Sistem Komutları sayfası verir (`schedule:run`, her dakika). Kuyruk bu zamanlayıcının içinde çalışır.
