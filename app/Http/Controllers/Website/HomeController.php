<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class HomeController extends Controller
{
    /**
     * ULTRA-SIMPLIFIED homepage - minimize all database calls
     */
    public function index(\App\Services\HomepageVehicleSections $vehicleSections, \App\Services\HomepageCmsSections $cmsSections, \App\Services\WebsiteSettingsService $settings): View
    {
        // Cache public content briefly; request-specific booking values are added after the cache read.
        // shortcut: homepage content can be stale for five minutes; add targeted invalidation if editors need instant updates.
        $homeData = Cache::remember(
            'homepage_complete_data:' . sha1((string) config('app.url')),
            now()->addMinutes(5),
            fn () => $this->getCompleteHomeData(),
        );
        $homeData['search'] = clone $homeData['search'];
        try {
            $homeData['tourBookingEnabled'] = $settings->getTourService(true) !== null;
        } catch (\Throwable) {
            $homeData['tourBookingEnabled'] = false;
        }
        try {
            $homeData['vehicleSections'] = $vehicleSections->visible();
        } catch (\Throwable $e) {
            Log::error('Homepage vehicle sections failed to load', ['error' => $e->getMessage()]);
            $homeData['vehicleSections'] = [];
        }
        $homeData['search']->service_type = request()->query('service_type');
        $homeData['search']->duration_days = max(1, min(60, (int) request()->query('duration_days', 1)));
        $homeData['search']->package_id = request()->query('package_id');
        try {
            $homeData['cmsSections'] = $cmsSections->load();
        } catch (\Throwable $e) {
            Log::error('Homepage CMS sections failed to load', ['error' => $e->getMessage()]);
            $homeData['cmsSections'] = ['managed' => false, 'sections' => []];
        }
        // $homeData = Cache::remember('homepage_complete_data', 86400, function() {
        //     return $this->getCompleteHomeData();
        // });


        return view('home', $homeData);
    }

    /**
     * Get ALL homepage data in the MINIMUM number of database queries
     */
    private function getCompleteHomeData(): array
    {
        try {
            // Query 1: Get ALL CMS content in one shot
            $allCmsContent = DB::table('cms_contents')
                ->join('cms_content_types', 'cms_contents.cms_content_type_id', '=', 'cms_content_types.id')
                ->leftJoin('cms_content_types as cms_parent_types', 'cms_content_types.parent_id', '=', 'cms_parent_types.id')
                ->select([
                    'cms_contents.id',
                    'cms_contents.title',
                    'cms_contents.slug',
                    'cms_contents.excerpt',
                    'cms_contents.thumbnail',
                    'cms_contents.featured_image',
                    'cms_contents.price',
                    'cms_contents.price_currency',
                    'cms_contents.duration',
                    'cms_contents.rating',
                    'cms_contents.reviews_count',
                    'cms_contents.location',
                    'cms_contents.category',
                    'cms_contents.published_at',
                    'cms_contents.is_featured',
                    'cms_contents.display_order',
                    'cms_contents.pickup_location',
                    'cms_contents.dropoff_location',
                    'cms_contents.service_type',
                    'cms_contents.min_days',
                    DB::raw('COALESCE(cms_parent_types.slug, cms_content_types.slug) as content_type'),
                    DB::raw("CONCAT(COALESCE(cms_parent_types.slug, ''), CASE WHEN cms_parent_types.slug IS NULL THEN '' ELSE '/' END, cms_content_types.slug) as content_type_path")
                ])
                ->where('cms_content_types.is_active', true)
                ->where('cms_contents.status', 'published')
                ->where('cms_contents.is_active', true)
                ->where('cms_contents.is_featured', true)
                // ->whereNotNull('cms_contents.published_at')
                ->orderByRaw('CASE WHEN cms_contents.display_order IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('cms_contents.display_order', 'asc')
                ->orderByDesc('cms_contents.is_featured')
                ->orderByDesc('cms_contents.published_at')
                ->orderByDesc('cms_contents.created_at')
                ->get()
                ->groupBy('content_type');


            // Query 2: Get testimonials
            // $testimonials = DB::table('testimonials')
            //     ->select(['id', 'client_name', 'client_title', 'client_image', 'comment', 'rating'])
            //     ->where('is_active', true)
            //     ->where('is_featured', true)
            //     ->orderByDesc('created_at')
            //     ->limit(5)
            //     ->get();
            $testimonials = collect();
            // Query 3: Get FAQs  
            $faqs = DB::table('faqs')
                ->select(['id', 'question', 'answer'])
                ->where('is_active', true)
                ->where('is_featured', true)
                ->orderBy('sort_order', 'asc')
                ->limit(6)
                ->get();

            // Filter CMS content by type
            return [
                'destinations' => collect($allCmsContent->get('taxi', []))->take(6),
                'packages' => collect($allCmsContent->get('things-to-do', []))->take(6),
                'inspirations' => collect($allCmsContent->get('services', []))->take(3),
                'blogs' => collect($allCmsContent->get('blogs', []))->take(3),
                'partners' => collect($allCmsContent->get('partners', []))->take(12),
                'testimonials' => $testimonials,
                'faqs' => $faqs,
                'search' => (object) [
                    'from_date' => null,
                    'to_date' => null,
                    'from_time' => null,
                    'to_time' => null,
                    'pickup_location' => null,
                    'dropoff_location' => null,
                    'duration_days' => 1,
                    'passengers' => 1,
                ],
            ];
        } catch (\Exception $e) {
            \Log::error("Homepage data loading failed", ['error' => $e->getMessage()]);
            return $this->getFallbackData();
        }
    }



    /**
     * Fallback data if database queries fail
     */
    private function getFallbackData(): array
    {
        return [
            'destinations' => collect(),
            'packages' => collect(),
            'inspirations' => collect(),
            'blogs' => collect(),
            'partners' => collect(),
            'testimonials' => collect(),
            'faqs' => collect(),
            // No settings here - ViewComposer handles all settings
            'search' => (object) ['passengers' => 1],
        ];
    }
}
