<?php

namespace App\Services\Distribution;

use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\BloodRequestEvent;
use App\Models\User;

/**
 * Pencatat timeline permintaan dan per kantong (append-only).
 */
class RequestTimeline
{
    public function record(
        BloodRequest $request,
        string $event,
        ?string $from = null,
        ?string $to = null,
        ?string $note = null,
        ?User $user = null,
        ?BloodRequestAllocation $allocation = null,
        ?string $actorLabel = null,
    ): BloodRequestEvent {
        return BloodRequestEvent::query()->create([
            'blood_request_id' => $request->id,
            'allocation_id' => $allocation?->id,
            'event' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'user_id' => $user?->id,
            'actor_label' => $actorLabel ?? ($user?->isHospitalUser() ? 'Rumah sakit' : ($user ? 'Petugas UDD' : 'Pemohon publik')),
        ]);
    }
}
