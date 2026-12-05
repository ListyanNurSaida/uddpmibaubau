<?php

use App\Actions\Distribution\AllocateComponent;
use App\Actions\Distribution\ConfirmHospitalUsage;
use App\Actions\Distribution\DispatchAllocations;
use App\Actions\Messaging\ManageRecipientContact;
use App\Models\BloodComponent;
use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\Hospital;
use App\Models\LabParameter;
use App\Models\MessageTemplate;
use App\Models\MessagingChannel;
use App\Models\RecipientContact;
use App\Models\ReferenceItem;
use App\Models\User;

function messagingGateway(string $channel = 'whatsapp', string $mode = 'success', bool $active = true): MessagingChannel
{
    return MessagingChannel::query()->updateOrCreate(['channel' => $channel], ['driver' => 'mock', 'credentials' => ['mode' => $mode], 'is_active' => $active]);
}

function approvedTemplate(string $channel = 'both', ?string $body = null): MessageTemplate
{
    $template = MessageTemplate::query()->create([
        'code' => 'INFO-'.fake()->unique()->numberBetween(1, 99999),
        'version' => 1,
        'name' => 'Pemberitahuan penggunaan',
        'channel' => $channel,
        'body' => $body ?? 'Yth. {nama_penerima}, komponen darah untuk perawatan di {rumah_sakit} telah dikonfirmasi {status_penggunaan} pada {tanggal_konfirmasi}. Info: {telepon_udd}. {nama_udd}',
        'created_by' => User::factory()->create()->id,
    ]);
    $template->forceFill(['status' => 'approved', 'reviewed_at' => now()])->save();

    return $template;
}

/**
 * Permintaan dengan satu kantong terkirim dan berstatus RS tertentu.
 *
 * @return array{0: BloodRequest, 1: BloodRequestAllocation}
 */
function confirmedRequest(string $hospitalStatus = 'used'): array
{
    LabParameter::query()->exists() || LabParameter::factory()->create();
    $prc = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells']);
    $staff = User::factory()->create();
    $hospitalUser = User::factory()->create();
    $hospital = Hospital::factory()->create(['name' => 'RSUD Kota Baubau']);
    $hospitalUser->forceFill(['hospital_id' => $hospital->id])->save();

    $request = BloodRequest::factory()->status('approved')->withItem(1)->create(['hospital_id' => $hospital->id]);
    $bag = BloodComponent::factory()->released()->create(['component_type_id' => $prc->id]);
    $allocation = app(AllocateComponent::class)->handle($request->items()->first(), $bag, ['compatibility' => 'compatible', 'compatibility_method' => 'SOP'], $staff);
    app(DispatchAllocations::class)->handle($request, [$allocation->id], 'Kurir', null, $staff);

    foreach (['dispatched' => [], 'received' => ['received'], 'used' => ['received', 'used']][$hospitalStatus] as $status) {
        app(ConfirmHospitalUsage::class)->handle($allocation->fresh(), $status, null, null, $hospitalUser->fresh());
    }

    return [$request->fresh(), $allocation->fresh()];
}

function verifiedContact(BloodRequest $request, string $phone = '0812 3456 7890'): RecipientContact
{
    return app(ManageRecipientContact::class)->register($request, [
        'name' => 'Wa Ode Sari', 'relation' => 'Anak', 'phone' => $phone,
        'legal_basis' => 'written_consent', 'verification_method' => 'call_back',
    ], User::factory()->create());
}
