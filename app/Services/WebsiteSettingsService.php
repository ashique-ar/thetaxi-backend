<?php

namespace App\Services;

use App\Models\BusinessSetting;
use App\Models\Service\ServiceType;
use App\Models\Tours\TourDestination;
use App\Models\Website\WebsiteSetting;
use App\Support\InstallationCacheKey;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Validator;

class WebsiteSettingsService
{
    private const CACHE_PREFIX = 'website_settings_';

    private const CACHE_NULL_SENTINEL = '__website_settings_null__';

    private const CACHE_DURATION = 3600; // 1 hour

    private const REQUEST_CACHE_ATTRIBUTE = 'website_settings_service_values';

    private const DEFAULT_BRAND_NAME = 'Company';

    private const DEFAULT_TAGLINE = 'Your Trusted Transport Partner';

    private const BUSINESS_OWNED_KEYS = [
        'site_name',
        'site_tagline',
        'company_name',
        'company_logo_path',
        'company_email',
        'company_phone',
        'company_whatsapp',
        'company_address',
        'business_address_street',
        'business_address_locality',
        'business_address_region',
        'business_address_postal_code',
        'business_address_country',
        'company_website',
        'business_support_24_7',
        'business_support_offline_text',
        'business_opening_hours',
        'content_generation_url',
        'site_timezone',
        'default_currency',
        'default_country_code',
        'portal_title',
        'portal_logo',
        'brand_color_primary',
        'brand_color_primary_light',
        'brand_color_primary_dark',
        'brand_color_secondary',
        'brand_color_secondary_light',
        'brand_color_secondary_dark',
        'brand_color_accent',
        'brand_color_accent_light',
        'brand_color_accent_dark',
        'portal_theme',
        'portal_scheme',
        'portal_sidebar_appearance',
        'portal_sidebar_style',
        'booking_base_currency',
        'booking_approvals_enabled',
        'booking_approval_steps',
        'approval_manual_discount_enabled',
        'approval_pricing_override_enabled',
        'approval_custom_addon_enabled',
        'approval_concurrent_assignment_enabled',
        'approval_service_rule_enabled',
        'approval_corporate_booking_enabled',
        'approval_credit_limit_enabled',
        'approval_allocation_exception_enabled',
        'approval_resource_swap_enabled',
        'booking_advance_hours',
        'booking_confirmation_cc_creator',
        'booking_create_default_send_sms',
        'booking_create_default_send_email',
        'customer_portal_booking_advance_hours',
        'corporate_portal_booking_advance_hours',
        'booking_max_days',
        'cancellation_allowed',
        'cancellation_hours',
        'auto_dispatch_enabled',
        'include_garage_distance_in_pricing',
        'pricing_holiday_dates',
        'pricing_recurring_holidays',
        'late_return_grace_hours',
        'late_return_grace_minutes',
        'late_return_fee_per_hour',
        'late_return_fee_per_minute',
        'feature_corporate_management_enabled',
        'feature_hr_management_enabled',
        'feature_hr_attendance_ingestion_enabled',
        'feature_sales_management_enabled',
        'feature_respond_io_enabled',
        'feature_3cx_enabled',
        'feature_driver_management_enabled',
        'tours_enabled',
        'tour_service_type_id',
        'hotel_transfers_enabled',
        'hotel_transfer_service_type_id',
        'tour_default_start_destination_id',
        'driver_form_public_enabled',
        'internal_pricing_mode',
        'driver_mobile_latest_version',
        'driver_mobile_mandatory_update',
        'driver_mobile_update_message',
        'driver_mobile_app_enabled',
        'driver_mobile_android_package_id',
        'driver_mobile_android_latest_build',
        'driver_mobile_android_minimum_build',
        'driver_mobile_android_update_url',
        'driver_mobile_ios_latest_build',
        'driver_mobile_ios_minimum_build',
        'driver_mobile_ios_update_url',
        'driver_mobile_release_commit_sha',
        'driver_mobile_play_track',
        'driver_mobile_rollout_percentage',
        'driver_mobile_release_date',
        'driver_mobile_published_releases',
        'driver_mobile_release_notes',
        'driver_mobile_mandatory_release_validated',
        'ssl_force',
        'security_headers_enabled',
        'content_security_policy',
        'content_security_policy_report_only',
        'rate_limiting_enabled',
        'rate_limit_per_minute',
        'maintenance_mode',
        'maintenance_message',
        'mail_from_name',
        'mail_from_address',
        'booking_confirmation_enabled',
        'booking_reminder_enabled',
        'email_copy_recipient',
        'contact_form_notification',
        'email_footer_text',
        'email_header_subtitle',
    ];

    private const CATEGORY_METHODS = [
        'general' => 'getGeneralSettings',
        'homepage' => 'getHomepageSettings',
        'header' => 'getHeaderSettings',
        'footer' => 'getFooterSettings',
        'about' => 'getAboutPageSettings',
        'faq' => 'getFaqPageSettings',
        'corporate' => 'getCorporateSettings',
        'pointToPoint' => 'getPointToPointSettings',
        'point-to-point' => 'getPointToPointSettings',
        'seo' => 'getSeoSettings',
        'social_media' => 'getSocialMediaSettings',
        'social-media' => 'getSocialMediaSettings',
        'contact' => 'getContactPageSettings',
        'payment' => 'getPaymentSettings',
        'booking' => 'getBookingSettings',
        'pricing' => 'getPricingSettings',
        'numbering' => 'getNumberingSettings',
        'driverMobile' => 'getDriverMobileSettings',
        'driver-mobile' => 'getDriverMobileSettings',
        'security' => 'getSecuritySettings',
        'email' => 'getEmailSettings',
        'sms' => 'getSmsSettings',
        'appearance' => 'getAppearanceSettings',
        'branding' => 'getBrandingSettings',
    ];

    /**
     * Get a setting value with caching
     */
    public function get(string $type, $default = null)
    {
        if ($this->hasRequestValue($type)) {
            $cached = $this->requestValue($type);
            if ($cached !== null || $default === null) {
                return $cached;
            }
        }

        if ($type === 'feature_hr_attendance_ingestion_enabled') {
            // Legacy business_settings values predate the separate activation permission.
            return $this->rememberRequestValue($type, WebsiteSetting::getValue($type, false));
        }

        if (in_array($type, BusinessSetting::INSTALLATION_WIDE_WEBSITE_KEYS, true)) {
            $websiteValue = WebsiteSetting::getValue($type);
            if ($websiteValue !== null) {
                return $this->rememberRequestValue($type, $websiteValue);
            }
        }

        if (in_array($type, self::BUSINESS_OWNED_KEYS, true)) {
            $businessSetting = BusinessSetting::query()->where('type', $type)->first();
            if ($businessSetting) {
                return $this->rememberRequestValue($type, $businessSetting->value);
            }
        }

        $cacheKey = InstallationCacheKey::make(self::CACHE_PREFIX.'global_'.$type);

        $value = Cache::remember($cacheKey, self::CACHE_DURATION, function () use ($type, $default) {
            $fetched = WebsiteSetting::getValue($type, $default);

            return $fetched === null ? self::CACHE_NULL_SENTINEL : $fetched;
        });

        if ($value === self::CACHE_NULL_SENTINEL) {
            $value = $default;
        }

        return $this->rememberRequestValue($type, $value);
    }

    /**
     * Set a setting value and clear cache
     */
    public function set(string $type, $value): void
    {
        WebsiteSetting::setValue($type, $value);
        $this->clearCache($type);
    }

    /**
     * Persist an installation-wide setting for CLI/queue consumers.
     */
    public function setGlobal(string $type, $value): void
    {
        WebsiteSetting::setValue($type, $value);
        $this->clearCache($type);
    }

    /**
     * Get multiple settings with caching
     */
    public function getMultiple(array $types): array
    {
        $result = [];
        $remainingTypes = [];

        foreach ($types as $type) {
            if ($this->hasRequestValue($type)) {
                $result[$type] = $this->requestValue($type);
            } else {
                $remainingTypes[] = $type;
            }
        }

        if ($remainingTypes === []) {
            return $result;
        }

        $uncachedTypes = [];
        $cacheKeysByType = [];

        foreach ($remainingTypes as $type) {
            $cacheKeysByType[$type] = InstallationCacheKey::make(self::CACHE_PREFIX.'global_'.$type);
        }

        $cachedValues = Cache::many(array_values($cacheKeysByType));

        foreach ($cacheKeysByType as $type => $cacheKey) {
            if ($type === 'feature_hr_attendance_ingestion_enabled') {
                $result[$type] = WebsiteSetting::getValue($type, false);

                continue;
            }
            $cachedValue = $cachedValues[$cacheKey] ?? null;

            if ($cachedValue === self::CACHE_NULL_SENTINEL) {
                $result[$type] = null;
            } elseif ($cachedValue !== null) {
                $result[$type] = $cachedValue;
            } else {
                $uncachedTypes[] = $type;
            }
        }

        // Fetch uncached values from database
        if (! empty($uncachedTypes)) {
            $uncachedValues = WebsiteSetting::getValues($uncachedTypes);
            $valuesToCache = [];

            foreach ($uncachedValues as $type => $value) {
                $cacheKey = $cacheKeysByType[$type];
                $valuesToCache[$cacheKey] = $value === null ? self::CACHE_NULL_SENTINEL : $value;
                $result[$type] = $value;
            }

            if (DB::transactionLevel() === 0) {
                // Database-backed cache stores acquire a row/index lock per key.
                // Different callers can request overlapping setting subsets in a
                // different order, which can deadlock PostgreSQL. A single stable
                // key order makes every concurrent writer acquire locks alike.
                ksort($valuesToCache, SORT_STRING);
                try {
                    retry(3, fn () => Cache::putMany($valuesToCache, self::CACHE_DURATION), 50);
                } catch (QueryException $e) {
                    // Cache population is optional. Outside a transaction it is
                    // safe to continue with the values already read from source.
                    Log::warning('Website settings cache population failed', [
                        'sql_state' => $e->errorInfo[0] ?? null,
                        'setting_count' => count($valuesToCache),
                    ]);
                }
            }
        }

        $businessTypes = array_values(array_intersect($remainingTypes, self::BUSINESS_OWNED_KEYS));
        $businessValues = $businessTypes === []
            ? []
            : BusinessSetting::query()
                ->whereIn('type', $businessTypes)
                ->pluck('value', 'type')
                ->all();

        foreach ($businessValues as $type => $value) {
            if ($type === 'feature_hr_attendance_ingestion_enabled') {
                continue;
            }
            if (in_array($type, BusinessSetting::INSTALLATION_WIDE_WEBSITE_KEYS, true)
                && ($result[$type] ?? null) !== null) {
                continue;
            }
            $result[$type] = $value;
        }

        foreach ($result as $type => $value) {
            $this->rememberRequestValue($type, $value);
        }

        return $result;
    }

