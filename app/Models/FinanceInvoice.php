<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Tagihan penggantian biaya pengolahan darah (BPPD) ke rumah sakit.
 *
 * @property int $id
 * @property string $invoice_number
 * @property int $hospital_id
 * @property int|null $blood_dispatch_id
 * @property Carbon $invoice_date
 * @property Carbon|null $due_date
 * @property int $subtotal
 * @property int $paid_amount
 * @property string $status
 */
class FinanceInvoice extends Model
{
    protected $fillable = [
        'invoice_number',
        'hospital_id',
        'blood_dispatch_id',
        'invoice_date',
        'due_date',
        'subtotal',
        'paid_amount',
        'status',
        'notes',
        'void_reason',
        'issued_by',
        'issued_at',
        'voided_by',
        'voided_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'subtotal' => 'integer',
            'paid_amount' => 'integer',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function remainingAmount(): int
    {
        return max(0, (int) $this->subtotal - (int) $this->paid_amount);
    }

    /**
     * @return BelongsTo<Hospital, $this>
     */
    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    /**
     * @return BelongsTo<BloodDispatch, $this>
     */
    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(BloodDispatch::class, 'blood_dispatch_id');
    }

    /**
     * @return HasMany<FinanceInvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(FinanceInvoiceItem::class, 'finance_invoice_id');
    }

    /**
     * @return HasMany<FinancePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(FinancePayment::class, 'finance_invoice_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
