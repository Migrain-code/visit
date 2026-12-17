{{--
    503: bakım kipi (artisan down) ve "panel güncelleniyor" (EnsurePanelAccess).
    Bilerek tek başına: düzen, veritabanı ve Vite gerektirmez; her durumda çizilir.
--}}
@php
    $message = isset($exception) && $exception->getMessage() !== '' ? $exception->getMessage() : 'Kısa bir bakım yapıyoruz. Birkaç dakika sonra yeniden dene.';
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Bakımdayız · RTEÜ Geziyor</title>
    <link rel="icon" href="/images/brand/logo-mark.svg" type="image/svg+xml">
    <style>
        html, body { margin: 0; height: 100%; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #f4f5f7; color: #0d2544; }
        main { min-height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; padding: 24px; box-sizing: border-box; text-align: center; }
        h1 { margin: 6px 0 0; font-size: 22px; font-weight: 800; }
        p { margin: 0; max-width: 340px; line-height: 1.5; color: #4b5b70; }
        a { margin-top: 8px; display: inline-flex; align-items: center; height: 48px; padding: 0 24px; border-radius: 14px; background: #ffc530; color: #0d2544; font-weight: 800; text-decoration: none; }
    </style>
</head>
<body>
<main>
    <img src="/images/brand/icon-192.png" alt="" width="72" height="72">
    <h1>Az sonra buradayız</h1>
    <p>{{ $message }}</p>
    <a href="">Yeniden dene</a>
</main>
</body>
</html>
