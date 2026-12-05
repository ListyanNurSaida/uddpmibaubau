<?php

use App\Actions\Messaging\SendRecipientMessage;
use App\Models\AuditLog;
use App\Models\RecipientContact;
use App\Models\RecipientMessage;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\ProviderRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/MessagingTestHelpers.php';

beforeEach(function () {
    $this->officer = User::factory()->withPermissions('recipient-communications.view', 'recipient-communications.create')->create();
});

function sendPayload(int $contactId, int $templateId, array $allocationIds, string $channel = 'whatsapp'): array
{
    return ['recipient_contact_id' => $contactId, 'message_template_id' => $templateId, 'channel' => $channel, 'allocation_ids' => $allocationIds, 'reviewed' => '1'];
}

test('contacts are verified, encrypted and masked', function () {
    [$request] = confirmedRequest();

    $this->actingAs($this->officer)->post(route('communications.contacts.store', $request), [
        'name' => 'Wa Ode', 'relation' => 'Anak', 'phone' => '0812-3456-7890', 'legal_basis' => 'written_consent', 'verification_method' => 'call_back',
    ])->assertSessionHasErrors('verified');

    $this->actingAs($this->officer)->post(route('communications.contacts.store', $request), [
        'name' => 'Wa Ode', 'relation' => 'Anak', 'phone' => '0812-3456-7890', 'legal_basis' => 'written_consent', 'verification_method' => 'call_back', 'verified' => '1',
    ])->assertSessionHasNoErrors();

    $contact = RecipientContact::query()->firstOrFail();
    expect($contact->phone)->toBe('6281234567890')
        ->and($contact->phone_masked)->toBe('+62 •••• •••• 7890')
        ->and($contact->verified_by)->toBe($this->officer->id)
        ->and(DB::table('recipient_contacts')->value('phone'))->not->toContain('3456')
        ->and(json_encode(AuditLog::query()->where('event', 'recipient_contacts.verified')->first()->new_values))->not->toContain('3456');
});

test('a confirmed usage notification is queued, rendered, sent and logged', function () {
    Queue::fake();
    messagingGateway();
    [$request, $allocation] = confirmedRequest('used');
    $contact = verifiedContact($request);
    $template = approvedTemplate();

    $this->actingAs($this->officer)->post(route('communications.store', $request), [...sendPayload($contact->id, $template->id, [$allocation->id]), 'reviewed' => ''])
        ->assertSessionHasErrors('reviewed');
    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, $template->id, [$allocation->id]))
        ->assertSessionHasNoErrors();

    $message = RecipientMessage::query()->firstOrFail();
    Queue::assertPushed(SendRecipientMessage::class, fn ($job) => $job->messageId === $message->id);
    expect($message->status)->toBe('queued')
        ->and($message->usage_status)->toBe('used')
        ->and($message->body)->toContain('Wa Ode Sari')->toContain('RSUD Kota Baubau')->toContain('digunakan')
        ->and($message->to_masked)->toBe('+62 •••• •••• 7890')
        ->and($message->created_by)->toBe($this->officer->id);

    (new SendRecipientMessage($message->id))->withFakeQueueInteractions()->handle(app(ProviderRegistry::class), app(AuditLogger::class));

    $message->refresh();
    expect($message->status)->toBe('sent')
        ->and($message->provider_message_id)->toStartWith('MOCK-')
        ->and($message->sent_at)->not->toBeNull()
        ->and($message->attemptLogs()->pluck('event')->all())->toBe(['queued', 'sent']);
});

test('messages are refused unless the hospital confirmed the bag', function () {
    Queue::fake();
    messagingGateway();
    [$request, $allocation] = confirmedRequest('dispatched');
    $contact = verifiedContact($request);
    $template = approvedTemplate();

    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, $template->id, [$allocation->id]))
        ->assertSessionHasErrors('allocation_ids');
    Queue::assertNothingPushed();
});

test('received-only confirmations are described as received, never as used', function () {
    Queue::fake();
    messagingGateway();
    [$request, $allocation] = confirmedRequest('received');
    $contact = verifiedContact($request);

    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, approvedTemplate()->id, [$allocation->id]));

    $message = RecipientMessage::query()->firstOrFail();
    expect($message->usage_status)->toBe('received')->and($message->body)->toContain('diterima')->not->toContain('digunakan');
});

test('drafts, inactive gateways, revoked contacts and other requests are refused', function () {
    Queue::fake();
    [$request, $allocation] = confirmedRequest();
    $contact = verifiedContact($request);
    $template = approvedTemplate();

    // Belum ada gateway.
    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, $template->id, [$allocation->id]))->assertSessionHasErrors('channel');

    messagingGateway('whatsapp');
    $draft = approvedTemplate();
    $draft->forceFill(['status' => 'pending'])->save();
    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, $draft->id, [$allocation->id]))->assertSessionHasErrors('message_template_id');

    $smsOnly = approvedTemplate('sms');
    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, $smsOnly->id, [$allocation->id]))->assertSessionHasErrors('message_template_id');

    [$otherRequest] = confirmedRequest();
    $foreignContact = verifiedContact($otherRequest, '081299990000');
    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($foreignContact->id, $template->id, [$allocation->id]))->assertSessionHasErrors('recipient_contact_id');

    $this->actingAs($this->officer)->post(route('communications.contacts.revoke', $contact), ['reason' => 'Keluarga menolak dihubungi'])->assertSessionHasNoErrors();
    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, $template->id, [$allocation->id]))->assertSessionHasErrors('recipient_contact_id');

    Queue::assertNothingPushed();
});

