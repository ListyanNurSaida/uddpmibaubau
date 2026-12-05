<?php

use App\Models\RecipientMessage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/MessagingTestHelpers.php';

test('communication pages render with safe props', function () {
    Queue::fake();
    $admin = User::factory()->superAdmin()->create();
    messagingGateway();
    [$request, $allocation] = confirmedRequest('used');
    $contact = verifiedContact($request);
    $template = approvedTemplate();
    $this->actingAs($admin)->post(route('communications.store', $request), ['recipient_contact_id' => $contact->id, 'message_template_id' => $template->id, 'channel' => 'whatsapp', 'allocation_ids' => [$allocation->id], 'reviewed' => '1']);
    $message = RecipientMessage::query()->firstOrFail();

    $this->actingAs($admin)->get(route('communications.create', $request))
        ->assertInertia(fn (Assert $page) => $page->component('communications/create')
            ->where('allocations.0.notifiable', true)
            ->where('contacts.0.phone_masked', '+62 •••• •••• 7890')
            ->where('channels.0.available', true)
            ->where('channels.0.simulation', true)
            ->where('channels.1.available', false)
            ->has('templates', 1)
            ->has('messages', 1))
        ->assertDontSee('6281234567890');

    $this->actingAs($admin)->get(route('requests.show', $request))->assertInertia(fn (Assert $page) => $page->where('can.communicate', true));
    $this->actingAs($admin)->get(route('communications.index'))->assertInertia(fn (Assert $page) => $page->component('communications/index')->has('records.data', 1)->where('counts.queued', 1));
    $this->actingAs($admin)->get(route('communications.show', $message))->assertInertia(fn (Assert $page) => $page->component('communications/show')->has('attempts', 1))->assertDontSee('6281234567890');
    $this->actingAs($admin)->get(route('message-templates.index'))->assertInertia(fn (Assert $page) => $page->component('communications/templates')->has('records.data', 1));
    $this->actingAs($admin)->get(route('settings.messaging.index'))->assertInertia(fn (Assert $page) => $page->component('settings-admin/messaging')->has('channels', 2));
});

test('the send button is hidden until the hospital confirms', function () {
    $admin = User::factory()->superAdmin()->create();
    [$request] = confirmedRequest('dispatched');

    $this->actingAs($admin)->get(route('requests.show', $request))->assertInertia(fn (Assert $page) => $page->where('can.communicate', false));
});
