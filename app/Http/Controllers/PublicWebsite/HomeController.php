<?php

namespace App\Http\Controllers\PublicWebsite;

use App\Contracts\PublicWebsite\DonorScheduleProvider;
use App\Contracts\PublicWebsite\PublicBloodStockProvider;
use App\Contracts\PublicWebsite\PublicNewsProvider;
use App\Http\Controllers\Controller;
use App\Services\Stock\StockAnnouncementService;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    /**
     * Dependensi diinjeksi melalui constructor karena satu implementasi dapat
     * memenuhi beberapa kontrak sekaligus (method injection akan menggabungkannya).
     */
    public function __construct(
        protected PublicBloodStockProvider $bloodStockProvider,
        protected DonorScheduleProvider $donorScheduleProvider,
        protected PublicNewsProvider $newsProvider,
        protected StockAnnouncementService $announcementService,
    ) {}

    public function __invoke(): View
    {
        return view('public.home', [
            'stock' => $this->bloodStockProvider->summary(),
            'schedules' => $this->donorScheduleProvider->upcoming(3),
            'news' => $this->newsProvider->latest(3),
            'stockAnnouncements' => $this->announcementService->activePublic(),
        ]);
    }
}
