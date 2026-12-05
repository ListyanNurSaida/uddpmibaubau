<?php

namespace App\Services\Notifications;

use App\Models\NotificationRule;
use App\Models\User;
use App\Models\WorkShift;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Menentukan penerima notifikasi dan kanalnya dari aturan role/unit/shift.
 * Penerima selalu dibatasi pada pengguna aktif internal yang memiliki
 * permission yang diwajibkan event (aturan tidak dapat membocorkan data).
 */
class RecipientResolver
{
    /**
     * @return Collection<int, array{user: User, channels: list<string>}>
     */
    public function resolve(string $event, ?string $urgency, ?int $exceptUserId = null): Collection
    {
        $definition = config('notifications.events')[$event] ?? throw new \InvalidArgumentException("Event notifikasi tidak dikenal: {$event}");
        $permission = $definition['permission'];

        $rules = NotificationRule::query()->where('event', $event)->where('is_active', true)->get()
            ->filter(fn (NotificationRule $rule) => $rule->urgencies === null || $rule->urgencies === [] || in_array($urgency, $rule->urgencies, true));

        $recipients = collect();

        if (! NotificationRule::query()->where('event', $event)->where('is_active', true)->exists()) {
            // Bawaan tanpa aturan: semua pengguna dengan permission bawaan event, in-app + push.
            $this->baseQuery()->get()
                ->filter(fn (User $user) => $user->can($definition['default_permission'] ?? $permission))
                ->each(fn (User $user) => $recipients->put($user->id, ['user' => $user, 'channels' => ['database', 'push']]));
        }

        foreach ($rules as $rule) {
            $this->usersFor($rule)->each(function (User $user) use ($recipients, $rule): void {
                $existing = $recipients->get($user->id)['channels'] ?? ['database'];
                $recipients->put($user->id, ['user' => $user, 'channels' => array_values(array_unique([...$existing, 'database', ...$rule->channels]))]);
            });
        }

        return $recipients
            ->reject(fn (array $item) => $item['user']->id === $exceptUserId)
            ->filter(fn (array $item) => $item['user']->can($permission))
            ->values();
    }

    /**
     * @return Collection<int, User>
     */
    public function usersFor(NotificationRule $rule): Collection
    {
        $users = $this->baseQuery()
            ->when($rule->role_id, fn (Builder $q) => $q->whereHas('roles', fn (Builder $r) => $r->whereKey($rule->role_id)))
            ->when($rule->work_unit_id, fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $e->where('work_unit_id', $rule->work_unit_id)))
            ->when($rule->work_shift_id, fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $e->where('work_shift_id', $rule->work_shift_id)))
            ->with('employee.workShift')
            ->get();

        return $rule->on_duty_only ? $users->filter(fn (User $user) => $this->onDuty($user->employee?->workShift)) : $users;
    }

    /**
     * Apakah sekarang berada dalam jam shift (mendukung shift melewati tengah malam).
     */
    public function onDuty(?WorkShift $shift, ?Carbon $now = null): bool
    {
        if ($shift === null || ! $shift->is_active) {
            return false;
        }

        $time = ($now ?? now())->format('H:i:s');

        return $shift->crossesMidnight()
            ? $time >= $shift->start_time || $time < $shift->end_time
            : $time >= $shift->start_time && $time < $shift->end_time;
    }

    /**
     * @return Builder<User>
     */
    protected function baseQuery(): Builder
    {
        return User::query()->where('is_active', true)->whereNull('hospital_id');
    }
}
