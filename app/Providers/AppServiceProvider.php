<?php

namespace App\Providers;

use App\Contracts\PublicWebsite\DonorScheduleProvider;
use App\Contracts\PublicWebsite\PublicBloodStockProvider;
use App\Contracts\PublicWebsite\PublicNewsProvider;
use App\Models\User;
use App\Services\Access\PermissionCatalog;
use App\Services\Audit\AuditLogger;
use App\Services\PublicWebsite\DatabaseDonorScheduleProvider;
use App\Services\PublicWebsite\DatabasePublicBloodStockProvider;
use App\Services\PublicWebsite\DatabasePublicNewsProvider;
use App\Services\PublicWebsite\SamplePublicWebsiteProvider;
use App\Services\Settings\ApplyRuntimeSettings;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($this->shouldUseSampleLandingData()) {
            $this->app->singleton(SamplePublicWebsiteProvider::class);

            foreach ([DonorScheduleProvider::class, PublicNewsProvider::class, PublicBloodStockProvider::class] as $contract) {
                $this->app->bind($contract, SamplePublicWebsiteProvider::class);
            }

            return;
        }

        // Jadwal, berita/kegiatan (Task 13), dan stok publik (Task 6) berasal dari data tervalidasi di database.
        $this->app->bind(DonorScheduleProvider::class, DatabaseDonorScheduleProvider::class);
        $this->app->bind(PublicNewsProvider::class, DatabasePublicNewsProvider::class);
        $this->app->bind(PublicBloodStockProvider::class, DatabasePublicBloodStockProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        app(ApplyRuntimeSettings::class)->apply();
        Carbon::setLocale('id');

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
            config(['session.secure' => true]);
        }

        $this->registerAuthenticationAuditListeners();
        $this->registerPermissionGates();
    }

    /**
     * Setiap permission di katalog menjadi Gate ability dengan nama yang sama,
     * sehingga dapat dipakai lewat middleware `can:employees.view`,
     * `$user->can(...)`, maupun di dalam Policy.
     */
    protected function registerPermissionGates(): void
    {
        Gate::before(function (User $user, string $ability): ?bool {
            if (! $user->is_active) {
                return false;
            }

            // Akun portal rumah sakit tidak pernah mendapat akses internal UDD,
            // walaupun role/permission internal keliru diberikan kepadanya.
            if ($user->isHospitalUser()) {
                return str_starts_with($ability, 'hospital-portal.') ? null : false;
            }

            return $user->isSuperAdmin() ? true : null;
        });

        foreach (app(PermissionCatalog::class)->names() as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }
    }

    /**
     * Data contoh landing page hanya boleh aktif di lingkungan lokal.
     */
    protected function shouldUseSampleLandingData(): bool
    {
        return $this->app->environment('local') && (bool) config('udd.landing_demo_data');
    }

    protected function registerAuthenticationAuditListeners(): void
    {
        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill([
                    'last_login_at' => now(),
                    'last_login_ip' => request()->ip(),
                ])->saveQuietly();
            }

            app(AuditLogger::class)->log('auth.login', $event->user);
        });

        Event::listen(function (Logout $event): void {
            if ($event->user !== null) {
                app(AuditLogger::class)->log('auth.logout', $event->user);
            }
        });

        Event::listen(function (Failed $event): void {
            app(AuditLogger::class)->log('auth.login_failed', metadata: [
                'email' => $event->credentials['email'] ?? null,
            ]);
        });
    }
}
