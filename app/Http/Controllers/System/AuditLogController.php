<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\TableQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Penampil log audit append-only beserta pembanding nilai before/after yang dimasking.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('audit.view');

        $table = TableQuery::fromRequest(
            request: $request,
            sortable: ['event', 'user_id', 'ip_address', 'created_at'],
            searchable: ['event', 'reason', 'ip_address', 'auditable_type'],
            defaultSort: 'created_at',
            defaultDirection: 'desc',
        );

        $eventPrefix = trim($request->string('event')->toString());
        $userId = $request->integer('user_id');
        $from = $request->string('from')->toString();
        $to = $request->string('to')->toString();

        $query = AuditLog::query()
            ->with('user:id,name')
            ->when($eventPrefix !== '', fn ($q) => $q->where('event', 'like', "{$eventPrefix}%"))
            ->when($userId > 0, fn ($q) => $q->where('user_id', $userId))
            ->when($from !== '', fn ($q) => $q->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($to !== '', fn ($q) => $q->where('created_at', '<=', Carbon::parse($to)->endOfDay()));

        $records = $table->apply($query)->through(fn (AuditLog $log) => [
            'id' => $log->id,
            'event' => $log->event,
            'user' => $log->user?->name ?? 'Sistem / Tamu',
            'auditable_type' => $log->auditable_type ? class_basename($log->auditable_type) : null,
            'auditable_id' => $log->auditable_id,
            'old_values' => $log->old_values,
            'new_values' => $log->new_values,
            'metadata' => $log->metadata,
            'reason' => $log->reason,
            'ip_address' => $log->ip_address,
            'created_at' => $log->created_at?->toIso8601String(),
        ]);

        return Inertia::render('audit/index', [
            'records' => $records,
            'query' => [
                'search' => $table->search,
                'sort' => $table->sort,
                'direction' => $table->direction,
                'per_page' => $table->perPage,
            ],
            'filters' => [
                'event' => $eventPrefix,
                'user_id' => $userId > 0 ? (string) $userId : '',
                'from' => $from,
                'to' => $to,
                'search' => $table->search ?? '',
            ],
            'options' => [
                'users' => User::query()->orderBy('name')->get(['id', 'name']),
                'domains' => [
                    ['value' => 'auth.', 'label' => 'Autentikasi / Login'],
                    ['value' => 'employees.', 'label' => 'Kepegawaian & Akun'],
                    ['value' => 'donors.', 'label' => 'Pendonor'],
                    ['value' => 'donations.', 'label' => 'Pengambilan Darah'],
                    ['value' => 'blood_stock.', 'label' => 'Stok & Rilis Darah'],
                    ['value' => 'blood_requests.', 'label' => 'Permintaan & Distribusi'],
                    ['value' => 'distributions.', 'label' => 'Pengeluaran Darah'],
                    ['value' => 'settings.', 'label' => 'Pengaturan Sistem'],
                    ['value' => 'backups.', 'label' => 'Backup & Pemulihan'],
                    ['value' => 'security.', 'label' => 'Keamanan Upload / Akses'],
                    ['value' => 'retention.', 'label' => 'Retensi & Pemusnahan'],
                ],
            ],
            'can' => [
                'export' => $request->user()->can('audit.export'),
            ],
        ]);
    }
}
