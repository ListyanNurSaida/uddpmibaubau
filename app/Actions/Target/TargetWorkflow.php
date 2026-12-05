<?php

namespace App\Actions\Target;

use App\Models\Target;
use App\Models\TargetRevision;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alur kerja pembuatan, persetujuan, dan revisi berversi pada target (PRD 11.4).
 */
class TargetWorkflow
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Target
    {
        return DB::transaction(function () use ($data, $actor): Target {
            $metric = config("targets.metrics.{$data['metric_key']}");

            $target = Target::query()->create([
                'target_period_id' => $data['target_period_id'],
                'metric_key' => $data['metric_key'],
                'title' => $data['title'],
                'unit' => $data['unit'] ?: ($metric['unit'] ?? 'unit'),
                'comparison_mode' => $data['comparison_mode'] ?: ($metric['comparison_mode'] ?? 'at_least'),
                'target_value' => $data['target_value'],
                'scope_blood_group' => ($data['scope_blood_group'] ?? null) ?: null,
                'scope_rhesus' => ($data['scope_rhesus'] ?? null) ?: null,
                'scope_location' => ($data['scope_location'] ?? null) ?: null,
                'scope_work_unit_id' => $data['scope_work_unit_id'] ?? null,
                'scope_category_id' => $data['scope_category_id'] ?? null,
                'definition_note' => ($data['definition_note'] ?? null) ?: null,
                'version' => 1,
                'status' => 'draft',
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->auditLogger->log('targets.created', $target, newValues: $target->toArray());

            return $target;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Target $target, array $data, User $actor): Target
    {
        if (! $target->canEditDirectly()) {
            throw ValidationException::withMessages(['target' => 'Target yang sudah diajukan atau disetujui hanya dapat diubah melalui usulan revisi.']);
        }

        return DB::transaction(function () use ($target, $data, $actor): Target {
            $before = $target->only(['title', 'unit', 'comparison_mode', 'target_value', 'scope_blood_group', 'scope_rhesus', 'scope_location', 'scope_work_unit_id', 'scope_category_id', 'definition_note', 'status']);

            $target->update([
                'title' => $data['title'],
                'unit' => $data['unit'],
                'comparison_mode' => $data['comparison_mode'],
                'target_value' => $data['target_value'],
                'scope_blood_group' => ($data['scope_blood_group'] ?? null) ?: null,
                'scope_rhesus' => ($data['scope_rhesus'] ?? null) ?: null,
                'scope_location' => ($data['scope_location'] ?? null) ?: null,
                'scope_work_unit_id' => $data['scope_work_unit_id'] ?? null,
                'scope_category_id' => $data['scope_category_id'] ?? null,
                'definition_note' => ($data['definition_note'] ?? null) ?: null,
                'status' => $target->status === 'rejected' ? 'draft' : $target->status,
                'updated_by' => $actor->id,
            ]);

            $this->auditLogger->log('targets.updated', $target, oldValues: $before, newValues: $target->fresh()->only(array_keys($before)));

            return $target->fresh();
        });
    }

    public function submit(Target $target, User $actor): Target
    {
        if (! $target->canEditDirectly()) {
            throw ValidationException::withMessages(['target' => 'Hanya target draf/ditolak yang dapat diajukan persetujuan.']);
        }

        $before = ['status' => $target->status];
        $target->update(['status' => 'pending_approval', 'updated_by' => $actor->id]);
        $this->auditLogger->log('targets.submitted', $target, oldValues: $before, newValues: ['status' => 'pending_approval']);

        return $target->fresh();
    }

    public function approve(Target $target, ?string $note, User $actor): Target
    {
        if ($target->status !== 'pending_approval') {
            throw ValidationException::withMessages(['target' => 'Target tidak berada dalam status menunggu persetujuan.']);
        }

        $before = ['status' => $target->status];
        $target->update([
            'status' => 'approved',
            'approval_note' => $note ?: null,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'updated_by' => $actor->id,
        ]);

        $this->auditLogger->log('targets.approved', $target, oldValues: $before, newValues: ['status' => 'approved', 'approval_note' => $note]);

        return $target->fresh();
    }

    public function reject(Target $target, string $reason, User $actor): Target
    {
        if ($target->status !== 'pending_approval') {
            throw ValidationException::withMessages(['target' => 'Target tidak berada dalam status menunggu persetujuan.']);
        }

        $before = ['status' => $target->status];
        $target->update([
            'status' => 'rejected',
            'approval_note' => $reason,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'updated_by' => $actor->id,
        ]);

        $this->auditLogger->log('targets.rejected', $target, oldValues: $before, newValues: ['status' => 'rejected'], reason: $reason);

        return $target->fresh();
    }

    /**
     * Ajukan perubahan nilai target yang sudah disetujui (revisi berversi).
     */
    public function requestRevision(Target $target, float $newValue, string $reason, User $actor): TargetRevision
    {
        if (! $target->isApproved()) {
            throw ValidationException::withMessages(['target' => 'Revisi berversi hanya untuk target yang sudah disetujui.']);
        }

        if ($target->revisions()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['target' => 'Masih ada usulan revisi yang menunggu persetujuan.']);
        }

        return DB::transaction(function () use ($target, $newValue, $reason, $actor): TargetRevision {
            $revision = TargetRevision::query()->create([
                'target_id' => $target->id,
                'version' => $target->version + 1,
                'previous_value' => $target->target_value,
                'new_value' => $newValue,
                'change_reason' => $reason,
                'status' => 'pending',
                'requested_by' => $actor->id,
            ]);

            $this->auditLogger->log('targets.revision_requested', $target, newValues: $revision->toArray(), reason: $reason);

            return $revision;
        });
    }

    public function approveRevision(TargetRevision $revision, ?string $note, User $actor): TargetRevision
    {
        if ($revision->status !== 'pending') {
            throw ValidationException::withMessages(['revision' => 'Usulan revisi sudah diproses sebelumnya.']);
        }

        return DB::transaction(function () use ($revision, $note, $actor): TargetRevision {
            $target = Target::query()->lockForUpdate()->findOrFail($revision->target_id);
            $before = ['target_value' => $target->target_value, 'version' => $target->version];

            $target->update([
                'target_value' => $revision->new_value,
                'version' => $revision->version,
                'approval_note' => $note ?: $revision->change_reason,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'updated_by' => $actor->id,
            ]);

            $revision->update([
                'status' => 'approved',
                'approval_note' => $note ?: null,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            $this->auditLogger->log('targets.revision_approved', $target, oldValues: $before, newValues: ['target_value' => $target->target_value, 'version' => $target->version, 'note' => $note]);

            return $revision->fresh();
        });
    }

    public function rejectRevision(TargetRevision $revision, string $reason, User $actor): TargetRevision
    {
        if ($revision->status !== 'pending') {
            throw ValidationException::withMessages(['revision' => 'Usulan revisi sudah diproses sebelumnya.']);
        }

        $revision->update([
            'status' => 'rejected',
            'approval_note' => $reason,
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);

        $this->auditLogger->log('targets.revision_rejected', $revision->target, newValues: ['revision_id' => $revision->id], reason: $reason);

        return $revision->fresh();
    }

    public function updateManualActual(Target $target, float $value, User $actor): Target
    {
        if (! (bool) config("targets.metrics.{$target->metric_key}.is_manual", false)) {
            throw ValidationException::withMessages(['manual_actual_value' => 'Metrik otomatis dihitung langsung dari data transaksi dan tidak dapat diisi manual.']);
        }

        $before = ['manual_actual_value' => $target->manual_actual_value];
        $target->update(['manual_actual_value' => $value, 'updated_by' => $actor->id]);
        $this->auditLogger->log('targets.manual_actual_updated', $target, oldValues: $before, newValues: ['manual_actual_value' => $value]);

        return $target->fresh();
    }
}
