<?php

use App\Models\User;
use App\Services\Notifications\NewBloodRequestNotification;
use Inertia\Testing\AssertableInertia as Assert;

test('notification pages render and share the unread count', function () {
    config(['push.vapid.public_key' => null, 'push.vapid.private_key' => null]);
    $admin = User::factory()->superAdmin()->create();
    $admin->notify(new NewBloodRequestNotification(1, 'PMT26110099', 'urgent', 'public', ['database']));

    $this->actingAs($admin)->get(route('notifications.index'))->assertInertia(fn (Assert $page) => $page
        ->component('notifications/index')
        ->has('records.data', 1)
        ->where('notifications.unread', 1)
        ->where('notifications.push_public_key', null));

    $this->actingAs($admin)->get(route('notifications.index', ['filter' => 'unacknowledged']))->assertInertia(fn (Assert $page) => $page->has('records.data', 1));
    $this->actingAs($admin)->get(route('settings.notifications.index'))->assertInertia(fn (Assert $page) => $page->component('settings-admin/notifications')->has('preview', count(config('notifications.events'))));
});

test('service worker and manifest are served as static files', function () {
    expect(file_get_contents(public_path('sw.js')))->toContain("addEventListener('push'")->toContain('showNotification')
        ->and(json_decode(file_get_contents(public_path('manifest.webmanifest')), true)['display'])->toBe('standalone');
});

test('the vapid key command prints a usable key pair', function () {
    $this->artisan('push:vapid-keys')->expectsOutputToContain('VAPID_PUBLIC_KEY=')->assertSuccessful();
});
