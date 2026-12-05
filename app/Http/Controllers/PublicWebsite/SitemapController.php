<?php

namespace App\Http\Controllers\PublicWebsite;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * Daftar halaman publik yang boleh diindeks mesin pencari.
     *
     * @var list<array{route: string, changefreq: string, priority: string}>
     */
    protected array $pages = [
        ['route' => 'home', 'changefreq' => 'daily', 'priority' => '1.0'],
        ['route' => 'public.stock', 'changefreq' => 'hourly', 'priority' => '0.9'],
        ['route' => 'public.schedules', 'changefreq' => 'daily', 'priority' => '0.8'],
        ['route' => 'public.requirements', 'changefreq' => 'monthly', 'priority' => '0.7'],
        ['route' => 'public.services', 'changefreq' => 'monthly', 'priority' => '0.6'],
        ['route' => 'public.profile', 'changefreq' => 'monthly', 'priority' => '0.6'],
        ['route' => 'public.news', 'changefreq' => 'weekly', 'priority' => '0.6'],
        ['route' => 'public.contact', 'changefreq' => 'monthly', 'priority' => '0.6'],
        ['route' => 'public.privacy', 'changefreq' => 'monthly', 'priority' => '0.5'],
        ['route' => 'public.blood-request.create', 'changefreq' => 'monthly', 'priority' => '0.5'],
    ];

    public function __invoke(): Response
    {
        return response()
            ->view('public.sitemap', ['pages' => $this->pages])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
