<?php

use App\Models\BloodRequest;
use App\Models\Employee;
use App\Models\Hospital;
use App\Models\MessagingChannel;
use App\Models\NotificationDelivery;
use App\Models\NotificationRule;
use App\Models\PushSubscription;
use App\Models\ReferenceItem;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkShift;
use App\Services\Notifications\RecipientResolver;
use App\Services\Push\Base64Url;
use App\Services\Push\EcKeys;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

function submitPublicRequest(string $urgency = 'emergency'): BloodRequest
{
    $prc = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells']);
    test()->post(route('public.blood-request.store'), [
        'hospital_name' => 'RS Uji', 'patient_reference' => 'RM-RAHASIA-99', 'requester_name' => 'Keluarga', 'requester_relation' => 'Anak',
        'requester_phone' => '081234567890', 'urgency' => $urgency, 'consent' => '1',
        'indication' => 'Diagnosis rahasia', 'items' => [['component_type_id' => $prc->id, 'abo' => 'O', 'rh' => 'POS', 'quantity' => 1]],
    ]);

    return BloodRequest::query()->latest('id')->firstOrFail();
}

function vapidConfig(): void
{
    $keys = EcKeys::generate();
    config(['push.vapid.public_key' => Base64Url::encode($keys['public']), 'push.vapid.private_key' => Base64Url::encode($keys['private']), 'push.vapid.subject' => 'mailto:uji@udd.test']);
}

function subscribeUser(User $user): array
{
    $ua = EcKeys::generate();
    $auth = random_bytes(16);
    PushSubscription::query()->create([
        'user_id' => $user->id, 'endpoint' => 'https://push.example.test/send/'.$user->id, 'endpoint_hash' => PushSubscription::hashEndpoint('https://push.example.test/send/'.$user->id),
        'public_key' => Base64Url::encode($ua['public']), 'auth_token' => Base64Url::encode($auth),
    ]);

    return ['private' => $ua['private'], 'public' => $ua['public'], 'auth' => $auth];
}

test('new requests notify verifiers in-app with a minimal payload by default', function () {
    $verifier = User::factory()->withPermissions('blood-requests.view', 'blood-requests.update')->create();
    $viewerOnly = User::factory()->withPermissions('blood-requests.view')->create();
    $outsider = User::factory()->create();

    $request = submitPublicRequest();

    expect($verifier->notifications()->count())->toBe(1)
        ->and($viewerOnly->notifications()->count())->toBe(0)
        ->and($outsider->notifications()->count())->toBe(0);

    $data = $verifier->notifications()->first()->data;
    expect($data['title'])->toBe('Permintaan darah DARURAT')
        ->and($data['body'])->toContain($request->request_number)
        ->and($data['url'])->toBe('/requests/'.$request->id)
        ->and(json_encode($data))->not->toContain('RAHASIA')->not->toContain('Diagnosis')->not->toContain('RS Uji')->not->toContain('0812');
});

test('rules target role, unit and on-duty shift but never users without permission', function () {
    $role = Role::query()->create(['slug' => 'bank-darah', 'name' => 'Bank Darah']);
    $night = WorkShift::query()->create(['name' => 'Malam', 'start_time' => '21:00:00', 'end_time' => '07:00:00', 'is_active' => true]);
    $day = WorkShift::query()->create(['name' => 'Pagi', 'start_time' => '07:00:00', 'end_time' => '14:00:00', 'is_active' => true]);

    $onNight = User::factory()->withPermissions('blood-requests.view')->create();
    $onDay = User::factory()->withPermissions('blood-requests.view')->create();
    $noPermission = User::factory()->create();

    foreach ([[$onNight, $night], [$onDay, $day], [$noPermission, $night]] as [$user, $shift]) {
        $user->roles()->attach($role);
        Employee::factory()->create(['user_id' => $user->id, 'work_shift_id' => $shift->id]);
    }

    NotificationRule::query()->create(['event' => 'blood_request.created', 'name' => 'Bank darah on duty', 'role_id' => $role->id, 'on_duty_only' => true, 'channels' => ['push']]);

    Carbon::setTestNow(Carbon::parse('2026-11-28 23:30', config('app.timezone')));
    $names = app(RecipientResolver::class)->resolve('blood_request.created', 'routine')->pluck('user.id')->all();
    expect($names)->toBe([$onNight->id]);

    Carbon::setTestNow(Carbon::parse('2026-11-28 09:00', config('app.timezone')));
    expect(app(RecipientResolver::class)->resolve('blood_request.created', 'routine')->pluck('user.id')->all())->toBe([$onDay->id]);
    Carbon::setTestNow();
});

