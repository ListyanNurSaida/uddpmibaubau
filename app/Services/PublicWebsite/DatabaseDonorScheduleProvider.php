<?php

namespace App\Services\PublicWebsite;

use App\Contracts\PublicWebsite\DonorScheduleProvider;
use App\Data\PublicWebsite\DonorScheduleItem;
use App\Models\Activity;

/**
 * Jadwal donor/mobil unit publik dari kegiatan yang sudah disetujui & terbit.
 */
class DatabaseDonorScheduleProvider implements DonorScheduleProvider
{
    public function upcoming(int $limit = 3): array
    {
        return Activity::query()
            ->where('status', 'published')
            ->where('show_on_landing', true)
            ->where('is_donor_schedule', true)
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->limit($limit)
            ->get()
            ->map(fn (Activity $activity) => new DonorScheduleItem(
                locationName: $activity->location_name,
                startsAt: $activity->starts_at,
                endsAt: $activity->ends_at,
                address: $activity->address,
            ))
            ->all();
    }
}
