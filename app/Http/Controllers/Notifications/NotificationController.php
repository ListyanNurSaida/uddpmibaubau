<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notifikasi in-app milik pengguna yang login (tidak ada akses ke milik orang lain).
 */
class NotificationController extends Controller
{
    /**
     * Endpoint polling ringan untuk lonceng notifikasi.
     */
    public function feed(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'unacknowledged' => $user->notifications()->whereNull('acknowledged_at')->count(),
            'items' => $user->notifications()->latest()->limit(8)->get()->map(fn (DatabaseNotification $notification) => $this->item($notification)),
        ])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): Response
    {
        $records = TableQuery::fromRequest($request, sortable: ['created_at'], searchable: [], defaultSort: 'created_at', defaultDirection: 'desc')
            ->apply($request->user()->notifications()->getQuery()
                ->when($request->input('filter') === 'unread', fn (Builder $q) => $q->whereNull('read_at'))
                ->when($request->input('filter') === 'unacknowledged', fn (Builder $q) => $q->whereNull('acknowledged_at')));

        return Inertia::render('notifications/index', [
            'records' => $records->through(fn (DatabaseNotification $notification) => $this->item($notification)),
            'query' => $request->only(['filter', 'sort', 'direction', 'per_page', 'page']),
        ]);
    }

    public function read(Request $request, string $notification): JsonResponse|RedirectResponse
    {
        $model = $this->find($request, $notification);
        $model->markAsRead();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    /**
     * Acknowledge: petugas menyatakan sudah menindaklanjuti.
     */
    public function acknowledge(Request $request, string $notification): JsonResponse|RedirectResponse
    {
        $model = $this->find($request, $notification);
        $model->forceFill(['read_at' => $model->read_at ?? now(), 'acknowledged_at' => now()])->save();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    protected function find(Request $request, string $id): DatabaseNotification
    {
        return $request->user()->notifications()->whereKey($id)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    protected function item(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'event' => $notification->data['event'] ?? null,
            'title' => $notification->data['title'] ?? 'Notifikasi',
            'body' => $notification->data['body'] ?? '',
            'url' => $notification->data['url'] ?? null,
            'urgency' => $notification->data['urgency'] ?? null,
            'read_at' => $notification->read_at?->toIso8601String(),
            'acknowledged_at' => $notification->acknowledged_at ? Carbon::parse($notification->acknowledged_at)->toIso8601String() : null,
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