    /**
     * Get all homepage-related settings
     */
    public function getHomepageSettings(): array
    {
        $types = [
            // Banner Section - Media & Text
            'banner_heading',
            'banner_subheading',
            'banner_award_text',
            'banner_video',
            'banner_image',
            'hero_slides',
            'hero_display_mode',
            'hero_display_modes',
            'hero_display_styles',
            'hero_booking_note',
            'homepage_vehicle_sections',
            'homepage_vehicle_section_styles',
            'homepage_cms_sections',
            'homepage_section_order',
            'theme_02_slider_images',
            'banner_background',
            'homepage_breadcrumb_image',
            'search_hero_image',

            // Partner Section
            'partner_section_title',
            'partner_logo_1',

            // Featured Vehicles
            'featured_vehicles_title',
            'featured_vehicles_description',
            'featured_vehicles_button_text',
            'vehicles_view_all_text',
            'services_view_all_text',
            'destinations_view_all_text',
            'packages_view_all_text',
            'blog_view_all_text',
            'features_section_title',

            // Feature Section - Text, Icons & Vectors
            'feature_1_title',
            'feature_1_description',
            'feature_1_icon',
            'feature_2_title',
            'feature_2_description',
            'feature_2_icon',
            'feature_3_title',
            'feature_3_description',
            'feature_3_icon',
            'feature_cta_text',
            'feature_cta_link',
            'feature_cta_description',
            'feature_card_vector',
            'feature_section_vector1',
            'feature_section_vector2',

            // About section settings (homepage)
            'about_section_heading',
            'about_section_title',
            'about_section_description',
            'about_section_image',
            'about_feature_1',
            'about_feature_2',
            'about_feature_3',
            'about_years_experience',
            'about_years_label',
            'about_customers_count',
            'about_customers_label',
            'about_button_text',
            'about_tours_completed',
            'about_tours_label',
            'about_image_1',
            'about_image_2',
            'about_image_3',
            'counter_people_img_1',
            'counter_people_img_2',
            'counter_people_img_3',
            'counter_people_img_4',

            // Offer section settings
            'offer_section_description',
            'promotional_section_description',
            'offer_slider_img_1',
            'offer_slider_img_2',
            'offer_slider_link_1',
            'offer_slider_link_2',

            // Why Section - Text & Icons
            'why_section_title',
            'why_section_description',
            'why_media_type',
            'why_banner_badge',
            'why_banner_heading',
            'why_banner_cta_primary_text',
            'why_banner_cta_primary_link',
            'why_banner_cta_secondary_text',
            'why_banner_cta_secondary_link',
            'why_feature_1',
            'why_feature_description_1',
            'why_feature_2',
            'why_feature_description_2',
            'why_feature_3',
            'why_feature_description_3',
            'why_feature_4',
            'why_feature_description_4',
            'why_feature_icon_1',
            'why_feature_icon_2',
            'why_feature_icon_3',
            'why_feature_icon_4',
            'why_help_text',
            'why_help_cta_text',
            'why_help_cta_link',
            'review_provider',
            'review_provider_name',
            'review_provider_url',
            'review_provider_logo',
            'review_rating',
            'why_video_heading',
            'why_video_url',
            'why_video_image',

            // Ratings & Reviews
            'tripadvisor_logo',
            'tripadvisor_stars',
            'tripadvisor_review',

            // Testimonials Section - Images & Vectors
            'testimonials_section_title',
            'testimonials_section_description',
            'testimonials_section_image',
            'testimonial_vector',
            'testimonial_author_img_1',
            'testimonial_author_img_2',
            'testimonial_author_img_3',
            'testimonial_author_img_4',
            'testimonial_author_img_5',

            // Destinations Section
            'destinations_section_title',
            'destinations_section_description',
            'fallback_destination_image',

            // Packages/Things to Do Section
            'packages_section_title',
            'packages_section_description',
            'features_section_image',
            'fallback_package_image',

            // Blog Section
            'blog_section_title',
            'blog_section_description',
            'destination_section_vector',
            'blog_section_vector',
            'blog_img_1',
            'blog_img_2',
            'blog_img_3',

            // Inspirations Section
            'inspirations_section_title',
            'inspirations_section_description',

            // FAQ section
            'faq_section_title',
            'faq_section_description',
            'faq_section_vector',

            // Counter labels
            'counter_travel_experience_label',
            'counter_happy_traveler_label',

            // Custom travel section
            'custom_travel_heading',
            'custom_tours_label',
            'tour_guide_label',

            // Commitment section
            'commitment_description',

            // Travel inspirations
            'travel_story_1_description',
            'travel_story_2_description',
            'travel_story_3_title',

            // Partner/Sponsor Logos
            'partner_logo_2',
            'partner_logo_3',
            'partner_logo_4',
            'partner_logo_5',
            'partner_logo_6',
            'partner_link_1',
            'partner_link_2',
            'partner_link_3',
            'partner_link_4',
            'partner_link_5',
            'partner_link_6',

            // General Settings
            'homepage_title',
            'homepage_subtitle',
            'homepage_description',
            'company_phone',
            'company_email',
            'company_address',
            'social_facebook',
            'social_twitter',
            'social_instagram',
            'social_linkedin',
            'social_youtube',
            'social_tiktok',
            'company_name',
            'company_website',
            'video_section_help_text',
        ];

        $settings = $this->getMultiple($types);
        $defaults = [
            'featured_vehicles_title' => 'Featured Rental Vehicles',
            'featured_vehicles_description' => '',
            'vehicles_view_all_text' => 'View All Rental Vehicles',
            'services_view_all_text' => 'View All Services',
            'inspirations_section_title' => 'Our Services',
            'inspirations_section_description' => 'Professional transportation and travel services designed to meet your unique needs.',
            'destinations_section_title' => 'Top Destinations',
            'destinations_section_description' => '',
            'destinations_view_all_text' => 'View All Destinations',
            'packages_section_title' => 'Things to Do',
            'packages_section_description' => '',
            'packages_view_all_text' => 'View All Activities',
            'testimonials_section_title' => 'Hear It from Travelers',
            'testimonials_section_description' => 'We go beyond just booking trips—we create unforgettable travel experiences that match your dreams.',
            'blog_section_title' => 'Travel Stories & Inspiration',
            'blog_section_description' => 'Discover inspiring travel stories, destination guides, and insider tips for your next adventure.',
            'blog_view_all_text' => 'View All Stories',
            'faq_section_title' => 'Questions & Answers',
            'faq_section_description' => 'Find answers to common questions about our services and bookings.',
            'partner_section_title' => 'Trusted by Our Partners',
            'why_section_title' => 'Why Choose Us',
            'promotional_section_description' => '',
            'why_media_type' => 'image',
            'why_banner_badge' => '',
            'why_banner_heading' => '',
            'why_banner_cta_primary_text' => '',
            'why_banner_cta_primary_link' => '',
            'why_banner_cta_secondary_text' => '',
            'why_banner_cta_secondary_link' => '',
            'why_help_text' => '',
            'why_help_cta_text' => '',
            'why_help_cta_link' => '',
            'review_provider' => '',
            'review_provider_name' => '',
            'review_provider_url' => '',
            'review_provider_logo' => '',
            'review_rating' => '',
            'why_video_heading' => '',
            'why_video_url' => '',
            'tripadvisor_review' => '',
            'why_feature_1' => '',
            'why_feature_description_1' => '',
            'why_feature_2' => '',
            'why_feature_description_2' => '',
            'why_feature_3' => '',
            'why_feature_description_3' => '',
            'why_feature_4' => '',
            'why_feature_description_4' => '',
        ];
        foreach ($defaults as $key => $default) {
            $settings[$key] ??= $default;
        }
        if (($settings['partner_section_title'] ?? null) === 'Those Company You Can Easily Trust!') {
            $settings['partner_section_title'] = 'Trusted by Our Partners';
        }
        if (! $this->filled($settings['why_section_description'] ?? null)) {
            $settings['why_section_description'] = $settings['offer_section_description'] ?? '';
        }
        $rawSlides = $settings['hero_slides'] ?? null;
        $slides = is_string($rawSlides) ? json_decode($rawSlides, true) : $rawSlides;
        if (! is_array($slides)) {
            // Show legacy media in the shared editor using the public site's precedence.
            $settings['hero_slides'] = get_hero_slides($settings);
        }
        $resolved = get_hero_slides($settings);
        $settings['hero_display_mode'] = $settings['hero_display_mode']
            ?? (count($resolved) > 1 ? 'carousel' : ($resolved[0]['type'] ?? 'image'));

        return $settings;
    }

