<?php

namespace App\Actions\Distribution;

use App\Models\BloodRequest;
use App\Models\BloodRequestAttachment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Distribution\RequestTimeline;
use App\Services\Notifications\NotifyNewBloodRequest;
use App\Services\Numbering\NumberGenerator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Membuat permintaan darah. Permintaan publik selalu "menunggu verifikasi";
 * tidak ada permintaan yang mengurangi stok sebelum melalui alur resmi.
 */
class SubmitBloodRequest
{
    public const ATTACHMENT_DIR = 'blood-requests';

    public function __construct(
        protected NumberGenerator $numbers,
        protected RequestTimeline $timeline,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  field BloodRequest + items[] {component_type_id, abo, rh, quantity}
     * @param  list<UploadedFile>  $attachments
     */
    public function handle(string $source, array $data, array $attachments, ?User $actor): BloodRequest
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($source, $data, $attachments, $actor, &$storedPaths): BloodRequest {
                $request = new BloodRequest(collect($data)->except(['items'])->all());
                $request->source = $source;
                $request->status = $source === 'public' ? 'pending_verification' : 'submitted';
                $request->request_number = $this->numbers->next('request', taken: fn (string $number) => BloodRequest::query()->where('request_number', $number)->exists());
                $request->created_by = $actor?->id;
                $request->consent_at = $source === 'public' ? now() : null;
                $request->consent_version = $source === 'public' ? (string) config('udd.website.request_consent_version') : null;
                $request->save();

                foreach ($data['items'] as $item) {
                    $request->items()->create([
                        'component_type_id' => $item['component_type_id'],
                        'abo' => $item['abo'] ?? null,
                        'rh' => $item['rh'] ?? null,
                        'quantity' => (int) $item['quantity'],
                        'notes' => $item['notes'] ?? null,
                    ]);
                }

                foreach ($attachments as $file) {
                    $path = $file->store(self::ATTACHMENT_DIR.'/'.$request->id, 'local');
                    $storedPaths[] = $path;
                    BloodRequestAttachment::query()->create([
                        'blood_request_id' => $request->id,
                        'path' => $path,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'mime' => $file->getMimeType(),
                        'size' => (int) $file->getSize(),
                        'uploaded_by' => $actor?->id,
                    ]);
                }

                $this->timeline->record($request, 'created', null, $request->status, config("stock.request_sources.{$source}"), $actor);
                $this->auditLogger->log('blood_requests.created', $request, newValues: [
                    'request_number' => $request->request_number,
                    'source' => $source,
                    'hospital_id' => $request->hospital_id,
                    'urgency' => $request->urgency,
                    'items' => count($data['items']),
                ]);

                // Dikirim setelah commit agar penerima tidak menerima permintaan yang batal tersimpan.
                DB::afterCommit(fn () => app(NotifyNewBloodRequest::class)->handle($request, $actor?->id));

                return $request;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);

            throw $exception;
        }
    }
}
