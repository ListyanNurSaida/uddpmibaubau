<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Akun kas dan rekening bank UDD PMI.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property int $opening_balance
 * @property int $current_balance
 * @property bool $is_active
 */
class FinanceAccount extends Model
{
    protected $fillable = [
        'code',
        'name',
        'type',
        'bank_name',
        'account_number',
        'opening_balance',
        'current_balance',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'integer',
            'current_balance' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<FinanceTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(FinanceTransaction::class, 'finance_account_id');
    }
}
