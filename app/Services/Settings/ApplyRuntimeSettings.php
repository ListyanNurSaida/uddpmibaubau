<?php

namespace App\Services\Settings;

use Throwable;

/**
 * Menerapkan pengaturan dari database ke config saat aplikasi berjalan.
 * Aman saat tabel settings belum ada (instalasi baru / proses migrasi).
 */
class ApplyRuntimeSettings
{
    /**
     * Zona waktu yang diizinkan (Indonesia).
     *
     * @var list<string>
     */
    public const TIMEZONES = ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'];

    public function __construct(protected SettingsRepository $settings) {}

    public function apply(): void
    {
        try {
            $values = $this->settings->all();
        } catch (Throwable) {
            return;
        }

        foreach ($values as $key => $value) {
            if (str_starts_with($key, 'udd.') || str_starts_with($key, 'reporting.') || str_starts_with($key, 'publications.')) {
                config([$key => $value]);
            }

            if (str_starts_with($key, 'table.')) {
                config(['udd.'.$key => $value]);
            }
        }

        if (isset($values['system.date_format'])) {
            config(['udd.date_format' => $values['system.date_format']]);
        }

        if (isset($values['system.locale']) && in_array($values['system.locale'], ['id', 'en'], true)) {
            config(['app.locale' => $values['system.locale']]);
            app()->setLocale($values['system.locale']);
        }

        if (isset($values['system.timezone']) && in_array($values['system.timezone'], self::TIMEZONES, true)) {
            config(['app.timezone' => $values['system.timezone']]);
            date_default_timezone_set($values['system.timezone']);
        }
    }
}