    /**
     * Get all about page-related settings
     */
    public function getAboutPageSettings(): array
    {
        $types = [
            // About Page Content
            'about_page_title',
            'about_page_subtitle',
            'about_page_description',
            'about_hero_heading',
            'about_hero_subheading',
            'about_hero_image',

            // About Section
            'about_section_title',
            'about_section_subtitle',
            'about_section_description_1',
            'about_section_description_2',
            'about_feature_1',
            'about_feature_2',
            'about_feature_3',
            'about_years_experience',
            'about_years_label',
            'about_customers_count',
            'about_customers_label',
            'about_button_text',
            'about_tours_completed',
            'about_tours_label',
            'about_image_1',
            'about_image_2',
            'about_image_3',

            // Founder Information
            'founder_name',
            'founder_title',
            'founder_signature',
            'founder_image',

            // Services Section
            // Keep older keys for backward compatibility
            'about_services_section_title',
            'about_journey_section_title',
            'about_journey_section_description',

            // Canonical keys used across templates and view composers
            'about_services_title',
            'about_journey_title',
            'about_journey_description',

            'service_1_title',
            'service_1_description',
            'service_1_icon',
            'service_2_title',
            'service_2_description',
            'service_2_icon',
            'service_3_title',
            'service_3_description',
            'service_3_icon',
            'service_4_title',
            'service_4_description',
            'service_4_icon',

            // Breadcrumb & Media
            'about_breadcrumb_image',
            'about_section_image',

            // Testimonials
            'about_testimonial_img_1',
            'about_testimonial_img_2',
            'about_testimonial_img_3',
            'about_testimonial_img_4',
            'about_testimonial_img_5',

            // Rating Logos
            'about_tripadvisor_logo',
            'about_trustpilot_logo',
            'about_why_travel_title',
            'about_why_travel_description',
            'about_partners_title',
            'partners_section_title',

            // New dynamic content arrays for About page
            'about_services',            // JSON array of service items {title,description,icon}
            'about_journey_items',       // JSON array of journey steps {title,description,image,order}
            'about_why_cards',           // JSON array of why-cards {title,description,icon}

            // General company info
            'company_phone',
            'company_email',
            'company_address',
            'social_facebook',
            'social_twitter',
            'social_instagram',
            'social_linkedin',
        ];

        return $this->getMultiple($types);
    }

    /**
     * Get all contact page-related settings
     */
    public function getContactPageSettings(): array
    {
        $types = [
            'default_country_code',
            // Contact Page Content
            'contact_page_title',
            'contact_page_subtitle',
            'contact_page_description',
            'contact_hero_heading',
            'contact_hero_subheading',

            // Contact Information
            'contact_address_1',
            'contact_address_1_title',
            'contact_address_1_phone',
            'contact_address_1_email',
            'contact_address_1_address',

            'contact_address_2',
            'contact_address_2_title',
            'contact_address_2_phone',
            'contact_address_2_email',
            'contact_address_2_address',

            'contact_address_3',
            'contact_address_3_title',
            'contact_address_3_phone',
            'contact_address_3_email',
            'contact_address_3_address',

            // Contact Form
            'contact_form_title',
            'contact_form_description',
            'contact_form_success_message',
            'contact_form_error_message',
            'contact_form_name_label',
            'contact_form_name_placeholder',
            'contact_form_email_label',
            'contact_form_email_placeholder',
            'contact_form_phone_label',
            'contact_form_phone_placeholder',
            'contact_form_destination_label',
            'contact_form_destination_placeholder',
            'contact_form_destination_option_1',
            'contact_form_destination_option_2',
            'contact_form_destination_option_3',
            'contact_form_destination_option_4',
            'contact_form_message_label',
            'contact_form_message_placeholder',
            'contact_form_privacy_text',
            'contact_form_submit_text',

            // Map & Location
            'contact_map_latitude',
            'contact_map_longitude',
            'contact_map_zoom',
            'contact_map_title',
            'contact_map_embed_url',
            'contact_hero_image',
            'contact_map_image',
            'emergency_contact',

            // Breadcrumb
            'contact_breadcrumb_image',

            // General company info
            'company_name',
            'company_phone',
            'company_logo_path',
            'company_email',
            'company_address',
            'company_website',
            'social_facebook',
            'social_twitter',
            'social_instagram',
            'social_linkedin',
            'social_youtube',
            'social_tiktok',
        ];

        return $this->getMultiple($types);
    }

    /**
     * Get corporate transfers page settings
     */
    public function getCorporateSettings(): array
    {
        $types = [
            'corporate_banner_image',
            'corporate_hero_heading',
            'corporate_hero_subheading',
            'corporate_form_company_placeholder',
            'corporate_form_contact_placeholder',
            'corporate_form_email_placeholder',
            'corporate_form_phone_placeholder',
            'corporate_form_requirements_placeholder',
            'corporate_form_submit_text',
            'corporate_feature_section_heading',
            'corporate_feature_section_description',
            'corporate_feature_1_title',
            'corporate_feature_1_description',
            'corporate_feature_1_icon',
            'corporate_feature_2_title',
            'corporate_feature_2_description',
            'corporate_feature_2_icon',
            'corporate_feature_3_title',
            'corporate_feature_3_description',
            'corporate_feature_3_icon',
            'corporate_feature_card_vector',
            'corporate_services_kicker',
            'corporate_services_heading',
            'corporate_services_description',
            'corporate_services_image',
            'corporate_services_feature_1',
            'corporate_services_feature_2',
            'corporate_services_feature_3',
            'corporate_services_feature_4',
            'corporate_services_feature_5',
            'corporate_services_feature_6',
            'corporate_benefits_kicker',
            'corporate_benefits_heading',
            'corporate_benefit_1_title',
            'corporate_benefit_1_description',
            'corporate_benefit_1_icon',
            'corporate_benefit_2_title',
            'corporate_benefit_2_description',
            'corporate_benefit_2_icon',
            'corporate_benefit_3_title',
            'corporate_benefit_3_description',
            'corporate_benefit_3_icon',
            'corporate_benefit_4_title',
            'corporate_benefit_4_description',
            'corporate_benefit_4_icon',
            'corporate_faq_kicker',
            'corporate_faq_heading',
            'corporate_faq_1_question',
            'corporate_faq_1_answer',
            'corporate_faq_2_question',
            'corporate_faq_2_answer',
            'corporate_faq_3_question',
            'corporate_faq_3_answer',
            'corporate_faq_4_question',
            'corporate_faq_4_answer',
            'corporate_faq_5_question',
            'corporate_faq_5_answer',
        ];

        return $this->getMultiple($types);
    }

    /**
     * Get point-to-point page settings
     */
    public function getPointToPointSettings(): array
    {
        $types = [
            'point_to_point_enabled',
            'point_to_point_banner_video',
            'point_to_point_banner_image',
            'point_to_point_hero_heading',
            'point_to_point_hero_subheading',
            'point_to_point_pickup_placeholder',
            'point_to_point_dropoff_placeholder',
            'point_to_point_date_placeholder',
            'point_to_point_time_placeholder',
            'point_to_point_return_toggle_label',
            'point_to_point_return_title',
            'point_to_point_return_date_placeholder',
            'point_to_point_return_time_placeholder',
            'point_to_point_passengers_label',
            'point_to_point_submit_text',
            'point_to_point_feature_section_heading',
            'point_to_point_feature_section_description',
            'point_to_point_feature_1_title',
            'point_to_point_feature_1_description',
            'point_to_point_feature_1_icon',
            'point_to_point_feature_2_title',
            'point_to_point_feature_2_description',
            'point_to_point_feature_2_icon',
            'point_to_point_feature_3_title',
            'point_to_point_feature_3_description',
            'point_to_point_feature_3_icon',
            'point_to_point_feature_card_vector',
            'point_to_point_services_kicker',
            'point_to_point_services_heading',
            'point_to_point_services_description',
            'point_to_point_services_image',
            'point_to_point_services_feature_1',
            'point_to_point_services_feature_2',
            'point_to_point_services_feature_3',
            'point_to_point_services_feature_4',
            'point_to_point_services_feature_5',
            'point_to_point_faq_kicker',
            'point_to_point_faq_heading',
            'point_to_point_faq_1_question',
            'point_to_point_faq_1_answer',
            'point_to_point_faq_2_question',
            'point_to_point_faq_2_answer',
            'point_to_point_faq_3_question',
            'point_to_point_faq_3_answer',
            'point_to_point_faq_4_question',
            'point_to_point_faq_4_answer',
        ];

        return $this->getMultiple($types);
    }

