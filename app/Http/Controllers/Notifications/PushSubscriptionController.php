<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Models\NotificationDelivery;
use App\Models\PushSubscription;
use App\Services\Audit\AuditLogger;
use App\Services\Push\Base64Url;
use App\Services\Push\WebPushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

class PushSubscriptionController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function store(Request $request): JsonResponse
    {
        abort_unless(WebPushSender::configured(), 503, 'Web Push belum dikonfigurasi di server.');
        $validated = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:120'],
            'keys.auth' => ['required', 'string', 'max:60'],
        ]);

        try {
            $valid = strlen(Base64Url::decode($validated['keys']['p256dh'])) === 65 && strlen(Base64Url::decode($validated['keys']['auth'])) === 16;
        } catch (Throwable) {
            $valid = false;
        }

        if (! $valid) {
            throw ValidationException::withMessages(['keys' => 'Kunci langganan tidak valid.']);
        }

        $hash = PushSubscription::hashEndpoint($validated['endpoint']);
        $subscription = PushSubscription::query()->firstOrNew(['endpoint_hash' => $hash]);
        $isNew = ! $subscription->exists;

        // Endpoint yang sama dari pengguna lain (perangkat bergantian) dialihkan ke pengguna aktif.
        $subscription->fill([
            'user_id' => $request->user()->id,
            'endpoint' => $validated['endpoint'],
            'public_key' => $validated['keys']['p256dh'],
            'auth_token' => $validated['keys']['auth'],
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ])->forceFill(['failures' => 0])->save();

        if ($isNew) {
            $this->auditLogger->log('push_subscriptions.created', $subscription, metadata: ['user_agent' => $subscription->user_agent]);
        }

        return response()->json(['ok' => true, 'devices' => PushSubscription::query()->where('user_id', $request->user()->id)->count()]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $endpoint = (string) $request->validate(['endpoint' => ['required', 'string', 'max:2000']])['endpoint'];
        $deleted = PushSubscription::query()->where('user_id', $request->user()->id)->where('endpoint_hash', PushSubscription::hashEndpoint($endpoint))->delete();

        return response()->json(['ok' => true, 'deleted' => $deleted]);
    }

    /**
     * Kirim push uji ke semua perangkat milik pengguna.
     */
    public function test(Request $request, WebPushSender $sender): JsonResponse
    {
        abort_unless(WebPushSender::configured(), 503, 'Web Push belum dikonfigurasi di server.');
        $key = 'push-test:'.$request->user()->id;
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'Terlalu sering. Coba lagi nanti.');
        RateLimiter::hit($key, 600);

        $results = PushSubscription::query()->where('user_id', $request->user()->id)->get()
            ->map(function (PushSubscription $subscription) use ($sender, $request) {
                $result = $sender->send($subscription, ['title' => 'Uji notifikasi', 'body' => 'Notifikasi perangkat ini berfungsi.', 'url' => '/notifications', 'tag' => 'push-test']);
                NotificationDelivery::record(null, $request->user()->id, 'push.test', 'push', $result['ok'] ? 'sent' : 'failed', $result['error']);

                return $result['ok'];
            });

        return response()->json(['sent' => $results->filter()->count(), 'total' => $results->count()]);
    }
}
