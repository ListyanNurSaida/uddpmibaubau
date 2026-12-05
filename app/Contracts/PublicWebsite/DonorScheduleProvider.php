<?php

namespace App\Contracts\PublicWebsite;

use App\Data\PublicWebsite\DonorScheduleItem;

/**
 * Sumber jadwal donor/mobil unit yang sudah disetujui untuk publik (Task 13).
 */
interface DonorScheduleProvider
{
    /**
     * @return list<DonorScheduleItem>
     */
    public function upcoming(int $limit = 3): array;
}
