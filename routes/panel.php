<?php

use App\Http\Controllers\Panel\LocationController;
use App\Http\Controllers\Panel\LogoutController;
use App\Http\Controllers\Panel\PushSubscriptionController;
use App\Http\Controllers\PwaController;
use App\Livewire\Panel;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Personel ve yönetici paneli (/panel)
|--------------------------------------------------------------------------
| Telefon öncelikli, kendi tasarımı olan panel. Herkes aynı adrese girer; ekranlar ve
| alt sekmeler kişinin yetkilerine göre değişir (App\Support\Panel\Navigation).
| Eski /admin adresleri buraya yönlenir (routes/web.php).
*/

Route::livewire('/giris', Panel\Auth\Login::class)->middleware('guest')->name('panel.login');
Route::post('/cikis', LogoutController::class)->middleware('auth')->name('panel.logout');

// PWA: uygulama bilgisi giriş istemez (tarayıcı "ana ekrana ekle" için okur).
Route::get('/panel/manifest.webmanifest', [PwaController::class, 'panel'])->name('panel.manifest');

Route::prefix('panel')->name('panel.')->middleware(['auth', 'panel.access'])->group(function () {
    Route::livewire('/', Panel\Home::class)->name('home');

    Route::livewire('/turlar', Panel\Tours\Index::class)->name('tours');
    Route::livewire('/turlar/yeni', Panel\Tours\Form::class)->name('tours.create');
    Route::livewire('/turlar/{tour}', Panel\Tours\Show::class)->whereNumber('tour')->name('tours.show');
    Route::livewire('/turlar/{tour}/duzenle', Panel\Tours\Form::class)->whereNumber('tour')->name('tours.edit');
    Route::livewire('/turlar/{tour}/araclar', Panel\Tours\Vehicles::class)->whereNumber('tour')->name('tours.vehicles');
    Route::livewire('/turlar/{tour}/yoklama', Panel\Tours\RollCall::class)->whereNumber('tour')->name('tours.rollcall');
    Route::livewire('/turum', Panel\Tours\RollCall::class)->name('my-tour');
    Route::livewire('/turlar/{tour}/harita', Panel\Tours\LiveMap::class)->whereNumber('tour')->name('tours.map');
    Route::get('/turlar/{tour}/harita/veri', [LocationController::class, 'tour'])->whereNumber('tour')->middleware(['throttle:location', 'cache.headers:no_store,private'])->name('tours.map.data');
    Route::post('/konum', [LocationController::class, 'store'])->middleware('throttle:location')->name('location');

    Route::livewire('/yolcu-ekle', Panel\Groups\Form::class)->name('groups.create');
    Route::livewire('/gruplar', Panel\Groups\Index::class)->name('groups');
    Route::livewire('/gruplar/{group}/duzenle', Panel\Groups\Form::class)->whereNumber('group')->name('groups.edit');

    Route::livewire('/kazancim', Panel\Earnings::class)->name('earnings');
    Route::livewire('/linkler', Panel\Links::class)->name('links');
    Route::livewire('/kasa', Panel\Cash::class)->name('cash');
    Route::livewire('/komisyonlar', Panel\Commissions::class)->name('commissions');

    Route::livewire('/talepler', Panel\Requests::class)->name('requests');
    Route::livewire('/basvurular', Panel\Applications::class)->name('applications');

    Route::livewire('/personel', Panel\Staff\Index::class)->name('staff');
    Route::livewire('/personel/yeni', Panel\Staff\Form::class)->name('staff.create');
    Route::livewire('/personel/{user}', Panel\Staff\Form::class)->whereNumber('user')->name('staff.edit');

    Route::livewire('/filo', Panel\Fleet::class)->name('fleet');
    Route::livewire('/ayarlar', Panel\Settings::class)->name('settings');
    Route::livewire('/sistem', Panel\SystemCommands::class)->name('system');
    Route::livewire('/daha-fazla', Panel\More::class)->name('more');
    Route::livewire('/bildirimler', Panel\Notifications::class)->name('notifications');
    Route::livewire('/hesabim', Panel\Account::class)->name('account');

    Route::post('/push/abonelik', [PushSubscriptionController::class, 'store'])->middleware('throttle:30,1')->name('push.subscribe');
    Route::delete('/push/abonelik', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:30,1')->name('push.unsubscribe');
    Route::post('/push/deneme', [PushSubscriptionController::class, 'test'])->middleware('throttle:5,1')->name('push.test');
});
