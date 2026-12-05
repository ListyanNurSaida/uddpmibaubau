<?php

namespace App\Services\Stock;

use App\Models\Activity;
use App\Models\BloodComponent;
use App\Models\ReferenceItem;
use App\Models\StockAnnouncement;
use App\Models\StockThreshold;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberGenerator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Pengelolaan lifecycle, validasi bahasa profesional, evaluasi pemenuhan stok,
 * dan penyajian pengumuman kebutuhan stok untuk landing page serta Studio Publikasi.
 */
class StockAnnouncementService
{
    public function __construct(
        protected NumberGenerator $numbers,
        protected AuditLogger $auditLogger,
    ) {}

    public function validateTone(string $title, string $message, string $voluntaryCall): void
    {
        $combined = mb_strtolower($title."\n".$message."\n".$voluntaryCall);

        foreach ((array) config('stock.announcements.blocked_coercive_terms', []) as $term) {
            if ($term !== '' && str_contains($combined, mb_strtolower((string) $term))) {
                throw ValidationException::withMessages([
                    'message' => "Hindari ungkapan bernada memohon atau menekan (\"{$term}\"). Gunakan bahasa informatif, transparan, dan mengajak partisipasi sukarela.",
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): StockAnnouncement
    {
        $this->validateTone((string) $data['title'], (string) $data['message'], (string) $data['voluntary_call']);

        return DB::transaction(function () use ($data, $actor): StockAnnouncement {
            $code = $this->numbers->next(
                'stock.announcements.numbering',
                now(),
                fn (string $candidate) => StockAnnouncement::query()->where('code', $candidate)->exists(),
            );

            $announcement = StockAnnouncement::query()->create([
                'code' => $code,
                'title' => $data['title'],
                'blood_groups' => array_values($data['blood_groups']),
                'component_type_ids' => array_values(array_map('intval', $data['component_type_ids'] ?? [])),
                'target_bags' => $data['target_bags'] ?? null,
                'message' => $data['message'],
                'voluntary_call' => $data['voluntary_call'],
                'location' => $data['location'],
                'include_schedules' => (bool) ($data['include_schedules'] ?? true),
                'schedule_ids' => array_values(array_map('intval', $data['schedule_ids'] ?? [])),
                'official_contact_label' => $data['official_contact_label'] ?? config('udd.name'),
                'official_contact_phone' => $data['official_contact_phone'] ?? config('udd.phone'),
                'official_contact_whatsapp' => $data['official_contact_whatsapp'] ?? config('udd.whatsapp'),
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'auto_deactivate_when_fulfilled' => (bool) ($data['auto_deactivate_when_fulfilled'] ?? false),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->recordEvent($announcement, 'created', null, 'draft', 'Draf pengumuman dibuat', $actor);
            $this->auditLogger->log('stock_announcements.created', $announcement, newValues: ['code' => $code, 'title' => $announcement->title]);

            return $announcement;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(StockAnnouncement $announcement, array $data, User $actor): StockAnnouncement
    {
        if (! $announcement->canEdit()) {
            throw ValidationException::withMessages(['status' => 'Hanya pengumuman berstatus Draf atau Ditolak yang dapat diubah.']);
        }

        $this->validateTone((string) $data['title'], (string) $data['message'], (string) $data['voluntary_call']);

        return DB::transaction(function () use ($announcement, $data, $actor): StockAnnouncement {
            $before = $announcement->only(['title', 'blood_groups', 'component_type_ids', 'starts_at', 'ends_at', 'status']);

            $announcement->fill([
                'title' => $data['title'],
                'blood_groups' => array_values($data['blood_groups']),
                'component_type_ids' => array_values(array_map('intval', $data['component_type_ids'] ?? [])),
                'target_bags' => $data['target_bags'] ?? null,
                'message' => $data['message'],
                'voluntary_call' => $data['voluntary_call'],
                'location' => $data['location'],
                'include_schedules' => (bool) ($data['include_schedules'] ?? true),
                'schedule_ids' => array_values(array_map('intval', $data['schedule_ids'] ?? [])),
                'official_contact_label' => $data['official_contact_label'] ?? null,
                'official_contact_phone' => $data['official_contact_phone'] ?? null,
                'official_contact_whatsapp' => $data['official_contact_whatsapp'] ?? null,
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'auto_deactivate_when_fulfilled' => (bool) ($data['auto_deactivate_when_fulfilled'] ?? false),
                'updated_by' => $actor->id,
            ]);
            $announcement->forceFill(['status' => 'draft', 'rejection_reason' => null])->save();

            $this->recordEvent($announcement, 'updated', (string) $before['status'], 'draft', 'Perubahan disimpan', $actor);
            $this->auditLogger->log('stock_announcements.updated', $announcement, oldValues: $before, newValues: ['title' => $announcement->title, 'status' => 'draft']);

            return $announcement->fresh();
        });
    }

    public function submit(StockAnnouncement $announcement, User $actor): StockAnnouncement
    {
        if (! $announcement->canEdit()) {
            throw ValidationException::withMessages(['status' => 'Hanya draf atau pengumuman ditolak yang dapat diajukan persetujuan.']);
        }

        $this->validateTone($announcement->title, $announcement->message, $announcement->voluntary_call);

        return DB::transaction(function () use ($announcement, $actor): StockAnnouncement {
            $from = $announcement->status;
            $announcement->forceFill([
                'status' => 'pending_approval',
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
                'rejection_reason' => null,
            ])->save();

            $this->recordEvent($announcement, 'submitted', $from, 'pending_approval', 'Diajukan untuk persetujuan tayang', $actor);
            $this->auditLogger->log('stock_announcements.submitted', $announcement, oldValues: ['status' => $from], newValues: ['status' => 'pending_approval']);

            return $announcement->fresh();
        });
    }

    public function approve(StockAnnouncement $announcement, User $actor, ?string $note = null): StockAnnouncement
    {
        if ($announcement->status !== 'pending_approval') {
            throw ValidationException::withMessages(['status' => 'Hanya pengumuman yang menunggu persetujuan yang dapat disetujui.']);
        }

        if (! $actor->isSuperAdmin() && $announcement->submitted_by === $actor->id) {
            throw ValidationException::withMessages(['status' => 'Persetujuan harus dilakukan oleh pejabat yang berbeda dari pengaju.']);
        }

        return DB::transaction(function () use ($announcement, $actor, $note): StockAnnouncement {
            $announcement->forceFill([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_note' => $note,
                'needs_review_at' => null,
                'fulfilled_at' => null,
            ])->save();

            $this->recordEvent($announcement, 'approved', 'pending_approval', 'approved', $note ?: 'Disetujui untuk tayang', $actor);
            $this->auditLogger->log('stock_announcements.approved', $announcement, oldValues: ['status' => 'pending_approval'], newValues: ['status' => 'approved'], reason: $note);

            return $announcement->fresh();
        });
    }

    public function reject(StockAnnouncement $announcement, User $actor, string $reason): StockAnnouncement
    {
        if ($announcement->status !== 'pending_approval') {
            throw ValidationException::withMessages(['status' => 'Hanya pengumuman yang menunggu persetujuan yang dapat ditolak.']);
        }

        return DB::transaction(function () use ($announcement, $actor, $reason): StockAnnouncement {
            $announcement->forceFill([
                'status' => 'rejected',
                'rejection_reason' => $reason,
            ])->save();

            $this->recordEvent($announcement, 'rejected', 'pending_approval', 'rejected', $reason, $actor);
            $this->auditLogger->log('stock_announcements.rejected', $announcement, oldValues: ['status' => 'pending_approval'], newValues: ['status' => 'rejected'], reason: $reason);

            return $announcement->fresh();
        });
    }

    public function reviewFulfillment(StockAnnouncement $announcement, string $decision, User $actor, ?string $note = null): StockAnnouncement
    {
        if (! in_array($announcement->status, ['needs_review', 'approved'], true)) {
            throw ValidationException::withMessages(['status' => 'Pengumuman tidak berada dalam status tayang atau tinjauan.']);
        }

        return DB::transaction(function () use ($announcement, $decision, $actor, $note): StockAnnouncement {
            $from = $announcement->status;

            if ($decision === 'archive') {
                $reason = $note ?: 'Kebutuhan stok terpenuhi berdasarkan tinjauan petugas.';
                $announcement->forceFill([
                    'status' => 'archived',
                    'archived_by' => $actor->id,
                    'archived_at' => now(),
                    'archive_reason' => $reason,
                ])->save();

                $this->recordEvent($announcement, 'archived', $from, 'archived', $reason, $actor);
                $this->auditLogger->log('stock_announcements.archived', $announcement, oldValues: ['status' => $from], newValues: ['status' => 'archived'], reason: $reason);
            } else {
                $nextStatus = $announcement->ends_at->lt(now()) ? 'expired' : 'approved';
                $announcement->forceFill([
                    'status' => $nextStatus,
                    'needs_review_at' => null,
                ])->save();

                $this->recordEvent($announcement, 'reopened', $from, $nextStatus, $note ?: 'Ditinjau: tetap ditayangkan', $actor);
                $this->auditLogger->log('stock_announcements.reviewed_keep', $announcement, oldValues: ['status' => $from], newValues: ['status' => $nextStatus], reason: $note);
            }

            return $announcement->fresh();
        });
    }

    public function archive(StockAnnouncement $announcement, User $actor, string $reason): StockAnnouncement
    {
        if ($announcement->status === 'archived') {
            return $announcement;
        }

        return DB::transaction(function () use ($announcement, $actor, $reason): StockAnnouncement {
            $from = $announcement->status;
            $announcement->forceFill([
                'status' => 'archived',
                'archived_by' => $actor->id,
                'archived_at' => now(),
                'archive_reason' => $reason,
            ])->save();

            $this->recordEvent($announcement, 'archived', $from, 'archived', $reason, $actor);
            $this->auditLogger->log('stock_announcements.archived', $announcement, oldValues: ['status' => $from], newValues: ['status' => 'archived'], reason: $reason);

            return $announcement->fresh();
        });
    }

    /**
     * Evaluasi ketersediaan stok rilis saat ini dibandingkan ambang batas atau target kantong.
     *
     * @return array{fulfilled: bool, targets: list<array{blood_group: string, available: int, target: int, met: bool}>}
     */
    public function evaluateFulfillment(StockAnnouncement $announcement): array
    {
        $componentIds = array_values(array_filter(array_map('intval', (array) $announcement->component_type_ids)));
        $thresholds = StockThreshold::query()->whereNull('component_type_id')->get()->keyBy('abo');
        $targets = [];
        $allMet = true;

        foreach ((array) $announcement->blood_groups as $label) {
            [$abo, $rh] = $this->parseBloodGroup((string) $label);
            $query = BloodComponent::query()->available();

            if ($abo !== null) {
                $query->where('abo', $abo);
            }
            if ($rh !== null) {
                $query->where('rh', $rh);
            }
            if ($componentIds !== []) {
                $query->whereIn('component_type_id', $componentIds);
            }

            $available = $query->count();
            $threshold = $abo ? ($thresholds->get($abo)?->low_below ?? 10) : 10;
            $target = $announcement->target_bags !== null ? max(1, (int) $announcement->target_bags) : max(1, (int) $threshold);
            $met = $available >= $target;
            if (! $met) {
                $allMet = false;
            }

            $targets[] = [
                'blood_group' => (string) $label,
                'available' => $available,
                'target' => $target,
                'met' => $met,
            ];
        }

        if ($targets === []) {
            $allMet = false;
        }

        return [
            'fulfilled' => $allMet,
            'targets' => $targets,
        ];
    }

    /**
     * Nonaktifkan pengumuman kedaluwarsa secara otomatis dan tandai pengumuman yang kebutuhannya sudah terpenuhi.
     *
     * @return array{expired: int, reviewed: int, auto_archived: int}
     */
    public function reconcileLifecycle(): array
    {
        if (! Schema::hasTable('stock_announcements')) {
            return ['expired' => 0, 'reviewed' => 0, 'auto_archived' => 0];
        }

        $expiredCount = 0;
        $reviewedCount = 0;
        $autoArchivedCount = 0;

        StockAnnouncement::query()
            ->whereIn('status', ['approved', 'needs_review'])
            ->where('ends_at', '<', now())
            ->get()
            ->each(function (StockAnnouncement $announcement) use (&$expiredCount): void {
                $from = $announcement->status;
                $announcement->forceFill(['status' => 'expired'])->save();
                $this->recordEvent($announcement, 'auto_expired', $from, 'expired', 'Masa tayang pengumuman berakhir otomatis.');
                $this->auditLogger->log('stock_announcements.auto_expired', $announcement, oldValues: ['status' => $from], newValues: ['status' => 'expired']);
                $expiredCount++;
            });

        StockAnnouncement::query()
            ->where('status', 'approved')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->get()
            ->each(function (StockAnnouncement $announcement) use (&$reviewedCount, &$autoArchivedCount): void {
                $evaluation = $this->evaluateFulfillment($announcement);
                if (! $evaluation['fulfilled']) {
                    return;
                }

                if ($announcement->auto_deactivate_when_fulfilled) {
                    $reason = 'Kebutuhan stok darah telah terpenuhi otomatis.';
                    $announcement->forceFill([
                        'status' => 'archived',
                        'fulfilled_at' => now(),
                        'archived_at' => now(),
                        'archive_reason' => $reason,
                    ])->save();
                    $this->recordEvent($announcement, 'auto_fulfilled', 'approved', 'archived', $reason);
                    $this->auditLogger->log('stock_announcements.auto_archived', $announcement, oldValues: ['status' => 'approved'], newValues: ['status' => 'archived']);
                    $autoArchivedCount++;
                } elseif ($announcement->needs_review_at === null) {
                    $announcement->forceFill([
                        'status' => 'needs_review',
                        'needs_review_at' => now(),
                        'fulfilled_at' => now(),
                    ])->save();
                    $this->recordEvent($announcement, 'needs_review', 'approved', 'needs_review', 'Stok memenuhi target/ambang batas — menunggu tinjauan petugas.');
                    $this->auditLogger->log('stock_announcements.needs_review', $announcement, oldValues: ['status' => 'approved'], newValues: ['status' => 'needs_review']);
                    $reviewedCount++;
                }
            });

        return ['expired' => $expiredCount, 'reviewed' => $reviewedCount, 'auto_archived' => $autoArchivedCount];
    }

    /**
     * Daftar pengumuman aktif untuk halaman publik & Studio Publikasi.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function activePublic(): Collection
    {
        if (! Schema::hasTable('stock_announcements')) {
            return collect();
        }

        $this->reconcileLifecycle();

        $announcements = StockAnnouncement::query()
            ->publishedWindow()
            ->orderBy('ends_at')
            ->get();

        if ($announcements->isEmpty()) {
            return collect();
        }

        $components = ReferenceItem::query()
            ->where('type', 'blood-components')
            ->pluck('code', 'id');

        $upcomingActivities = Activity::query()
            ->where('status', 'published')
            ->where('show_on_landing', true)
            ->where('is_donor_schedule', true)
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(10)
            ->get(['id', 'title', 'location_name', 'starts_at', 'ends_at']);

        return $announcements->map(function (StockAnnouncement $announcement) use ($components, $upcomingActivities): array {
            $componentCodes = collect((array) $announcement->component_type_ids)
                ->map(fn ($id) => $components->get((int) $id))
                ->filter()
                ->values()
                ->all();

            $selectedIds = array_values(array_filter(array_map('intval', (array) $announcement->schedule_ids)));
            $schedules = $announcement->include_schedules
                ? ($selectedIds !== []
                    ? $upcomingActivities->whereIn('id', $selectedIds)->values()
                    : $upcomingActivities->take(2)->values())
                : collect();

            return [
                'id' => $announcement->id,
                'code' => $announcement->code,
                'title' => $announcement->title,
                'blood_groups' => (array) $announcement->blood_groups,
                'component_codes' => $componentCodes,
                'message' => $announcement->message,
                'voluntary_call' => $announcement->voluntary_call,
                'location' => $announcement->location,
                'include_schedules' => $announcement->include_schedules,
                'schedules' => $schedules->map(fn (Activity $act) => [
                    'id' => $act->id,
                    'title' => $act->title,
                    'location' => $act->location_name,
                    'starts_at' => $act->starts_at,
                ])->all(),
                'official_contact_label' => $announcement->official_contact_label ?: config('udd.name'),
                'official_contact_phone' => $announcement->official_contact_phone ?: config('udd.phone'),
                'official_contact_whatsapp' => $announcement->official_contact_whatsapp ?: config('udd.whatsapp'),
                'starts_at' => $announcement->starts_at,
                'ends_at' => $announcement->ends_at,
            ];
        });
    }

    /**
     * Konversi pengumuman menjadi design_data awal untuk Studio Publikasi.
     *
     * @return array<string, mixed>
     */
    public function toPublicationDesign(StockAnnouncement $announcement): array
    {
        $base = (array) config('publications.official_templates.pmi_urgent_need.design_data', []);
        $components = ReferenceItem::query()
            ->where('type', 'blood-components')
            ->whereIn('id', (array) $announcement->component_type_ids)
            ->pluck('code')
            ->implode(', ');

        $groupsText = implode(', ', (array) $announcement->blood_groups);
        $subheadline = 'Golongan: '.$groupsText.($components !== '' ? " ({$components})" : '');

        $contact = collect([$announcement->official_contact_phone, $announcement->official_contact_whatsapp])
            ->filter()
            ->unique()
            ->implode(' / ');

        $body = trim(collect([
            $announcement->message,
            'Lokasi: '.$announcement->location,
            $announcement->voluntary_call,
            $contact !== '' ? 'Kontak resmi UDD: '.$contact : null,
        ])->filter()->implode("\n\n"));

        return [
            ...$base,
            'eyebrow' => 'INFORMASI KEBUTUHAN STOK',
            'headline' => $announcement->title,
            'subheadline' => $subheadline,
            'body_text' => $body,
            'cta_text' => 'Lihat Jadwal Donor & Syarat',
            'include_stock_widget' => true,
            'include_qr' => true,
            'qr_label' => 'Jadwal & Stok Resmi',
            'qr_target' => 'schedules',
        ];
    }

    private function recordEvent(StockAnnouncement $announcement, string $action, ?string $from, ?string $to, ?string $note, ?User $actor = null): void
    {
        $announcement->events()->create([
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'user_id' => $actor?->id,
            'created_at' => now(),
        ]);
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function parseBloodGroup(string $label): array
    {
        $normalized = strtoupper(trim($label));
        if (preg_match('/^(AB|A|B|O)([+-])?$/', str_replace('−', '-', $normalized), $matches) !== 1) {
            return [null, null];
        }

        $rh = match ($matches[2] ?? '') {
            '+' => 'POS',
            '-' => 'NEG',
            default => null,
        };

        return [$matches[1], $rh];
    }
}
