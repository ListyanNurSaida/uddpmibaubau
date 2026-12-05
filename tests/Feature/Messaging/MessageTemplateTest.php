<?php

use App\Models\MessageTemplate;
use App\Models\User;

beforeEach(function () {
    $this->author = User::factory()->withPermissions('message-templates.view', 'message-templates.create', 'message-templates.update', 'message-templates.approve')->create();
    $this->reviewer = User::factory()->withPermissions('message-templates.view', 'message-templates.approve', 'message-templates.update')->create();
});

function templatePayload(array $overrides = []): array
{
    return [
        'code' => 'info_pakai', 'name' => 'Info penggunaan', 'channel' => 'both',
        'body' => 'Yth. {nama_penerima}, komponen darah untuk perawatan di {rumah_sakit} telah dikonfirmasi {status_penggunaan}. {nama_udd}',
        ...$overrides,
    ];
}

test('templates follow draft, submit and four-eyes approval', function () {
    $this->actingAs($this->author)->post(route('message-templates.store'), templatePayload())->assertSessionHasNoErrors();
    $template = MessageTemplate::query()->firstOrFail();
    expect($template->code)->toBe('INFO_PAKAI')->and($template->status)->toBe('draft');

    $this->actingAs($this->author)->post(route('message-templates.approve', $template))->assertSessionHasErrors('template');
    $this->actingAs($this->author)->post(route('message-templates.submit', $template))->assertSessionHasNoErrors();
    $this->actingAs($this->author)->post(route('message-templates.approve', $template))->assertSessionHasErrors('template');
    $this->actingAs($this->reviewer)->post(route('message-templates.approve', $template))->assertSessionHasNoErrors();

    expect($template->fresh()->status)->toBe('approved')->and($template->fresh()->reviewed_by)->toBe($this->reviewer->id);
});

test('unknown placeholders and clinical or donor terms are rejected', function () {
    $this->actingAs($this->author)->post(route('message-templates.store'), templatePayload(['body' => 'Yth. {nama_pasien}, darah untuk Anda sudah dikirim ke {rumah_sakit}.']))
        ->assertSessionHasErrors('body');
    $this->actingAs($this->author)->post(route('message-templates.store'), templatePayload(['body' => 'Yth. {nama_penerima}, golongan darah O+ dari pendonor kami telah digunakan.']))
        ->assertSessionHasErrors('body');
    $this->actingAs($this->author)->post(route('message-templates.store'), templatePayload(['channel' => 'sms', 'body' => str_repeat('Informasi penggunaan darah. ', 20).'{nama_penerima}']))
        ->assertSessionHasErrors('body');

    expect(MessageTemplate::query()->count())->toBe(0);
});

test('approved templates are immutable and revised as new versions', function () {
    $this->actingAs($this->author)->post(route('message-templates.store'), templatePayload());
    $v1 = MessageTemplate::query()->firstOrFail();
    $this->actingAs($this->author)->post(route('message-templates.submit', $v1));
    $this->actingAs($this->reviewer)->post(route('message-templates.approve', $v1));

    $this->actingAs($this->author)->put(route('message-templates.update', $v1), templatePayload())->assertSessionHasErrors('template');
    expect(fn () => $v1->fresh()->update(['body' => 'ubah langsung']))->toThrow(LogicException::class);

    $this->actingAs($this->author)->post(route('message-templates.revise', $v1))->assertSessionHasNoErrors();
    $v2 = MessageTemplate::query()->where('version', 2)->firstOrFail();
    $this->actingAs($this->author)->put(route('message-templates.update', $v2), templatePayload(['body' => 'Yth. {nama_penerima}, komponen darah di {rumah_sakit} telah dikonfirmasi {status_penggunaan}. Salam, {nama_udd}']))->assertSessionHasNoErrors();
    $this->actingAs($this->author)->post(route('message-templates.submit', $v2));

    // Versi 1 tetap dipakai sampai v2 disetujui.
    expect($v1->fresh()->status)->toBe('approved');

    $this->actingAs($this->reviewer)->post(route('message-templates.approve', $v2))->assertSessionHasNoErrors();
    expect($v1->fresh()->status)->toBe('archived')->and($v2->fresh()->status)->toBe('approved');
});

test('rejection needs a reason and returns the template for editing', function () {
    $this->actingAs($this->author)->post(route('message-templates.store'), templatePayload());
    $template = MessageTemplate::query()->firstOrFail();
    $this->actingAs($this->author)->post(route('message-templates.submit', $template));

    $this->actingAs($this->reviewer)->post(route('message-templates.reject', $template), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->reviewer)->post(route('message-templates.reject', $template), ['reason' => 'Bahasa terlalu formal'])->assertSessionHasNoErrors();
    expect($template->fresh()->status)->toBe('rejected')->and($template->fresh()->review_note)->toBe('Bahasa terlalu formal');

    $this->actingAs($this->author)->put(route('message-templates.update', $template), templatePayload())->assertSessionHasNoErrors();
    expect($template->fresh()->status)->toBe('draft');
});

test('the PRD example notification fits both channels', function () {
    $this->actingAs($this->author)->post(route('message-templates.store'), templatePayload([
        'body' => 'Yth. {nama_penerima}, kami menginformasikan bahwa komponen darah yang disalurkan melalui {nama_udd} untuk kebutuhan perawatan Anda telah dikonfirmasi {status_penggunaan} oleh {rumah_sakit}. Untuk informasi klinis lebih lanjut, silakan menghubungi rumah sakit yang merawat. Terima kasih.',
    ]))->assertSessionHasNoErrors();
});
