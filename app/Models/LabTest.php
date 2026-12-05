<?php

namespace App\Models;

use Database\Factories\LabTestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $blood_unit_id
 * @property Carbon $tested_at
 * @property string|null $abo
 * @property string|null $rh
 * @property string $status submitted|validated|rejected
 * @property string|null $outcome pass|fail
 * @property int|null $entered_by
 * @property int|null $validated_by
 */
class LabTest extends Model
{
    /** @use HasFactory<LabTestFactory> */
    use HasFactory;

    protected $fillable = ['blood_unit_id', 'tested_at', 'abo', 'rh', 'status', 'notes', 'entered_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tested_at' => 'datetime',
            'validated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<BloodUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(BloodUnit::class, 'blood_unit_id');
    }

    /**
     * @return HasMany<LabTestDetail, $this>
     */
    public function details(): HasMany
    {
        return $this->hasMany(LabTestDetail::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }
}
