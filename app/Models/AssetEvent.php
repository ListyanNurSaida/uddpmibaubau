<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Riwayat aset (pemeliharaan, servis, kalibrasi, peminjaman): append-only.
 */
class AssetEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['asset_id', 'type', 'event_date', 'vendor_id', 'cost', 'borrower', 'due_at', 'next_due_at', 'condition', 'description', 'user_id'];

    protected function casts(): array
    {
        return ['event_date' => 'date', 'due_at' => 'date', 'next_due_at' => 'date', 'cost' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat aset tidak dapat diubah.'));
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
