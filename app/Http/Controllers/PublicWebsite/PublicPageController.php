<?php

namespace App\Http\Controllers\PublicWebsite;

use App\Contracts\PublicWebsite\DonorScheduleProvider;
use App\Contracts\PublicWebsite\PublicBloodStockProvider;
use App\Contracts\PublicWebsite\PublicNewsProvider;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityMedia;
use App\Models\ReferenceItem;
use App\Services\Stock\StockAnnouncementService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Halaman publik statis-dinamis (Blade). Tidak ada data pribadi/medis atau
 * identitas kantong; stok hanya agregat tervalidasi.
 */
class PublicPageController extends Controller
{
    public function __construct(
        protected PublicBloodStockProvider $bloodStockProvider,
        protected DonorScheduleProvider $donorScheduleProvider,
        protected PublicNewsProvider $newsProvider,
    ) {}

    public function profile(): View
    {
        return view('public.pages.profile');
    }

    public function services(): View
    {
        return view('public.pages.services', ['services' => $this->list(config('udd.website.services'))]);
    }

    public function requirements(): View
    {
        return view('public.pages.requirements', [
            'requirements' => $this->list(config('udd.website.requirements')),
            'preparation' => $this->list(config('udd.website.preparation')),
        ]);
    }

    public function schedules(): View
    {
        return view('public.pages.schedules', ['schedules' => $this->donorScheduleProvider->upcoming(30)]);
    }

    public function stock(StockAnnouncementService $announcementService): View
    {
        return view('public.pages.stock', [
            'stock' => $this->bloodStockProvider->summary(),
            'stockAnnouncements' => $announcementService->activePublic(),
            'componentCatalog' => ReferenceItem::query()
                ->ofType('blood-components')
                ->active()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['code', 'name', 'attributes'])
                ->keyBy('code'),
        ]);
    }

    public function news(): View
    {
        return view('public.pages.news', ['news' => $this->newsProvider->latest(12)]);
    }

    public function newsShow(string $slug): View
    {
        $activity = Activity::query()
            ->with([
                'category',
                'media' => fn ($q) => $q->where('publication_approved', true)->orderByDesc('is_cover')->orderBy('sort_order')->orderBy('id'),
            ])
            ->where('slug', $slug)
            ->where('status', 'published')
            ->where('show_on_landing', true)
            ->firstOrFail();

        return view('public.pages.news-show', ['activity' => $activity]);
    }

    public function activityMedia(ActivityMedia $media): StreamedResponse
    {
        $media->loadMissing('activity');
        $disk = (string) config('targets.media.disk', 'local');

        $allowed = $media->publication_approved
            && $media->activity !== null
            && $media->activity->status === 'published'
            && $media->activity->show_on_landing
            && Storage::disk($disk)->exists($media->path);

        abort_unless($allowed, 404);

        return Storage::disk($disk)->response($media->path, $media->original_name, ['Cache-Control' => 'public, max-age=3600']);
    }

    public function contact(): View
    {
        return view('public.pages.contact');
    }

    public function privacy(): View
    {
        return view('public.pages.privacy', [
            'consentVersion' => (string) config('udd.website.request_consent_version', '2026-11'),
            'auditRetentionDays' => (int) config('udd.audit.retention_days', 365),
            'exportRetentionDays' => (int) config('reporting.export_retention_days', 7),
        ]);
    }

    /**
     * @return list<mixed>
     */
    protected function list(mixed $value): array
    {
        return array_values(array_filter((array) $value, fn ($item) => filled($item)));
    }
}
