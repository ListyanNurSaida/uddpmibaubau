<?php

namespace App\Services\Target;

use App\Models\TargetPeriod;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengelola periode target mingguan & bulanan sesuai konfigurasi awal minggu
 * dan zona waktu UDD (PRD 11.4).
 */
class TargetPeriodService
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function weekStartsOn(): int
    {
        $configured = (int) config('udd.targets.week_starts_on', config('targets.week_starts_on', 1));

        return in_array($configured, [0, 1, 6], true) ? $configured : 1;
    }

    /**
     * Hitung batas tanggal mulai/selesai periode berdasarkan satu tanggal acuan.
     *
     * @return array{starts_on: Carbon, ends_on: Carbon, code: string, name: string, week_starts_on: int}
     */
    public function resolveBounds(string $periodType, CarbonInterface $referenceDate, ?int $weekStartsOn = null): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Makassar');
        $date = Carbon::instance($referenceDate)->setTimezone($timezone)->locale('id');
        $weekStart = $weekStartsOn ?? $this->weekStartsOn();

        if ($periodType === 'weekly') {
            $start = $date->copy()->startOfWeek($weekStart)->startOfDay();
            $end = $start->copy()->addDays(6)->startOfDay();
            $weekNum = $start->format('W');
            $code = sprintf('%s-W%s-%s', $start->format('Y'), $weekNum, $start->format('md'));
            $name = sprintf('Minggu %s (%s – %s)', $weekNum, $start->translatedFormat('j M'), $end->translatedFormat('j M Y'));

            return [
                'starts_on' => $start,
                'ends_on' => $end,
                'code' => $code,
                'name' => $name,
                'week_starts_on' => $weekStart,
            ];
        }

        $start = $date->copy()->startOfMonth()->startOfDay();
        $end = $date->copy()->endOfMonth()->startOfDay();

        return [
            'starts_on' => $start,
            'ends_on' => $end,
            'code' => $start->format('Y-m'),
            'name' => $start->translatedFormat('F Y'),
            'week_starts_on' => $weekStart,
        ];
    }

    /**
     * @param  array{period_type: string, reference_date?: string|null, starts_on?: string|null, ends_on?: string|null, name?: string|null, code?: string|null, notes?: string|null}  $data
     */
    public function create(array $data, User $actor): TargetPeriod
    {
        $timezone = (string) config('app.timezone', 'Asia/Makassar');
        $weekStart = $this->weekStartsOn();

        if (! empty($data['starts_on']) && ! empty($data['ends_on'])) {
            $startsOn = Carbon::parse($data['starts_on'], $timezone)->startOfDay();
            $endsOn = Carbon::parse($data['ends_on'], $timezone)->startOfDay();
            $generated = $this->resolveBounds($data['period_type'], $startsOn, $weekStart);
        } else {
            $ref = ! empty($data['reference_date'])
                ? Carbon::parse($data['reference_date'], $timezone)
                : Carbon::now($timezone);
            $generated = $this->resolveBounds($data['period_type'], $ref, $weekStart);
            $startsOn = $generated['starts_on'];
            $endsOn = $generated['ends_on'];
        }

        $code = trim((string) ($data['code'] ?? '')) ?: $generated['code'];
        $name = trim((string) ($data['name'] ?? '')) ?: $generated['name'];

        if (TargetPeriod::query()->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => "Kode periode [{$code}] sudah terdaftar."]);
        }

        return DB::transaction(function () use ($data, $code, $name, $startsOn, $endsOn, $weekStart, $actor): TargetPeriod {
            $period = TargetPeriod::query()->create([
                'code' => $code,
                'name' => $name,
                'period_type' => $data['period_type'],
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
                'week_starts_on' => $weekStart,
                'status' => 'open',
                'notes' => ($data['notes'] ?? null) ?: null,
                'created_by' => $actor->id,
            ]);

            $this->auditLogger->log('targets.period_created', $period, newValues: $period->toArray());

            return $period;
        });
    }

    public function setStatus(TargetPeriod $period, string $status, User $actor): TargetPeriod
    {
        $before = $period->only(['status']);
        $period->update(['status' => $status]);
        $this->auditLogger->log('targets.period_status_updated', $period, oldValues: $before, newValues: ['status' => $status]);

        return $period->fresh();
    }
}
