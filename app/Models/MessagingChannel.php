<?php

namespace App\Models;

use App\Contracts\Messaging\MessagingProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Konfigurasi gateway per kanal (WhatsApp/SMS). Kredensial terenkripsi dan
 * tidak pernah dikirim ke frontend.
 *
 * @property int $id
 * @property string $channel
 * @property string $driver
 * @property string|null $sender
 * @property array<string, mixed>|null $credentials
 * @property bool $is_active
 * @property Carbon|null $last_test_at
 */
class MessagingChannel extends Model
{
    protected $fillable = ['channel', 'driver', 'sender', 'credentials', 'is_active', 'updated_by'];

    /**
     * @var list<string>
     */
    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'is_active' => 'boolean',
            'last_test_at' => 'datetime',
        ];
    }

    /**
     * @return class-string<MessagingProvider>|null
     */
    public function driverClass(): ?string
    {
        $class = config("messaging.drivers.{$this->driver}");

        return is_string($class) && is_subclass_of($class, MessagingProvider::class) ? $class : null;
    }

    /**
     * Kanal siap dipakai: aktif, driver terdaftar, dan (untuk mock) diizinkan di lingkungan ini.
     */
    public function isUsable(): bool
    {
        $class = $this->driverClass();

        if (! $this->is_active || $class === null || ! in_array($this->channel, $class::channels(), true)) {
            return false;
        }

        return ! $class::isSimulation() || ! app()->isProduction() || config('messaging.allow_mock_in_production');
    }

    /**
     * @param  Builder<MessagingChannel>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
