<?php

namespace App\Actions\Publication;

use App\Contracts\PublicWebsite\PublicBloodStockProvider;
use App\Models\Publication;
use App\Models\PublicationApproval;
use App\Models\PublicationAsset;
use App\Models\PublicationVersion;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberGenerator;
use App\Services\Publication\DimensionValidator;
use App\Support\Format;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Alur kerja Studio Publikasi: pembuatan dari template, penyimpanan draft/versi,
 * duplikasi, penarikan stok publik tervalidasi, dan persetujuan publikasi.
 */
class PublicationWorkflow
{
    public function __construct(
        protected NumberGenerator $numbers,
        protected DimensionValidator $dimensions,
        protected PublicBloodStockProvider $bloodStockProvider,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Publication
    {
        $resolved = $this->dimensions->resolve(
            (string) $data['preset_key'],
            isset($data['width_px']) ? (int) $data['width_px'] : null,
            isset($data['height_px']) ? (int) $data['height_px'] : null,
        );

        $designData = $this->normalizeDesignData((array) ($data['design_data'] ?? []));
        $stockSnapshot = ! empty($designData['include_stock_widget']) ? $this->buildStockSnapshot() : null;

        return DB::transaction(function () use ($data, $resolved, $designData, $stockSnapshot, $actor): Publication {
            $code = $this->numbers->next(
                'publications.numbering.publication',
                now(),
                fn (string $candidate) => Publication::query()->where('code', $candidate)->exists(),
            );

            $publication = Publication::query()->create([
                'code' => $code,
                'title' => $data['title'],
                'category' => $data['category'],
                'preset_key' => $resolved['preset_key'],
                'width_px' => $resolved['width_px'],
                'height_px' => $resolved['height_px'],
                'aspect_ratio' => $resolved['aspect_ratio'],
                'is_template' => (bool) ($data['is_template'] ?? false),
                'source_publication_id' => $data['source_publication_id'] ?? null,
                'activity_id' => $data['activity_id'] ?? null,
                'design_data' => $designData,
                'stock_snapshot' => $stockSnapshot,
                'version' => 1,
                'status' => 'draft',
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->recordVersion($publication, $actor, 'Versi awal');
            $this->recordApproval($publication, 'created', null, 'draft', null, $actor);
            $this->auditLogger->log('publications.created', $publication, newValues: ['code' => $code, 'title' => $publication->title, 'preset_key' => $publication->preset_key]);

            return $publication;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Publication $publication, array $data, User $actor, bool $saveNewVersion = false, ?string $changeNote = null): Publication
    {
        if (! $publication->canEditDirectly()) {
            throw ValidationException::withMessages(['publication' => 'Materi yang sedang direview atau sudah disetujui hanya dapat diubah dengan membuat revisi versi baru atau duplikasi.']);
        }

        $resolved = $this->dimensions->resolve(
            (string) $data['preset_key'],
            isset($data['width_px']) ? (int) $data['width_px'] : null,
            isset($data['height_px']) ? (int) $data['height_px'] : null,
        );

        $designData = $this->normalizeDesignData((array) ($data['design_data'] ?? []));
        $stockSnapshot = ! empty($designData['include_stock_widget']) ? $this->buildStockSnapshot() : $publication->stock_snapshot;

        return DB::transaction(function () use ($publication, $data, $resolved, $designData, $stockSnapshot, $actor, $saveNewVersion, $changeNote): Publication {
            $before = $publication->only(['title', 'category', 'preset_key', 'width_px', 'height_px', 'is_template', 'version', 'status']);
            $nextVersion = $saveNewVersion ? ($publication->version + 1) : $publication->version;

            $publication->update([
                'title' => $data['title'],
                'category' => $data['category'],
                'preset_key' => $resolved['preset_key'],
                'width_px' => $resolved['width_px'],
                'height_px' => $resolved['height_px'],
                'aspect_ratio' => $resolved['aspect_ratio'],
                'is_template' => (bool) ($data['is_template'] ?? $publication->is_template),
                'activity_id' => $data['activity_id'] ?? $publication->activity_id,
                'design_data' => $designData,
                'stock_snapshot' => $stockSnapshot,
                'version' => $nextVersion,
                'status' => $publication->status === 'rejected' ? 'draft' : $publication->status,
                'updated_by' => $actor->id,
            ]);

            if ($saveNewVersion) {
                $this->recordVersion($publication, $actor, $changeNote ?: "Simpan versi {$nextVersion}");
            } else {
                PublicationVersion::query()
                    ->where('publication_id', $publication->id)
                    ->where('version', $publication->version)
                    ->update([
                        'title' => $publication->title,
                        'preset_key' => $publication->preset_key,
                        'width_px' => $publication->width_px,
                        'height_px' => $publication->height_px,
                        'design_data' => $publication->design_data,
                    ]);
            }

            $this->auditLogger->log('publications.updated', $publication, oldValues: $before, newValues: $publication->fresh()->only(array_keys($before)));

            return $publication->fresh();
        });
    }

    /**
     * Buat versi revisi baru (draft) dari materi yang sudah disetujui agar versi
     * yang telah disetujui tetap tercatat utuh.
     */
    public function revise(Publication $publication, ?string $note, User $actor): Publication
    {
        if (! in_array($publication->status, ['approved', 'archived'], true)) {
            throw ValidationException::withMessages(['publication' => 'Revisi versi baru hanya untuk materi yang sudah disetujui/diarsipkan.']);
        }

        return DB::transaction(function () use ($publication, $note, $actor): Publication {
            $from = $publication->status;
            $nextVersion = $publication->version + 1;

            $publication->update([
                'version' => $nextVersion,
                'status' => 'draft',
                'updated_by' => $actor->id,
            ]);

            $this->recordVersion($publication, $actor, $note ?: "Revisi versi {$nextVersion}");
            $this->recordApproval($publication, 'revised', $from, 'draft', $note, $actor);
            $this->auditLogger->log('publications.revised', $publication, oldValues: ['status' => $from, 'version' => $nextVersion - 1], newValues: ['status' => 'draft', 'version' => $nextVersion], reason: $note);

            return $publication->fresh();
        });
    }

    public function duplicate(Publication $source, User $actor, bool $asTemplate = false): Publication
    {
        $disk = (string) config('publications.media.disk', 'local');

        return DB::transaction(function () use ($source, $actor, $asTemplate, $disk): Publication {
            $code = $this->numbers->next(
                'publications.numbering.publication',
                now(),
                fn (string $candidate) => Publication::query()->where('code', $candidate)->exists(),
            );

            $copy = Publication::query()->create([
                'code' => $code,
                'title' => $asTemplate ? $source->title.' (Template)' : $source->title.' (Salinan)',
                'category' => $source->category,
                'preset_key' => $source->preset_key,
                'width_px' => $source->width_px,
                'height_px' => $source->height_px,
                'aspect_ratio' => $source->aspect_ratio,
                'is_template' => $asTemplate,
                'source_publication_id' => $source->id,
                'activity_id' => $source->activity_id,
                'design_data' => $source->design_data,
                'stock_snapshot' => ! empty($source->design_data['include_stock_widget']) ? $this->buildStockSnapshot() : null,
                'version' => 1,
                'status' => 'draft',
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $assetIdMap = [];
            foreach ($source->assets as $asset) {
                if (Storage::disk($disk)->exists($asset->path)) {
                    $ext = pathinfo($asset->path, PATHINFO_EXTENSION) ?: 'jpg';
                    $newPath = "publications/{$copy->id}/".Str::uuid().'.'.$ext;
                    Storage::disk($disk)->copy($asset->path, $newPath);
                    $clonedAsset = PublicationAsset::query()->create([
                        'publication_id' => $copy->id,
                        'path' => $newPath,
                        'original_name' => $asset->original_name,
                        'mime' => $asset->mime,
                        'size' => $asset->size,
                        'uploaded_by' => $actor->id,
                    ]);
                    $assetIdMap[$asset->id] = $clonedAsset->id;
                }
            }

            if ($assetIdMap !== []) {
                $design = (array) $copy->design_data;
                $design['elements'] = array_map(function ($el) use ($assetIdMap) {
                    if (($el['type'] ?? '') === 'image' && isset($el['asset_id']) && isset($assetIdMap[(int) $el['asset_id']])) {
                        $el['asset_id'] = $assetIdMap[(int) $el['asset_id']];
                    }

                    return $el;
                }, (array) ($design['elements'] ?? []));
                $copy->update(['design_data' => $design]);
            }

            $this->recordVersion($copy, $actor, "Duplikasi dari {$source->code}");
            $this->recordApproval($copy, 'duplicated', null, 'draft', "Disalin dari {$source->code}", $actor);
            $this->auditLogger->log('publications.duplicated', $copy, newValues: ['source_id' => $source->id, 'as_template' => $asTemplate]);

            return $copy;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function refreshStockSnapshot(Publication $publication, User $actor): array
    {
        $snapshot = $this->buildStockSnapshot();
        $publication->update(['stock_snapshot' => $snapshot, 'updated_by' => $actor->id]);

        return $snapshot;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildStockSnapshot(): array
    {
        $summary = $this->bloodStockProvider->summary();

        return [
            'groups' => array_map(fn ($g) => [
                'blood_group' => $g->bloodGroup,
                'total_bags' => $g->totalBags,
                'level' => $g->level->label(),
                'level_key' => $g->level->value,
                'components' => $g->components,
            ], $summary->groups),
            'updated_at' => $summary->updatedAt?->toIso8601String(),
            'updated_at_label' => $summary->updatedAt ? 'Diperbarui '.Format::dateTime($summary->updatedAt) : 'Data stok tervalidasi belum tersedia',
            'is_sample' => $summary->isSample,
        ];
    }

    public function submit(Publication $publication, ?string $note, User $actor): Publication
    {
        if (! $publication->canEditDirectly()) {
            throw ValidationException::withMessages(['publication' => 'Hanya materi berstatus draf/ditolak yang dapat diajukan persetujuan.']);
        }

        return $this->transition($publication, 'submitted', 'in_review', $note, $actor, 'publications.submitted');
    }

    public function approve(Publication $publication, ?string $note, User $actor): Publication
    {
        if ($publication->status !== 'in_review') {
            throw ValidationException::withMessages(['publication' => 'Materi harus berstatus menunggu persetujuan sebelum disetujui.']);
        }

        return DB::transaction(function () use ($publication, $note, $actor): Publication {
            $from = $publication->status;
            $publication->update([
                'status' => 'approved',
                'approval_note' => $note ?: null,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'updated_by' => $actor->id,
            ]);

            $this->recordApproval($publication, 'approved', $from, 'approved', $note, $actor);
            $this->auditLogger->log('publications.approved', $publication, oldValues: ['status' => $from], newValues: ['status' => 'approved', 'note' => $note]);

            return $publication->fresh();
        });
    }

    public function reject(Publication $publication, string $reason, User $actor): Publication
    {
        if ($publication->status !== 'in_review') {
            throw ValidationException::withMessages(['publication' => 'Hanya materi menunggu persetujuan yang dapat ditolak.']);
        }

        return DB::transaction(function () use ($publication, $reason, $actor): Publication {
            $from = $publication->status;
            $publication->update([
                'status' => 'rejected',
                'approval_note' => $reason,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'updated_by' => $actor->id,
            ]);

            $this->recordApproval($publication, 'rejected', $from, 'rejected', $reason, $actor);
            $this->auditLogger->log('publications.rejected', $publication, oldValues: ['status' => $from], newValues: ['status' => 'rejected'], reason: $reason);

            return $publication->fresh();
        });
    }

    public function archive(Publication $publication, ?string $note, User $actor): Publication
    {
        if (! in_array($publication->status, ['approved', 'draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['publication' => 'Materi tidak dapat diarsipkan dari status saat ini.']);
        }

        return $this->transition($publication, 'archived', 'archived', $note, $actor, 'publications.archived');
    }

    protected function transition(Publication $publication, string $action, string $toStatus, ?string $note, User $actor, string $auditEvent): Publication
    {
        return DB::transaction(function () use ($publication, $action, $toStatus, $note, $actor, $auditEvent): Publication {
            $from = $publication->status;
            $publication->update(['status' => $toStatus, 'updated_by' => $actor->id]);
            $this->recordApproval($publication, $action, $from, $toStatus, $note, $actor);
            $this->auditLogger->log($auditEvent, $publication, oldValues: ['status' => $from], newValues: ['status' => $toStatus], reason: $note);

            return $publication->fresh();
        });
    }

    protected function recordVersion(Publication $publication, User $actor, ?string $note): void
    {
        PublicationVersion::query()->updateOrCreate(
            ['publication_id' => $publication->id, 'version' => $publication->version],
            [
                'title' => $publication->title,
                'preset_key' => $publication->preset_key,
                'width_px' => $publication->width_px,
                'height_px' => $publication->height_px,
                'design_data' => $publication->design_data,
                'change_note' => $note,
                'created_by' => $actor->id,
            ],
        );
    }

    protected function recordApproval(Publication $publication, string $action, ?string $fromStatus, string $toStatus, ?string $note, User $actor): void
    {
        PublicationApproval::query()->create([
            'publication_id' => $publication->id,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note ?: null,
            'acted_by' => $actor->id,
            'acted_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    protected function normalizeDesignData(array $raw): array
    {
        return [
            'theme' => (string) ($raw['theme'] ?? 'pmi_light'),
            'background_color' => (string) ($raw['background_color'] ?? '#F8FAFC'),
            'header_color' => (string) ($raw['header_color'] ?? '#0F172A'),
            'accent_color' => (string) ($raw['accent_color'] ?? '#C8102E'),
            'text_color' => (string) ($raw['text_color'] ?? '#0F172A'),
            'eyebrow' => (string) ($raw['eyebrow'] ?? 'UDD PMI KOTA BAUBAU'),
            'headline' => (string) ($raw['headline'] ?? ''),
            'subheadline' => (string) ($raw['subheadline'] ?? ''),
            'body_text' => (string) ($raw['body_text'] ?? ''),
            'cta_text' => (string) ($raw['cta_text'] ?? ''),
            'show_logo' => (bool) ($raw['show_logo'] ?? true),
            'show_udd_footer' => (bool) ($raw['show_udd_footer'] ?? true),
            'include_stock_widget' => (bool) ($raw['include_stock_widget'] ?? false),
            'include_qr' => (bool) ($raw['include_qr'] ?? true),
            'qr_target' => (string) ($raw['qr_target'] ?? 'home'),
            'qr_url' => (string) ($raw['qr_url'] ?? ''),
            'qr_label' => (string) ($raw['qr_label'] ?? 'Info Resmi UDD'),
            'elements' => array_values((array) ($raw['elements'] ?? [])),
        ];
    }
}