test('duplicate notifications for the same contact and status are blocked', function () {
    Queue::fake();
    messagingGateway();
    [$request, $allocation] = confirmedRequest();
    $contact = verifiedContact($request);
    $template = approvedTemplate();

    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, $template->id, [$allocation->id]))->assertSessionHasNoErrors();
    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, $template->id, [$allocation->id]))->assertSessionHasErrors('recipient_contact_id');

    expect(RecipientMessage::query()->count())->toBe(1);
});

test('temporary failures retry with backoff and then fail; permanent failures do not retry', function () {
    Queue::fake();
    messagingGateway('whatsapp', 'temporary_failure');
    [$request, $allocation] = confirmedRequest();
    $contact = verifiedContact($request);
    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, approvedTemplate()->id, [$allocation->id]));
    $message = RecipientMessage::query()->firstOrFail();

    $job = (new SendRecipientMessage($message->id))->withFakeQueueInteractions();
    $job->handle(app(ProviderRegistry::class), app(AuditLogger::class));
    $job->assertReleased(60);
    expect($message->fresh()->status)->toBe('queued')->and($message->fresh()->last_error)->toContain('Simulasi');

    // Percobaan terakhir: tidak diulang lagi.
    $last = Mockery::mock(SendRecipientMessage::class, [$message->id])->makePartial()->shouldAllowMockingProtectedMethods();
    $last->shouldReceive('attempts')->andReturn(3);
    $last->handle(app(ProviderRegistry::class), app(AuditLogger::class));
    expect($message->fresh()->status)->toBe('failed')->and($message->fresh()->attempts)->toBe(2);

    messagingGateway('whatsapp', 'permanent_failure');
    $second = verifiedContact($request, '081311112222');
    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($second->id, approvedTemplate()->id, [$allocation->id]));
    $other = RecipientMessage::query()->latest('id')->firstOrFail();
    $job = (new SendRecipientMessage($other->id))->withFakeQueueInteractions();
    $job->handle(app(ProviderRegistry::class), app(AuditLogger::class));
    $job->assertNotReleased();
    expect($other->fresh()->status)->toBe('failed');
});

test('manual resend is limited to failed messages and a fixed number of times', function () {
    Queue::fake();
    messagingGateway('whatsapp', 'permanent_failure');
    [$request, $allocation] = confirmedRequest();
    $contact = verifiedContact($request);
    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, approvedTemplate()->id, [$allocation->id]));
    $message = RecipientMessage::query()->firstOrFail();
    $run = fn () => (new SendRecipientMessage($message->id))->withFakeQueueInteractions()->handle(app(ProviderRegistry::class), app(AuditLogger::class));

    $this->actingAs($this->officer)->post(route('communications.resend', $message))->assertSessionHasErrors('message');

    foreach (range(1, 2) as $i) {
        $run();
        $this->actingAs($this->officer)->post(route('communications.resend', $message))->assertSessionHasNoErrors();
    }

    $run();
    $this->actingAs($this->officer)->post(route('communications.resend', $message))->assertSessionHasErrors('message');
    expect($message->fresh()->manual_resends)->toBe(2)->and($message->fresh()->status)->toBe('failed');
});

test('a contact revoked after queueing is never messaged', function () {
    Queue::fake();
    messagingGateway();
    [$request, $allocation] = confirmedRequest();
    $contact = verifiedContact($request);
    $this->actingAs($this->officer)->post(route('communications.store', $request), sendPayload($contact->id, approvedTemplate()->id, [$allocation->id]));
    $this->actingAs($this->officer)->post(route('communications.contacts.revoke', $contact), ['reason' => 'Mencabut persetujuan']);

    (new SendRecipientMessage(RecipientMessage::query()->value('id')))->withFakeQueueInteractions()->handle(app(ProviderRegistry::class), app(AuditLogger::class));

    expect(RecipientMessage::query()->first()->status)->toBe('failed')->and(RecipientMessage::query()->first()->provider_message_id)->toBeNull();
});

test('users without permission and hospital accounts cannot use communications', function () {
    [$request] = confirmedRequest();
    $viewer = User::factory()->withPermissions('recipient-communications.view')->create();

    $this->actingAs(User::factory()->create())->get(route('communications.index'))->assertForbidden();
    $this->actingAs($viewer)->get(route('communications.create', $request))->assertForbidden();
    $this->actingAs($viewer)->post(route('communications.contacts.store', $request), [])->assertForbidden();
});
