<?php

/*
 * Örnek turlar — RTEÜ Geziyor (Rize çıkışlı öğrenci turları).
 *
 * FİYATLAR VE TARİHLER ÖRNEKTİR: tarihler önümüzdeki hafta sonlarına göre
 * kurulumda hesaplanır. Yayına almadan önce panelden (Tüm Turlar) kendi program
 * ve fiyatlarınızla değiştirin. Görseller Wikimedia Commons'tan, CC0 / kamu malı
 * (database/seeders/images/CREDITS.md).
 *
 * Her satır: [başlık, rozet, kaç gün sonra (hafta sonu), saat, fiyat, görsel, kısa açıklama, uzun açıklama, kalkış yeri]
 */

return [
    [
        'title' => 'Batum', 'badge' => 'Popüler', 'weekend' => 0, 'time' => '07:00', 'price' => 1250,
        'image' => 'tours/gunubirlik-batum-turu.webp', 'image_alt' => 'Batum sahil bulvarı ve dönme dolap',
        'short' => 'Karadeniz\'in incisi, farklı bir ülkede yeni bir deneyim.',
        'description' => '<p>Sarp Sınır Kapısı\'ndan geçip Batum\'da tam bir gün: sahil bulvarı, Ali ve Nino heykeli, Alfabe Kulesi, Avrupa Meydanı ve Piazza. Akşam dönüş.</p><ul><li>Gidiş-dönüş ulaşım ve rehber dahil</li><li>Yemek ve kişisel harcamalar hariç</li><li>Çipli T.C. kimlik kartı ya da pasaport şart</li></ul>',
        'meeting_point' => 'RTEÜ Zihni Derin Yerleşkesi önü',
        'requirements' => 'Pasaport',
        'program' => [
            ['time' => '07:00', 'title' => 'Yerleşkeden kalkış', 'text' => 'Zihni Derin Yerleşkesi önü'],
            ['time' => '08:30', 'title' => 'Sarp sınır kapısı', 'text' => 'Pasaport ya da çipli kimlik kartı'],
            ['time' => '10:00', 'title' => 'Şehir yürüyüşü', 'text' => 'Sahil bulvarı, Avrupa Meydanı, Ali ve Nino'],
            ['time' => '13:00', 'title' => 'Serbest zaman', 'text' => 'Öğle yemeği ve alışveriş'],
            ['time' => '18:00', 'title' => 'Dönüş', 'text' => 'Yaklaşık 21:00\'de yerleşkede'],
        ],
        'included' => ['Gidiş-dönüş ulaşım', 'Rehberlik', 'Yolcu sigortası'],
        'excluded' => ['Yemekler ve kişisel harcamalar'],
    ],
    [
        'title' => 'Sümela & Akvaryum', 'badge' => 'Doğa & Tarih', 'weekend' => 1, 'time' => '08:00', 'price' => 1100,
        'image' => 'tours/sumela-karaca-magarasi-hamsikoy-turu.webp', 'image_alt' => 'Kayalığa kurulu Sümela Manastırı',
        'short' => 'Tarih, doğa ve deniz bir arada! Unutulmaz bir Karadeniz rotası.',
        'description' => '<p>Altındere Vadisi\'nde Sümela Manastırı, ardından Trabzon\'da akvaryum ziyareti ve sahilde serbest zaman.</p><ul><li>Gidiş-dönüş ulaşım ve rehber dahil</li><li>Müze ve akvaryum girişleri hariç (müze kartı geçerli)</li></ul>',
        'meeting_point' => 'RTEÜ Zihni Derin Yerleşkesi önü',
        'requirements' => 'Öğrenci kimliği',
        'program' => [
            ['time' => '08:00', 'title' => 'Yerleşkeden kalkış', 'text' => 'Zihni Derin Yerleşkesi önü'],
            ['time' => '10:30', 'title' => 'Sümela Manastırı', 'text' => 'Altındere Vadisi yürüyüşü'],
            ['time' => '14:00', 'title' => 'Trabzon Akvaryumu', 'text' => 'Giriş ücreti ayrı'],
            ['time' => '19:30', 'title' => 'Dönüş', 'text' => 'Yerleşkede bitiş'],
        ],
        'included' => ['Gidiş-dönüş ulaşım', 'Rehberlik'],
        'excluded' => ['Müze ve akvaryum girişleri', 'Yemekler'],
    ],
    [
        'title' => 'Huser Yaylası', 'badge' => 'Manzara', 'weekend' => 2, 'time' => '12:00', 'price' => 950,
        'image' => 'tours/huser-yaylasi-gun-batimi-turu.webp', 'image_alt' => 'Huser Yaylası\'nda bulut denizi',
        'short' => 'Bulutların üzerinde, eşsiz bir doğa deneyimi.',
        'description' => '<p>Öğleden sonra hareket, gün batımını bulutların üzerinde Huser Yaylası\'nda izliyoruz. Yayla yolunun son bölümünde bölge araçlarına geçilir.</p><ul><li>Gidiş-dönüş ulaşım ve rehber dahil</li><li>Kalın bir mont ve kaymayan ayakkabı önerilir</li></ul>',
        'meeting_point' => 'RTEÜ Zihni Derin Yerleşkesi önü',
        'requirements' => 'Mont ve rahat ayakkabı',
        'program' => [
            ['time' => '12:00', 'title' => 'Yerleşkeden kalkış', 'text' => 'Zihni Derin Yerleşkesi önü'],
            ['time' => '15:00', 'title' => 'Yayla araçlarına geçiş', 'text' => 'Son bölüm bölge araçlarıyla'],
            ['time' => '17:30', 'title' => 'Bulutların üstünde gün batımı', 'text' => 'Huser Yaylası seyir noktası'],
            ['time' => '22:00', 'title' => 'Dönüş', 'text' => 'Yerleşkede bitiş'],
        ],
        'included' => ['Gidiş-dönüş ulaşım', 'Rehberlik'],
        'excluded' => ['Yemekler'],
    ],
    [
        'title' => 'Ayder & Zilkale', 'badge' => 'Doğa Kaçamağı', 'weekend' => 3, 'time' => '08:30', 'price' => 1100,
        'image' => 'tours/zilkale-palovit-selalesi-turu.webp', 'image_alt' => 'Fırtına Vadisi\'nde Zilkale',
        'short' => 'Şelaleler, yaylalar ve tarihi kalelerle dolu bir gün.',
        'description' => '<p>Fırtına Vadisi boyunca taş köprüler, Zilkale, Palovit Şelalesi ve Ayder Yaylası\'nda serbest zaman. İsteğe bağlı kaplıca ve zipline.</p><ul><li>Gidiş-dönüş ulaşım ve rehber dahil</li><li>Yemek, kaplıca ve zipline hariç</li></ul>',
        'meeting_point' => 'RTEÜ Zihni Derin Yerleşkesi önü',
        'requirements' => 'Öğrenci kimliği',
        'program' => [
            ['time' => '08:30', 'title' => 'Yerleşkeden kalkış', 'text' => 'Zihni Derin Yerleşkesi önü'],
            ['time' => '10:00', 'title' => 'Fırtına Vadisi ve Zilkale', 'text' => 'Taş köprüler, kale ziyareti'],
            ['time' => '12:30', 'title' => 'Palovit Şelalesi', 'text' => 'Kısa yürüyüş ve fotoğraf molası'],
            ['time' => '14:00', 'title' => 'Ayder Yaylası', 'text' => 'Serbest zaman, isteğe bağlı kaplıca'],
            ['time' => '18:30', 'title' => 'Dönüş', 'text' => 'Yerleşkede bitiş'],
        ],
        'included' => ['Gidiş-dönüş ulaşım', 'Rehberlik'],
        'excluded' => ['Yemek, kaplıca ve zipline'],
    ],
    [
        'title' => 'Pokut & Sal', 'badge' => 'Keşif Rotaları', 'weekend' => 4, 'time' => '08:00', 'price' => 1000,
        'image' => 'tours/pokut-sal-yaylasi-turu.webp', 'image_alt' => 'Pokut Yaylası\'nda ahşap yayla evleri',
        'short' => 'Karadeniz\'in en büyüleyici yaylalarında eşsiz manzaralar seni bekliyor.',
        'description' => '<p>Çamlıhemşin üzerinden Pokut ve Sal yaylaları: ahşap yayla evleri, bulut denizi ve Kaçkar manzarası. Yolun son bölümünde yayla araçlarına geçilir.</p><ul><li>Gidiş-dönüş ulaşım ve rehber dahil</li><li>Yayla kahvaltısı isteğe bağlı</li></ul>',
        'meeting_point' => 'RTEÜ Zihni Derin Yerleşkesi önü',
        'requirements' => 'Mont ve rahat ayakkabı',
        'program' => [
            ['time' => '08:00', 'title' => 'Yerleşkeden kalkış', 'text' => 'Zihni Derin Yerleşkesi önü'],
            ['time' => '10:30', 'title' => 'Pokut Yaylası', 'text' => 'Yayla evleri ve Kaçkar manzarası'],
            ['time' => '13:30', 'title' => 'Sal Yaylası', 'text' => 'Yürüyüş ve serbest zaman'],
            ['time' => '19:00', 'title' => 'Dönüş', 'text' => 'Yerleşkede bitiş'],
        ],
        'included' => ['Gidiş-dönüş ulaşım', 'Rehberlik', 'Yayla aracı'],
        'excluded' => ['Yayla kahvaltısı'],
    ],
    [
        'title' => 'Uzungöl', 'badge' => 'Yeni', 'weekend' => 5, 'time' => '08:30', 'price' => 900,
        'image' => 'tours/uzungol-turu.webp', 'image_alt' => 'Uzungöl ve göl kıyısındaki cami',
        'short' => 'Ladin ormanlarının ortasında göl kıyısında rahat bir gün.',
        'description' => '<p>Çaykara üzerinden Uzungöl: seyir terası, göl çevresinde yürüyüş ve serbest zaman. Yolda çay fabrikası molası.</p><ul><li>Gidiş-dönüş ulaşım ve rehber dahil</li></ul>',
        'meeting_point' => 'RTEÜ Zihni Derin Yerleşkesi önü',
        'requirements' => 'Öğrenci kimliği',
        'program' => [
            ['time' => '08:30', 'title' => 'Yerleşkeden kalkış', 'text' => 'Zihni Derin Yerleşkesi önü'],
            ['time' => '10:30', 'title' => 'Çay fabrikası molası', 'text' => 'Çaykara yolu'],
            ['time' => '12:00', 'title' => 'Uzungöl', 'text' => 'Seyir terası ve göl çevresi yürüyüşü'],
            ['time' => '18:00', 'title' => 'Dönüş', 'text' => 'Yerleşkede bitiş'],
        ],
        'included' => ['Gidiş-dönüş ulaşım', 'Rehberlik'],
        'excluded' => ['Yemekler'],
    ],
];
