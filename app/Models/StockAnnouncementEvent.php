<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat status & tinjauan pengumuman kebutuhan stok darah.
 *
 * @property int $id
 * @property int $stock_announcement_id
 * @property string $action
 * @property string|null $from_status
 * @property string|null $to_status
 * @property string|null $note
 * @property Carbon $created_at
 */
class StockAnnouncementEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'stock_announcement_id',
        'action',
        'from_status',
        'to_status',
        'note',
        'user_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<StockAnnouncement, $this>
     */
    public function announcement(): BelongsTo
    {
        return $this->belongsTo(StockAnnouncement::class, 'stock_announcement_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
