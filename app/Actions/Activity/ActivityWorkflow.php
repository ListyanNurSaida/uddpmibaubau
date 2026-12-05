<?php

namespace App\Actions\Activity;

use App\Models\Activity;
use App\Models\ActivityApproval;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Alur kerja kegiatan (draft -> in_review -> published -> archived) beserta
 * riwayat persetujuan dan pencatatan audit (Task 13, PRD 12).
 */
class ActivityWorkflow
{
    public function __construct(
        protected NumberGenerator $numbers,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Activity
    {
        return DB::transaction(function () use ($data, $actor): Activity {
            $code = $this->numbers->next(
                'targets.numbering.activity',
                now(),
                fn (string $candidate) => Activity::query()->where('code', $candidate)->exists(),
            );

            $activity = Activity::query()->create([
                'code' => $code,
                'title' => $data['title'],
                'slug' => $this->uniqueSlug($data['title']),
                'category_id' => $data['category_id'] ?? null,
                'target_period_id' => $data['target_period_id'] ?? null,
                'target_id' => $data['target_id'] ?? null,
                'responsible_employee_id' => $data['responsible_employee_id'] ?? null,
                'responsible_name' => ($data['responsible_name'] ?? null) ?: null,
                'activity_type' => $data['activity_type'] ?? 'donor_drive',
                'is_donor_schedule' => (bool) ($data['is_donor_schedule'] ?? false),
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'location_name' => $data['location_name'],
                'address' => ($data['address'] ?? null) ?: null,
                'target_participants' => $data['target_participants'] ?? null,
                'actual_participants' => $data['actual_participants'] ?? null,
                'target_bags' => $data['target_bags'] ?? null,
                'actual_bags' => $data['actual_bags'] ?? null,
                'plan_summary' => ($data['plan_summary'] ?? null) ?: null,
                'description' => ($data['description'] ?? null) ?: null,
                'result_summary' => ($data['result_summary'] ?? null) ?: null,
                'evaluation_notes' => ($data['evaluation_notes'] ?? null) ?: null,
                'status' => 'draft',
                'show_on_landing' => (bool) ($data['show_on_landing'] ?? true),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->recordApproval($activity, 'created', null, 'draft', null, $actor);
            $this->auditLogger->log('activities.created', $activity, newValues: $activity->toArray());

            return $activity;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Activity $activity, array $data, User $actor): Activity
    {
        if ($activity->status === 'archived') {
            throw ValidationException::withMessages(['activity' => 'Kegiatan yang sudah diarsipkan tidak dapat diubah.']);
        }

        return DB::transaction(function () use ($activity, $data, $actor): Activity {
            $before = $activity->only([
                'title', 'category_id', 'target_period_id', 'target_id', 'responsible_employee_id', 'responsible_name',
                'activity_type', 'is_donor_schedule', 'starts_at', 'ends_at', 'location_name', 'address',
                'target_participants', 'actual_participants', 'target_bags', 'actual_bags',
                'plan_summary', 'description', 'result_summary', 'evaluation_notes', 'show_on_landing',
            ]);

            $activity->update([
                'title' => $data['title'],
                'category_id' => $data['category_id'] ?? null,
                'target_period_id' => $data['target_period_id'] ?? null,
                'target_id' => $data['target_id'] ?? null,
                'responsible_employee_id' => $data['responsible_employee_id'] ?? null,
                'responsible_name' => ($data['responsible_name'] ?? null) ?: null,
                'activity_type' => $data['activity_type'] ?? $activity->activity_type,
                'is_donor_schedule' => (bool) ($data['is_donor_schedule'] ?? false),
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'location_name' => $data['location_name'],
                'address' => ($data['address'] ?? null) ?: null,
                'target_participants' => $data['target_participants'] ?? null,
                'actual_participants' => $data['actual_participants'] ?? null,
                'target_bags' => $data['target_bags'] ?? null,
                'actual_bags' => $data['actual_bags'] ?? null,
                'plan_summary' => ($data['plan_summary'] ?? null) ?: null,
                'description' => ($data['description'] ?? null) ?: null,
                'result_summary' => ($data['result_summary'] ?? null) ?: null,
                'evaluation_notes' => ($data['evaluation_notes'] ?? null) ?: null,
                'show_on_landing' => (bool) ($data['show_on_landing'] ?? true),
                'updated_by' => $actor->id,
            ]);

            $this->auditLogger->log('activities.updated', $activity, oldValues: $before, newValues: $activity->fresh()->only(array_keys($before)));

            return $activity->fresh();
        });
    }

    public function submit(Activity $activity, ?string $note, User $actor): Activity
    {
        if ($activity->status !== 'draft') {
            throw ValidationException::withMessages(['activity' => 'Hanya kegiatan berstatus draf yang dapat diajukan persetujuan.']);
        }

        return $this->transition($activity, 'submitted', 'in_review', $note, $actor, 'activities.submitted');
    }

    public function publish(Activity $activity, ?string $note, User $actor): Activity
    {
        if ($activity->status !== 'in_review') {
            throw ValidationException::withMessages(['activity' => 'Kegiatan harus berstatus menunggu persetujuan sebelum diterbitkan.']);
        }

        return DB::transaction(function () use ($activity, $note, $actor): Activity {
            $from = $activity->status;
            $activity->update([
                'status' => 'published',
                'published_at' => $activity->published_at ?? now(),
                'updated_by' => $actor->id,
            ]);

            $this->recordApproval($activity, 'approved_publish', $from, 'published', $note, $actor);
            $this->auditLogger->log('activities.published', $activity, oldValues: ['status' => $from], newValues: ['status' => 'published', 'note' => $note]);

            return $activity->fresh();
        });
    }

    public function returnToDraft(Activity $activity, string $reason, User $actor): Activity
    {
        if (! in_array($activity->status, ['in_review', 'published'], true)) {
            throw ValidationException::withMessages(['activity' => 'Kegiatan tidak dapat dikembalikan ke draf dari status saat ini.']);
        }

        return $this->transition($activity, 'returned', 'draft', $reason, $actor, 'activities.returned');
    }

    public function archive(Activity $activity, ?string $note, User $actor): Activity
    {
        if ($activity->status !== 'published') {
            throw ValidationException::withMessages(['activity' => 'Hanya kegiatan berstatus terbit yang dapat diarsipkan.']);
        }

        return DB::transaction(function () use ($activity, $note, $actor): Activity {
            $from = $activity->status;
            $activity->update([
                'status' => 'archived',
                'archived_at' => now(),
                'updated_by' => $actor->id,
            ]);

            $this->recordApproval($activity, 'archived', $from, 'archived', $note, $actor);
            $this->auditLogger->log('activities.archived', $activity, oldValues: ['status' => $from], newValues: ['status' => 'archived', 'note' => $note]);

            return $activity->fresh();
        });
    }

    protected function transition(Activity $activity, string $action, string $toStatus, ?string $note, User $actor, string $auditEvent): Activity
    {
        return DB::transaction(function () use ($activity, $action, $toStatus, $note, $actor, $auditEvent): Activity {
            $from = $activity->status;
            $activity->update(['status' => $toStatus, 'updated_by' => $actor->id]);
            $this->recordApproval($activity, $action, $from, $toStatus, $note, $actor);
            $this->auditLogger->log($auditEvent, $activity, oldValues: ['status' => $from], newValues: ['status' => $toStatus], reason: $note);

            return $activity->fresh();
        });
    }

    protected function recordApproval(Activity $activity, string $action, ?string $fromStatus, string $toStatus, ?string $note, User $actor): void
    {
        ActivityApproval::query()->create([
            'activity_id' => $activity->id,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note ?: null,
            'acted_by' => $actor->id,
            'acted_at' => now(),
        ]);
    }

    protected function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'kegiatan';
        $slug = $base;
        $counter = 2;

        while (Activity::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
