<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Services\SitemapService;
use Illuminate\Http\Response;

/** The two files search engines read before the pages: robots.txt and sitemap.xml. */
class SearchEngineController extends Controller
{
    public function __construct(
        public readonly SitemapService $sitemap,
    ) {}

    /**
     * Where the sitemap is, which must be a full address, and to leave the
     * dashboard alone: every page there asks for a sign-in.
     */
    public function robots(): Response
    {
        return response(implode("\n", [
            'User-agent: *',
            'Disallow: /dashboard',
            '',
            'Sitemap: '.route('sitemap'),
            '',
        ]))->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function sitemap(): Response
    {
        return response()
            ->view('sitemap', ['pages' => $this->sitemap->pages()])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