    /**
     * Clear cache for a specific type
     */
    public function clearCache(string $type): void
    {
        $this->forgetRequestValue($type);
        Cache::forget(InstallationCacheKey::make(self::CACHE_PREFIX.'global_'.$type));
        Cache::forget('global_settings_flattened');
        Cache::forget(InstallationCacheKey::make('global_settings_flattened_global'));
        Cache::forget('active_theme_setting');
        if ($type === 'homepage_cms_sections') {
            HomepageCmsSections::clearCache();
        }
        if ($type === 'default_currency') {
            Cache::forget(InstallationCacheKey::make('display_currencies_for_views'));
            Cache::forget('global_currency_data');
        }
    }

    /**
     * Clear all website settings cache
     */
    public function clearAllCache(): void
    {
        $this->clearRequestValues();
        Cache::forget('global_settings_flattened');
        Cache::forget(InstallationCacheKey::make('global_settings_flattened_global'));
        Cache::forget('active_theme_setting');
        HomepageCmsSections::clearCache();

        if (method_exists(Cache::getStore(), 'getRedis')) {
            $pattern = (string) config('cache.prefix').InstallationCacheKey::prefix().self::CACHE_PREFIX.'*';
            $keys = Cache::getRedis()->keys($pattern);

            if (! empty($keys)) {
                Cache::getRedis()->del($keys);
            }
        }
    }

    private function hasRequestValue(string $type): bool
    {
        $request = request();
        if ($request->route() === null) {
            return false;
        }

        return array_key_exists($type, $request->attributes->get(self::REQUEST_CACHE_ATTRIBUTE, []));
    }

    private function requestValue(string $type): mixed
    {
        return request()->attributes->get(self::REQUEST_CACHE_ATTRIBUTE, [])[$type];
    }

    private function rememberRequestValue(string $type, mixed $value): mixed
    {
        $request = request();
        if ($request->route() !== null) {
            $values = $request->attributes->get(self::REQUEST_CACHE_ATTRIBUTE, []);
            $values[$type] = $value;
            $request->attributes->set(self::REQUEST_CACHE_ATTRIBUTE, $values);
        }

        return $value;
    }

    private function forgetRequestValue(string $type): void
    {
        $request = request();
        if ($request->route() === null) {
            return;
        }

        $values = $request->attributes->get(self::REQUEST_CACHE_ATTRIBUTE, []);
        unset($values[$type]);
        $request->attributes->set(self::REQUEST_CACHE_ATTRIBUTE, $values);
    }

    private function clearRequestValues(): void
    {
        $request = request();
        if ($request->route() !== null) {
            $request->attributes->remove(self::REQUEST_CACHE_ATTRIBUTE);
        }
    }

    /**
     * Update multiple settings at once
     */
    public function updateMultiple(array $settings): void
    {
        foreach ($settings as $type => $value) {
            $this->set($type, $value);
        }
    }

    /**
     * Get FAQ page settings
     */
    public function getFaqPageSettings(): array
    {
        $types = [
            // FAQ Page Content
            'faq_page_title',
            'faq_section_title',
            'faq_section_description',
            'faq_page_subtitle',
            'faq_breadcrumb_image',
            'faq_page_banner_image',
            'faq_section_vector',
            'faq_hero_heading',
            'faq_hero_subheading',
            'faq_hero_background',

            // FAQ Section Content
            'faq_search_placeholder',
            'faq_all_categories_text',
            'faq_no_results_text',
            'faq_load_more_text',

            // Featured FAQ Section
            'faq_featured_title',
            'faq_featured_subtitle',
            'faq_featured_show_count',

            // FAQ Display Options
            'faq_show_categories',
            'faq_show_search',
            'faq_show_featured',
            'faq_items_per_page',
            'faq_enable_accordion',
            'faq_auto_expand',
        ];

        return $this->getMultiple($types);
    }

    /**
     * Get all general site settings
     */
    public function getGeneralSettings(): array
    {
        $types = [
            'site_name',
            'brand_name',
            'brand_tagline',
            'brand_short_name',
            'site_tagline',
            'company_name',
            'company_phone',
            'company_logo_path',
            'company_whatsapp',
            'company_email',
            'company_address',
            'company_website',
            'content_generation_url',
            'site_timezone',
            'default_currency',
            'default_country_code',
        ];

        return $this->withCanonicalBranding($this->getMultiple($types));
    }

    /**
     * Get all SEO settings
     */
    public function getSeoSettings(): array
    {
        $types = [
            'seo_title_template',
            'seo_meta_description',
            'seo_keywords',
            'seo_og_image',
            'seo_twitter_card',
            'seo_robots',
            'seo_robots_custom_rules',
            'seo_indexable',
            'seo_canonical_enabled',
            'seo_schema_enabled',
            'seo_business_type',
            'seo_service_area',
            'seo_price_range',
            'seo_default_locale',
            'seo_ai_summary',
            'seo_ai_topics',
            'google_maps_browser_api_key',
            'google_analytics_id',
            'google_analytics_via_tag_manager',
            'tracking_consent_required',
            'google_analytics_contact_events',
            'google_tag_manager_id',
            'defer_tracking_scripts',
            'google_analytics_booking_events',
            'microsoft_clarity_id',
            'website_legacy_redirects',
            'google_ads_id',
            'google_ads_conversion_id',
            'google_ads_conversion_label',
            'facebook_pixel_id',
            'meta_verification_code',
            'google_site_verification',
            'bing_site_verification',
            'sitemap_auto_generate',
            'sitemap_auto_ping',
            'sitemap_ping_urls',
            'indexnow_key',
            'sitemap_failure_notify',
            'sitemap_failure_notify_email',
        ];

        // Add page-specific SEO keys
        $pages = ['home', 'about', 'taxi', 'contact', 'faq', 'point_to_point', 'rate_chart', 'cart', 'checkout'];
        foreach ($pages as $page) {
            $types[] = "seo_{$page}_title";
            $types[] = "seo_{$page}_description";
            $types[] = "seo_{$page}_keywords";
        }

        return $this->withSeoDefaults($this->getMultiple($types));
    }

