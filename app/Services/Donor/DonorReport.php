<?php

namespace App\Services\Donor;

use App\Models\DonationObservation;
use App\Models\Donor;
use App\Models\ReferenceItem;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laporan donor sukarela dan pengganti untuk satu rentang tanggal.
 * Hanya donasi berstatus "selesai" yang dihitung sebagai donasi berhasil.
 */
class DonorReport
{
    /**
     * @return array<string, mixed>
     */
    public function build(Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $categories = array_keys(config('donor.categories'));

        $donations = DB::table('donations')
            ->join('donors', 'donors.id', '=', 'donations.donor_id')
            ->whereBetween('donations.started_at', [$from, $to])
            ->get(['donations.id', 'donations.donor_id', 'donations.category', 'donations.status', 'donations.location_type', 'donations.volume_ml', 'donations.started_at', 'donors.blood_group', 'donors.rhesus', 'donors.gender']);

        $completed = $donations->where('status', 'completed');
        $firstTime = $this->firstTimeDonorIds($completed->pluck('donor_id')->unique(), $from);

        $screenings = DB::table('donor_screenings')->whereBetween('screened_at', [$from, $to])->get(['category', 'decision']);

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'summary' => [
                'donations' => $completed->count(),
                'voluntary' => $completed->where('category', 'voluntary')->count(),
                'replacement' => $completed->where('category', 'replacement')->count(),
                'incomplete' => $donations->where('status', 'incomplete')->count(),
                'voided' => $donations->where('status', 'voided')->count(),
                'unique_donors' => $completed->pluck('donor_id')->unique()->count(),
                'first_time_donors' => $firstTime->count(),
                'volume_ml' => (int) $completed->sum('volume_ml'),
                'new_registrations' => Donor::query()->whereBetween('created_at', [$from, $to])->count(),
                'screenings' => $screenings->count(),
                'deferrals' => $screenings->where('decision', '!=', 'eligible')->count(),
            ],
            'byBloodGroup' => $this->crossTab($completed, fn ($row) => $row->blood_group ? $row->blood_group.($row->rhesus === 'NEG' ? '−' : ($row->rhesus === 'POS' ? '+' : '')) : 'Belum diketahui', $categories),
            'byGender' => $this->crossTab($completed, fn ($row) => $row->gender === 'P' ? 'Perempuan' : 'Laki-laki', $categories),
            'byLocation' => $this->crossTab($completed, fn ($row) => config("donor.location_types.{$row->location_type}", $row->location_type), $categories),
            'screeningDecisions' => $this->crossTab($screenings, fn ($row) => config("donor.decisions.{$row->decision}", $row->decision), $categories),
            'daily' => $this->daily($completed, $from, $to),
            'reactions' => $this->reactions($from, $to),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  callable(object): string  $key
     * @param  list<string>  $categories
     * @return list<array<string, int|string>>
     */
    protected function crossTab(Collection $rows, callable $key, array $categories): array
    {
        return $rows->groupBy($key)
            ->map(function (Collection $group, string $label) use ($categories): array {
                $row = ['label' => $label];

                foreach ($categories as $category) {
                    $row[$category] = $group->where('category', $category)->count();
                }

                $row['total'] = $group->count();

                return $row;
            })
            ->sortByDesc('total')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array{date: string, voluntary: int, replacement: int, total: int}>
     */
    protected function daily(Collection $rows, Carbon $from, Carbon $to): array
    {
        $grouped = $rows->groupBy(fn ($row) => Carbon::parse($row->started_at)->toDateString());

        return collect(CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()))
            ->map(function (CarbonInterface $date) use ($grouped): array {
                $day = $grouped->get($date->toDateString(), collect());

                return [
                    'date' => $date->toDateString(),
                    'voluntary' => $day->where('category', 'voluntary')->count(),
                    'replacement' => $day->where('category', 'replacement')->count(),
                    'total' => $day->count(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Donor yang belum pernah berdonasi (selesai) sebelum awal periode.
     *
     * @param  Collection<int, int>  $donorIds
     * @return Collection<int, int>
     */
    protected function firstTimeDonorIds(Collection $donorIds, Carbon $from): Collection
    {
        if ($donorIds->isEmpty()) {
            return collect();
        }

        $repeat = DB::table('donations')->whereIn('donor_id', $donorIds)->where('status', 'completed')->where('started_at', '<', $from)->distinct()->pluck('donor_id');

        return $donorIds->diff($repeat)->values();
    }

    /**
     * @return array{total: int, by_severity: list<array{label: string, total: int}>, by_type: list<array{label: string, total: int}>}
     */
    protected function reactions(Carbon $from, Carbon $to): array
    {
        $observations = DonationObservation::query()
            ->where('has_reaction', true)
            ->whereHas('donation', fn ($query) => $query->whereBetween('started_at', [$from, $to])->where('status', '!=', 'voided'))
            ->get(['id', 'reactions', 'severity']);

        $names = ReferenceItem::query()->ofType('donor-reactions')->pluck('name', 'code');

        return [
            'total' => $observations->count(),
            'by_severity' => $observations->groupBy('severity')
                ->map(fn (Collection $group, string $severity) => ['label' => config("donor.reaction_severities.{$severity}", $severity), 'total' => $group->count()])
                ->values()->all(),
            'by_type' => $observations->flatMap(fn (DonationObservation $observation) => $observation->reactions ?? [])
                ->countBy()
                ->map(fn (int $total, string $code) => ['label' => $names[$code] ?? $code, 'total' => $total])
                ->sortByDesc('total')->values()->all(),
        ];
    }
}
