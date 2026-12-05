<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\NotificationDelivery;
use App\Models\NotificationRule;
use App\Models\Role;
use App\Models\WorkShift;
use App\Models\WorkUnit;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\RecipientResolver;
use App\Services\Push\WebPushSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaturan penerima notifikasi berdasarkan role, unit, dan shift.
 */
class NotificationRuleController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request, RecipientResolver $resolver): Response
    {
        Gate::authorize('notification-settings.view');
        $rules = NotificationRule::query()->with(['role:id,name', 'unit:id,name', 'shift:id,name'])->orderBy('event')->orderBy('name')->get();

        return Inertia::render('settings-admin/notifications', [
            'rules' => $rules->map(fn (NotificationRule $rule) => [
                ...$rule->only(['id', 'event', 'name', 'role_id', 'work_unit_id', 'work_shift_id', 'on_duty_only', 'channels', 'urgencies', 'is_active']),
                'event_label' => config('notifications.events')[$rule->event]['label'] ?? $rule->event,
                'role' => $rule->role?->name,
                'unit' => $rule->unit?->name,
                'shift' => $rule->shift?->name,
                'matched_users' => $resolver->usersFor($rule)->count(),
            ]),
            'preview' => collect(config('notifications.events'))->map(fn (array $event, string $key) => [
                'event' => $key,
                'label' => $event['label'],
                'recipients' => $resolver->resolve($key, 'emergency')->map(fn (array $item) => ['name' => $item['user']->name, 'channels' => $item['channels']])->values(),
            ])->values(),
            'recentDeliveries' => NotificationDelivery::query()->latest('id')->limit(15)->get()
                ->map(fn (NotificationDelivery $delivery) => [...$delivery->only(['id', 'event', 'channel', 'status', 'detail']), 'created_at' => $delivery->created_at?->toIso8601String()]),
            'options' => [
                'events' => collect(config('notifications.events'))->map(fn (array $event) => $event['label']),
                'channels' => config('notifications.channels'),
                'urgencies' => config('stock.urgencies'),
                'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
                'units' => WorkUnit::query()->orderBy('name')->get(['id', 'name']),
                'shifts' => WorkShift::query()->orderBy('start_time')->get(['id', 'name', 'start_time', 'end_time']),
            ],
            'pushConfigured' => WebPushSender::configured(),
            'fallbackUrgencies' => config('notifications.fallback_urgencies'),
            'can' => ['update' => $request->user()->can('notification-settings.update')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('notification-settings.update');
        $rule = NotificationRule::query()->create([...$this->validated($request), 'updated_by' => $request->user()->id]);
        $this->auditLogger->log('notification_rules.created', $rule, newValues: $rule->only(['event', 'name', 'role_id', 'work_unit_id', 'work_shift_id', 'channels', 'urgencies']));

        return back()->with('success', 'Aturan penerima ditambahkan.');
    }

    public function update(Request $request, NotificationRule $rule): RedirectResponse
    {
        Gate::authorize('notification-settings.update');
        $rule->fill([...$this->validated($request), 'updated_by' => $request->user()->id])->save();
        $this->auditLogger->logModelChange('notification_rules.updated', $rule);

        return back()->with('success', 'Aturan penerima diperbarui.');
    }

    public function destroy(NotificationRule $rule): RedirectResponse
    {
        Gate::authorize('notification-settings.update');
        $this->auditLogger->log('notification_rules.deleted', $rule, oldValues: $rule->only(['event', 'name', 'channels']));
        $rule->delete();

        return back()->with('success', 'Aturan penerima dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'event' => ['required', Rule::in(array_keys(config('notifications.events')))],
            'name' => ['required', 'string', 'max:150'],
            'role_id' => ['nullable', 'integer', 'exists:roles,id'],
            'work_unit_id' => ['nullable', 'integer', 'exists:work_units,id'],
            'work_shift_id' => ['nullable', 'integer', 'exists:work_shifts,id'],
            'on_duty_only' => ['boolean'],
            'channels' => ['array'],
            'channels.*' => [Rule::in(array_keys(config('notifications.channels')))],
            'urgencies' => ['array'],
            'urgencies.*' => [Rule::in(array_keys(config('stock.urgencies')))],
            'is_active' => ['boolean'],
        ], attributes: ['event' => 'jenis notifikasi', 'name' => 'nama aturan', 'channels' => 'kanal', 'urgencies' => 'urgensi']);

        return [
            ...$data,
            'channels' => array_values(array_unique($data['channels'] ?? [])),
            'urgencies' => ($data['urgencies'] ?? []) === [] ? null : array_values(array_unique($data['urgencies'])),
            'on_duty_only' => (bool) ($data['on_duty_only'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