test('urgency filters limit which rules apply', function () {
    $user = User::factory()->withPermissions('blood-requests.view')->create();
    NotificationRule::query()->create(['event' => 'blood_request.created', 'name' => 'Darurat saja', 'channels' => ['push'], 'urgencies' => ['emergency']]);

    expect(app(RecipientResolver::class)->resolve('blood_request.created', 'routine'))->toBeEmpty()
        ->and(app(RecipientResolver::class)->resolve('blood_request.created', 'emergency')->pluck('user.id')->all())->toBe([$user->id]);
});

test('web push is encrypted, signed with VAPID and decryptable by the subscriber', function () {
    vapidConfig();
    Http::fake(['push.example.test/*' => Http::response('', 201)]);
    $verifier = User::factory()->withPermissions('blood-requests.view', 'blood-requests.update')->create();
    $keys = subscribeUser($verifier);

    $request = submitPublicRequest();

    Http::assertSent(function ($httpRequest) use ($keys, $request) {
        expect($httpRequest->header('Content-Encoding')[0])->toBe('aes128gcm')
            ->and($httpRequest->header('Urgency')[0])->toBe('high')
            ->and($httpRequest->header('Authorization')[0])->toStartWith('vapid t=')->toContain(', k='.config('push.vapid.public_key'));

        $plain = decryptWebPush($httpRequest->body(), $keys);
        expect($plain)->toContain($request->request_number)->not->toContain('RAHASIA')->not->toContain('Diagnosis');

        return true;
    });

    expect(NotificationDelivery::query()->where('channel', 'push')->value('status'))->toBe('sent');
});

test('expired subscriptions are removed and failures do not break request submission', function () {
    vapidConfig();
    Http::fake(['push.example.test/*' => Http::response('', 410)]);
    $verifier = User::factory()->withPermissions('blood-requests.view', 'blood-requests.update')->create();
    subscribeUser($verifier);

    $request = submitPublicRequest();

    expect($request->exists)->toBeTrue()
        ->and(PushSubscription::query()->count())->toBe(0)
        ->and(NotificationDelivery::query()->where('channel', 'push')->value('status'))->toBe('failed')
        ->and($verifier->notifications()->count())->toBe(1);
});

test('push is skipped honestly without VAPID keys', function () {
    config(['push.vapid.public_key' => null, 'push.vapid.private_key' => null]);
    User::factory()->withPermissions('blood-requests.view', 'blood-requests.update')->create();
    Http::fake();

    submitPublicRequest();

    Http::assertNothingSent();
    expect(NotificationDelivery::query()->where('channel', 'push')->value('detail'))->toContain('VAPID');
});

test('fallback whatsapp goes only to urgent requests through an active gateway', function () {
    MessagingChannel::query()->create(['channel' => 'whatsapp', 'driver' => 'mock', 'credentials' => ['mode' => 'success'], 'is_active' => true]);
    $user = User::factory()->withPermissions('blood-requests.view')->create();
    Employee::factory()->create(['user_id' => $user->id, 'phone' => '081277778888']);
    NotificationRule::query()->create(['event' => 'blood_request.created', 'name' => 'WA', 'channels' => ['whatsapp']]);

    submitPublicRequest('routine');
    expect(NotificationDelivery::query()->where('channel', 'whatsapp')->count())->toBe(0);

    submitPublicRequest('emergency');
    expect(NotificationDelivery::query()->where('channel', 'whatsapp')->value('status'))->toBe('sent');
});

test('the creator of an internal request is not notified about it', function () {
    $staff = User::factory()->withPermissions('blood-requests.view', 'blood-requests.create', 'blood-requests.update')->create();
    $prc = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells']);

    $this->actingAs($staff)->post(route('requests.store'), [
        'hospital_id' => Hospital::factory()->create()->id, 'patient_reference' => 'RM-1', 'urgency' => 'routine', 'requester_name' => 'dr. A',
        'items' => [['component_type_id' => $prc->id, 'abo' => 'O', 'rh' => 'POS', 'quantity' => 1]],
    ])->assertSessionHasNoErrors();

    expect($staff->notifications()->count())->toBe(0);
});

