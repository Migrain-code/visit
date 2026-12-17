<?php

use App\Models\PushSubscription;

/*
 * Web Push (telefon/masaüstü bildirimleri).
 *
 * Anahtarlar .env'de: VAPID_PUBLIC_KEY, VAPID_PRIVATE_KEY, VAPID_SUBJECT.
 * Üretmek için: php artisan webpush:vapid --show (ya da panelde Sistem Komutları).
 * Anahtar yoksa push kanalı hiç kullanılmaz; bildirimler yalnız panel listesine yazılır.
 */
return [

    'vapid' => [
        'subject' => env('VAPID_SUBJECT') ?: env('APP_URL'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'pem_file' => env('VAPID_PEM_FILE'),
    ],

    'model' => PushSubscription::class,

    'table_name' => env('WEBPUSH_DB_TABLE', 'push_subscriptions'),

    // null = uygulamanın varsayılan bağlantısı (testte bellek içi SQLite).
    'database_connection' => env('WEBPUSH_DB_CONNECTION'),

    'client_options' => [
        'timeout' => 10,
    ],

    'automatic_padding' => env('WEBPUSH_AUTOMATIC_PADDING', true),

    /*
     * Abonelik adresi YALNIZ bu tarayıcı push servislerinden biri olabilir (SSRF koruması):
     * sunucu bu adrese istek atar; başka bir adres kabul edilirse sunucu, saldırganın
     * seçtiği iç ağ adreslerine istek atmaya zorlanabilir.
     */
    'allowed_hosts' => [
        'fcm.googleapis.com',               // Chrome, Edge (Android), Samsung
        '*.push.apple.com',                 // Safari / iPhone (ana ekrana eklenmiş)
        'updates.push.services.mozilla.com', // Firefox
        '*.notify.windows.com',             // Edge (Windows)
    ],

];
