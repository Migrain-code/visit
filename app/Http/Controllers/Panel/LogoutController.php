<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Çıkış. Bu tarayıcının push aboneliği de silinir: ortak kullanılan bir telefonda
 * çıkış yapan personelin bildirimleri bir sonraki kişiye düşmesin.
 */
class LogoutController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $endpoint = $request->input('push_endpoint');

        if (is_string($endpoint) && $endpoint !== '' && $request->user()) {
            $request->user()->deletePushSubscription($endpoint);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('panel.login')->with('status', 'Çıkış yaptın.');
    }
}
