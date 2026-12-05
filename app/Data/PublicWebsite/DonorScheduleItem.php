<?php

namespace App\Data\PublicWebsite;

use Carbon\CarbonInterface;

final readonly class DonorScheduleItem
{
    public function __construct(
        public string $locationName,
        public CarbonInterface $startsAt,
        public CarbonInterface $endsAt,
        public ?string $address = null,
        public bool $isSample = false,
    ) {}
}
