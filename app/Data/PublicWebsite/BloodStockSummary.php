<?php

namespace App\Data\PublicWebsite;

use Carbon\CarbonInterface;

final readonly class BloodStockSummary
{
    /**
     * @param  list<BloodGroupStock>  $groups
     */
    public function __construct(
        public array $groups,
        public ?CarbonInterface $updatedAt,
        public bool $isSample = false,
    ) {}

    public static function empty(): self
    {
        return new self(groups: [], updatedAt: null);
    }

    public function isEmpty(): bool
    {
        return $this->groups === [];
    }
}
