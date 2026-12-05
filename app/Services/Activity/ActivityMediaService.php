<?php

namespace App\Services\Activity;

use App\Models\Activity;
use App\Models\ActivityMedia;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pengelola unggah foto kegiatan, caption, sampul, urutan galeri, dan
 * persetujuan publikasi foto (disk privat, akses publik terkontrol).
 */
class ActivityMediaService
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * @param  list<UploadedFile>  $files
     * @return list<ActivityMedia>
     */
    public function upload(
        Activity $activity,
        array $files,
        User $actor,
        ?string $caption = null,
        ?string $description = null,
        bool $publicationApproved = false,
        ?string $consentNote = null,
    ): array {
        if ($activity->status === 'archived') {
            throw ValidationException::withMessages(['files' => 'Kegiatan yang sudah diarsipkan tidak dapat ditambah foto.']);
        }

        if ($publicationApproved && blank($consentNote)) {
            throw ValidationException::withMessages(['consent_note' => 'Catatan persetujuan publikasi wajib diisi saat menyetujui foto tampil publik.']);
        }

        $disk = (string) config('targets.media.disk', 'local');
        $hasCover = $activity->media()->where('is_cover', true)->exists();
        $nextOrder = (int) $activity->media()->max('sort_order') + 1;
        $created = [];

        DB::transaction(function () use ($activity, $files, $actor, $caption, $description, $publicationApproved, $consentNote, $disk, &$hasCover, &$nextOrder, &$created): void {
            foreach ($files as $file) {
                $ext = $file->extension() ?: 'jpg';
                $path = $file->storeAs("activities/{$activity->id}", Str::uuid().'.'.$ext, $disk);
                $isCover = ! $hasCover;
                $hasCover = true;

                $media = ActivityMedia::query()->create([
                    'activity_id' => $activity->id,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime' => $file->getClientMimeType(),
                    'size' => $file->getSize() ?: 0,
                    'caption' => $caption ?: null,
                    'description' => $description ?: null,
                    'sort_order' => $nextOrder++,
                    'is_cover' => $isCover,
                    'publication_approved' => $publicationApproved,
                    'consent_note' => $publicationApproved ? $consentNote : null,
                    'consent_by' => $publicationApproved ? $actor->id : null,
                    'consent_at' => $publicationApproved ? now() : null,
                    'uploaded_by' => $actor->id,
                ]);

                $created[] = $media;
            }

            $this->auditLogger->log('activities.media_uploaded', $activity, newValues: ['count' => count($created), 'publication_approved' => $publicationApproved]);
        });

        return $created;
    }

    /**
     * @param  array{caption?: string|null, description?: string|null, is_cover?: bool, publication_approved?: bool, consent_note?: string|null}  $data
     */
    public function update(ActivityMedia $media, array $data, User $actor): ActivityMedia
    {
        $approved = (bool) ($data['publication_approved'] ?? $media->publication_approved);
        $consentNote = $data['consent_note'] ?? $media->consent_note;

        if ($approved && blank($consentNote)) {
            throw ValidationException::withMessages(['consent_note' => 'Catatan persetujuan publikasi wajib diisi sebelum foto disetujui tampil publik.']);
        }

        return DB::transaction(function () use ($media, $data, $approved, $consentNote, $actor): ActivityMedia {
            $before = $media->only(['caption', 'description', 'is_cover', 'publication_approved', 'consent_note']);

            if ((bool) ($data['is_cover'] ?? false)) {
                ActivityMedia::query()->where('activity_id', $media->activity_id)->where('id', '!=', $media->id)->update(['is_cover' => false]);
            }

            $media->update([
                'caption' => array_key_exists('caption', $data) ? ($data['caption'] ?: null) : $media->caption,
                'description' => array_key_exists('description', $data) ? ($data['description'] ?: null) : $media->description,
                'is_cover' => array_key_exists('is_cover', $data) ? (bool) $data['is_cover'] : $media->is_cover,
                'publication_approved' => $approved,
                'consent_note' => $approved ? $consentNote : ($data['consent_note'] ?? $media->consent_note),
                'consent_by' => $approved ? ($media->consent_by ?? $actor->id) : null,
                'consent_at' => $approved ? ($media->consent_at ?? now()) : null,
            ]);

            $this->auditLogger->log('activities.media_updated', $media->activity, oldValues: $before, newValues: $media->fresh()->only(array_keys($before)));

            return $media->fresh();
        });
    }

    /**
     * @param  list<int>  $orderedIds
     */
    public function reorder(Activity $activity, array $orderedIds, User $actor): void
    {
        DB::transaction(function () use ($activity, $orderedIds): void {
            foreach (array_values($orderedIds) as $index => $mediaId) {
                ActivityMedia::query()
                    ->where('activity_id', $activity->id)
                    ->where('id', $mediaId)
                    ->update(['sort_order' => $index + 1]);
            }

            $this->auditLogger->log('activities.media_reordered', $activity, newValues: ['order' => $orderedIds]);
        });
    }

    public function delete(ActivityMedia $media, User $actor): void
    {
        $activity = $media->activity;

        if ($activity->status === 'archived') {
            throw ValidationException::withMessages(['media' => 'Foto pada kegiatan yang sudah diarsipkan tidak dapat dihapus.']);
        }

        $disk = (string) config('targets.media.disk', 'local');

        DB::transaction(function () use ($media, $activity, $disk): void {
            $wasCover = $media->is_cover;
            $path = $media->path;
            $meta = ['id' => $media->id, 'original_name' => $media->original_name];

            $media->delete();

            if ($wasCover) {
                $next = ActivityMedia::query()->where('activity_id', $activity->id)->orderBy('sort_order')->orderBy('id')->first();
                $next?->update(['is_cover' => true]);
            }

            Storage::disk($disk)->delete($path);
            $this->auditLogger->log('activities.media_deleted', $activity, oldValues: $meta);
        });
    }
}
