<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\Tours\TourCatalogueController;
use App\Http\Controllers\Website\TourController as WebsiteTourController;
use App\Http\Controllers\Api\Service\ServicePackageController;
use App\Models\PredefinedLocation;
use App\Models\Service\ServiceType;
use App\Models\Service\ServicePackage;
use App\Services\BookingFlowService;
use App\Services\CurrencyService;
use App\Services\CustomerService;
use App\Services\Tours\TourRoutePlanner;
use App\Services\WebsiteSettingsService;
use App\Services\AIContentService;
use App\Services\TurnstileVerification;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use App\Services\Pricing\PricingContextPolicyService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TourCatalogueTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        activity()->disableLogging();
        Schema::create('service_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('context')->default('public');
            $table->string('pricing_basis')->default('vehicle_group');
            $table->json('form_config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('predefined_locations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('code', 50)->unique();
            $table->string('type')->default('general');
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->default('Sri Lanka');
            $table->decimal('latitude', 10, 6);
            $table->decimal('longitude', 10, 6);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->uuid('created_user_id')->nullable();
            $table->uuid('updated_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('service_vehicle_class_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('service_type_id');
            $table->uuid('vehicle_class_id');
            $table->integer('max_passengers')->default(3);
            $table->integer('max_luggage')->default(3);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_hidden')->default(false);
            $table->boolean('is_inquiry_only')->default(false);
            $table->json('allowed_upgrade_class_ids')->nullable();
            $table->json('allowed_substitute_class_ids')->nullable();
            $table->string('customer_display_name')->nullable();
            $table->json('eligible_vehicle_group_ids')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('vehicle_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('class_id');
            $table->string('name');
            $table->unsignedSmallInteger('passengers_count')->nullable();
            $table->unsignedSmallInteger('hand_luggages')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('vehicle_classes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('service_packages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('service_type_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->uuid('default_vehicle_class_id')->nullable();
            $table->json('allowed_upgrade_class_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('tour_itineraries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
        });
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type')->nullable();
            $table->text('value')->nullable();
            $table->uuid('created_user_id')->nullable();
            $table->uuid('updated_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('website_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type')->nullable();
            $table->text('value')->nullable();
            $table->uuid('created_user_id')->nullable();
            $table->uuid('updated_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 3)->unique();
            $table->string('name');
            $table->string('symbol')->nullable();
            $table->string('exrate')->nullable();
            $table->unsignedTinyInteger('decimal_places')->default(2);
            $table->uuid('country_id')->nullable();
            $table->uuid('created_user_id')->nullable();
            $table->uuid('updated_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('faq_categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('companies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 6)->nullable();
            $table->decimal('longitude', 10, 6)->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
        });
        $this->migration()->up();
        (require database_path('migrations/2026_11_28_000001_add_is_selectable_to_tour_activities.php'))->up();
        (require database_path('migrations/2026_11_02_000007_add_tour_templates_to_service_packages.php'))->up();
        (require database_path('migrations/2026_11_02_000008_version_tour_package_templates.php'))->up();
        Schema::create('migrations', function (Blueprint $table): void {
            $table->id();
            $table->string('migration');
            $table->integer('batch');
        });
        DB::table('migrations')->insert(collect([
            '2026_11_02_000001_add_class_targets_to_vehicle_pricing',
            '2026_11_02_000002_add_service_class_settings_and_purchased_booking_class',
            '2026_11_02_000003_create_tour_catalogue',
            '2026_11_02_000004_create_tour_itineraries_and_quotes',
            '2026_11_02_000005_link_tour_itinerary_to_booking',
            '2026_11_02_000006_add_tour_day_start_time',
            '2026_11_02_000007_add_tour_templates_to_service_packages',
            '2026_11_02_000008_version_tour_package_templates',
            '2026_11_02_000009_add_tour_quote_terms_evidence',
            '2026_11_02_000010_add_configured_fields_to_tour_itineraries',
            '2026_11_02_000011_add_review_inquiry_to_tour_itineraries',
            '2026_11_03_000001_add_child_seat_count_to_tour_itineraries',
        ])->map(fn (string $migration) => ['migration' => $migration, 'batch' => 1])->all());
        DB::table('service_types')->insert([
            'id' => 'c2c58e96-7a3d-4974-81b8-2f6fef280947',
            'name' => 'Tours',
            'pricing_basis' => 'vehicle_class',
        ]);
        DB::table('business_settings')->insert([
            ['id' => 'tours-enabled', 'type' => 'tours_enabled', 'value' => 'true'],
            ['id' => 'tour-service', 'type' => 'tour_service_type_id', 'value' => 'c2c58e96-7a3d-4974-81b8-2f6fef280947'],
        ]);
        DB::table('currencies')->insert([
            'id' => '7f0844b8-9953-46a0-a640-9be1c0afab19', 'code' => 'LKR', 'name' => 'Test currency',
            'symbol' => 'LKR', 'exrate' => '1', 'decimal_places' => 2,
        ]);
    }

    public function test_published_tour_services_expose_only_customer_selection_details_when_sales_are_enabled(): void
    {
        $settings = \Mockery::mock(WebsiteSettingsService::class);
        $settings->shouldReceive('get')->with('tour_ai_itinerary_enabled', true)->andReturn(false);
        $settings->shouldReceive('get')->with('tour_round_trip_default', true)->andReturn(true);
        $settings->shouldReceive('getTourService')->with(true)->andReturnUsing(fn () => ServiceType::findOrFail('c2c58e96-7a3d-4974-81b8-2f6fef280947'));
        app()->instance(WebsiteSettingsService::class, $settings);
        $serviceId = 'c2c58e96-7a3d-4974-81b8-2f6fef280947';
        $classId = 'ad150b30-e73c-43c8-8b46-884c5297caf9';
        $fleetClassId = 'c1cf0983-a543-4e41-9e2a-e6f2e0321e22';
        DB::table('vehicle_classes')->insert(['id' => $classId, 'name' => 'Standard car', 'description' => 'Room for three.']);
        DB::table('vehicle_classes')->insert(['id' => $fleetClassId, 'name' => 'Full-size']);
        DB::table('vehicle_groups')->insert([
            'id' => '4f73d714-776b-4cf0-8be5-70250eceff38', 'class_id' => $fleetClassId,
            'name' => 'Verified sedan', 'passengers_count' => 3, 'hand_luggages' => 2,
        ]);
        DB::table('service_vehicle_class_settings')->insert([
            'id' => 'a3f22d30-1d56-4d65-8805-5d30c59b3287', 'service_type_id' => $serviceId,
            'vehicle_class_id' => $classId, 'max_passengers' => 3, 'max_luggage' => 2,
            'customer_display_name' => 'Standard car', 'eligible_vehicle_group_ids' => json_encode(['4f73d714-776b-4cf0-8be5-70250eceff38']),
        ]);
        DB::table('service_packages')->insert([
            'id' => '581ac347-a5d6-4b32-a72b-16d6512ed427', 'service_type_id' => $serviceId,
            'name' => 'Classic', 'default_vehicle_class_id' => $classId, 'allowed_upgrade_class_ids' => json_encode([]),
            'tour_itinerary_template' => json_encode(['days' => [['day_number' => 1, 'stops' => []]]]),
        ]);
        DB::table('service_types')->insert([
            'id' => '50f31c02-93e5-4fb7-bb5a-a70a53b88f44', 'name' => 'Internal Tours',
            'context' => 'portal', 'pricing_basis' => 'vehicle_class',
        ]);
        DB::table('service_types')->where('id', $serviceId)->update(['form_config' => json_encode(['fields' => [
            'pickup_note' => ['type' => 'text', 'label' => 'Pickup note', 'required' => true],
            'google_place' => ['type' => 'location', 'label' => 'Arbitrary location'],
        ]])]);

        $response = (new TourCatalogueController)->publishedServices(
            Request::create('/api/public/tours/services', 'GET'),
            $this->createMock(\App\Services\Tours\TourItineraryQuoteService::class)
        )->getData(true);

        self::assertCount(1, $response['data']['services']);
        self::assertArrayHasKey('description', $response['data']['services'][0]);
        self::assertSame($classId, $response['data']['services'][0]['classes'][0]['id']);
        self::assertSame(3, $response['data']['services'][0]['classes'][0]['max_passengers']);
        self::assertSame(1, $response['data']['services'][0]['packages'][0]['tour_itinerary_template']['days'][0]['day_number']);
        self::assertSame('Classic', $response['data']['services'][0]['packages'][0]['name']);
        self::assertFalse($response['data']['services'][0]['ai_itinerary_helper_enabled']);
        self::assertTrue($response['data']['services'][0]['round_trip_required']);
        self::assertSame('pickup_note', $response['data']['services'][0]['form_fields'][0]['name']);
        self::assertCount(3, $response['data']['services'][0]['form_fields']);
        self::assertSame(
            ['pickup_note', 'contact_whatsapp', 'special_requests'],
            array_column($response['data']['services'][0]['form_fields'], 'name')
        );
        self::assertArrayNotHasKey('tour_booking_enabled', $response['data']['services'][0]);
        $this->getJson('/api/public/tours/catalogue?service_type_id=50f31c02-93e5-4fb7-bb5a-a70a53b88f44')
            ->assertOk()->assertJsonCount(0, 'data.destinations');

        $enabledSettings = \Mockery::mock(WebsiteSettingsService::class);
        $enabledSettings->shouldReceive('get')->with('tour_ai_itinerary_enabled', true)->andReturn(true);
        $enabledSettings->shouldReceive('get')->with('tour_round_trip_default', true)->andReturn(false);
        $enabledSettings->shouldReceive('getTourService')->with(true)->andReturn(ServiceType::findOrFail($serviceId));
        app()->instance(WebsiteSettingsService::class, $enabledSettings);
        $enabled = (new TourCatalogueController)->publishedServices(
            Request::create('/api/public/tours/services', 'GET'),
            $this->createMock(\App\Services\Tours\TourItineraryQuoteService::class)
        )->getData(true);
        self::assertTrue($enabled['data']['services'][0]['ai_itinerary_helper_enabled']);
        self::assertFalse($enabled['data']['services'][0]['round_trip_required']);
    }

    public function test_customer_and_staff_tour_catalogue_endpoints_are_distinct(): void
    {
        $routes = app('router')->getRoutes();
        $public = $routes->match(Request::create('/api/tours/catalogue', 'GET'));
        $staff = $routes->match(Request::create('/api/tours/manage-catalogue', 'GET'));

        $public = collect($routes->getRoutes())->first(fn ($route) => str_ends_with($route->uri(), 'public/tours/catalogue'));
        $staff = collect($routes->getRoutes())->first(fn ($route) => str_ends_with($route->uri(), 'tours/manage-catalogue'));

        self::assertSame(TourCatalogueController::class.'@published', $public?->getActionName());
        self::assertSame(TourCatalogueController::class.'@manageIndex', $staff?->getActionName());
    }

    public function test_public_tour_planner_is_a_laravel_blade_page(): void
    {
        $view = app(WebsiteTourController::class)->index(app(CurrencyService::class));

        self::assertSame('tours.index', $view->name());
        self::assertSame('Plan a Private Tour | Build Your Itinerary', $view->getData()['tourPageTitle']);
        $routes = collect(app('router')->getRoutes()->getRoutes());
        self::assertTrue($routes->contains(
            fn ($route) => $route->uri() === 'tours' && $route->getName() === 'tours.index'
        ));
        foreach ([
            'tours.drafts.store',
            'tours.drafts.route',
            'tours.drafts.quote',
            'tours.drafts.accept',
            'tours.drafts.booking',
            'tours.drafts.request-quotation',
            'tours.confirmation',
        ] as $routeName) {
            self::assertTrue($routes->contains(fn ($route) => $route->getName() === $routeName), "Missing Tour website route {$routeName}.");
        }
    }

    public function test_public_tour_planner_only_prefills_an_eligible_saved_default_pickup(): void
    {
        $serviceId = 'c2c58e96-7a3d-4974-81b8-2f6fef280947';
        $locationId = 'f900a3af-4312-437e-b6ca-23d33fb50918';
        $destinationId = 'f900a3af-4312-437e-b6ca-23d33fb50919';
        DB::table('predefined_locations')->insert([
            'id' => $locationId,
            'name' => 'Example pickup',
            'code' => 'example-default-pickup',
            'type' => 'tour',
            'city' => 'Example city',
            'country' => 'Example country',
            'latitude' => 1,
            'longitude' => 1,
            'google_place_id' => 'test-example-place',
            'is_active' => true,
        ]);
        DB::table('tour_destinations')->insert([
            'id' => $destinationId,
            'service_type_id' => $serviceId,
            'predefined_location_id' => $locationId,
            'code' => 'example-default-pickup',
            'name' => 'Example pickup',
            'is_published' => true,
        ]);
        DB::table('business_settings')->insert([
            'id' => 'example-tour-default-pickup',
            'type' => 'tour_default_start_destination_id',
            'value' => $destinationId,
        ]);

        $view = app(WebsiteTourController::class)->index(app(CurrencyService::class));
        self::assertSame($destinationId, $view->getData()['defaultTourStartDestinationId']);

        DB::table('predefined_locations')->where('id', $locationId)->update(['is_active' => false]);
        $view = app(WebsiteTourController::class)->index(app(CurrencyService::class));
        self::assertNull($view->getData()['defaultTourStartDestinationId']);
    }

    public function test_tour_faq_page_shows_published_answers_and_noindexes_search_results(): void
    {
        Schema::create('cms_content_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug');
            $table->softDeletes();
        });
        Schema::create('cms_contents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('cms_content_type_id')->nullable();
            $table->string('title');
            $table->string('slug')->nullable();
            $table->text('excerpt')->nullable();
            $table->text('thumbnail')->nullable();
            $table->string('status');
            $table->boolean('is_active');
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->softDeletes();
        });
        Schema::create('navigation_menus', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('parent_id')->nullable();
            $table->string('title');
            $table->text('url')->nullable();
            $table->string('route_name')->nullable();
            $table->json('route_params')->nullable();
            $table->string('target')->nullable();
            $table->string('icon')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('show_in_header')->default(false);
            $table->boolean('show_in_footer')->default(false);
            $table->json('permissions')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('faqs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('faq_category_id')->nullable();
            $table->string('question');
            $table->text('answer');
            $table->string('category')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('faq_categories')->insert([
            'id' => 'd38bf9ad-b72d-4f7b-9658-018f10504b93',
            'name' => 'Tour questions',
            'slug' => 'tours',
            'is_active' => true,
        ]);
        DB::table('faqs')->insert([
            'id' => '2549f915-c53d-46a6-b0ee-f76bcfb91632',
            'faq_category_id' => 'd38bf9ad-b72d-4f7b-9658-018f10504b93',
            'question' => 'How does a sample tour work?',
            'answer' => 'This answer is visible to visitors.',
            'is_active' => true,
        ]);

        foreach (range(2, 11) as $number) {
            DB::table('faqs')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'faq_category_id' => 'd38bf9ad-b72d-4f7b-9658-018f10504b93',
                'question' => "Question {$number}",
                'answer' => "Answer {$number}",
                'sort_order' => $number,
                'is_active' => true,
            ]);
        }

        $firstPage = $this->get(route('tours.faqs'))
            ->assertOk()
            ->assertSee('This answer is visible to visitors.')
            ->assertSee('name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1"', false);
        $firstPageSchema = $this->readJsonLdGraph($firstPage->getContent());
        $firstPageFaq = collect($firstPageSchema)->firstWhere('@type', 'FAQPage');
        self::assertCount(10, $firstPageFaq['mainEntity']);
        self::assertSame('How does a sample tour work?', $firstPageFaq['mainEntity'][0]['name']);

        $secondPageUrl = route('tours.faqs', ['page' => 2]);
        $secondPage = $this->get($secondPageUrl)
            ->assertOk()
            ->assertSee('href="' . $secondPageUrl . '"', false);
        $secondPageSchema = $this->readJsonLdGraph($secondPage->getContent());
        $secondPageFaq = collect($secondPageSchema)->firstWhere('@type', 'FAQPage');
        self::assertCount(1, $secondPageFaq['mainEntity']);
        self::assertSame('Question 11', $secondPageFaq['mainEntity'][0]['name']);

        $this->get(route('tours.faqs', ['search' => 'sample']))
            ->assertOk()
            ->assertSee('This answer is visible to visitors.')
            ->assertSee('name="robots" content="noindex, follow"', false)
            ->assertDontSee('"@type":"FAQPage"', false);
    }

    private function readJsonLdGraph(string $html): array
    {
        self::assertSame(1, preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches));
        $json = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);

        return $json['@graph'] ?? [];
    }

    public function test_tour_planner_uses_neutral_location_copy_and_the_site_timezone_fallback(): void
    {
        $blade = file_get_contents(resource_path('views/tours/index.blade.php'));
        $settings = \Mockery::mock(WebsiteSettingsService::class);
        $settings->shouldReceive('get')
            ->with('site_timezone', config('app.timezone', 'UTC'))
            ->twice()
            ->andReturn('Europe/London');
        app()->instance(WebsiteSettingsService::class, $settings);

        $siteTimezone = new \ReflectionMethod(WebsiteTourController::class, 'siteTimezone');
        $defaultTimezone = $siteTimezone->invoke(null);
        $normalize = new \ReflectionMethod(WebsiteTourController::class, 'normalizeTourDayTimezones');
        $days = $normalize->invoke(null, [['timezone' => '']]);

        self::assertSame('Europe/London', $defaultTimezone);
        self::assertSame($defaultTimezone, $days[0]['timezone']);
        self::assertStringNotContainsString('Sri Lanka', $blade);
        self::assertStringNotContainsString('Colombo', $blade);
        self::assertStringContainsString("get('site_timezone'", file_get_contents(app_path('Http/Controllers/Website/TourController.php')));
    }

    public function test_tour_page_market_name_comes_from_one_configured_published_destination_country(): void
    {
        $serviceTypeId = '7f0844b8-9953-46a0-a640-9be1c0afab15';
        DB::table('service_types')->insert(['id' => $serviceTypeId, 'name' => 'Configured Tour Service']);
        DB::table('predefined_locations')->insert([
            ['id' => '7f0844b8-9953-46a0-a640-9be1c0afab12', 'name' => 'Configured City', 'code' => 'configured-city', 'type' => 'tour', 'country' => 'Exampleland', 'latitude' => 1, 'longitude' => 1],
            ['id' => '7f0844b8-9953-46a0-a640-9be1c0afab13', 'name' => 'Other City', 'code' => 'other-city', 'type' => 'tour', 'country' => 'Otherland', 'latitude' => 2, 'longitude' => 2],
        ]);
        DB::table('tour_destinations')->insert([
            ['id' => '7f0844b8-9953-46a0-a640-9be1c0afab14', 'service_type_id' => $serviceTypeId, 'predefined_location_id' => '7f0844b8-9953-46a0-a640-9be1c0afab12', 'code' => 'configured-city', 'name' => 'Configured City', 'is_published' => true],
            ['id' => '7f0844b8-9953-46a0-a640-9be1c0afab16', 'service_type_id' => $serviceTypeId, 'predefined_location_id' => '7f0844b8-9953-46a0-a640-9be1c0afab13', 'code' => 'other-city', 'name' => 'Other City', 'is_published' => false],
        ]);

        $countryName = new \ReflectionMethod(WebsiteTourController::class, 'tourCountryName');

        self::assertSame('Exampleland', $countryName->invoke(null, $serviceTypeId));
        self::assertNull($countryName->invoke(null, '7f0844b8-9953-46a0-a640-9be1c0afab17'));
        DB::table('tour_destinations')->insert([
            'id' => '7f0844b8-9953-46a0-a640-9be1c0afab18', 'service_type_id' => $serviceTypeId,
            'predefined_location_id' => '7f0844b8-9953-46a0-a640-9be1c0afab13', 'code' => 'otherland-city',
            'name' => 'Otherland City', 'is_published' => true,
        ]);
        self::assertNull($countryName->invoke(null, $serviceTypeId));
    }

    public function test_package_template_allows_activity_access_point_without_parent_stop_and_rejects_unpublished_destinations(): void
    {
        $serviceId = 'c2c58e96-7a3d-4974-81b8-2f6fef280947';
        $locationId = 'fdf67648-c2dd-4622-9a2b-bca6706026f1';
        $destinationId = 'f292f48d-0904-4819-8d57-12e36f7a2fca';
        DB::table('predefined_locations')->insert([
            'id' => $locationId, 'name' => 'Kandy', 'code' => 'template-kandy', 'type' => 'tour',
            'country' => 'Sri Lanka', 'latitude' => 7.29, 'longitude' => 80.63, 'google_place_id' => 'template-google',
        ]);
        DB::table('tour_destinations')->insert([
            'id' => $destinationId, 'service_type_id' => $serviceId, 'predefined_location_id' => $locationId,
            'code' => 'template-kandy', 'name' => 'Kandy', 'is_published' => true,
        ]);

        $controller = new ServicePackageController(app(PricingContextPolicyService::class));
        $validate = new \ReflectionMethod($controller, 'assertTourItineraryTemplate');
        $activityId = 'f985d2b4-0f43-425e-b608-1cd123a887b2';
        DB::table('tour_activities')->insert([
            'id' => $activityId,
            'tour_destination_id' => $destinationId,
            'predefined_location_id' => $locationId,
            'code' => 'garden-gate',
            'name' => 'Garden gate visit',
            'is_published' => true,
        ]);
        $template = ['days' => [[
            'day_number' => 1,
            'timezone' => 'Asia/Colombo',
            'start_destination_id' => $destinationId,
            'end_destination_id' => $destinationId,
            'stops' => [['kind' => 'destination', 'catalogue_id' => $destinationId]],
        ]]];
        $validate->invoke($controller, ServiceType::findOrFail($serviceId), $template);

        $template['days'][0]['stops'] = [['kind' => 'activity', 'catalogue_id' => $activityId]];
        $validate->invoke($controller, ServiceType::findOrFail($serviceId), $template);

        $template['days'][0]['end_destination_id'] = 'e0b17b74-93e2-49cb-aa73-7c1d12bb4a35';
        try {
            $validate->invoke($controller, ServiceType::findOrFail($serviceId), $template);
            self::fail('A package template must not contain an unpublished destination.');
        } catch (\Illuminate\Validation\ValidationException) {
            self::assertTrue(true);
        }
    }

    public function test_publishing_package_template_keeps_immutable_versions(): void
    {
        $packageId = (string) \Illuminate\Support\Str::uuid();
        DB::table('service_packages')->insert([
            'id' => $packageId,
            'service_type_id' => 'c2c58e96-7a3d-4974-81b8-2f6fef280947',
            'name' => 'Versioned tour',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $package = ServicePackage::findOrFail($packageId);
        $publish = new \ReflectionMethod(ServicePackageController::class, 'publishTourTemplateVersion');
        $first = ['days' => [['day_number' => 1, 'label' => 'Old route']]];
        $second = ['days' => [['day_number' => 1, 'label' => 'Updated route']]];
        $publish->invoke(new ServicePackageController(app(PricingContextPolicyService::class)), $package, $first);
        $package->refresh();
        $publish->invoke(new ServicePackageController(app(PricingContextPolicyService::class)), $package, $second);

        self::assertSame(2, $package->fresh()->tour_itinerary_template_version);
        self::assertSame($first, $package->tourTemplateVersions()->where('version', 1)->firstOrFail()->template);
        self::assertSame($second, $package->tourTemplateVersions()->where('version', 2)->firstOrFail()->template);
    }

    public function test_google_mapped_destinations_and_activity_visits_publish_without_ticket_fields(): void
    {
        $controller = new TourCatalogueController;
        $destinationLocation = $controller->storeLocation(Request::create('/tours/locations', 'POST', [
            'name' => 'Kandy', 'code' => 'tour-kandy', 'google_place_id' => 'google-kandy',
            'address' => 'Kandy, Sri Lanka', 'city' => 'Kandy', 'country' => 'Sri Lanka',
            'latitude' => 7.2906, 'longitude' => 80.6337,
        ]))->getData(true)['data'];
        $activityLocation = $controller->storeLocation(Request::create('/tours/locations', 'POST', [
            'name' => 'Botanical Garden Entrance', 'code' => 'tour-garden-gate', 'google_place_id' => 'google-garden-gate',
            'address' => 'Peradeniya, Sri Lanka', 'city' => 'Peradeniya', 'country' => 'Sri Lanka',
            'latitude' => 7.2734, 'longitude' => 80.5966,
        ]))->getData(true)['data'];
        self::assertSame('google-kandy', $destinationLocation['google_place_id']);
        self::assertNull($destinationLocation['address']);
        self::assertEquals(0, $destinationLocation['latitude']);
        self::assertTrue((bool) $destinationLocation['is_active']);
        $destination = $controller->storeDestination(Request::create('/tours/destinations', 'POST', [
            'predefined_location_id' => $destinationLocation['id'],
            'code' => 'kandy', 'name' => 'Kandy', 'timezone' => 'Asia/Colombo', 'is_published' => true,
        ]))->getData(true)['data'];
        $activity = $controller->storeActivity(Request::create('/tours/activities', 'POST', [
            'tour_destination_id' => $destination['id'],
            'predefined_location_id' => $activityLocation['id'],
            'code' => 'garden-visit', 'name' => 'Visit the garden',
            'description' => 'A planned stop; arrange entry separately.',
            'visit_duration_minutes' => 90, 'opens_at' => '08:00', 'closes_at' => '17:00',
            'is_published' => true,
        ]))->getData(true)['data'];

        $catalogue = $controller->published(Request::create('/public/tours/catalogue', 'GET'))->getData(true);

        self::assertSame($destination['id'], $catalogue['data']['destinations'][0]['id']);
        self::assertSame(90, $catalogue['data']['destinations'][0]['activities'][0]['visit_duration_minutes']);
        self::assertArrayNotHasKey('google_place_id', $catalogue['data']['destinations'][0]['activities'][0]['location']);
        self::assertNull($catalogue['data']['destinations'][0]['activities'][0]['location']['latitude']);
        self::assertNull($catalogue['data']['destinations'][0]['activities'][0]['location']['longitude']);
        self::assertStringContainsString('Tickets, entry fees and activity reservations are not included', $catalogue['activity_visit_note']);
        self::assertArrayNotHasKey('ticket_price', $activity);
    }

    public function test_ai_suggestion_routes_activities_to_their_access_points_across_days_and_uses_published_ids(): void
    {
        $controller = new TourCatalogueController;
        $location = $controller->storeLocation(Request::create('/tours/locations', 'POST', [
            'name' => 'Kandy', 'code' => 'ai-kandy', 'google_place_id' => 'google-ai-kandy',
            'country' => 'Sri Lanka', 'latitude' => 7.29, 'longitude' => 80.63,
        ]))->getData(true)['data'];
        $destination = $controller->storeDestination(Request::create('/tours/destinations', 'POST', [
            'predefined_location_id' => $location['id'], 'code' => 'ai-kandy', 'name' => 'Kandy',
            'timezone' => 'Asia/Colombo', 'is_published' => true,
        ]))->getData(true)['data'];
        $activity = $controller->storeActivity(Request::create('/tours/activities', 'POST', [
            'tour_destination_id' => $destination['id'],
            'predefined_location_id' => $location['id'],
            'code' => 'ai-garden', 'name' => 'Garden visit', 'visit_duration_minutes' => 60,
            'is_published' => true,
        ]))->getData(true)['data'];
        $secondActivity = $controller->storeActivity(Request::create('/tours/activities', 'POST', [
            'tour_destination_id' => $destination['id'],
            'predefined_location_id' => $location['id'],
            'code' => 'ai-lake-visit', 'name' => 'Lake visit', 'visit_duration_minutes' => 45,
            'is_published' => true,
        ]))->getData(true)['data'];
        $published = \App\Models\Tours\TourDestination::query()->with([
            'activities' => fn($query) => $query->where('is_published', true),
        ])->where('is_published', true)->get();
        $sanitize = new \ReflectionMethod(TourCatalogueController::class, 'validatedAiSuggestionDays');
        $suggestion = $sanitize->invoke($controller, [[
            'day_number' => 1,
            'stops' => [['kind' => 'activity', 'catalogue_id' => $activity['id']]],
        ]], 1, $published);

        self::assertSame([
            ['kind' => 'activity', 'catalogue_id' => $activity['id']],
        ], $suggestion[0]['stops']);
        $withoutEndpointRevisits = $sanitize->invoke($controller, [[
            'day_number' => 1,
            'stops' => [
                ['kind' => 'destination', 'catalogue_id' => $destination['id']],
                ['kind' => 'activity', 'catalogue_id' => $activity['id']],
            ],
        ]], 1, $published, $destination['id'], [$destination['id']]);
        self::assertSame([['kind' => 'activity', 'catalogue_id' => $activity['id']]], $withoutEndpointRevisits[0]['stops']);
        $spreadAcrossDays = $sanitize->invoke($controller, [
            ['day_number' => 1, 'stops' => [['kind' => 'activity', 'catalogue_id' => $activity['id']]]],
            ['day_number' => 2, 'stops' => [['kind' => 'activity', 'catalogue_id' => $secondActivity['id']]]],
        ], 2, $published);
        self::assertSame($secondActivity['id'], $spreadAcrossDays[1]['stops'][0]['catalogue_id']);
        try {
            $sanitize->invoke($controller, [['day_number' => 1, 'stops' => [['kind' => 'destination', 'catalogue_id' => (string) \Illuminate\Support\Str::uuid()]]]], 1, $published);
            self::fail('AI output must not introduce an unpublished or unknown location.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('published catalogue', $exception->getMessage());
        }
    }

    public function test_public_ai_suggestion_uses_only_the_published_tour_catalogue(): void
    {
        $turnstile = \Mockery::mock(TurnstileVerification::class);
        $turnstile->shouldReceive('accepts')->once()->andReturn(true);
        app()->instance(TurnstileVerification::class, $turnstile);

        $controller = new TourCatalogueController;
        $location = $controller->storeLocation(Request::create('/tours/locations', 'POST', [
            'name' => 'Kandy', 'code' => 'ai-flow-kandy', 'google_place_id' => 'google-ai-flow-kandy',
            'country' => 'Sri Lanka', 'latitude' => 7.29, 'longitude' => 80.63,
        ]))->getData(true)['data'];
        $destination = $controller->storeDestination(Request::create('/tours/destinations', 'POST', [
            'predefined_location_id' => $location['id'], 'code' => 'ai-flow-kandy', 'name' => 'Kandy',
            'timezone' => 'Asia/Colombo', 'is_published' => true,
        ]))->getData(true)['data'];
        $activity = $controller->storeActivity(Request::create('/tours/activities', 'POST', [
            'tour_destination_id' => $destination['id'], 'predefined_location_id' => $location['id'],
            'code' => 'ai-flow-garden', 'name' => 'Garden visit', 'visit_duration_minutes' => 60,
            'is_published' => true, 'is_selectable' => true,
        ]))->getData(true)['data'];

        $settings = \Mockery::mock(WebsiteSettingsService::class);
        $settings->shouldReceive('get')->with('tour_ai_itinerary_enabled', true)->andReturn(true);
        $settings->shouldReceive('get')->with('tour_round_trip_default', true)->andReturn(true);
        $settings->shouldReceive('get')->with('site_timezone', config('app.timezone', 'UTC'))->andReturn('Europe/London');
        $settings->shouldReceive('getTourService')->with(true)->andReturn(ServiceType::findOrFail('c2c58e96-7a3d-4974-81b8-2f6fef280947'));
        app()->instance(WebsiteSettingsService::class, $settings);
        $requestedDate = today()->addDays(2)->toDateString();
        $suggestedDate = today()->addDays(10)->toDateString();
        $ai = \Mockery::mock(AIContentService::class);
        $ai->shouldReceive('suggestTourItinerary')->once()->with(
            \Mockery::on(fn(array $trip): bool => $trip['duration_days'] === 1
                && $trip['start_date'] === $requestedDate
                && $trip['interests'] === 'gardens'
                && $trip['request'] === ''
                && $trip['start_time'] === '09:00'
                && $trip['timezone'] === 'Europe/London'
                && $trip['today'] === today('Europe/London')->toDateString()
                && $trip['round_trip'] === true),
            \Mockery::on(fn(array $catalogue): bool => count($catalogue) === 1 && $catalogue[0]['id'] === $destination['id'] && !array_key_exists('latitude', $catalogue[0]))
        )->andReturn([
            'duration_days' => 2,
            'start_date' => $suggestedDate,
            'start_destination_id' => $destination['id'],
            'start_time' => '08:30', 'adults' => 2, 'children' => 1, 'luggage' => 2,
            'round_trip' => true,
            'overnight_destination_ids' => [$destination['id'], $destination['id']],
            'days' => [
                ['day_number' => 1, 'stops' => [['kind' => 'activity', 'catalogue_id' => $activity['id']]]],
                ['day_number' => 2, 'stops' => [['kind' => 'destination', 'catalogue_id' => $destination['id']]]],
            ],
        ]);
        $request = Request::create('/api/public/tours/suggestions', 'POST', [
            'duration_days' => 1, 'start_date' => $requestedDate, 'interests' => 'gardens',
        ]);
        $result = $controller->suggestPublicItinerary($request, $ai)->getData(true);

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame([
            ['kind' => 'activity', 'catalogue_id' => $activity['id']],
        ], $result['data']['days'][0]['stops']);
        self::assertSame(2, $result['data']['duration_days']);
        self::assertSame($suggestedDate, $result['data']['start_date']);
        self::assertCount(2, $result['data']['days']);
        self::assertSame([$destination['id'], $destination['id']], $result['data']['overnight_destination_ids']);
        self::assertStringContainsString('do not confirm availability', $result['data']['notice']);
    }

    public function test_route_preview_enforces_the_admin_tour_return_setting(): void
    {
        $settings = \Mockery::mock(WebsiteSettingsService::class);
        $settings->shouldReceive('getTourService')->with(true)->andReturn(ServiceType::findOrFail('c2c58e96-7a3d-4974-81b8-2f6fef280947'));
        $settings->shouldReceive('get')->with('tour_round_trip_default', true)->andReturn(true);
        app()->instance(WebsiteSettingsService::class, $settings);

        $request = Request::create('/api/public/tours/route-preview', 'POST', [
            'vehicle_class_id' => 'ad150b30-e73c-43c8-8b46-884c5297caf9',
            'start_date' => today()->addDays(2)->toDateString(),
            'duration_days' => 1,
            'adult_count' => 2, 'child_count' => 0, 'luggage_count' => 0,
            'days' => [[
                'day_number' => 1,
                'start_destination_id' => '11111111-1111-4111-8111-111111111111',
                'end_destination_id' => '22222222-2222-4222-8222-222222222222',
                'start_time' => '09:00', 'stops' => [],
            ]],
        ]);

        try {
            (new TourCatalogueController)->previewRoute(
                $request,
                $this->createMock(TourRoutePlanner::class),
                $this->createMock(\App\Services\Tours\TourItineraryQuoteService::class)
            );
            self::fail('The admin return setting must reject a different final destination.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            self::assertSame(422, $exception->getStatusCode());
        }
    }

    public function test_public_route_preview_accepts_global_custom_start_and_end_locations(): void
    {
        $serviceId = 'c2c58e96-7a3d-4974-81b8-2f6fef280947';
        $classId = 'ad150b30-e73c-43c8-8b46-884c5297caf9';
        DB::table('vehicle_classes')->insert(['id' => $classId, 'name' => 'Standard car']);
        DB::table('service_vehicle_class_settings')->insert([
            'id' => 'a3f22d30-1d56-4d65-8805-5d30c59b3287',
            'service_type_id' => $serviceId,
            'vehicle_class_id' => $classId,
            'max_passengers' => 3,
            'max_luggage' => 2,
        ]);

        $settings = \Mockery::mock(WebsiteSettingsService::class);
        $settings->shouldReceive('getTourService')->with(true)->andReturnUsing(
            fn () => ServiceType::findOrFail($serviceId)
        );
        $settings->shouldReceive('get')->with('tour_round_trip_default', true)->andReturn(false);
        app()->instance(WebsiteSettingsService::class, $settings);

        $planner = \Mockery::mock(TourRoutePlanner::class);
        $planner->shouldReceive('measureDays')->once()->with(\Mockery::on(
            fn (array $days): bool => ($days[0]['start']['name'] ?? null) === 'London pickup'
                && ($days[0]['start']['latitude'] ?? null) === 51.5072
                && ($days[0]['start']['longitude'] ?? null) === -0.1276
                && ($days[0]['end']['name'] ?? null) === 'Paris drop-off'
                && ($days[0]['end']['latitude'] ?? null) === 48.8566
                && ($days[0]['end']['longitude'] ?? null) === 2.3522
        ))->andReturn(['status' => 'unavailable']);

        $response = (new TourCatalogueController)->previewRoute(Request::create('/api/public/tours/route-preview', 'POST', [
            'vehicle_class_id' => $classId,
            'start_date' => today()->addDays(2)->toDateString(),
            'duration_days' => 1,
            'adult_count' => 1,
            'child_count' => 0,
            'luggage_count' => 0,
            'days' => [[
                'day_number' => 1,
                'start_location' => ['name' => 'London pickup', 'latitude' => 51.5072, 'longitude' => -0.1276],
                'end_location' => ['name' => 'Paris drop-off', 'latitude' => 48.8566, 'longitude' => 2.3522],
                'start_time' => '09:00',
                'stops' => [],
            ]],
        ]), $planner, $this->createMock(\App\Services\Tours\TourItineraryQuoteService::class));

        self::assertSame('unavailable', $response->getData(true)['data']['status']);

        $websiteCheckoutSource = file_get_contents(app_path('Http/Controllers/Website/TourController.php'));
        self::assertStringContainsString("'start_location' => \$day['start_location'] ?? null", $websiteCheckoutSource);
        self::assertStringContainsString("'end_location' => \$day['end_location'] ?? null", $websiteCheckoutSource);
    }

    public function test_public_tour_checkout_draft_accepts_custom_start_and_end_locations(): void
    {
        $settings = \Mockery::mock(WebsiteSettingsService::class);
        $settings->shouldReceive('getBookingSettings')->once()->andReturn(['guest_booking_enabled' => false]);
        app()->instance(WebsiteSettingsService::class, $settings);

        $currency = \Mockery::mock(CurrencyService::class);
        $currency->shouldReceive('getBookingBaseCurrency')->once()->andReturn('LKR');

        $request = Request::create('/tours/drafts', 'POST', [
            'first_name' => 'Test',
            'email' => 'tour@example.test',
            'phone' => '+447700900123',
            'vehicle_class_id' => 'ad150b30-e73c-43c8-8b46-884c5297caf9',
            'start_date' => today()->addDays(2)->toDateString(),
            'duration_days' => 1,
            'adult_count' => 1,
            'child_count' => 0,
            'luggage_count' => 0,
            'days' => [[
                'day_number' => 1,
                'timezone' => 'Europe/London',
                'start_location' => ['name' => 'London pickup', 'latitude' => 51.5072, 'longitude' => -0.1276],
                'end_location' => ['name' => 'Paris drop-off', 'latitude' => 48.8566, 'longitude' => 2.3522],
                'stops' => [],
            ]],
        ]);
        $request->setLaravelSession(app('session')->driver());

        try {
            (new WebsiteTourController)->storeDraft($request, \Mockery::mock(CustomerService::class), $currency);
            self::fail('The request should stop after validation because guest booking is disabled.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode(), 'The valid custom-location payload should pass validation before access is denied.');
        }
    }

    public function test_tour_destination_cannot_use_an_unmapped_existing_location(): void
    {
        $location = PredefinedLocation::create([
            'name' => 'Unmapped', 'code' => 'unmapped', 'type' => 'general',
            'latitude' => 7.1, 'longitude' => 80.1, 'country' => 'Sri Lanka',
        ]);

        $this->expectException(ValidationException::class);
        (new TourCatalogueController)->storeDestination(Request::create('/tours/destinations', 'POST', [
            'predefined_location_id' => $location->id,
            'code' => 'unmapped', 'name' => 'Unmapped', 'timezone' => 'Asia/Colombo',
        ]));
    }

    public function test_route_suggestion_uses_published_place_ids_and_keeps_activity_visit(): void
    {
        $controller = new TourCatalogueController;
        $destinationLocation = $controller->storeLocation(Request::create('/tours/locations', 'POST', [
            'name' => 'Kandy', 'code' => 'route-kandy', 'google_place_id' => 'google-route-kandy',
            'country' => 'Sri Lanka', 'latitude' => 7.29, 'longitude' => 80.63,
        ]))->getData(true)['data'];
        $activityLocation = $controller->storeLocation(Request::create('/tours/locations', 'POST', [
            'name' => 'Garden gate', 'code' => 'route-gate', 'google_place_id' => 'google-route-gate',
            'country' => 'Sri Lanka', 'latitude' => 7.27, 'longitude' => 80.59,
        ]))->getData(true)['data'];
        $destination = $controller->storeDestination(Request::create('/tours/destinations', 'POST', [
            'predefined_location_id' => $destinationLocation['id'],
            'code' => 'route-kandy', 'name' => 'Kandy', 'timezone' => 'Asia/Colombo', 'is_published' => true,
        ]))->getData(true)['data'];
        $activity = $controller->storeActivity(Request::create('/tours/activities', 'POST', [
            'tour_destination_id' => $destination['id'], 'predefined_location_id' => $activityLocation['id'],
            'code' => 'route-garden', 'name' => 'Garden visit', 'visit_duration_minutes' => 75,
            'is_published' => true, 'is_selectable' => true,
        ]))->getData(true)['data'];

        $classId = 'ad150b30-e73c-43c8-8b46-884c5297caf9';
        DB::table('service_vehicle_class_settings')->insert([
            'id' => '4b94ea37-3a86-4387-9002-c097032194ee',
            'service_type_id' => 'c2c58e96-7a3d-4974-81b8-2f6fef280947',
            'vehicle_class_id' => $classId,
            'max_passengers' => 3,
            'max_luggage' => 2,
        ]);
        $planner = $this->createMock(TourRoutePlanner::class);
        $planner->expects(self::once())->method('suggest')->with(self::callback(function (array $stops) use ($destination, $activity): bool {
            self::assertSame([$destination['id'], $activity['id']], array_column($stops, 'catalogue_id'));
            self::assertSame(['google-route-kandy', 'google-route-gate'], array_column($stops, 'place_id'));
            self::assertArrayNotHasKey('latitude', $stops[0]);
            self::assertSame([0, 75], array_column($stops, 'visit_minutes'));

            return true;
        }))->willReturn([
            'status' => 'ready',
            'original' => ['distance_km' => 22.0],
            'suggested' => ['distance_km' => 10.0],
        ]);
        $pricing = $this->createMock(BookingFlowService::class);
        $pricing->expects(self::exactly(2))->method('calculateDynamicPricing')
            ->with(self::callback(fn (array $params): bool => $params['vehicle_class_id'] === $classId
                && $params['service_type_id'] === 'c2c58e96-7a3d-4974-81b8-2f6fef280947'
                && $params['pricing_context'] === 'public'))
            ->willReturnOnConsecutiveCalls(
                ['total_amount' => 50000, 'calculation_metadata' => ['definition_used' => 'tours-definition']],
                ['total_amount' => 45000, 'calculation_metadata' => ['definition_used' => 'tours-definition']]
            );

        $currency = $this->createMock(CurrencyService::class);
        $currency->method('getBookingBaseCurrency')->willReturn('LKR');
        $currency->method('convertPricingStructure')->willReturnArgument(0);
        $response = $controller->suggestRoute(Request::create('/public/tours/route-suggestion', 'POST', [
            'vehicle_class_id' => $classId,
            'from_date' => '2026-12-01',
            'duration_days' => 2,
            'adult_count' => 2,
            'child_count' => 0,
            'luggage_count' => 2,
            'stops' => [
                ['visit_id' => 'day-1-destination', 'kind' => 'destination', 'catalogue_id' => $destination['id'], 'latitude' => 0, 'longitude' => 0],
                ['visit_id' => 'day-1-garden', 'kind' => 'activity', 'catalogue_id' => $activity['id'], 'latitude' => 0, 'longitude' => 0],
            ],
        ]), $planner, $pricing, $currency)->getData(true);

        self::assertSame('ready', $response['data']['status']);
        self::assertEquals(-5000, $response['data']['price_difference']);
        self::assertSame('priced', $response['data']['suggested']['quote']['status']);
    }

    public function test_shared_pricing_input_builder_forwards_the_purchased_class(): void
    {
        $settings = $this->createMock(WebsiteSettingsService::class);
        $settings->method('getBookingSettings')->willReturn([]);
        app()->instance(WebsiteSettingsService::class, $settings);
        $service = (new \ReflectionClass(BookingFlowService::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(BookingFlowService::class, 'prepareCalculationInputs');
        $method->setAccessible(true);

        $inputs = $method->invoke($service, ['vehicle_class_id' => 'ad150b30-e73c-43c8-8b46-884c5297caf9']);

        self::assertSame('ad150b30-e73c-43c8-8b46-884c5297caf9', $inputs['vehicle_class_id']);
        self::assertArrayNotHasKey('vehicle_group_id', $inputs);
    }

    public function test_catalogue_migration_refuses_to_drop_published_data(): void
    {
        DB::table('predefined_locations')->insert([
            'id' => 'b0b8d301-999c-4f2f-a31d-8ea4d40069ad', 'name' => 'Kandy', 'code' => 'migration-test',
            'type' => 'tour', 'country' => 'Sri Lanka', 'latitude' => 7.2906, 'longitude' => 80.6337,
            'google_place_id' => 'google-kandy', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tour_destinations')->insert([
            'id' => 'bacbb5fd-c13e-4bc3-9022-5e94fe6f324b',
            'service_type_id' => 'c2c58e96-7a3d-4974-81b8-2f6fef280947',
            'predefined_location_id' => 'b0b8d301-999c-4f2f-a31d-8ea4d40069ad',
            'code' => 'migration-test', 'name' => 'Kandy', 'timezone' => 'Asia/Colombo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->migration()->down();
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_11_02_000003_create_tour_catalogue.php');
    }
}
