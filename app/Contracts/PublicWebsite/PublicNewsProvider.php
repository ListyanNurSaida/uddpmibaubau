<?php

namespace App\Contracts\PublicWebsite;

use App\Data\PublicWebsite\NewsItem;

/**
 * Sumber berita/kegiatan yang sudah dipublikasikan (Task 13).
 */
interface PublicNewsProvider
{
    /**
     * @return list<NewsItem>
     */
    public function latest(int $limit = 3): array;
}