test('feed, read and acknowledge only touch the current user notifications', function () {
    $alice = User::factory()->withPermissions('blood-requests.view', 'blood-requests.update')->create();
    $bob = User::factory()->withPermissions('blood-requests.view', 'blood-requests.update')->create();
    submitPublicRequest();
    $aliceNotification = $alice->notifications()->first();

    $this->actingAs($alice)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('items.0.id', $aliceNotification->id);
    $this->actingAs($bob)->postJson(route('notifications.acknowledge', $aliceNotification->id))->assertNotFound();
    $this->actingAs($alice)->postJson(route('notifications.acknowledge', $aliceNotification->id))->assertOk();

    expect($aliceNotification->fresh()->read_at)->not->toBeNull()
        ->and($aliceNotification->fresh()->acknowledged_at)->not->toBeNull()
        ->and($bob->unreadNotifications()->count())->toBe(1);

    $this->actingAs($bob)->postJson(route('notifications.read-all'))->assertOk();
    expect($bob->unreadNotifications()->count())->toBe(0);
});

test('push subscriptions are validated and owned by the current user', function () {
    vapidConfig();
    $user = User::factory()->create();
    $ua = EcKeys::generate();

    $this->actingAs($user)->postJson(route('push-subscriptions.store'), ['endpoint' => 'http://insecure.test/x', 'keys' => ['p256dh' => 'x', 'auth' => 'y']])->assertUnprocessable();
    $this->actingAs($user)->postJson(route('push-subscriptions.store'), ['endpoint' => 'https://push.example.test/a', 'keys' => ['p256dh' => 'AAAA', 'auth' => 'BBBB']])->assertUnprocessable();
    $this->actingAs($user)->postJson(route('push-subscriptions.store'), [
        'endpoint' => 'https://push.example.test/a', 'keys' => ['p256dh' => Base64Url::encode($ua['public']), 'auth' => Base64Url::encode(random_bytes(16))],
    ])->assertOk()->assertJsonPath('devices', 1);

    $other = User::factory()->create();
    $this->actingAs($other)->deleteJson(route('push-subscriptions.destroy'), ['endpoint' => 'https://push.example.test/a'])->assertJsonPath('deleted', 0);
    $this->actingAs($user)->deleteJson(route('push-subscriptions.destroy'), ['endpoint' => 'https://push.example.test/a'])->assertJsonPath('deleted', 1);
});

test('notification rules are managed only with permission', function () {
    $admin = User::factory()->withPermissions('notification-settings.view', 'notification-settings.update')->create();
    $viewer = User::factory()->withPermissions('notification-settings.view')->create();

    $this->actingAs($viewer)->post(route('settings.notifications.store'), ['event' => 'blood_request.created', 'name' => 'x', 'channels' => ['push']])->assertForbidden();
    $this->actingAs($admin)->post(route('settings.notifications.store'), ['event' => 'blood_request.created', 'name' => 'Semua', 'channels' => ['push', 'telegram']])->assertSessionHasErrors('channels.1');
    $this->actingAs($admin)->post(route('settings.notifications.store'), ['event' => 'blood_request.created', 'name' => 'Semua', 'channels' => ['push'], 'urgencies' => ['urgent']])->assertSessionHasNoErrors();

    expect(NotificationRule::query()->first()->urgencies)->toBe(['urgent']);
});

/**
 * Dekripsi aes128gcm (RFC 8291) dari sisi penerima, untuk memverifikasi pengirim.
 */
function decryptWebPush(string $body, array $keys): string
{
    $salt = substr($body, 0, 16);
    $idLength = ord($body[20]);
    $asPublic = substr($body, 21, $idLength);
    $ciphertext = substr($body, 21 + $idLength, -16);
    $tag = substr($body, -16);

    $secret = openssl_pkey_derive(EcKeys::publicKeyFromRaw($asPublic), EcKeys::privateKeyFromRaw($keys['private'], $keys['public']), 32);
    $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\0".$keys['public'].$asPublic, $keys['auth']);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $plain = openssl_decrypt($ciphertext, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);

    return rtrim((string) $plain, "\x02\0");
}
