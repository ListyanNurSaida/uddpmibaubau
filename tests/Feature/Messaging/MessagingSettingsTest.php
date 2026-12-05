<?php

use App\Models\AuditLog;
use App\Models\MessagingChannel;
use App\Models\User;
use App\Services\Messaging\MockMessagingProvider;
use App\Services\Messaging\ProviderRegistry;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->withPermissions('messaging-settings.view', 'messaging-settings.update')->create();
});

test('gateway credentials are encrypted and never sent to the browser', function () {
    config()->set('messaging.drivers.secretdriver', SecretTestProvider::class);

    $this->actingAs($this->admin)->put(route('settings.messaging.update', 'sms'), [
        'driver' => 'secretdriver', 'sender' => 'UDDBAUBAU', 'is_active' => true, 'credentials' => ['api_key' => 'sk-very-secret-123'],
    ])->assertSessionHasNoErrors();

    $channel = MessagingChannel::query()->where('channel', 'sms')->firstOrFail();
    expect($channel->credentials['api_key'])->toBe('sk-very-secret-123')
        ->and(DB::table('messaging_channels')->value('credentials'))->not->toContain('very-secret')
        ->and(json_encode(AuditLog::query()->where('event', 'messaging_channels.updated')->get()))->not->toContain('very-secret');

    $this->actingAs($this->admin)->get(route('settings.messaging.index'))
        ->assertInertia(fn (Assert $page) => $page->component('settings-admin/messaging')->where('channels.1.values.api_key.stored', true))
        ->assertDontSee('very-secret');

    // Field rahasia kosong mempertahankan nilai tersimpan.
    $this->actingAs($this->admin)->put(route('settings.messaging.update', 'sms'), ['driver' => 'secretdriver', 'is_active' => true, 'credentials' => ['api_key' => '']])->assertSessionHasNoErrors();
    expect($channel->fresh()->credentials['api_key'])->toBe('sk-very-secret-123');
});

test('the mock driver cannot be activated in production', function () {
    app()->instance('env', 'production');
    $this->withoutMiddleware(ValidateCsrfToken::class);

    $this->actingAs($this->admin)->put(route('settings.messaging.update', 'whatsapp'), ['driver' => 'mock', 'is_active' => true, 'credentials' => ['mode' => 'success']])
        ->assertSessionHasErrors('driver');

    MessagingChannel::query()->create(['channel' => 'whatsapp', 'driver' => 'mock', 'credentials' => ['mode' => 'success'], 'is_active' => true]);
    expect(app(ProviderRegistry::class)->usableChannels())->toBeEmpty();
});

test('test sends record the outcome with a masked number', function () {
    $this->actingAs($this->admin)->put(route('settings.messaging.update', 'whatsapp'), ['driver' => 'mock', 'is_active' => false, 'credentials' => ['mode' => 'success']]);

    $this->actingAs($this->admin)->post(route('settings.messaging.test', 'whatsapp'), ['phone' => '0812 0000 1111'])->assertSessionHas('success');

    $channel = MessagingChannel::query()->where('channel', 'whatsapp')->firstOrFail();
    expect($channel->last_test_status)->toBe('success')
        ->and(json_encode(AuditLog::query()->where('event', 'messaging_channels.tested')->first()->metadata))->not->toContain('00001111');
});

test('only authorised users manage gateways', function () {
    $viewer = User::factory()->withPermissions('messaging-settings.view')->create();

    $this->actingAs($viewer)->get(route('settings.messaging.index'))->assertOk();
    $this->actingAs($viewer)->put(route('settings.messaging.update', 'sms'), ['driver' => 'mock'])->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('settings.messaging.index'))->assertForbidden();
});

class SecretTestProvider extends MockMessagingProvider
{
    public static function credentialFields(): array
    {
        return ['api_key' => ['label' => 'API key', 'type' => 'secret', 'required' => true]];
    }

    public static function isSimulation(): bool
    {
        return false;
    }
}
