<?php

namespace App\Models;

use Database\Factories\BloodRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Permintaan darah dari rumah sakit, petugas UDD, atau masyarakat.
 * Status hanya diubah melalui App\Actions\Distribution\*.
 *
 * @property int $id
 * @property string $request_number
 * @property string $source
 * @property string $status
 * @property int|null $hospital_id
 * @property string|null $patient_reference
 * @property string|null $indication
 * @property string $urgency
 * @property Carbon|null $needed_at
 */
class BloodRequest extends Model
{
    /** @use HasFactory<BloodRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'source', 'hospital_id', 'hospital_name', 'patient_reference', 'patient_initials', 'patient_gender', 'patient_abo', 'patient_rh',
        'ward', 'indication', 'urgency', 'needed_at', 'requester_name', 'requester_relation', 'requester_phone', 'notes', 'created_by',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['patient_reference', 'indication', 'requester_phone'];

    protected static function booted(): void
    {
        static::saving(function (BloodRequest $request): void {
            if ($request->isDirty('requester_phone')) {
                $digits = preg_replace('/\D+/', '', (string) $request->requester_phone);
                $request->requester_phone_masked = $digits === '' ? null : str_repeat('•', max(0, strlen($digits) - 4)).substr($digits, -4);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'patient_reference' => 'encrypted',
            'indication' => 'encrypted',
            'requester_phone' => 'encrypted',
            'needed_at' => 'datetime',
            'consent_at' => 'datetime',
            'verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, config('stock.open_request_statuses'), true);
    }

    public function canAllocate(): bool
    {
        return in_array($this->status, ['approved', 'partially_fulfilled'], true);
    }

    /**
     * Referensi pasien disamarkan untuk tampilan umum (PRD 15).
     */
    public function maskedPatientReference(): ?string
    {
        $value = $this->patient_reference;

        if ($value === null || $value === '') {
            return null;
        }

        return strlen($value) <= 3 ? '•••' : str_repeat('•', strlen($value) - 3).substr($value, -3);
    }

    public function hospitalLabel(): string
    {
        return $this->hospital?->name ?? $this->hospital_name ?? '—';
    }

    /**
     * @param  Builder<BloodRequest>  $query
     * @return Builder<BloodRequest>
     */
    public function scopeForHospital(Builder $query, int $hospitalId): Builder
    {
        return $query->where('hospital_id', $hospitalId);
    }

    /**
     * @return BelongsTo<Hospital, $this>
     */
    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class)->withTrashed();
    }

    /**
     * @return HasMany<BloodRequestItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BloodRequestItem::class);
    }

    /**
     * @return HasMany<BloodRequestAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(BloodRequestAllocation::class);
    }

    /**
     * @return HasMany<BloodDispatch, $this>
     */
    public function dispatches(): HasMany
    {
        return $this->hasMany(BloodDispatch::class);
    }

    /**
     * @return HasMany<BloodRequestEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(BloodRequestEvent::class)->orderBy('id');
    }

    /**
     * @return HasMany<BloodRequestAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(BloodRequestAttachment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasMany<RecipientMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(RecipientMessage::class, 'blood_request_id');
    }
}
