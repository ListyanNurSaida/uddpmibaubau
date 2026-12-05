<?php

use App\Models\IncomingLetter;
use App\Models\OutgoingLetter;
use App\Models\ReferenceItem;
use App\Models\Signatory;
use App\Models\User;
use App\Services\Settings\ApplyRuntimeSettings;

beforeEach(function () {
    config(['udd.code' => 'UDD-PMI']);
    $this->category = ReferenceItem::query()->create(['type' => 'letter-categories', 'code' => 'UND', 'name' => 'Undangan']);
    $this->admin = User::factory()->withPermissions(
        'incoming-letters.view', 'incoming-letters.create', 'incoming-letters.update', 'letter-dispositions.create',
        'outgoing-letters.view', 'outgoing-letters.create', 'outgoing-letters.update', 'outgoing-letters.print',
        'letter-settings.view', 'letter-settings.update',
    )->create();
});

test('every letter page renders for an authorised user', function () {
    $signatory = Signatory::factory()->create(['document_types' => ['letter'], 'is_active' => true]);
    $this->actingAs($this->admin)->post(route('letters.incoming.store'), [
        'received_at' => now()->toDateString(), 'sender' => 'Dinas Kesehatan', 'subject' => 'Undangan rapat', 'urgency' => 'normal',
        'confidentiality' => 'normal', 'channel' => 'physical', 'category_id' => $this->category->id,
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('letters.outgoing.store'), [
        'category_id' => $this->category->id, 'subject' => 'Undangan donor', 'recipient' => 'Camat Wolio', 'body' => 'Dengan hormat,',
        'confidentiality' => 'normal', 'signatory_id' => $signatory->id,
    ])->assertSessionHasNoErrors();
    $incoming = IncomingLetter::query()->firstOrFail();
    $outgoing = OutgoingLetter::query()->firstOrFail();

    $pages = [
        [route('letters.incoming.index'), 'letters/incoming/index'],
        [route('letters.incoming.create'), 'letters/incoming/form'],
        [route('letters.incoming.show', $incoming), 'letters/incoming/show'],
        [route('letters.incoming.edit', $incoming), 'letters/incoming/form'],
        [route('letters.dispositions.index'), 'letters/dispositions'],
        [route('letters.outgoing.index'), 'letters/outgoing/index'],
        [route('letters.outgoing.create'), 'letters/outgoing/form'],
        [route('letters.outgoing.show', $outgoing), 'letters/outgoing/show'],
        [route('letters.outgoing.edit', $outgoing), 'letters/outgoing/form'],
        [route('letters.outgoing.print', $outgoing), 'letters/outgoing/print'],
        [route('settings.letters.index'), 'settings-admin/letters'],
    ];

    foreach ($pages as [$url, $component]) {
        $this->actingAs($this->admin)->get($url)->assertOk()->assertInertia(fn ($page) => $page->component($component));
    }

    $this->actingAs($this->admin)->get(route('letters.outgoing.show', $outgoing))
        ->assertInertia(fn ($page) => $page->where('letter.number', null)->where('can.submit', true)->where('can.approve', false));
});

test('letter pages are closed to staff without letter permissions', function () {
    $staff = User::factory()->create();

    $this->actingAs($staff)->get(route('letters.incoming.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('letters.outgoing.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('settings.letters.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('letters.dispositions.index'))->assertOk();
});

test('numbering settings are validated, audited and used for the next preview', function () {
    $this->actingAs($this->admin)->put(route('settings.letters.update'), [
        'outgoing_format' => 'tanpa-urut', 'outgoing_reset' => 'year', 'incoming_format' => 'IN/{SEQ:4}', 'incoming_reset' => 'year', 'reminder_days' => 1,
    ])->assertSessionHasErrors('outgoing_format');

    $this->actingAs($this->admin)->put(route('settings.letters.update'), [
        'outgoing_format' => '{SEQ:4}/{KODE}/{TAHUN}', 'outgoing_reset' => 'year', 'incoming_format' => 'IN/{SEQ:4}', 'incoming_reset' => 'month', 'reminder_days' => 2,
    ])->assertSessionHasNoErrors();
    app(ApplyRuntimeSettings::class)->apply();

    $this->assertDatabaseHas('audit_logs', ['event' => 'settings.letters_updated']);
    $this->actingAs($this->admin)->get(route('settings.letters.index'))
        ->assertInertia(fn ($page) => $page->where('settings.outgoing_format', '{SEQ:4}/{KODE}/{TAHUN}')
            ->where('categories.0.preview', '0001/UND/'.now()->year));
});

test('default letter categories load once without duplicates', function () {
    $this->actingAs($this->admin)->post(route('settings.letters.defaults'))->assertSessionHas('success');
    $count = ReferenceItem::query()->ofType('letter-categories')->count();
    $this->actingAs($this->admin)->post(route('settings.letters.defaults'));

    expect(ReferenceItem::query()->ofType('letter-categories')->count())->toBe($count)
        ->and(ReferenceItem::query()->ofType('letter-categories')->where('code', 'KPG')->first()->attributes['restricted'])->toBe('yes');
});

test('the website address in the UDD profile does not clash with public website content', function () {
    $admin = User::factory()->withPermissions('udd-profile.view', 'udd-profile.update')->create();
    config(['udd.website.about' => 'Tentang UDD']);

    $this->actingAs($admin)->put(route('settings.general.profile'), [
        'name' => 'UDD PMI Kota Baubau', 'short_name' => 'UDD PMI Baubau', 'city' => 'Kota Baubau', 'province' => 'Sulawesi Tenggara',
        'website' => 'https://udd.example.test',
    ])->assertSessionHasNoErrors();
    app(ApplyRuntimeSettings::class)->apply();

    expect(config('udd.website_url'))->toBe('https://udd.example.test')
        ->and(config('udd.website.about'))->toBe('Tentang UDD');
    $this->actingAs($admin)->get(route('settings.general.index'))->assertInertia(fn ($page) => $page->where('profile.website', 'https://udd.example.test'));
});
