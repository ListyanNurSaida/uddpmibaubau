<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Pesan ke penerima. Isi disimpan sebagai salinan yang ditinjau petugas saat dikirim.
 *
 * @property int $id
 * @property int $blood_request_id
 * @property int $recipient_contact_id
 * @property int $message_template_id
 * @property string $channel
 * @property string $driver
 * @property string $body
 * @property string $status
 * @property int $attempts
 * @property int $manual_resends
 * @property list<int> $allocation_ids
 * @property Carbon $queued_at
 */
class RecipientMessage extends Model
{
    protected $fillable = [
        'blood_request_id', 'recipient_contact_id', 'message_template_id', 'template_version', 'channel', 'driver', 'body', 'to_masked',
        'allocation_ids', 'usage_status', 'queued_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'allocation_ids' => 'array',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<BloodRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(BloodRequest::class, 'blood_request_id');
    }

    /**
     * @return BelongsTo<RecipientContact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(RecipientContact::class, 'recipient_contact_id');
    }

    /**
     * @return BelongsTo<MessageTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<RecipientMessageAttempt, $this>
     */
    public function attemptLogs(): HasMany
    {
        return $this->hasMany(RecipientMessageAttempt::class)->orderBy('id');
    }
}
