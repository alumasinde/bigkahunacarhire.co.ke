<?php
declare(strict_types=1);

/** Public travel guides: /guides and /guides/{slug}. */
final class GuideController
{
    public function index(): void
    {
        $guides = GuideService::make()->published(60);
        $seo = seo_for('guides');
        $seo['title'] = setting('seo', 'guides_title') ?: 'Kenya Road Trip & Car Hire Guides | ' . setting('general', 'site_name', 'Big Kahuna Car Hire');
        $seo['description'] = setting('seo', 'guides_description') ?: 'Practical guides for driving in Kenya: routes, safari road trips, rental requirements and tips from our Nairobi car hire team.';
        view('guides', ['seo' => $seo, 'guides' => $guides]);
    }

    public function show(string $slug): void
    {
        $service = GuideService::make();
        $guide = $service->findBySlug($slug);
        $isPreview = false;
        if ($guide && !GuideService::isLive($guide)) {
            // Drafts are visible only to staff, as a preview.
            $isPreview = Auth::check() && Auth::can('seo.manage');
            if (!$isPreview) $guide = null;
        }
        if (!$guide) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }

        $seo = seo_for('guides');
        $seo['title'] = $guide['meta_title'] ?: $guide['title'] . ' | ' . setting('general', 'site_name', 'Big Kahuna Car Hire');
        $seo['description'] = $guide['meta_description'] ?: ($guide['excerpt'] ?: mb_strimwidth(strip_tags(GuideService::render($guide['body'])), 0, 155, '…'));
        if (!empty($guide['cover_image'])) $seo['og_image'] = $guide['cover_image'];
        if ($isPreview) $seo['robots'] = 'noindex, nofollow';

        view('guide', [
            'seo' => $seo,
            'guide' => $guide,
            'bodyHtml' => GuideService::render($guide['body']),
            'cars' => $service->relatedCars($guide),
            'more' => $service->latestExcept((int) $guide['id']),
            'isPreview' => $isPreview,
        ]);
    }
}
