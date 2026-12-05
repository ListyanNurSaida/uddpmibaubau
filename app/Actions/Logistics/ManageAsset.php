<?php

namespace App\Actions\Logistics;

use App\Models\Asset;
use App\Models\AssetEvent;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Register aset, pemeliharaan, peminjaman, dan riwayat servis (PRD 10.4).
 */
class ManageAsset
{
    public function __construct(protected NumberGenerator $numbers, protected AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function register(array $data, User $actor): Asset
    {
        return DB::transaction(function () use ($data, $actor): Asset {
            $code = filled($data['code'] ?? null) ? $data['code'] : $this->numbers->next('logistics.numbering.asset', null, fn (string $number) => Asset::query()->where('code', $number)->exists());
            $asset = Asset::query()->create([...$data, 'code' => $code, 'status' => $data['status'] ?? 'available', 'created_by' => $actor->id]);
            AssetEvent::query()->create(['asset_id' => $asset->id, 'type' => 'registered', 'event_date' => $asset->acquired_at ?? today(), 'condition' => $asset->condition, 'user_id' => $actor->id]);
            $this->audit->log('logistics.asset_registered', $asset, newValues: ['code' => $asset->code, 'name' => $asset->name]);

            return $asset;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Asset $asset, array $data, User $actor): void
    {
        if ($asset->status === 'disposed') {
            throw ValidationException::withMessages(['status' => 'Aset yang sudah dihapuskan tidak dapat diubah.']);
        }

        $asset->fill($data)->save();
        $this->audit->logModelChange('logistics.asset_updated', $asset);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function record(Asset $asset, string $type, array $data, User $actor): AssetEvent
    {
        return DB::transaction(function () use ($asset, $type, $data, $actor): AssetEvent {
            /** @var Asset $asset */
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);

            if ($asset->status === 'disposed') {
                throw ValidationException::withMessages(['type' => 'Aset sudah dihapuskan.']);
            }

            $updates = match ($type) {
                'maintenance', 'repair', 'calibration' => array_filter([
                    'next_maintenance_at' => $data['next_due_at'] ?? null,
                    'condition' => $data['condition'] ?? null,
                    // Belum selesai = aset masuk status perbaikan; selesai = kembali tersedia.
                    'status' => ($data['finished'] ?? true) ? ($asset->status === 'maintenance' ? 'available' : null) : 'maintenance',
                ]),
                'loan' => $this->loan($asset, $data),
                'return' => $this->returned($asset, $data),
                'assignment' => ['work_unit_id' => $data['work_unit_id'] ?? null, 'warehouse_id' => $data['warehouse_id'] ?? null, 'responsible_user_id' => $data['responsible_user_id'] ?? null, 'status' => 'in_use'],
                'condition' => ['condition' => $data['condition'] ?? $asset->condition],
                'disposal' => ['status' => 'disposed'],
                default => throw ValidationException::withMessages(['type' => 'Jenis riwayat tidak dikenal.']),
            };

            if ($type === 'disposal' && blank($data['description'] ?? null)) {
                throw ValidationException::withMessages(['description' => 'Alasan penghapusan aset wajib diisi.']);
            }

            $asset->forceFill($updates)->save();
            $event = AssetEvent::query()->create([
                'asset_id' => $asset->id, 'type' => $type, 'event_date' => $data['event_date'] ?? today(), 'vendor_id' => $data['vendor_id'] ?? null,
                'cost' => $data['cost'] ?? null, 'borrower' => $data['borrower'] ?? null, 'due_at' => $data['due_at'] ?? null, 'next_due_at' => $data['next_due_at'] ?? null,
                'condition' => $data['condition'] ?? null, 'description' => $data['description'] ?? null, 'user_id' => $actor->id,
            ]);
            $this->audit->log("logistics.asset_{$type}", $asset, newValues: ['status' => $asset->status, 'condition' => $asset->condition], reason: $data['description'] ?? null);

            return $event;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function loan(Asset $asset, array $data): array
    {
        if (! in_array($asset->status, ['available', 'in_use'], true)) {
            throw ValidationException::withMessages(['type' => 'Aset sedang tidak tersedia untuk dipinjam.']);
        }

        if (blank($data['borrower'] ?? null)) {
            throw ValidationException::withMessages(['borrower' => 'Nama/unit peminjam wajib diisi.']);
        }

        return ['status' => 'loaned', 'borrower' => $data['borrower'], 'loan_due_at' => $data['due_at'] ?? null];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function returned(Asset $asset, array $data): array
    {
        if ($asset->status !== 'loaned') {
            throw ValidationException::withMessages(['type' => 'Aset tidak sedang dipinjam.']);
        }

        return ['status' => 'available', 'borrower' => null, 'loan_due_at' => null, 'condition' => $data['condition'] ?? $asset->condition];
    }
}
