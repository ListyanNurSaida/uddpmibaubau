<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pembayaran tagihan BPPD rumah sakit yang otomatis memposting kas masuk.
 *
 * @property int $id
 * @property string $payment_number
 * @property int $finance_invoice_id
 * @property int $finance_account_id
 * @property int|null $finance_transaction_id
 * @property Carbon $payment_date
 * @property int $amount
 */
class FinancePayment extends Model
{
    protected $fillable = [
        'payment_number',
        'finance_invoice_id',
        'finance_account_id',
        'finance_transaction_id',
        'payment_date',
        'amount',
        'method',
        'reference',
        'notes',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'integer',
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
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
