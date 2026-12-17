<?php

namespace App\Http\Middleware;

use App\Support\Console\DatabaseState;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panel: hesabı kapatılan personel oturumu açık kalsa da içeri giremez.
 * Panel sayfaları tarayıcı ve ara sunucu önbelleğine alınmaz (yolcu verisi).
 * Güncelleme çekilip veritabanı henüz güncellenmediyse (bekleyen göç) yetkili Sistem
 * komutları'na gider, diğerleri "güncelleniyor" görür: yeni tabloları soran ekranlar 500 vermez.
 */
class EnsurePanelAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('panel.login')->with('status', 'Hesabın kapalı. Bir yöneticiyle görüş.');
        }

        if (DatabaseState::pending() && ! $request->routeIs('panel.system')) {
            if ($user->managesSettings()) {
                return redirect()->route('panel.system');
            }

            abort(503, 'Panel güncelleniyor. Birkaç dakika sonra yeniden dene.');
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
