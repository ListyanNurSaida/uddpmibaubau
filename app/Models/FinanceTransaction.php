<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Transaksi kas masuk, pengeluaran operasional/pengadaan, dan jurnal balik.
 *
 * @property int $id
 * @property string $transaction_number
 * @property int $finance_account_id
 * @property string $type
 * @property string $category
 * @property Carbon $transaction_date
 * @property int $amount
 * @property string $status
 */
class FinanceTransaction extends Model
{
    protected $fillable = [
        'transaction_number',
        'finance_account_id',
        'type',
        'category',
        'transaction_date',
        'amount',
        'description',
        'reference_type',
        'reference_id',
        'reference_number',
        'counterparty',
        'evidence_path',
        'status',
        'reversed_from_id',
        'reversal_reason',
        'rejection_reason',
        'created_by',
        'approved_by',
        'approved_at',
        'reversed_by',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'amount' => 'integer',
            'approved_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<FinanceAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'finance_account_id');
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
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
