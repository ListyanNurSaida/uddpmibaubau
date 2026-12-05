<?php

namespace App\Actions\Distribution;

use App\Actions\Stock\RecordStockMovement;
use App\Models\BloodRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Distribution\RequestTimeline;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Perubahan status permintaan: verifikasi, persetujuan, penolakan,
 * pembatalan, dan penutupan (pemenuhan sebagian).
 */
class TransitionBloodRequest
{
    /**
     * @var array<string, list<string>>
     */
    public const ALLOWED_FROM = [
        'verify' => ['pending_verification', 'submitted'],
        'approve' => ['verified'],
        'reject' => ['pending_verification', 'submitted', 'verified', 'approved'],
        'cancel' => ['pending_verification', 'submitted', 'verified', 'approved'],
        'close' => ['approved', 'partially_fulfilled'],
    ];

    public function __construct(
        protected RequestTimeline $timeline,
        protected AuditLogger $auditLogger,
        protected RecordStockMovement $movements,
    ) {}

    public function verify(BloodRequest $request, User $actor, string $priority, ?string $note = null): BloodRequest
    {
        return $this->apply($request, 'verify', 'verified', $actor, $note, [
            'priority' => $priority,
            'verified_by' => $actor->id,
            'verified_at' => now(),
        ]);
    }

    public function approve(BloodRequest $request, User $actor, ?string $note = null): BloodRequest
    {
        return $this->apply($request, 'approve', 'approved', $actor, $note, ['approved_by' => $actor->id, 'approved_at' => now()]);
    }

    public function reject(BloodRequest $request, User $actor, string $reason): BloodRequest
    {
        return $this->apply($request, 'reject', 'rejected', $actor, $reason, ['closing_reason' => $reason, 'closed_at' => now()]);
    }

    public function cancel(BloodRequest $request, User $actor, string $reason): BloodRequest
    {
        return $this->apply($request, 'cancel', 'cancelled', $actor, $reason, ['closing_reason' => $reason, 'closed_at' => now()]);
    }

    public function close(BloodRequest $request, User $actor, string $reason): BloodRequest
    {
        return $this->apply($request, 'close', 'closed', $actor, $reason, ['closing_reason' => $reason, 'closed_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function apply(BloodRequest $request, string $action, string $to, User $actor, ?string $note, array $attributes): BloodRequest
    {
        return DB::transaction(function () use ($request, $action, $to, $actor, $note, $attributes): BloodRequest {
            $request = BloodRequest::query()->lockForUpdate()->findOrFail($request->id);
            $from = $request->status;

            if (! in_array($from, self::ALLOWED_FROM[$action], true)) {
                throw ValidationException::withMessages([
                    'request' => 'Permintaan berstatus "'.config("stock.request_statuses.{$from}").'" sehingga tindakan ini tidak dapat dilakukan.',
                ]);
            }

            // Permintaan yang ditolak/dibatalkan/ditutup melepaskan kantong yang masih dialokasikan.
            if (in_array($to, ['rejected', 'cancelled', 'closed'], true)) {
                foreach ($request->allocations()->where('status', 'reserved')->with('component')->get() as $allocation) {
                    $this->movements->unreserve($allocation->component, "Permintaan {$request->request_number} {$to}", $actor);
                    $allocation->forceFill(['status' => 'cancelled', 'cancelled_reason' => $note])->save();
                }
            }

            $request->forceFill(['status' => $to, ...$attributes])->save();
            $this->timeline->record($request, $action, $from, $to, $note, $actor);
            $this->auditLogger->log("blood_requests.{$action}", $request, oldValues: ['status' => $from], newValues: ['status' => $to], reason: $note);

            return $request;
        });
    }
}
