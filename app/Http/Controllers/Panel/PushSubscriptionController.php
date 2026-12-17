<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Notifications\TestNotification;
use App\Support\Notifications\Notify;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Bu cihazın Web Push aboneliği. Herkes YALNIZ kendi aboneliğini ekler/siler:
 * istekte kullanıcı kimliği yoktur, abonelik her zaman oturumdaki kişiye yazılır.
 */
class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        abort_unless(Notify::pushConfigured(), 503, 'Bildirim anahtarları tanımlı değil.');

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url', 'max:'.PushSubscription::ENDPOINT_MAX_LENGTH],
            'keys.p256dh' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-+\/=]+$/'],
            'keys.auth' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-+\/=]+$/'],
            'contentEncoding' => ['nullable', 'in:aesgcm,aes128gcm'],
        ]);

        if (! PushSubscription::endpointAllowed($data['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => 'Bu tarayıcının bildirim servisi desteklenmiyor.']);
        }

        $subscription = $request->user()->updatePushSubscription(
            $data['endpoint'],
            $data['keys']['p256dh'],
            $data['keys']['auth'],
            $data['contentEncoding'] ?? 'aes128gcm',
        );

        $subscription->forceFill(['user_agent' => Str::limit((string) $request->userAgent(), 250, '')])->save();

        return response()->json(['ok' => true, 'devices' => $request->user()->pushSubscriptions()->count()]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:'.PushSubscription::ENDPOINT_MAX_LENGTH]]);

        // Yalnız oturumdaki kişinin aboneliği silinir; başkasının adresi verilse de dokunulmaz.
        $request->user()->deletePushSubscription($data['endpoint']);

        return response()->json(['ok' => true, 'devices' => $request->user()->pushSubscriptions()->count()]);
    }

    public function test(Request $request): JsonResponse
    {
        $request->user()->notify(new TestNotification);

        return response()->json(['ok' => true]);
    }
}
