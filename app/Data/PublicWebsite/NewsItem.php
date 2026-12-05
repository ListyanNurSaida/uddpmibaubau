<?php

namespace App\Data\PublicWebsite;

use Carbon\CarbonInterface;

final readonly class NewsItem
{
    public function __construct(
        public string $title,
        public string $excerpt,
        public CarbonInterface $publishedAt,
        public ?string $url = null,
        public ?string $imageUrl = null,
        public ?string $category = null,
        public bool $isSample = false,
    ) {}
}
