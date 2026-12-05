<?php

namespace App\Models;

use Database\Factories\BloodUnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Kantong primer hasil donasi.
 *
 * @property int $id
 * @property int $donation_id
 * @property string $bag_number
 * @property string|null $abo
 * @property string|null $rh
 * @property string $lab_status pending|pass|fail
 * @property int|null $lab_test_id
 * @property string $processing_status pending|processed
 * @property Carbon $collected_at
 */
class BloodUnit extends Model
{
    /** @use HasFactory<BloodUnitFactory> */
    use HasFactory;

    protected $fillable = ['donation_id', 'bag_number', 'collected_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'collected_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function bloodGroupLabel(): ?string
    {
        return $this->abo === null ? null : $this->abo.(config("stock.rh.{$this->rh}") ?? '');
    }

    /**
     * @return BelongsTo<Donation, $this>
     */
    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class);
    }

    /**
     * @return HasMany<LabTest, $this>
     */
    public function labTests(): HasMany
    {
        return $this->hasMany(LabTest::class)->latest('id');
    }

    /**
     * @return BelongsTo<LabTest, $this>
     */
    public function validatedLabTest(): BelongsTo
    {
        return $this->belongsTo(LabTest::class, 'lab_test_id');
    }

    /**
     * @return HasMany<BloodComponent, $this>
     */
    public function components(): HasMany
    {
        return $this->hasMany(BloodComponent::class);
    }
}
