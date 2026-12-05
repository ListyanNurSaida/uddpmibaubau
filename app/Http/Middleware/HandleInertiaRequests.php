<?php

namespace App\Http\Middleware;

use App\Services\Push\WebPushSender;
use App\Support\TableQuery;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user()?->only(['id', 'name', 'email', 'email_verified_at', 'created_at', 'updated_at']),
                // Akun RS hanya menerima permission portal, selaras dengan Gate::before.
                'permissions' => fn () => match (true) {
                    $request->user() === null => [],
                    $request->user()->isHospitalUser() => collect($request->user()->permissionNames())->filter(fn (string $name) => str_starts_with($name, 'hospital-portal.'))->values()->all(),
                    $request->user()->isSuperAdmin() => ['*'],
                    default => $request->user()->permissionNames(),
                },
                'is_hospital_user' => fn () => (bool) $request->user()?->isHospitalUser(),
            ],
            'notifications' => fn () => $request->user() === null ? null : [
                'unread' => $request->user()->unreadNotifications()->count(),
                'push_public_key' => WebPushSender::configured() ? config('push.vapid.public_key') : null,
                'poll_interval' => (int) config('push.poll_interval', 20),
            ],
            'table' => fn () => TableQuery::settings($request->user()),
            'app' => fn () => [
                'timezone' => config('app.timezone'),
                'date_format' => config('udd.date_format'),
                'udd_name' => config('udd.name'),
                'udd_short_name' => config('udd.short_name'),
                'logo_url' => config('udd.logo_path') ? asset(config('udd.logo_path')) : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ]);
    }
}
