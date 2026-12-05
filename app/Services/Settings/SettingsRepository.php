<?php

namespace App\Services\Settings;

use App\Models\Setting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan sistem yang dapat diubah dari aplikasi (key-value, di-cache).
 *
 * Nilai di sini menimpa config bawaan saat aplikasi berjalan
 * (lihat ApplyRuntimeSettings), sehingga kode lain cukup membaca config().
 */
class SettingsRepository
{
    public const CACHE_KEY = 'settings.all';

    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()->pluck('value', 'key')->all());
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->all(), $key, $default);
    }

    /**
     * Simpan beberapa nilai sekaligus dan catat nilai sebelum/sesudah di audit.
     *
     * @param  array<string, mixed>  $values  kunci bertitik, mis. ['udd.name' => '...']
     */
    public function setMany(array $values, ?User $actor = null, string $event = 'settings.updated'): void
    {
        $current = $this->all();
        $changed = array_filter($values, fn ($value, $key) => ! array_key_exists($key, $current) || $current[$key] !== $value, ARRAY_FILTER_USE_BOTH);

        if ($changed === []) {
            return;
        }

        DB::transaction(function () use ($changed, $current, $actor, $event): void {
            foreach ($changed as $key => $value) {
                Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $actor?->id]);
            }

            $this->auditLogger->log(
                $event,
                oldValues: array_intersect_key($current, $changed),
                newValues: $changed,
            );
        });

        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
