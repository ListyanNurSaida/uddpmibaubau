<?php

namespace App\Services\PublicWebsite;

use App\Contracts\PublicWebsite\PublicNewsProvider;
use App\Data\PublicWebsite\NewsItem;
use App\Models\Activity;
use App\Models\ActivityMedia;
use Illuminate\Support\Str;

/**
 * Berita & dokumentasi kegiatan terbit untuk landing page dan /berita.
 * Hanya foto yang telah disetujui publikasi yang ditampilkan.
 */
class DatabasePublicNewsProvider implements PublicNewsProvider
{
    public function latest(int $limit = 3): array
    {
        return Activity::query()
            ->with(['category', 'media' => fn ($q) => $q->where('publication_approved', true)->orderByDesc('is_cover')->orderBy('sort_order')->orderBy('id')])
            ->where('status', 'published')
            ->where('show_on_landing', true)
            ->orderByDesc('published_at')
            ->orderByDesc('starts_at')
            ->limit($limit)
            ->get()
            ->map(function (Activity $activity): NewsItem {
                /** @var ActivityMedia|null $cover */
                $cover = $activity->media->first();
                $excerptSource = $activity->result_summary ?: $activity->description ?: $activity->plan_summary ?: $activity->location_name;

                return new NewsItem(
                    title: $activity->title,
                    excerpt: Str::limit(trim(strip_tags((string) $excerptSource)), 160),
                    publishedAt: $activity->published_at ?? $activity->starts_at,
                    url: route('public.news.show', $activity->slug),
                    imageUrl: $cover ? route('public.activities.media', $cover) : null,
                    category: $activity->category?->name ?? config("targets.activity_types.{$activity->activity_type}"),
                );
            })
            ->all();
    }
}
