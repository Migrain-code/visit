<?php

use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\TourController;
use App\Http\Controllers\Tracking\DriverController;
use App\Http\Controllers\Tracking\TripController;
use App\Models\JobApplication;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| Site: ana sayfa, tur sayfası, katılım formu, iletişim, iş başvurusu
|--------------------------------------------------------------------------
*/

Route::get('/', HomeController::class)->name('home');

// Tur sayfası: /tur/12-batum. Kısa ya da eski adres doğru adrese kalıcı yönlenir.
Route::get('/tur/{tour}-{slug}', [TourController::class, 'show'])
    ->where(['tour' => '[0-9]+', 'slug' => '[A-Za-z0-9\-]*'])
    ->name('tours.show');
Route::get('/tur/{tour}', [TourController::class, 'redirect'])->whereNumber('tour')->name('tours.short');

// Katılım formu: seçilen turun yanına arkadaşlar eklenir; talep panele "İletişim Talebi" olarak düşer.
Route::get('/katil', [ContactController::class, 'join'])->name('join');

Route::get('/iletisim', [ContactController::class, 'index'])->name('contact');
Route::post('/iletisim', [ContactController::class, 'store'])->middleware('throttle:reservation')->name('contact.store');
Route::get('/iletisim/tesekkurler', [ContactController::class, 'thanks'])->name('contact.thanks');

Route::get('/is-basvurusu', [JobApplicationController::class, 'create'])->name('jobs.create');
Route::post('/is-basvurusu', [JobApplicationController::class, 'store'])->middleware('throttle:reservation')->name('jobs.store');
Route::get('/is-basvurusu/tesekkurler', [JobApplicationController::class, 'thanks'])->name('jobs.thanks');

// Yolculuğum (yolcu) ve şoför girişi: telefona gelen kodla girilir, panel hesabı gerekmez.
// Arama motorlarına kapalıdır; yanıtlar önbelleğe alınmaz.
Route::middleware('cache.headers:no_store,private')->group(function () {
    foreach (['trip' => ['/yolculugum', TripController::class], 'driver' => ['/sofor', DriverController::class]] as $name => [$path, $controller]) {
        Route::get($path, [$controller, 'index'])->name($name.'.index');
        Route::post($path.'/kod', [$controller, 'sendCode'])->middleware('throttle:otp')->name($name.'.code');
        Route::get($path.'/dogrula', [$controller, 'verifyForm'])->name($name.'.verify');
        Route::post($path.'/dogrula', [$controller, 'verify'])->middleware('throttle:otp-verify')->name($name.'.check');
        Route::post($path.'/cikis', [$controller, 'logout'])->name($name.'.logout');
    }

    Route::get('/yolculugum/{group}/konum', [TripController::class, 'location'])->whereNumber('group')->middleware('throttle:location')->name('trip.location');
    Route::post('/sofor/konum', [DriverController::class, 'location'])->middleware('throttle:location')->name('driver.location');
});

// Eski adresler: rezervasyon formu artık iletişim sayfasında.
Route::redirect('/rezervasyon', '/iletisim', 301);

Route::get('/sitemap.xml', function () {
    $tours = app('site.tours')->take(10)->map(fn ($tour) => $tour->public_url)->all();
    $urls = [route('home'), ...$tours, route('join'), route('contact'), route('jobs.create')];

    return response()->view('sitemap', ['urls' => $urls], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('sitemap');

Route::get('/robots.txt', function () {
    $lines = ['User-agent: *', 'Allow: /', 'Disallow: /admin', 'Disallow: /admin-files/', 'Disallow: /panel', 'Disallow: /giris', 'Disallow: /yolculugum', 'Disallow: /sofor', '', 'Sitemap: '.route('sitemap'), ''];

    return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->name('robots');

/*
|--------------------------------------------------------------------------
| Panel yardımcıları (giriş gerekir)
|--------------------------------------------------------------------------
*/

// Yolcu listesi (manifesto): yalnız panele giriş yapmış ve turu görme yetkisi olan kullanıcıya.
// Arama motorlarına kapalıdır (robots.txt) ve yanıt önbelleğe alınmaz.
Route::get('/admin-files/tur/{departure}/yolcu-listesi', ManifestController::class)
    ->whereNumber('departure')
    ->middleware(['auth', 'cache.headers:no_store,private'])
    ->name('admin.manifest');

// İş başvurusu özgeçmişi: özel diskte durur, yalnız yetkili personel indirir.
Route::get('/admin-files/is-basvurusu/{application}/cv', function (JobApplication $application) {
    abort_unless((bool) auth()->user()?->is_active, 403);
    abort_unless(auth()->user()->can('view', $application), 403);
    abort_unless($application->cv_path && Storage::disk('local')->exists($application->cv_path), 404);

    return Storage::disk('local')->download($application->cv_path, 'cv-'.\Illuminate\Support\Str::slug($application->name).'.'.pathinfo($application->cv_path, PATHINFO_EXTENSION));
})->whereNumber('application')->middleware(['auth', 'cache.headers:no_store,private'])->name('admin.job-application.cv');

// Eski /admin paneli kaldırıldı. Telefona eskiden eklenen uygulama bilgisi yeni panele
// açılır; yer imlerindeki eski adresler de yeni panele (girişsizse girişe) düşer.
Route::get('/admin/manifest.webmanifest', [\App\Http\Controllers\PwaController::class, 'panel'])->name('admin.pwa-manifest');
Route::redirect('/admin/login', '/giris');
Route::get('/admin/{any?}', fn () => redirect()->route('panel.home'))->where('any', '.*')->name('admin.legacy');

// Site uygulama bilgisi (PWA): ana sayfa telefona "uygulama" olarak eklenebilir.
Route::get('/manifest.webmanifest', [\App\Http\Controllers\PwaController::class, 'site'])->name('site.manifest');

require __DIR__.'/panel.php';
