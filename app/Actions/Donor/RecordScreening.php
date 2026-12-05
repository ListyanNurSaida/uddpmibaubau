<?php

namespace App\Actions\Donor;

use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\ScreeningItem;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan hasil skrining satu kunjungan.
 *
 * Sistem hanya menandai jawaban yang "perlu perhatian" berdasarkan ambang
 * yang diisi admin sesuai SOP. Keputusan kelayakan selalu dipilih petugas
 * dan wajib beralasan bila tidak layak, ditangguhkan, atau bila ada
 * jawaban yang perlu perhatian.
 */
class RecordScreening
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected RefreshDonorSummary $refreshSummary,
    ) {}

    /**
     * @param  array<string, mixed>  $data  tervalidasi oleh StoreScreeningRequest
     */
    public function handle(Donor $donor, array $data, User $actor): DonorScreening
    {
        if ($donor->isMerged() || $donor->trashed()) {
            throw ValidationException::withMessages(['donor' => 'Data pendonor ini sudah digabung/diarsipkan. Gunakan data pendonor utama.']);
        }

        $items = ScreeningItem::query()->where('is_active', true)->orderBy('section')->orderBy('sort_order')->get();
        $answers = $this->answers($items, $data['answers'] ?? []);
        $attention = collect($answers)->where('attention', true)->count();

        if ($attention > 0 && $data['decision'] === 'eligible' && blank($data['decision_reason'] ?? null)) {
            throw ValidationException::withMessages([
                'decision_reason' => "Terdapat {$attention} jawaban yang perlu perhatian. Tuliskan pertimbangan petugas sebelum menyatakan layak.",
            ]);
        }

        if ($this->hasActiveDeferral($donor) && ! ($data['deferral_acknowledged'] ?? false)) {
            throw ValidationException::withMessages([
                'deferral_acknowledged' => 'Pendonor masih memiliki status penangguhan/tidak layak. Konfirmasi bahwa petugas telah meninjaunya.',
            ]);
        }

        return DB::transaction(function () use ($donor, $data, $actor, $answers, $attention): DonorScreening {
            $screening = DonorScreening::query()->create([
                'donor_id' => $donor->id,
                'screened_at' => now(),
                'category' => $data['category'],
                'hospital_id' => $data['category'] === 'replacement' ? $data['hospital_id'] : null,
                'replacement_reference' => $data['category'] === 'replacement' ? ($data['replacement_reference'] ?? null) : null,
                'location_type' => $data['location_type'],
                'location_name' => $data['location_name'] ?? null,
                'answers' => $answers,
                'attention_count' => $attention,
                'decision' => $data['decision'],
                'deferral_reason_code' => $data['decision'] === 'eligible' ? null : ($data['deferral_reason_code'] ?? null),
                'decision_reason' => $data['decision_reason'] ?? null,
                'deferred_until' => $data['decision'] === 'temporarily_deferred' ? $data['deferred_until'] : null,
                'follow_up' => $data['follow_up'] ?? null,
                'deferral_acknowledged' => (bool) ($data['deferral_acknowledged'] ?? false),
                'screened_by' => $actor->id,
            ]);

            $this->refreshSummary->handle($donor);

            // Isi jawaban kesehatan tidak dimasukkan ke audit log.
            $this->auditLogger->log('donor_screenings.recorded', $screening, newValues: [
                'donor_number' => $donor->donor_number,
                'decision' => $screening->decision,
                'category' => $screening->category,
                'attention_count' => $attention,
                'deferred_until' => $screening->deferred_until?->toDateString(),
            ]);

            return $screening;
        });
    }

    public function hasActiveDeferral(Donor $donor): bool
    {
        return $donor->eligibility_status === 'permanently_deferred'
            || ($donor->eligibility_status === 'temporarily_deferred' && $donor->deferred_until !== null && ! $donor->deferred_until->isBefore(today()));
    }

    /**
     * @param  Collection<int, ScreeningItem>  $items
     * @param  array<int|string, mixed>  $input  [item_id => nilai]
     * @return list<array<string, mixed>>
     */
    protected function answers(Collection $items, array $input): array
    {
        return $items->map(function (ScreeningItem $item) use ($input): array {
            $value = $input[$item->id] ?? null;
            $value = $value === '' ? null : $value;

            if ($item->answer_type === 'number' && $value !== null) {
                $value = $value + 0;
            }

            return $item->snapshot($value);
        })->values()->all();
    }
}