    /**
     * Supply safe search defaults without replacing installation/user overrides.
     * These values are also returned to the Angular settings form, so an
     * administrator can customize every default used by the public site.
     */
    public function withSeoDefaults(array $settings): array
    {
        $defaults = [
            'seo_twitter_card' => 'summary_large_image',
            'seo_robots' => 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1',
            'seo_robots_custom_rules' => '',
            'seo_canonical_enabled' => 'true',
            'seo_schema_enabled' => 'true',
            'seo_business_type' => 'Organization',
            'seo_service_area' => null,
            'seo_price_range' => null,
            'seo_default_locale' => str_replace('_', '-', (string) config('app.locale', 'en')),
            'seo_indexable' => filter_var(config('app.seo_indexable', true), FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false',
            'indexnow_key' => config('services.indexnow.key'),
            'bing_site_verification' => '',
            'google_analytics_via_tag_manager' => 'false',
            'tracking_consent_required' => 'false',
            'google_analytics_contact_events' => 'false',
            'google_analytics_booking_events' => 'false',
        ];

        foreach ($defaults as $key => $value) {
            if (! $this->filled($settings[$key] ?? null)) {
                $settings[$key] = $value;
            }
        }

        $settings['seo_default_locale'] = \App\Support\SeoLocaleTag::normalize($settings['seo_default_locale'] ?? null)
            ?? \App\Support\SeoLocaleTag::normalize((string) config('app.locale', 'en'))
            ?? 'en';

        return $settings;
    }

    /**
     * Get all social media settings
     */
    public function getSocialMediaSettings(): array
    {
        $types = [
            'social_facebook',
            'social_twitter',
            'social_instagram',
            'social_linkedin',
            'social_youtube',
            'social_tiktok',
        ];

        return $this->getMultiple($types);
    }

    /**
     * Get all payment settings
     */
    public function getPaymentSettings(): array
    {
        $types = [
            'payment_methods_enabled',
            'payment_online_enabled',
            'payment_offline_enabled',
            'webxpay_enabled',
            'webxpay_merchant_secret',
            'webxpay_public_key',
            'webxpay_api_url',
            'webxpay_api_username',
            'webxpay_api_password',
            'webxpay_merchant_api_url',
            'webxpay_merchant_number',
            'webxpay_checkout_url',
            'webxpay_return_url',
            'webxpay_cancel_url',
            'webxpay_notify_url',
            'webxpay_currency',
            'advance_payment_enabled',
            'advance_payment_percentage',
            'advance_payment_min_amount',
            'service_fee_enabled',
            'service_fee_type',
            'service_fee_amount',
            'service_fee_min_amount',
            'service_fee_max_amount',
            'tax_enabled',
            'tax_rate',
            'tax_label',
            'tax_description',
            'vat_enabled',
            'vat_rate',
            'vat_label',
            'vat_description',
            'vat_applies_to_service_fee',
        ];

        $settings = $this->getMultiple($types);
        $webxpayTypes = array_values(array_filter($types, static fn (string $type): bool => str_starts_with($type, 'webxpay_')));
        $settings = array_replace($settings, $this->getMultiple($webxpayTypes));

        $defaults = [
            'payment_online_enabled' => config('booking.payment_methods.online.enabled', true),
            'payment_offline_enabled' => config('booking.payment_methods.offline.enabled', true),
            'webxpay_enabled' => config('booking.webxpay.enabled', false),
            'webxpay_api_url' => config('booking.webxpay.api_url'),
            'webxpay_merchant_api_url' => config('booking.webxpay.merchant_api_url'),
            'webxpay_merchant_number' => config('booking.webxpay.merchant_number'),
            'webxpay_checkout_url' => config('booking.webxpay.checkout_url'),
            'webxpay_return_url' => config('booking.webxpay.return_url'),
            'webxpay_cancel_url' => config('booking.webxpay.cancel_url'),
            'webxpay_notify_url' => config('booking.webxpay.notify_url'),
            'webxpay_currency' => config('booking.webxpay.currency'),
            'advance_payment_enabled' => config('booking.advance_payment.enabled', false),
            'advance_payment_percentage' => config('booking.advance_payment.percentage', 0),
            'advance_payment_min_amount' => config('booking.advance_payment.min_amount', 0),
            'service_fee_enabled' => config('booking.service_fee.enabled', false),
            'service_fee_type' => config('booking.service_fee.type', 'fixed'),
            'service_fee_amount' => config('booking.service_fee.amount', 0),
            'service_fee_min_amount' => config('booking.service_fee.min_amount', 0),
            'service_fee_max_amount' => config('booking.service_fee.max_amount'),
            'tax_enabled' => config('booking.tax.enabled', false),
            'tax_rate' => config('booking.tax.rate', 0),
            'tax_label' => config('booking.tax.label', 'Tax'),
            'tax_description' => config('booking.tax.description', 'Tax'),
            'vat_enabled' => config('booking.vat.enabled', false),
            'vat_rate' => config('booking.vat.rate', 0),
            'vat_label' => config('booking.vat.label', 'VAT'),
            'vat_description' => config('booking.vat.description', 'Value Added Tax'),
            'vat_applies_to_service_fee' => config('booking.vat.applies_to_service_fee', false),
        ];

        foreach ($defaults as $key => $value) {
            if ($settings[$key] === null) {
                $settings[$key] = $value;
            }
        }

        return $settings;
    }

    /**
     * Get all security settings
     */
    public function getSecuritySettings(): array
    {
        $types = [
            'ssl_force',
            'security_headers_enabled',
            'content_security_policy',
            'content_security_policy_report_only',
            'rate_limiting_enabled',
            'rate_limit_per_minute',
            'maintenance_mode',
            'maintenance_message',
        ];

        return $this->getMultiple($types);
    }

    /**
     * Get all email settings
     */
    public function getEmailSettings(): array
    {
        $types = [
            'mail_from_name',
            'mail_from_address',
            'booking_confirmation_enabled',
            'booking_reminder_enabled',
            'email_copy_recipient',
            'contact_form_notification',
            'email_footer_text',
            'email_header_subtitle',
        ];

        return $this->getMultiple($types);
    }

    /**
     * Get all SMS settings
     */
    public function getSmsSettings(): array
    {
        $types = [
            'sms_enabled',
            'sms_provider',
            'sms_default_sender_mask',
            'sms_allow_mask_override',
            'sms_queue_enabled',
            'sms_dry_run',
            'sms_bulk_chunk_size',
            'sms_cost_per_segment',
            'sms_cost_currency',
            'sms_webhook_secret',
            'sms_booking_status_enabled',
            'sms_booking_confirmation_enabled',
            'sms_quotation_requested_enabled',
            'sms_quotation_ready_enabled',
            'sms_inquiry_received_enabled',
            'sms_driver_dispatched_enabled',
            'sms_driver_arrived_enabled',
            'sms_trip_completion_enabled',
            'sms_payment_confirmation_enabled',
            'sms_trip_completion_scope',
            'sms_driver_assignment_fallback_enabled',
            'sms_driver_assignment_fallback_timeout_minutes',
            'sms_admin_booking_summary_enabled',
            'sms_admin_booking_summary_numbers',
            'sms_booking_confirmation_template',
            'sms_quotation_requested_template',
            'sms_quotation_ready_template',
            'sms_inquiry_received_template',
            'sms_driver_dispatched_template',
            'sms_driver_arrived_template',
            'sms_trip_completion_template',
            'sms_payment_confirmation_template',
            'sms_driver_assignment_fallback_template',
            'sms_admin_booking_summary_template',
            'sms_esms_base_url',
            'sms_esms_username',
            'sms_esms_password',
            'sms_esms_api_key',
            'sms_esms_esmsqk',
            'sms_esms_delivery_callback_url',
        ];

        return $this->getMultiple($types);
    }

    /**
     * Get all booking settings
     */
    public function getBookingSettings(): array
    {
        $types = [
            'booking_approvals_enabled',
            'booking_approval_steps',
            'approval_manual_discount_enabled',
            'approval_pricing_override_enabled',
            'approval_custom_addon_enabled',
            'approval_concurrent_assignment_enabled',
            'approval_service_rule_enabled',
            'approval_corporate_booking_enabled',
            'approval_credit_limit_enabled',
            'approval_allocation_exception_enabled',
            'approval_resource_swap_enabled',
            'booking_advance_hours',
            'customer_portal_booking_advance_hours',
            'corporate_portal_booking_advance_hours',
            'booking_notice_html',
            'booking_confirmation_cc_creator',
            'booking_create_default_send_sms',
            'booking_create_default_send_email',
            'booking_max_days',
            'cancellation_allowed',
            'cancellation_hours',
            'auto_dispatch_enabled',
            'guest_booking_enabled',
            'checkout_returning_customer_lookup_enabled',
            'checkout_customer_verification_resend_seconds',
            'enable_whatsapp_quote_requests',
            'booking_base_currency',
            'booking_default_minimum_km',
            'booking_search_expiry_hours',
            'tax_enabled',
            'tax_rate',
            'tax_label',
            'booking_submit_inquiry_label',
            'booking_search_submit_label',
            'booking_return_trip_toggle_label',
            'booking_return_route_label',
            'booking_return_pickup_placeholder',
            'booking_return_dropoff_placeholder',
            'booking_return_date_label',
            'booking_return_date_placeholder',
            'booking_return_time_label',
            'booking_return_discount_label',
            'booking_return_discount_value',
            'booking_dropoff_label',
            'booking_dropoff_placeholder',
            'booking_date_placeholder',
            'booking_airport_select_placeholder',
            'enable_airport_transfers',
            'enable_ride_now',
            'enable_day_rental',
            'enable_selfdrive',
            'enable_with_drive',
            'enable_wedding',
            'enable_corporate',
            'fleet_page_enabled',
            'tours_enabled',
            'tour_service_type_id',
            'hotel_transfers_enabled',
            'hotel_transfer_service_type_id',
            'tour_default_start_destination_id',
            'tour_ai_itinerary_enabled',
            'tour_round_trip_default',
            'show_return_trip_toggle',
            'public_booking_enforce_vehicle_availability',
            'include_garage_distance_in_pricing',
            'pricing_holiday_dates',
            'pricing_recurring_holidays',
            'assignment_enable_qc_stage',
            'assignment_enable_maintenance_stage',
            'booking_signed_agreement_required',
            'feature_corporate_management_enabled',
            'feature_vehicle_return_management_enabled',
            'feature_gate_pass_enabled',
            'feature_hr_management_enabled',
            'feature_hr_attendance_ingestion_enabled',
            'feature_sales_management_enabled',
            'feature_respond_io_enabled',
            'feature_3cx_enabled',
        ];

        $settings = $this->getMultiple($types);
        $minimumKm = $settings['booking_default_minimum_km'] ?? config('booking.default_minimum_km', 1);
        $settings['booking_default_minimum_km'] = is_numeric($minimumKm)
            ? (float) $minimumKm
            : (float) config('booking.default_minimum_km', 1);
        $searchExpiryHours = $settings['booking_search_expiry_hours'] ?? config('booking.search_expiry_hours', 0);
        $settings['booking_search_expiry_hours'] = is_numeric($searchExpiryHours)
            ? max(0, (int) $searchExpiryHours)
            : (int) config('booking.search_expiry_hours', 0);
        $settings['tours_enabled'] = filter_var($settings['tours_enabled'] ?? false, FILTER_VALIDATE_BOOL);
        $settings['tour_service_type_id'] = $settings['tour_service_type_id'] ?? null;
        $settings['hotel_transfers_enabled'] = filter_var($settings['hotel_transfers_enabled'] ?? false, FILTER_VALIDATE_BOOL);
        $settings['hotel_transfer_service_type_id'] = $settings['hotel_transfer_service_type_id'] ?? null;
        $settings['tour_default_start_destination_id'] = $settings['tour_default_start_destination_id'] ?? null;
        $settings['tour_ai_itinerary_enabled'] = filter_var($settings['tour_ai_itinerary_enabled'] ?? true, FILTER_VALIDATE_BOOL);
        $settings['tour_round_trip_default'] = filter_var($settings['tour_round_trip_default'] ?? true, FILTER_VALIDATE_BOOL);
        $settings['checkout_returning_customer_lookup_enabled'] = filter_var(
            $settings['checkout_returning_customer_lookup_enabled'] ?? true,
            FILTER_VALIDATE_BOOL
        );
        $resendSeconds = filter_var($settings['checkout_customer_verification_resend_seconds'] ?? 60, FILTER_VALIDATE_INT);
        $settings['checkout_customer_verification_resend_seconds'] = $resendSeconds !== false && $resendSeconds >= 30 && $resendSeconds <= 600
            ? $resendSeconds
            : 60;
        $settings['enable_whatsapp_quote_requests'] = filter_var($settings['enable_whatsapp_quote_requests'] ?? false, FILTER_VALIDATE_BOOL);
        $settings['fleet_page_enabled'] = filter_var($settings['fleet_page_enabled'] ?? false, FILTER_VALIDATE_BOOL);
        $availabilitySetting = $settings['public_booking_enforce_vehicle_availability'] ?? null;
        $settings['public_booking_enforce_vehicle_availability'] = $availabilitySetting === null || $availabilitySetting === ''
            ? true
            : (filter_var($availabilitySetting, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true);

        return $settings;
    }

    public function validatePortalBookingAdvance(Validator $validator, array $data, string $settingKey): void
    {
        $minutes = (int) round(max(0, (float) $this->get($settingKey, $this->get('booking_advance_hours', 0))) * 60);
        if ($minutes === 0) {
            return;
        }

        $timezone = (string) $this->get('site_timezone', config('app.timezone', 'UTC'));
        $items = $data['booking_items'] ?? [$data];
        foreach ($items as $index => $item) {
            if (! is_array($item) || empty($item['from_date'])) {
                continue;
            }

            try {
                $pickup = Carbon::parse($item['from_date'], $timezone);
                if (! empty($item['from_time'])) {
                    $pickup->setTimeFromTimeString(substr((string) $item['from_time'], 0, 8));
                }
                if ($pickup->lt(now($timezone)->addMinutes($minutes))) {
                    $field = array_key_exists('booking_items', $data) ? "booking_items.{$index}.from_date" : 'from_date';
                    $notice = $minutes % 60 === 0
                        ? intdiv($minutes, 60).' hours'
                        : ($minutes < 60 ? "{$minutes} minutes" : intdiv($minutes, 60).' hours '.($minutes % 60).' minutes');
                    $validator->errors()->add($field, "Bookings must be made at least {$notice} in advance.");
                }
            } catch (\Throwable) {
                // The request's date validation reports malformed pickup values.
            }
        }
    }

    public function getPricingSettings(): array
    {
        return $this->getMultiple([
            'internal_pricing_mode',
        ]);
    }

    public function getNumberingSettings(): array
    {
        return $this->getMultiple([
            'customer_code_prefix', 'customer_code_suffix', 'customer_code_digits', 'customer_code_start_number',
            'staff_code_prefix', 'staff_code_suffix', 'staff_code_digits', 'staff_code_start_number',
            'driver_code_prefix', 'driver_code_suffix', 'driver_code_digits', 'driver_code_start_number',
        ]);
    }

    /**
     * Get all driver mobile app settings.
     */
    public function getDriverMobileSettings(): array
    {
        $types = [
            'driver_mobile_latest_version',
            'driver_mobile_mandatory_update',
            'driver_mobile_update_message',
            'driver_mobile_app_enabled',
            'driver_mobile_android_package_id',
            'driver_mobile_android_latest_build',
            'driver_mobile_android_minimum_build',
            'driver_mobile_android_update_url',
            'driver_mobile_ios_latest_build',
            'driver_mobile_ios_minimum_build',
            'driver_mobile_ios_update_url',
            'driver_mobile_release_commit_sha',
            'driver_mobile_play_track',
            'driver_mobile_rollout_percentage',
            'driver_mobile_release_date',
            'driver_mobile_published_releases',
            'driver_mobile_release_notes',
            'driver_mobile_mandatory_release_validated',
        ];

        $settings = $this->getMultiple($types);
        $settings['driver_mobile_app_enabled'] = $this->isDriverMobileAppEnabled();

        return $settings;
    }

    public function isDriverMobileAppEnabled(): bool
    {
        return filter_var($this->getMultiple(['driver_mobile_app_enabled'])['driver_mobile_app_enabled'] ?? true, FILTER_VALIDATE_BOOL);
    }

    /**
     * Get the non-sensitive feature flags needed to build and guard portal routes.
     */
    public function getBusinessFeatureFlags(): array
    {
        $tourService = $this->getTourService();
        $customerTourService = $this->getTourService(true);

        return $this->getMultiple([
            'feature_corporate_management_enabled',
            'feature_vehicle_return_management_enabled',
            'feature_gate_pass_enabled',
            'feature_hr_management_enabled',
            'feature_hr_attendance_ingestion_enabled',
            'feature_sales_management_enabled',
            'feature_respond_io_enabled',
            'feature_3cx_enabled',
            'feature_driver_management_enabled',
            'driver_mobile_app_enabled',
        ]) + [
            'feature_tour_booking_enabled' => $tourService !== null,
            'feature_customer_tour_booking_enabled' => $customerTourService !== null,
            'tour_service_type_id' => $tourService?->id,
            'feature_hotel_transfer_booking_enabled' => $this->getHotelTransferService() !== null,
            'feature_customer_hotel_transfer_booking_enabled' => $this->getHotelTransferService(true) !== null,
            'hotel_transfer_service_type_id' => $this->getHotelTransferService()?->id,
        ];
    }

    public function getTourService(bool $publicOnly = false): ?ServiceType
    {
        if (! filter_var($this->get('tours_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $serviceId = $this->get('tour_service_type_id');
        if (! $serviceId) {
            return null;
        }

        $query = ServiceType::query()->active()
            ->whereKey($serviceId)
            ->where('pricing_basis', 'vehicle_class');

        if ($publicOnly) {
            $query->publicContext();
        }

        return $query->first();
    }

    public function isTourService(ServiceType $service, bool $publicOnly = false): bool
    {
        return (string) $this->getTourService($publicOnly)?->id === (string) $service->id;
    }

    /**
     * Active public vehicle-class services eligible to back Tour bookings.
     */
    public function getTourServiceOptions(): array
    {
        return ServiceType::query()
            ->active()
            ->where('context', 'public')
            ->where('pricing_basis', 'vehicle_class')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (ServiceType $service) => ['id' => $service->id, 'name' => $service->name])
            ->values()
            ->all();
    }

    public function getHotelTransferService(bool $publicOnly = false): ?ServiceType
    {
        if (! filter_var($this->get('hotel_transfers_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $serviceId = $this->get('hotel_transfer_service_type_id');
        if (! $serviceId) {
            return null;
        }

        $query = ServiceType::query()->active()
            ->whereKey($serviceId)
            ->where('pricing_basis', 'vehicle_group');

        if ($publicOnly) {
            $query->publicContext();
        }

        return $query->first();
    }

    public function isHotelTransferService(ServiceType $service, bool $publicOnly = false): bool
    {
        return (string) $this->getHotelTransferService($publicOnly)?->id === (string) $service->id;
    }

    /** Exclude the configured Hotel Transfers service from generic selectors when the feature is off. */
    public function scopeVisibleServiceTypes(Builder $query): Builder
    {
        $serviceId = (string) $this->get('hotel_transfer_service_type_id', '');
        if ($serviceId !== '' && ! $this->getHotelTransferService()) {
            $query->where('id', '!=', $serviceId);
        }

        return $query;
    }

    public function isVisibleServiceTypeCode(string $code): bool
    {
        $serviceId = (string) $this->get('hotel_transfer_service_type_id', '');
        if ($serviceId === '' || $this->getHotelTransferService()) {
            return true;
        }

        $configuredService = ServiceType::withInactive()->find($serviceId);
        return ! $configuredService || strcasecmp((string) $configuredService->code, trim($code)) !== 0;
    }

    public function getHotelTransferServiceOptions(): array
    {
        return ServiceType::query()
            ->active()
            ->where('context', 'public')
            ->where('pricing_basis', 'vehicle_group')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (ServiceType $service) => ['id' => $service->id, 'name' => $service->name])
            ->values()
            ->all();
    }

    /** Active, published Tour destinations that can be used as a planner's default pickup. */
    public function getTourStartDestinationOptions(): array
    {
        $serviceIds = ServiceType::query()
            ->active()
            ->where('context', 'public')
            ->where('pricing_basis', 'vehicle_class')
            ->pluck('id');
        if ($serviceIds->isEmpty()) {
            return [];
        }

        return TourDestination::query()
            ->with(['location:id,name,city', 'serviceType:id,name'])
            ->whereIn('service_type_id', $serviceIds)
            ->where('is_published', true)
            ->whereHas('location', fn ($query) => $query
                ->where('type', 'tour')
                ->where('is_active', true)
                ->whereNotNull('google_place_id'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'predefined_location_id', 'service_type_id'])
            ->map(fn (TourDestination $destination): array => [
                'id' => (string) $destination->id,
                'name' => $destination->name
                    .($destination->location?->city ? ' — '.$destination->location->city : '')
                    .($destination->serviceType?->name ? ' ('.$destination->serviceType->name.')' : ''),
                'service_type_id' => (string) $destination->service_type_id,
            ])
            ->values()
            ->all();
    }

    /**
     * Validate tour booking toggle and selected service type; returns a 422 payload on failure.
     */
    public function validateTourBookingSettings(array $settings): ?array
    {
        $validator = \Illuminate\Support\Facades\Validator::make($settings, [
            'tours_enabled' => ['sometimes', 'boolean'],
            'tour_service_type_id' => ['sometimes', 'nullable', 'uuid', 'exists:service_types,id'],
            'tour_default_start_destination_id' => ['sometimes', 'nullable', 'uuid', 'exists:tour_destinations,id'],
        ]);
        if ($validator->fails()) {
            return [
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ];
        }

        $selectedTourServiceId = array_key_exists('tour_service_type_id', $settings)
            ? $settings['tour_service_type_id']
            : $this->get('tour_service_type_id');
        $tourBookingsEnabled = array_key_exists('tours_enabled', $settings)
            ? filter_var($settings['tours_enabled'], FILTER_VALIDATE_BOOLEAN)
            : filter_var($this->get('tours_enabled', false), FILTER_VALIDATE_BOOLEAN);

        if ($tourBookingsEnabled && empty($selectedTourServiceId)) {
            return [
                'status' => 'error',
                'message' => 'Choose a vehicle-class-priced service for Tours.',
                'errors' => ['settings.tour_service_type_id' => ['Choose a service before enabling Tours.']],
            ];
        }

        if (! empty($selectedTourServiceId)) {
            $tourService = ServiceType::query()
                ->active()
                ->where('context', 'public')
                ->where('pricing_basis', 'vehicle_class')
                ->find($selectedTourServiceId);
            if (! $tourService) {
                return [
                    'status' => 'error',
                    'message' => 'Tours require an active Website service with vehicle-class pricing.',
                    'errors' => ['settings.tour_service_type_id' => ['Select an active Website service using vehicle-class pricing.']],
                ];
            }
        }

        $defaultDestinationId = $settings['tour_default_start_destination_id'] ?? null;
        if ($defaultDestinationId) {
            $destinationIsAvailable = TourDestination::query()
                ->whereKey($defaultDestinationId)
                ->where('service_type_id', $selectedTourServiceId)
                ->where('is_published', true)
                ->whereHas('location', fn ($query) => $query
                    ->where('type', 'tour')
                    ->where('is_active', true)
                    ->whereNotNull('google_place_id'))
                ->exists();
            if (! $destinationIsAvailable) {
                return [
                    'status' => 'error',
                    'message' => 'Choose an active, mapped, published Tour destination for the default pickup.',
                    'errors' => ['settings.tour_default_start_destination_id' => ['Choose an available destination for the selected Tour service.']],
                ];
            }
        }

        return null;
    }

    /**
     * Persist centralized tour booking settings to business_settings and invalidate caches.
     */
    public function saveTourBookingSettings(array $settings, mixed $userId): void
    {
        if (! array_key_exists('tours_enabled', $settings) && ! array_key_exists('tour_service_type_id', $settings)) {
            return;
        }

        $enabled = array_key_exists('tours_enabled', $settings)
            ? filter_var($settings['tours_enabled'], FILTER_VALIDATE_BOOLEAN)
            : filter_var($this->get('tours_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $serviceId = array_key_exists('tour_service_type_id', $settings)
            ? $settings['tour_service_type_id']
            : $this->get('tour_service_type_id');

        DB::transaction(function () use ($enabled, $serviceId, $userId): void {
            BusinessSetting::updateOrCreate(
                ['type' => 'tours_enabled'],
                ['value' => WebsiteSetting::normalizeValue($enabled), 'updated_user_id' => $userId]
            );
            BusinessSetting::updateOrCreate(
                ['type' => 'tour_service_type_id'],
                ['value' => WebsiteSetting::normalizeValue($serviceId), 'updated_user_id' => $userId]
            );
        });

        $this->clearCache('tours_enabled');
        $this->clearCache('tour_service_type_id');
        Cache::forget('sitemap:'.sha1((string) config('app.url')));
    }

    public function validateHotelTransferBookingSettings(array $settings): ?array
    {
        $validator = \Illuminate\Support\Facades\Validator::make($settings, [
            'hotel_transfers_enabled' => ['sometimes', 'boolean'],
            'hotel_transfer_service_type_id' => ['sometimes', 'nullable', 'uuid', 'exists:service_types,id'],
        ]);
        if ($validator->fails()) {
            return [
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ];
        }

        $serviceId = array_key_exists('hotel_transfer_service_type_id', $settings)
            ? $settings['hotel_transfer_service_type_id']
            : $this->get('hotel_transfer_service_type_id');
        $enabled = array_key_exists('hotel_transfers_enabled', $settings)
            ? filter_var($settings['hotel_transfers_enabled'], FILTER_VALIDATE_BOOLEAN)
            : filter_var($this->get('hotel_transfers_enabled', false), FILTER_VALIDATE_BOOLEAN);

        if ($enabled && empty($serviceId)) {
            return [
                'status' => 'error',
                'message' => 'Choose a vehicle-group-priced service for Hotel Transfers.',
                'errors' => ['settings.hotel_transfer_service_type_id' => ['Choose a service before enabling Hotel Transfers.']],
            ];
        }

        if (! empty($serviceId)) {
            $service = ServiceType::query()->active()
                ->where('context', 'public')
                ->where('pricing_basis', 'vehicle_group')
                ->find($serviceId);
            if (! $service) {
                return [
                    'status' => 'error',
                    'message' => 'Hotel Transfers require an active Website service with vehicle-group pricing.',
                    'errors' => ['settings.hotel_transfer_service_type_id' => ['Select an active Website service using vehicle-group pricing.']],
                ];
            }
        }

        return null;
    }

    public function saveHotelTransferBookingSettings(array $settings, mixed $userId): void
    {
        if (! array_key_exists('hotel_transfers_enabled', $settings) && ! array_key_exists('hotel_transfer_service_type_id', $settings)) {
            return;
        }

        $enabled = array_key_exists('hotel_transfers_enabled', $settings)
            ? filter_var($settings['hotel_transfers_enabled'], FILTER_VALIDATE_BOOLEAN)
            : filter_var($this->get('hotel_transfers_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $serviceId = array_key_exists('hotel_transfer_service_type_id', $settings)
            ? $settings['hotel_transfer_service_type_id']
            : $this->get('hotel_transfer_service_type_id');

        DB::transaction(function () use ($enabled, $serviceId, $userId): void {
            BusinessSetting::updateOrCreate(
                ['type' => 'hotel_transfers_enabled'],
                ['value' => WebsiteSetting::normalizeValue($enabled), 'updated_user_id' => $userId]
            );
            BusinessSetting::updateOrCreate(
                ['type' => 'hotel_transfer_service_type_id'],
                ['value' => WebsiteSetting::normalizeValue($serviceId), 'updated_user_id' => $userId]
            );
            if (\Illuminate\Support\Facades\Schema::hasTable('booking_form_tabs')) {
                \App\Models\BookingFormTab::query()->where('code', 'hotel_transfers')->update(['enabled' => $enabled]);
            }
        });

        $this->clearCache('hotel_transfers_enabled');
        $this->clearCache('hotel_transfer_service_type_id');
        Cache::forget('booking_form_tabs');
        Cache::forget('sitemap:'.sha1((string) config('app.url')));
        $serviceTypesVersionKey = InstallationCacheKey::make('ref.service-types.v');
        Cache::put($serviceTypesVersionKey, ((int) Cache::get($serviceTypesVersionKey, 0)) + 1, 86400);
    }

    /**
     * Get all appearance settings
     */
    public function getHeaderSettings(): array
    {
        $types = [
            // Canonical header labels used in blades
            'header_help_label',
            'header_cart_label',
            'header_contact_label',
            'header_menu_label',
            'header_mobile_cart_label',
            'header_quick_search_label',
            // Legacy keys (backward compatibility)
            'header_need_help_text',
            'header_cart_text',
            'header_search_placeholder',
            'header_quick_search_1',
            'header_quick_search_2',
            'header_quick_search_3',
            'header_quick_search_4',
            'header_logo_alt_text',
            'logo_header',
            'logo_header_alt',
            'logo_mobile',
            'logo_mobile_alt',
        ];

        return $this->getMultiple($types);
    }

    public function getFooterSettings(): array
    {
        $types = [
            // Canonical footer labels used in blades
            'footer_inquiry_heading',
            'footer_inquiry_subheading',
            'footer_email_label',
            'footer_phone_label',
            'footer_company_tagline',
            // Legacy keys (backward compatibility)
            'footer_inquiry_title',
            'footer_inquiry_subtitle',
            'footer_whatsapp_label',
            'footer_mail_label',
            'footer_call_label',
            'footer_whatsapp_number',
            'footer_services_title',
            'footer_routes_title',
            'footer_support_title',
            'footer_company_name',
            'footer_copyright_text',
            'footer_copyright_url',
            'footer_description',
            'footer_cta_enabled',
            'footer_cta_image',
            'footer_cta_eyebrow',
            'footer_cta_heading',
            'footer_cta_description',
            'footer_cta_location',
            'footer_cta_book_label',
            'footer_cta_book_url',
            'footer_cta_chat_label',
            'footer_quick_title',
            'footer_privacy_url',
            'footer_terms_url',
            'footer_newsletter_enabled',
            'footer_newsletter_heading',
            'footer_newsletter_subheading',
            'footer_newsletter_placeholder',
            // Services Links
            'footer_services_link_1_text',
            'footer_services_link_1_url',
            'footer_services_link_2_text',
            'footer_services_link_2_url',
            'footer_services_link_3_text',
            'footer_services_link_3_url',
            'footer_services_link_4_text',
            'footer_services_link_4_url',
            'footer_services_link_5_text',
            'footer_services_link_5_url',
            'footer_services_link_6_text',
            'footer_services_link_6_url',
            'footer_services_link_7_text',
            'footer_services_link_7_url',
            'footer_services_link_8_text',
            'footer_services_link_8_url',
            'footer_services_link_9_text',
            'footer_services_link_9_url',
            'footer_services_link_10_text',
            'footer_services_link_10_url',
            // Routes Links
            'footer_routes_link_1_text',
            'footer_routes_link_1_url',
            'footer_routes_link_2_text',
            'footer_routes_link_2_url',
            'footer_routes_link_3_text',
            'footer_routes_link_3_url',
            'footer_routes_link_4_text',
            'footer_routes_link_4_url',
            'footer_routes_link_5_text',
            'footer_routes_link_5_url',
            'footer_routes_link_6_text',
            'footer_routes_link_6_url',
            'footer_routes_link_7_text',
            'footer_routes_link_7_url',
            'footer_routes_link_8_text',
            'footer_routes_link_8_url',
            'footer_routes_link_9_text',
            'footer_routes_link_9_url',
            'footer_routes_link_10_text',
            'footer_routes_link_10_url',
            // Support Links
            'footer_support_link_1_text',
            'footer_support_link_1_url',
            'footer_support_link_2_text',
            'footer_support_link_2_url',
            'footer_support_link_3_text',
            'footer_support_link_3_url',
            'footer_support_link_4_text',
            'footer_support_link_4_url',
            'footer_support_link_5_text',
            'footer_support_link_5_url',
            'footer_support_link_6_text',
            'footer_support_link_6_url',
            'footer_support_link_7_text',
            'footer_support_link_7_url',
            'footer_support_link_8_text',
            'footer_support_link_8_url',
            'footer_support_link_9_text',
            'footer_support_link_9_url',
            'footer_support_link_10_text',
            'footer_support_link_10_url',
            // Footer Media
            'logo_footer',
            'logo_footer_alt',
            'footer_breadcrumb_image',
        ];

        return $this->getMultiple($types);
    }

    public function getAppearanceSettings(): array
    {
        $types = [
            'active_theme',
            'site_loader_gif',
            'primary_color',
            'secondary_color',
            'tertiary_color',
            'logo_header',
            'logo_header_alt',
            'logo_header_alt_text',
            'logo_footer',
            'logo_footer_alt',
            'logo_footer_alt_text',
            'logo_mobile',
            'logo_mobile_alt',
            'logo_mobile_alt_text',
            'favicon',
            'favicon_url',
            'cms_content_placeholder_image',
            'brand_image_1',
            'brand_image_2',
            'brand_image_3',
            'theme_02_slider_images',
            'active_season',
            'seasonal_snowfall_enabled',
        ];

        return $this->getMultiple($types);
    }

    /**
     * Get all settings for a specific category
     */
    public function getCategorySettings(string $category): array
    {
        $method = self::CATEGORY_METHODS[$category] ?? null;

        if ($method && method_exists($this, $method)) {
            return $this->$method();
        }

        throw new \InvalidArgumentException("Invalid settings category: {$category}");
    }

    public function getCategoryKeys(string $category): array
    {
        return array_keys($this->getCategorySettings($category));
    }

    /**
     * Update settings for a specific category
     */
    public function updateCategorySettings(string $category, array $settings): void
    {
        $validSettings = array_flip($this->getCategoryKeys($category));

        foreach ($settings as $type => $value) {
            if (! isset($validSettings[$type])) {
                continue;
            }

            $this->set($type, $value);
        }
    }

    /**
     * Get all branding settings (public - no auth required)
     */
    public function getBrandingSettings(): array
    {
        $types = [
            // Canonical public/company identity
            'site_name',
            'site_tagline',
            'company_name',
            'company_phone',
            'company_whatsapp',
            'company_email',
            'company_address',
            'company_website',
            'default_country_code',

            // Company Branding
            'brand_name',
            'brand_tagline',
            'brand_short_name',

            // Logos
            'brand_logo_primary',
            'brand_logo_secondary',
            'brand_logo_icon',
            'brand_favicon',

            // Colors - Primary
            'brand_color_primary',
            'brand_color_primary_light',
            'brand_color_primary_dark',

            // Colors - Secondary
            'brand_color_secondary',
            'brand_color_secondary_light',
            'brand_color_secondary_dark',

            // Colors - Accent
            'brand_color_accent',
            'brand_color_accent_light',
            'brand_color_accent_dark',

            // Portal Specific
            'portal_title',
            'portal_logo',
            'portal_theme',
            'portal_scheme',
            'portal_sidebar_appearance',
            'portal_sidebar_style',
            // Legacy/alternate key used in admin UI and helpers
            'active_theme',

            // Footer
            'footer_copyright_text',
            'footer_copyright_url',
            'footer_company_name',
        ];

        return $this->withCanonicalBranding($this->getMultiple($types));
    }

    /**
     * Normalize legacy/duplicate branding keys into one usable shape.
     *
     * Canonical identity keys are brand_name, company_name, company_* contact
     * fields, brand_logo_primary, brand_favicon, and portal_title. Legacy keys
     * are still populated so older Blade/Angular templates keep working.
     */
    public function withCanonicalBranding(array $settings): array
    {
        $brandName = $this->firstFilled($settings, ['brand_name', 'site_name', 'company_name'], self::DEFAULT_BRAND_NAME);
        $companyName = $this->firstFilled($settings, ['company_name', 'brand_name', 'site_name'], $brandName);
        $tagline = $this->firstFilled($settings, ['brand_tagline', 'site_tagline'], self::DEFAULT_TAGLINE);
        $shortName = $this->firstFilled($settings, ['brand_short_name', 'brand_name', 'site_name'], $brandName);
        $primaryLogo = $this->firstFilled($settings, ['brand_logo_primary', 'logo_header', 'portal_logo'], '');
        $favicon = $this->firstFilled($settings, ['brand_favicon', 'favicon', 'favicon_url'], '');

        $settings['brand_name'] = $brandName;
        $settings['brand_short_name'] = $shortName;
        $settings['brand_tagline'] = $tagline;
        $settings['site_name'] = $this->filled($settings['site_name'] ?? null) ? $settings['site_name'] : $brandName;
        $settings['site_tagline'] = $this->filled($settings['site_tagline'] ?? null) ? $settings['site_tagline'] : $tagline;
        $settings['company_name'] = $companyName;
        $settings['company_whatsapp'] = $this->firstFilled($settings, ['company_whatsapp', 'footer_whatsapp_number'], $settings['company_phone'] ?? '');
        $settings['footer_company_name'] = $this->firstFilled($settings, ['footer_company_name'], $companyName);

        $settings['brand_logo_primary'] = $primaryLogo;
        $settings['brand_logo_secondary'] = $this->firstFilled($settings, ['brand_logo_secondary', 'logo_footer'], $primaryLogo);
        $settings['brand_logo_icon'] = $this->firstFilled($settings, ['brand_logo_icon', 'logo_mobile'], $primaryLogo);
        $settings['brand_favicon'] = $favicon;
        $settings['logo_header'] = $this->firstFilled($settings, ['logo_header'], $primaryLogo);
        $settings['logo_footer'] = $this->firstFilled($settings, ['logo_footer'], $settings['brand_logo_secondary']);
        $settings['logo_mobile'] = $this->firstFilled($settings, ['logo_mobile'], $settings['brand_logo_icon']);
        $settings['favicon'] = $favicon;
        $settings['portal_logo'] = $this->firstFilled($settings, ['portal_logo'], $primaryLogo);
        $settings['portal_title'] = $this->firstFilled($settings, ['portal_title'], $brandName.' | Portal');
        $settings['portal_theme'] = $this->firstFilled($settings, ['portal_theme'], 'theme-brand');
        $settings['portal_scheme'] = $this->normalizeAllowed(
            $this->firstFilled($settings, ['portal_scheme'], 'light'),
            ['light', 'dark', 'auto'],
            'light'
        );
        $settings['portal_sidebar_appearance'] = $this->normalizeAllowed(
            $this->firstFilled($settings, ['portal_sidebar_appearance'], 'default'),
            ['default', 'dense', 'thin', 'compact'],
            'default'
        );
        $settings['portal_sidebar_style'] = $this->normalizeAllowed(
            $this->firstFilled($settings, ['portal_sidebar_style'], 'dark'),
            ['dark', 'light', 'brand'],
            'dark'
        );

        return $settings;
    }

    private function normalizeAllowed(?string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private function firstFilled(array $settings, array $keys, ?string $default = null): ?string
    {
        foreach ($keys as $key) {
            if ($this->filled($settings[$key] ?? null)) {
                return trim((string) $settings[$key]);
            }
        }

        return $default;
    }

    private function filled($value): bool
    {
        return $value !== null && trim((string) $value) !== '';
    }

    /**
     * Get all settings organized by categories
     */
    public function getAllCategorizedSettings(?array $categories = null): array
    {
        $categoryMethods = [
            'general' => 'getGeneralSettings',
            'homepage' => 'getHomepageSettings',
            'header' => 'getHeaderSettings',
            'footer' => 'getFooterSettings',
            'about' => 'getAboutPageSettings',
            'faq' => 'getFaqPageSettings',
            'corporate' => 'getCorporateSettings',
            'pointToPoint' => 'getPointToPointSettings',
            'seo' => 'getSeoSettings',
            'social_media' => 'getSocialMediaSettings',
            'contact' => 'getContactPageSettings',
            'payment' => 'getPaymentSettings',
            'booking' => 'getBookingSettings',
            'driverMobile' => 'getDriverMobileSettings',
            'security' => 'getSecuritySettings',
            'email' => 'getEmailSettings',
            'sms' => 'getSmsSettings',
            'appearance' => 'getAppearanceSettings',
            'branding' => 'getBrandingSettings',
        ];

        if ($categories === null) {
            $categories = array_keys($categoryMethods);
        }

        $settings = [];
        foreach ($categoryMethods as $category => $method) {
            if (in_array($category, $categories, true)) {
                $settings[$category] = $this->{$method}();
            }
        }

        return $settings;
    }
}
