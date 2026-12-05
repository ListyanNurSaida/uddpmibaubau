<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Template pesan. Template yang sudah disetujui tidak dapat diubah; revisi
 * dibuat sebagai versi baru yang harus disetujui pengguna lain.
 *
 * @property int $id
 * @property string $code
 * @property int $version
 * @property string $name
 * @property string $channel
 * @property string $body
 * @property string $status
 * @property int|null $created_by
 * @property Carbon|null $reviewed_at
 */
class MessageTemplate extends Model
{
    protected $fillable = ['code', 'version', 'name', 'purpose', 'channel', 'body', 'provider_template_name', 'created_by', 'replaces_id'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (MessageTemplate $template): void {
            $locked = in_array($template->getOriginal('status'), ['approved', 'archived'], true);

            if ($locked && $template->isDirty(['body', 'channel', 'name', 'provider_template_name', 'code', 'version'])) {
                throw new LogicException('Template yang sudah disetujui tidak dapat diubah; buat revisi.');
            }
        });
    }

    public function supportsChannel(string $channel): bool
    {
        return $this->channel === 'both' || $this->channel === $channel;
    }

    /**
     * @param  Builder<MessageTemplate>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', 'approved');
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
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
