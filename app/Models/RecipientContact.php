<?php

namespace App\Models;

use App\Services\Messaging\PhoneNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kontak penerima/keluarga yang telah diverifikasi petugas beserta dasar komunikasinya.
 *
 * @property int $id
 * @property int $blood_request_id
 * @property string $name
 * @property string $relation
 * @property string $phone
 * @property string $phone_masked
 * @property string $legal_basis
 * @property string $verification_method
 * @property Carbon $verified_at
 * @property Carbon|null $revoked_at
 */
class RecipientContact extends Model
{
    protected $fillable = ['blood_request_id', 'name', 'relation', 'phone', 'legal_basis', 'legal_basis_note', 'verification_method', 'verified_by', 'verified_at'];

    /**
     * @var list<string>
     */
    protected $hidden = ['phone'];

    protected function casts(): array
    {
        return [
            'phone' => 'encrypted',
            'verified_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (RecipientContact $contact): void {
            if ($contact->isDirty('phone')) {
                $contact->phone_masked = PhoneNumber::mask($contact->phone);
            }
        });
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    /**
     * @return BelongsTo<BloodRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(BloodRequest::class, 'blood_request_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
