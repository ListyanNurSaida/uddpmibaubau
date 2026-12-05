<?php

use App\Models\AuditLog;
use App\Models\BloodRequest;
use App\Models\Hospital;
use App\Models\ReferenceItem;

function publicRequest(): BloodRequest
{
    $prc = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells']);
    test()->post(route('public.blood-request.store'), [
        'hospital_id' => Hospital::factory()->create(['name' => 'RS Rahasia'])->id,
        'patient_reference' => 'RM-777', 'requester_name' => 'Wa Ode', 'requester_relation' => 'Anak', 'requester_phone' => '0812 3456 4321',
        'urgency' => 'urgent', 'consent' => '1', 'items' => [['component_type_id' => $prc->id, 'abo' => 'A', 'rh' => 'POS', 'quantity' => 2]],
    ]);

    return BloodRequest::query()->latest('id')->firstOrFail();
}

test('public requests record the accepted consent version', function () {
    $request = publicRequest();

    expect($request->consent_at)->not->toBeNull()
        ->and($request->consent_version)->toBe(config('udd.website.request_consent_version'))
        ->and(AuditLog::query()->where('event', 'blood_requests.created')->where('auditable_id', $request->id)->exists())->toBeTrue();
});

test('status lookup needs the request number and the last four phone digits', function () {
    $request = publicRequest();

    $this->from(route('public.blood-request.status'))
        ->post(route('public.blood-request.lookup'), ['request_number' => $request->request_number, 'phone_last4' => '0000'])
        ->assertSessionHasErrors('request_number');

    $this->post(route('public.blood-request.lookup'), ['request_number' => strtolower($request->request_number), 'phone_last4' => '4321'])
        ->assertRedirect(route('public.blood-request.status'));

    $this->get(route('public.blood-request.status'))
        ->assertOk()
        ->assertSee($request->request_number)
        ->assertSee('Menunggu verifikasi')
        ->assertSee('noindex, nofollow', false)
        ->assertDontSee('RS Rahasia')
        ->assertDontSee('RM-777')
        ->assertDontSee('Wa Ode');

    expect(AuditLog::query()->where('event', 'blood_requests.public_status_checked')->count())->toBe(1);
});

test('unknown numbers and non-public requests give the same generic answer', function () {
    $internal = BloodRequest::factory()->create(['requester_phone' => '081200004321']);

    foreach ([['PMT00000000', '4321'], [$internal->request_number, '4321']] as [$number, $digits]) {
        $this->post(route('public.blood-request.lookup'), ['request_number' => $number, 'phone_last4' => $digits])
            ->assertSessionHasErrors(['request_number' => 'Data tidak ditemukan. Periksa nomor permintaan dan 4 digit terakhir telepon yang Anda isi di formulir.']);
    }
});

test('rejected requests do not reveal the internal reason', function () {
    $request = publicRequest();
    $request->forceFill(['status' => 'rejected', 'closing_reason' => 'Alasan internal rahasia'])->save();

    $this->post(route('public.blood-request.lookup'), ['request_number' => $request->request_number, 'phone_last4' => '4321']);
    $this->get(route('public.blood-request.status'))->assertSee('Tidak dapat diproses')->assertDontSee('Alasan internal rahasia');
});

test('status lookup is rate limited', function () {
    foreach (range(1, 10) as $i) {
        $this->post(route('public.blood-request.lookup'), ['request_number' => 'PMT0', 'phone_last4' => '1111']);
    }

    $this->post(route('public.blood-request.lookup'), ['request_number' => 'PMT0', 'phone_last4' => '1111'])->assertStatus(429);
});
