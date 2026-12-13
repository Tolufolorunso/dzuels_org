<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\GalleryAlbum;
use App\Models\Post;
use App\Models\Programme;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    /**
     * Generate dynamic XML sitemap for search crawlers.
     */
    public function __invoke(): Response
    {
        if (! app()->environment('testing')) {
            $xml = Cache::remember('sitemap_xml', now()->addMinutes(15), fn () => $this->buildXml());

            return response($xml, 200, ['Content-Type' => 'text/xml; charset=utf-8']);
        }

        return response($this->buildXml(), 200, ['Content-Type' => 'text/xml; charset=utf-8']);
    }

    /**
     * Build the sitemap XML string using lean column projections.
     */
    protected function buildXml(): string
    {
        $urls = [];

        // 1. Static Core Public Pages
        $staticPages = [
            ['loc' => url('/'), 'changefreq' => 'weekly', 'priority' => 1.0],
            ['loc' => url('/about'), 'changefreq' => 'monthly', 'priority' => 0.8],
            ['loc' => url('/programmes'), 'changefreq' => 'weekly', 'priority' => 0.9],
            ['loc' => url('/events'), 'changefreq' => 'weekly', 'priority' => 0.9],
            ['loc' => url('/gallery'), 'changefreq' => 'weekly', 'priority' => 0.8],
            ['loc' => url('/donate'), 'changefreq' => 'monthly', 'priority' => 0.9],
            ['loc' => url('/get-involved'), 'changefreq' => 'monthly', 'priority' => 0.8],
            ['loc' => url('/contact'), 'changefreq' => 'monthly', 'priority' => 0.7],
            ['loc' => url('/privacy-policy'), 'changefreq' => 'monthly', 'priority' => 0.5],
        ];

        foreach ($staticPages as $page) {
            $urls[] = [
                'loc' => $page['loc'],
                'lastmod' => now()->startOfDay()->toAtomString(),
                'changefreq' => $page['changefreq'],
                'priority' => $page['priority'],
            ];
        }

        // 2. Dynamic Active Programmes
        $programmes = Programme::where('is_active', true)
            ->orderBy('updated_at', 'desc')
            ->select(['slug', 'updated_at'])
            ->get();

        foreach ($programmes as $prog) {
            $urls[] = [
                'loc' => route('programmes.show', $prog->slug),
                'lastmod' => $prog->updated_at?->toAtomString() ?? now()->toAtomString(),
                'changefreq' => 'monthly',
                'priority' => 0.8,
            ];
        }

        // 3. Dynamic Active Events
        $events = Event::where('is_active', true)
            ->orderBy('updated_at', 'desc')
            ->select(['slug', 'updated_at'])
            ->get();

        foreach ($events as $event) {
            $urls[] = [
                'loc' => route('events.show', $event->slug),
                'lastmod' => $event->updated_at?->toAtomString() ?? now()->toAtomString(),
                'changefreq' => 'weekly',
                'priority' => 0.8,
            ];
        }

        // 4. Dynamic Active & Public Gallery Albums
        $albums = GalleryAlbum::active()
            ->public()
            ->orderBy('updated_at', 'desc')
            ->select(['slug', 'updated_at'])
            ->get();

        foreach ($albums as $album) {
            $urls[] = [
                'loc' => route('gallery.album', $album->slug),
                'lastmod' => $album->updated_at?->toAtomString() ?? now()->toAtomString(),
                'changefreq' => 'monthly',
                'priority' => 0.7,
            ];
        }

        // 5. Dynamic Published Articles & News (if any)
        try {
            $posts = Post::where('status', 'published')
                ->where('published_at', '<=', now())
                ->orderBy('published_at', 'desc')
                ->select(['slug', 'updated_at', 'published_at'])
                ->get();

            foreach ($posts as $post) {
                $urls[] = [
                    'loc' => route('news.show', $post->slug),
                    'lastmod' => $post->updated_at?->toAtomString() ?? now()->toAtomString(),
                    'changefreq' => 'weekly',
                    'priority' => 0.7,
                ];
            }
        } catch (\Throwable) {
            // Posts table empty or query failed
        }

        return view('sitemap', compact('urls'))->render();
    }
}
