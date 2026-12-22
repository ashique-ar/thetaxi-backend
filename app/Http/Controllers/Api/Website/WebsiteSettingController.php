<?php
// app/Http/Controllers/Api/Website/WebsiteSettingController.php
namespace App\Http\Controllers\Api\Website;

use App\Http\Controllers\Controller;
use App\Models\Website\WebsiteSetting;
use App\Models\BusinessSetting;
use App\Http\Requests\Website\WebsiteSetting\CreateWebsiteSettingRequest;
use App\Http\Requests\Website\WebsiteSetting\UpdateWebsiteSettingRequest;
use App\Http\Resources\Website\WebsiteSettingResource;
use App\Services\WebsiteSettingsService;
use App\Services\Hr\Attendance\AttendanceIngestionActivationGuard;
use App\Support\RobotsRules;
use App\Support\SeoLocaleTag;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class WebsiteSettingController extends Controller
{
    private const MAX_LEGACY_REDIRECTS = 500;
    private const MAX_LEGACY_REDIRECTS_JSON_LENGTH = 100000;

    protected WebsiteSettingsService $settingsService;

    public function __construct(
        WebsiteSettingsService $settingsService,
        private readonly AttendanceIngestionActivationGuard $attendanceActivation,
    )
    {
        $this->settingsService = $settingsService;
        $this->middleware('permission:drivers.view|website-settings.view')->only(['driverMobile']);
        $this->middleware('permission:website-settings.view')->only([
            'index',
            'show',
            'getByKey',
            'homepage',
            'homepageServiceTypes',
            'homepageCmsOptions',
            'getCategory',
            'getAllCategorized',
            'general',
            'seo',
            'socialMedia',
            'payment',
            'security',
            'email',
            'booking',
            'appearance',
        ]);
        $this->middleware('permission:website-settings.create')->only(['store']);
        $this->middleware('permission:website-settings.edit')->only([
            'update',
            'updateByKey',
            'updateMultiple',
            'updateCategory',
            'optimizeClear',
        ]);
        $this->middleware('permission:website-settings.delete')->only(['destroy']);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $q = WebsiteSetting::query();
        if ($request->filled('search')) {
            $q->whereLikeInsensitive('type', $request->search);
        }
        return WebsiteSettingResource::collection(
            $q->paginate($request->per_page ?? 15)
        );
    }

    public function store(CreateWebsiteSettingRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->validateIndexNowKeySetting($data['type'], $data['value'] ?? null);
        $this->validateRobotsRulesSetting($data['type'], $data['value'] ?? null);
        $this->validateTrackingBooleanSetting($data['type'], $data['value'] ?? null);
        $this->validateBookingLookupSetting($data['type'], $data['value'] ?? null);
        $this->validateInstallationWorkflowSetting($data['type'], $data['value'] ?? null);
        $this->validateCheckoutVerificationResendDelay($data['type'], $data['value'] ?? null);
        $this->attendanceActivation->assertCanEnable($request->user(), $data['type'], $data['value'] ?? null);
        $data['value'] = WebsiteSetting::normalizeValue($data['value'] ?? null);
        $data['created_user_id'] = $request->user()->id;
        $setting = WebsiteSetting::updateOrCreate(
            ['type' => $data['type']],
            ['value' => $data['value'], 'created_user_id' => $data['created_user_id'], 'updated_user_id' => $request->user()->id],
        );
        $this->settingsService->clearCache($setting->type);

        return response()->json([
            'status' => 'success',
            'message' => 'Website setting created',
            'data' => ['setting' => new WebsiteSettingResource($setting)]
        ], 201);
    }

    public function show(WebsiteSetting $websiteSetting): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ['setting' => new WebsiteSettingResource($websiteSetting)]
        ]);
    }

    public function update(UpdateWebsiteSettingRequest $request, WebsiteSetting $websiteSetting): JsonResponse
    {
        $data = $request->validated();
        $this->validateIndexNowKeySetting(
            $data['type'] ?? (string) $websiteSetting->type,
            array_key_exists('value', $data) ? $data['value'] : $websiteSetting->value,
        );
        $this->validateRobotsRulesSetting(
            $data['type'] ?? (string) $websiteSetting->type,
            array_key_exists('value', $data) ? $data['value'] : $websiteSetting->value,
        );
        $this->validateTrackingBooleanSetting(
            $data['type'] ?? (string) $websiteSetting->type,
            array_key_exists('value', $data) ? $data['value'] : $websiteSetting->value,
        );
        $this->validateBookingLookupSetting(
            $data['type'] ?? (string) $websiteSetting->type,
            array_key_exists('value', $data) ? $data['value'] : $websiteSetting->value,
        );
        $this->validateInstallationWorkflowSetting(
            $data['type'] ?? (string) $websiteSetting->type,
            array_key_exists('value', $data) ? $data['value'] : $websiteSetting->value,
        );
        $this->validateCheckoutVerificationResendDelay(
            $data['type'] ?? $websiteSetting->type,
            array_key_exists('value', $data) ? $data['value'] : $websiteSetting->value,
        );
        $this->attendanceActivation->assertTypeCanChange(
            (string) $websiteSetting->type, (string) ($data['type'] ?? $websiteSetting->type),
        );
        $this->attendanceActivation->assertCanEnable(
            $request->user(), $data['type'] ?? $websiteSetting->type,
            array_key_exists('value', $data) ? $data['value'] : $websiteSetting->value,
        );
        if (array_key_exists('value', $data)) {
            $data['value'] = WebsiteSetting::normalizeValue($data['value']);
        }
        $data['updated_user_id'] = $request->user()->id;
        $websiteSetting->update($data);

        $this->settingsService->clearCache($websiteSetting->type);

        return response()->json([
            'status' => 'success',
            'message' => 'Website setting updated',
            'data' => ['setting' => new WebsiteSettingResource($websiteSetting)]
        ]);
    }

    public function getByKey(string $section, string $key): JsonResponse
    {
        $type = "{$section}.{$key}";
        $setting = WebsiteSetting::where('type', $type)->first();

        return response()->json([
            'status' => 'success',
            'data' => [
                'setting' => $setting ? new WebsiteSettingResource($setting) : null,
                'value' => WebsiteSettingResource::isSensitiveType($setting?->type) ? null : proxy_s3_urls($setting?->value),
            ],
        ]);
    }

    public function updateByKey(Request $request, string $section, string $key): JsonResponse
    {
        $data = $request->validate([
            'setting_value' => ['nullable'],
            'value' => ['nullable'],
        ]);

        $type = "{$section}.{$key}";
        $value = array_key_exists('setting_value', $data) ? $data['setting_value'] : ($data['value'] ?? null);
        $this->validateIndexNowKeySetting($type, $value);
        $this->validateRobotsRulesSetting($type, $value);
        $this->validateTrackingBooleanSetting($type, $value);
        $this->validateBookingLookupSetting($type, $value);
        $this->validateCheckoutVerificationResendDelay($type, $value);
        $this->attendanceActivation->assertCanEnable($request->user(), $type, $value);
        $setting = WebsiteSetting::updateOrCreate(
            ['type' => $type],
            [
                'value' => WebsiteSetting::normalizeValue($value),
                'updated_user_id' => $request->user()->id,
            ]
        );

        $this->settingsService->clearCache($type);

        return response()->json([
            'status' => 'success',
            'message' => 'Website setting updated',
            'data' => ['setting' => new WebsiteSettingResource($setting)]
        ]);
    }

    public function destroy(WebsiteSetting $websiteSetting): JsonResponse
    {
        $this->attendanceActivation->assertNotDeletable((string) $websiteSetting->type);
        $type = $websiteSetting->type;
        $websiteSetting->delete();

        // Clear cache
        $this->settingsService->clearCache($type);

        return response()->json([
            'status' => 'success',
            'message' => 'Website setting deleted'
        ]);
    }

    /**
     * Update multiple settings at once.
     */
    public function updateMultiple(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'settings' => 'required|array',
            'settings.*.type' => 'required|string|max:255',
            'settings.*.value' => 'nullable',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $updatedSettings = [];
        $types = [];

        $settings = $this->normalizeBookingWorkflowSettingList($request->settings);
        foreach ($settings as $settingData) {
            $this->validateIndexNowKeySetting($settingData['type'], $settingData['value'] ?? null);
            $this->validateRobotsRulesSetting($settingData['type'], $settingData['value'] ?? null);
            $this->validateTrackingBooleanSetting($settingData['type'], $settingData['value'] ?? null);
            $this->validateBookingLookupSetting($settingData['type'], $settingData['value'] ?? null);
            $this->validateInstallationWorkflowSetting($settingData['type'], $settingData['value'] ?? null);
            $this->validateCheckoutVerificationResendDelay($settingData['type'], $settingData['value'] ?? null);
            $this->attendanceActivation->assertCanEnable($request->user(), $settingData['type'], $settingData['value'] ?? null);
        }

        foreach ($settings as $settingData) {
            $setting = WebsiteSetting::updateOrCreate(
                ['type' => $settingData['type']],
                [
                    'value' => WebsiteSetting::normalizeValue($settingData['value'] ?? null),
                    'updated_user_id' => $request->user()->id,
                ]
            );

            $updatedSettings[] = new WebsiteSettingResource($setting);
            $types[] = $settingData['type'];
        }

        // Clear cache for all updated types
        foreach ($types as $type) {
            $this->settingsService->clearCache($type);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Website settings updated successfully',
            'data' => $updatedSettings
        ]);
    }

    /**
     * Get all homepage settings.
     */
    public function homepage(): JsonResponse
    {
        $settings = $this->settingsService->getHomepageSettings();

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings))
        ]);
    }

    public function homepageServiceTypes(): JsonResponse
    {
        $serviceTypes = \App\Models\Service\ServiceType::publicContext()->active()
            ->where(fn ($query) => $query->where('is_internal', false)->orWhereNull('is_internal'));
        $this->settingsService->scopeVisibleServiceTypes($serviceTypes);

        return response()->json([
            'status' => 'success',
            'data' => $serviceTypes
                ->with(['packages' => fn ($query) => $query->where('is_active', true)->select('id', 'service_type_id', 'name')])
                ->orderBy('priority')->orderBy('name')
                ->get(['id', 'code', 'name']),
        ]);
    }

    public function homepageCmsOptions(): JsonResponse
    {
        $types = \App\Models\Website\CmsContentType::query()
            ->where('is_active', true)
            ->whereDoesntHave('parent', fn ($query) => $query->where('is_active', false))
            ->orderBy('display_order')->orderBy('title')
            ->get(['id', 'title', 'slug']);
        $items = \App\Models\Website\CmsContent::published()
            ->whereIn('cms_content_type_id', $types->pluck('id'))
            ->orderBy('title')
            ->get(['id', 'cms_content_type_id', 'title']);

        return response()->json(['status' => 'success', 'data' => [
            'types' => $types,
            'items' => $items,
        ]]);
    }

    /**
     * Get settings by category
     */
    public function getCategory(string $category): JsonResponse
    {
        try {
            $settings = $this->settingsService->getCategorySettings($category);

            return response()->json([
                'status' => 'success',
                'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings))
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Update settings for a specific category
     */
    public function updateCategory(Request $request, string $category): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'settings' => 'required|array',
            'settings.*' => 'nullable',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        if ($category === 'general' && array_key_exists('default_country_code', $request->input('settings', []))) {
            $countryValidator = Validator::make($request->input('settings', []), [
                'default_country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            ]);
            if ($countryValidator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Default country must be a two-letter ISO code or blank.',
                    'errors' => $countryValidator->errors(),
                ], 422);
            }
        }

        if ($category === 'footer' && array_key_exists('footer_copyright_url', $request->input('settings', []))) {
            $copyrightUrlValidator = Validator::make($request->input('settings', []), [
                'footer_copyright_url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            ]);
            if ($copyrightUrlValidator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Enter a valid HTTP or HTTPS copyright link, or leave it blank.',
                    'errors' => $copyrightUrlValidator->errors(),
                ], 422);
            }
        }

        if ($category === 'booking' && array_key_exists('checkout_customer_verification_resend_seconds', $request->input('settings', []))) {
            $resendValidator = Validator::make($request->input('settings', []), [
                'checkout_customer_verification_resend_seconds' => ['required', 'integer', 'between:30,600'],
            ]);
            if ($resendValidator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Set the verification resend delay to a whole number between 30 and 600 seconds.',
                    'errors' => $resendValidator->errors(),
                ], 422);
            }
        }

        if ($category === 'homepage') {
            $homepageValidator = Validator::make($request->input('settings', []), [
                'homepage_section_order' => 'nullable|array',
                'homepage_section_order.*' => 'string|max:120',
                'offer_slider_link_1' => ['nullable', 'string', 'max:2048', 'regex:~^(?:/(?!/)[a-zA-Z0-9/_#?=&%.-]*|https://[a-zA-Z0-9._\~:/?#@!$&()*+,;=%-]+)$~i'],
                'offer_slider_link_2' => ['nullable', 'string', 'max:2048', 'regex:~^(?:/(?!/)[a-zA-Z0-9/_#?=&%.-]*|https://[a-zA-Z0-9._\~:/?#@!$&()*+,;=%-]+)$~i'],
                'why_media_type' => ['nullable', 'in:image,video'],
                'why_video_image' => ['nullable', 'string', 'max:2048'],
                'promotional_section_description' => ['nullable', 'string', 'max:2000'],
                'why_video_url' => ['required_if:why_media_type,video', 'nullable', 'string', 'max:2048', 'regex:~^https://(?:www\.)?(?:youtube\.com|youtu\.be)/[A-Za-z0-9_?=&/%.-]+$~i'],
                'why_video_heading' => ['nullable', 'string', 'max:500'],
                'why_section_description' => ['nullable', 'string', 'max:2000'],
                'why_help_text' => ['nullable', 'string', 'max:500'],
                'why_help_cta_text' => ['nullable', 'string', 'max:100'],
                'why_help_cta_link' => ['nullable', 'string', 'max:2048', 'regex:~^(?:/(?!/)[a-zA-Z0-9/_#?=&%.-]*|https://[a-zA-Z0-9._\\~:/?#@!$&()*+,;=%-]+)$~i'],
                'review_provider' => ['nullable', 'in:tripadvisor,google,trustpilot,facebook,custom'],
                'review_provider_name' => ['required_if:review_provider,custom', 'nullable', 'string', 'max:80'],
                'review_provider_url' => ['nullable', 'url:http,https', 'max:2048'],
                'review_provider_logo' => ['nullable', 'string', 'max:2048'],
                'review_rating' => ['nullable', 'numeric', 'between:1,5'],
                'why_banner_badge' => ['nullable', 'string', 'max:160'],
                'why_banner_heading' => ['nullable', 'string', 'max:250'],
                'why_banner_cta_primary_text' => ['nullable', 'string', 'max:100'],
                'why_banner_cta_primary_link' => ['nullable', 'string', 'max:2048', 'regex:~^(?:/(?!/)[a-zA-Z0-9/_#?=&%.-]*|https://[a-zA-Z0-9._\~:/?#@!$&()*+,;=%-]+)$~i'],
                'why_banner_cta_secondary_text' => ['nullable', 'string', 'max:100'],
                'why_banner_cta_secondary_link' => ['nullable', 'string', 'max:2048', 'regex:~^(?:/(?!/)[a-zA-Z0-9/_#?=&%.-]*|https://[a-zA-Z0-9._\~:/?#@!$&()*+,;=%-]+)$~i'],
                'why_feature_description_1' => ['nullable', 'string', 'max:1000'],
                'why_feature_description_2' => ['nullable', 'string', 'max:1000'],
                'why_feature_description_3' => ['nullable', 'string', 'max:1000'],
                'why_feature_description_4' => ['nullable', 'string', 'max:1000'],
                'tripadvisor_review' => ['nullable', 'numeric', 'between:0,5'],
                'services_view_all_text' => ['nullable', 'string', 'max:120'],
                'destinations_view_all_text' => ['nullable', 'string', 'max:120'],
                'packages_view_all_text' => ['nullable', 'string', 'max:120'],
                'blog_view_all_text' => ['nullable', 'string', 'max:120'],
                'feature_cta_link' => ['nullable', 'string', 'max:2048', 'regex:~^(?:/(?!/)[a-zA-Z0-9/_#?=&%.-]*|https://[a-zA-Z0-9._~:/?#@!$&()*+,;=%-]+)$~i'],
            ]);
            if ($homepageValidator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Check the homepage section content and links.',
                    'errors' => $homepageValidator->errors(),
                ], 422);
            }
        }

        if ($category === 'seo' && array_key_exists('microsoft_clarity_id', $request->input('settings', []))) {
            $clarityValidator = Validator::make($request->input('settings', []), [
                'microsoft_clarity_id' => ['nullable', 'string', 'max:32', 'regex:/^[a-zA-Z0-9]*$/'],
            ]);
            if ($clarityValidator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Enter a valid Microsoft Clarity project ID or leave it blank.',
                    'errors' => $clarityValidator->errors(),
                ], 422);
            }
        }

        if ($category === 'seo' && array_key_exists('seo_default_locale', $request->input('settings', []))) {
            $localeValidator = Validator::make($request->input('settings', []), [
                'seo_default_locale' => [
                    'nullable',
                    'string',
                    'max:255',
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if (is_string($value) && trim($value) !== '' && SeoLocaleTag::normalize($value) === null) {
                            $fail('Enter a valid BCP 47 language tag, such as en-GB or zh-Hans-CN.');
                        }
                    },
                ],
            ]);
            if ($localeValidator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Check the default language tag.',
                    'errors' => $localeValidator->errors(),
                ], 422);
            }
        }

        if ($category === 'seo' && array_key_exists('google_maps_browser_api_key', $request->input('settings', []))) {
            $mapsKeyValidator = Validator::make($request->input('settings', []), [
                'google_maps_browser_api_key' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]*$/'],
            ]);
            if ($mapsKeyValidator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Enter a valid Google Maps browser key or leave it blank.',
                    'errors' => $mapsKeyValidator->errors(),
                ], 422);
            }
        }

        if ($category === 'seo' && array_key_exists('seo_indexable', $request->input('settings', []))) {
            $indexableValidator = Validator::make($request->input('settings', []), [
                'seo_indexable' => ['required', 'boolean'],
            ]);
            if ($indexableValidator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Choose whether search engines can index this site.',
                    'errors' => $indexableValidator->errors(),
                ], 422);
            }
        }

        if ($category === 'seo' && array_key_exists('website_legacy_redirects', $request->input('settings', []))) {
            $rawRedirects = $request->input('settings.website_legacy_redirects');
            if ($rawRedirects !== null && $rawRedirects !== '') {
                $redirectObject = is_string($rawRedirects) && strlen($rawRedirects) <= self::MAX_LEGACY_REDIRECTS_JSON_LENGTH
                    ? json_decode($rawRedirects)
                    : null;
                $redirects = is_object($redirectObject) ? (array) $redirectObject : null;
                $isSafePath = static function ($path, bool $allowQueryAndFragment = false): bool {
                    if (!is_string($path)
                        || strlen($path) > 2048
                        || !str_starts_with($path, '/')
                        || str_starts_with($path, '//')
                        || str_contains($path, '\\')
                        || preg_match('/[\x00-\x20]/', $path)
                        || (!$allowQueryAndFragment && preg_match('/[?#]/', $path))) {
                        return false;
                    }

                    $parsedPath = parse_url($path, PHP_URL_PATH);

                    return is_string($parsedPath)
                        && str_starts_with($parsedPath, '/')
                        && !str_starts_with($parsedPath, '//');
                };
                $invalidRedirect = !is_array($redirects) || count($redirects) > self::MAX_LEGACY_REDIRECTS;
                foreach ($redirects ?? [] as $source => $target) {
                    $targetPath = is_string($target) ? parse_url($target, PHP_URL_PATH) : null;
                    if (!$isSafePath($source)
                        || !$isSafePath($target, true)
                        || $source === $target
                        || !is_string($targetPath)
                        || array_key_exists($targetPath, $redirects)) {
                        $invalidRedirect = true;
                        break;
                    }
                }
                if ($invalidRedirect) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Use up to ' . self::MAX_LEGACY_REDIRECTS . ' same-site path redirects in a JSON object. Do not map a path to itself or another redirect path.',
                        'errors' => ['settings.website_legacy_redirects' => ['Check the redirect paths and JSON format.']],
                    ], 422);
                }
            }
        }

        if ($category === 'booking' && array_key_exists('feature_hr_attendance_ingestion_enabled', $request->input('settings', []))) {
            $this->attendanceActivation->assertCanEnable(
                $request->user(), 'feature_hr_attendance_ingestion_enabled', $request->input('settings.feature_hr_attendance_ingestion_enabled'),
            );
        }

        if ($category === 'homepage') {
            $hero = $request->input('settings', []);
            if (array_key_exists('hero_slides', $hero) && is_string($hero['hero_slides'])) {
                $decoded = json_decode($hero['hero_slides'], true);
                $hero['hero_slides'] = json_last_error() === JSON_ERROR_NONE ? $decoded : false;
            }
            if (array_key_exists('hero_display_modes', $hero)) {
                if ($hero['hero_display_modes'] === '' || $hero['hero_display_modes'] === null) {
                    $hero['hero_display_modes'] = [];
                } elseif (is_string($hero['hero_display_modes'])) {
                    $decoded = json_decode($hero['hero_display_modes'], true);
                    if (is_string($decoded)) {
                        $decoded = json_decode($decoded, true);
                    }
                    $hero['hero_display_modes'] = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : false;
                }
            }
            if (array_key_exists('hero_display_styles', $hero)) {
                if ($hero['hero_display_styles'] === '' || $hero['hero_display_styles'] === null) {
                    $hero['hero_display_styles'] = [];
                } elseif (is_string($hero['hero_display_styles'])) {
                    $decoded = json_decode($hero['hero_display_styles'], true);
                    if (is_string($decoded)) {
                        $decoded = json_decode($decoded, true);
                    }
                    $hero['hero_display_styles'] = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : false;
                }
            }
            $heroValidator = Validator::make($hero, [
                'hero_display_mode' => 'sometimes|required|in:image,video,carousel',
                'hero_display_modes' => 'sometimes|nullable|array',
                'hero_display_modes.*' => 'required|in:image,video,carousel',
                'hero_display_styles' => 'sometimes|nullable|array',
                'hero_display_styles.*' => 'required|in:overlay,light',
                'hero_slides' => 'sometimes|array|list|max:30',
                'hero_slides.*' => 'required|array',
                'hero_slides.*.type' => 'sometimes|in:image,video',
                'hero_slides.*.desktop' => 'nullable|string|max:2048',
                'hero_slides.*.mobile' => 'nullable|string|max:2048',
                'hero_slides.*.video' => 'nullable|string|max:2048',
                'hero_slides.*.poster' => 'nullable|string|max:2048',
                'hero_slides.*.heading' => 'nullable|string|max:500',
                'hero_slides.*.subheading' => 'nullable|string|max:2000',
                'hero_slides.*.caption' => 'nullable|string|max:1000',
                'hero_slides.*.alt' => 'nullable|string|max:500',
                'hero_slides.*.eyebrow' => 'nullable|string|max:500',
                'hero_slides.*.location_label' => 'nullable|string|max:500',
                'hero_slides.*.cta_text' => 'nullable|string|max:200',
                'hero_slides.*.cta_url' => ['nullable', 'string', 'max:2048', 'regex:~^/(?!/)[a-zA-Z0-9/_#?=&%.\-]*$~'],
            ]);
            if ($heroValidator->fails()) {
                return response()->json(['status' => 'error', 'message' => 'Check the main banner settings.', 'errors' => $heroValidator->errors()], 422);
            }
        }

        if ($category === 'homepage' && array_key_exists('homepage_vehicle_sections', $request->settings)) {
            $sections = $request->input('settings.homepage_vehicle_sections');
            $sectionValidator = Validator::make(['sections' => $sections], [
                'sections' => 'present|array',
                'sections.*' => 'required|array',
                'sections.*.section_id' => 'nullable|uuid',
                'sections.*.enabled' => 'required|boolean',
                'sections.*.service_type' => 'required|string|max:100',
                'sections.*.style' => 'nullable|in:light,dark',
                'sections.*.title' => 'required|string|max:120',
                'sections.*.eyebrow' => 'nullable|string|max:80',
                'sections.*.description' => 'nullable|string|max:500',
                'sections.*.view_all_text' => 'nullable|string|max:80',
                'sections.*.duration_days' => 'required|integer|min:1|max:60',
                'sections.*.package_id' => 'nullable|uuid',
                'sections.*.package_hours' => 'nullable|integer|min:0|max:720',
                'sections.*.estimated_distance_km' => 'nullable|integer|min:0|max:5000',
                'sections.*.limit' => 'required|integer|min:1|max:24',
                'sections.*.sort_order' => 'nullable|in:price_asc,price_desc,name_asc,name_desc',
            ]);
            if ($sectionValidator->fails()) {
                return response()->json(['status' => 'error', 'message' => 'Invalid vehicle sections', 'errors' => $sectionValidator->errors()], 422);
            }
            $allowed = \App\Models\Service\ServiceType::publicContext()->active()
                ->where(fn ($query) => $query->where('is_internal', false)->orWhereNull('is_internal'))
                ->whereIn('code', array_values(array_unique(array_column($sections, 'service_type'))))->pluck('code')->all();
            if (count(array_diff(array_column($sections, 'service_type'), $allowed))) {
                return response()->json(['status' => 'error', 'message' => 'Select an active public service type for every vehicle section.'], 422);
            }
            foreach ($sections as $section) {
                if (!empty($section['package_id']) && !\App\Models\Service\ServiceType::publicContext()
                    ->where('code', $section['service_type'])
                    ->whereHas('packages', fn ($query) => $query->where('id', $section['package_id'])->where('is_active', true))
                    ->exists()) {
                    return response()->json(['status' => 'error', 'message' => 'Select a package belonging to the chosen service type.'], 422);
                }
            }
        }

        if ($category === 'homepage' && array_key_exists('homepage_cms_sections', $request->settings)) {
            $sections = $request->input('settings.homepage_cms_sections');
            $sectionValidator = Validator::make(['sections' => $sections], [
                'sections' => 'present|array',
                'sections.*' => 'required|array',
                'sections.*.section_id' => 'nullable|uuid',
                'sections.*.enabled' => 'required|boolean',
                'sections.*.content_type_id' => 'nullable|uuid',
                'sections.*.title' => 'nullable|string|max:120',
                'sections.*.eyebrow' => 'nullable|string|max:80',
                'sections.*.description' => 'nullable|string|max:500',
                'sections.*.mode' => 'required|in:manual,featured,latest',
                'sections.*.layout' => 'nullable|in:cards,features,banner,testimonials,logos',
                'sections.*.placement' => 'nullable|in:before_fleet,after_fleet',
                'sections.*.content_ids' => 'present|array',
                'sections.*.content_ids.*' => 'uuid',
                'sections.*.limit' => 'required|integer|min:1|max:24',
                'sections.*.link_text' => 'nullable|string|max:80',
            ]);
            if ($sectionValidator->fails()) {
                return response()->json(['status' => 'error', 'message' => 'Invalid CMS sections', 'errors' => $sectionValidator->errors()], 422);
            }
            $enabledSections = array_values(array_filter($sections, fn ($section) => $section['enabled']));
            foreach ($enabledSections as $section) {
                if (empty($section['content_type_id']) || empty(trim((string) ($section['title'] ?? '')))) {
                    return response()->json(['status' => 'error', 'message' => 'Visible CMS sections need a content type and title.'], 422);
                }
            }
            $validTypes = \App\Models\Website\CmsContentType::query()
                ->where('is_active', true)
                ->whereDoesntHave('parent', fn ($query) => $query->where('is_active', false))
                ->whereIn('id', array_column($enabledSections, 'content_type_id'))->pluck('id')->all();
            if (count(array_diff(array_column($enabledSections, 'content_type_id'), $validTypes))) {
                return response()->json(['status' => 'error', 'message' => 'Select an active CMS content type for every section.'], 422);
            }
            foreach ($sections as $section) {
                $ids = array_values(array_unique($section['content_ids']));
                if ($section['enabled'] && $section['mode'] === 'manual' && (!$ids || \App\Models\Website\CmsContent::published()
                    ->where('cms_content_type_id', $section['content_type_id'])
                    ->whereIn('id', $ids)->count() !== count($ids))) {
                    return response()->json(['status' => 'error', 'message' => 'Choose published items from the selected content type.'], 422);
                }
            }
        }

        if ($category === 'booking') {
            if ($tourError = $this->settingsService->validateTourBookingSettings($request->input('settings', []))) {
                return response()->json($tourError, 422);
            }
            if ($hotelTransferError = $this->settingsService->validateHotelTransferBookingSettings($request->input('settings', []))) {
                return response()->json($hotelTransferError, 422);
            }
        }

        try {
            $settings = $category === 'booking'
                ? $this->normalizeBookingWorkflowSettings($request->settings)
                : $request->settings;
            if ($category === 'seo' && array_key_exists('seo_default_locale', $settings)) {
                $settings['seo_default_locale'] = SeoLocaleTag::normalize($settings['seo_default_locale']) ?? '';
            }
            foreach ($settings as $type => $value) {
                $this->validateIndexNowKeySetting((string) $type, $value);
                $this->validateRobotsRulesSetting((string) $type, $value);
                $this->validateTrackingBooleanSetting((string) $type, $value);
                $this->validateBookingLookupSetting((string) $type, $value);
                $this->validateInstallationWorkflowSetting((string) $type, $value);
            }

            if ($category === 'appearance' && array_key_exists('active_theme', $settings)) {
                $requestedTheme = is_string($settings['active_theme']) ? $settings['active_theme'] : null;
                if (!in_array($requestedTheme, get_allowed_themes(), true)) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Validation failed',
                        'errors' => ['settings.active_theme' => ['The selected website theme is not available.']],
                    ], 422);
                }

                $settings['active_theme'] = normalize_theme_identifier($requestedTheme);
            }
            $validSettings = array_flip($this->settingsService->getCategoryKeys($category));
            $invalidSettings = array_values(array_diff(array_keys($settings), array_keys($validSettings)));

            if (!empty($invalidSettings)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid settings for category: ' . $category,
                    'errors' => ['settings' => $invalidSettings],
                ], 422);
            }

            $updatedSettings = [];
            foreach ($settings as $type => $value) {
                if ($category === 'booking' && in_array($type, ['tours_enabled', 'tour_service_type_id', 'hotel_transfers_enabled', 'hotel_transfer_service_type_id'], true)) {
                    continue;
                }
                $setting = WebsiteSetting::updateOrCreate(
                    ['type' => $type],
                    [
                        'value' => WebsiteSetting::normalizeValue($value),
                        'updated_user_id' => $request->user()->id,
                    ]
                );

                $updatedSettings[] = new WebsiteSettingResource($setting);
                $this->settingsService->clearCache($type);
            }

            if ($category === 'homepage' && array_key_exists('homepage_cms_sections', $settings)) {
                \App\Services\HomepageCmsSections::clearCache();
            }

            if ($category === 'seo' && array_key_exists('seo_indexable', $settings)) {
                Cache::forget('sitemap:' . sha1((string) config('app.url')));
            }

            if ($category === 'booking') {
                $this->settingsService->saveTourBookingSettings($settings, $request->user()?->id);
                $this->settingsService->saveHotelTransferBookingSettings($settings, $request->user()?->id);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Settings updated successfully',
                'data' => $updatedSettings
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 400);
        }
    }

    private function validateIndexNowKeySetting(string $type, mixed $value): void
    {
        if ($type !== 'indexnow_key' || $value === null || $value === '') {
            return;
        }

        Validator::make(['value' => $value], [
            'value' => ['required', 'string', 'regex:/^[A-Fa-f0-9-]{8,128}$/'],
        ])->validate();
    }

    private function validateRobotsRulesSetting(string $type, mixed $value): void
    {
        if ($type !== 'seo_robots_custom_rules') {
            return;
        }

        Validator::make(['value' => $value], [
            'value' => [
                'nullable',
                'string',
                'max:' . RobotsRules::MAX_LENGTH,
                function (string $attribute, mixed $value, \Closure $fail): void {
                    try {
                        RobotsRules::normalize($value);
                    } catch (\InvalidArgumentException $exception) {
                        $fail($exception->getMessage());
                    }
                },
            ],
        ])->validate();
    }

    private function validateTrackingBooleanSetting(string $type, mixed $value): void
    {
        if (!in_array($type, ['tracking_consent_required', 'google_analytics_contact_events'], true)) {
            return;
        }

        Validator::make(['value' => $value], [
            'value' => ['required', 'boolean'],
        ])->validate();
    }

    private function validateBookingLookupSetting(string $type, mixed $value): void
    {
        $rules = match ($type) {
            'checkout_returning_customer_lookup_enabled' => ['required', 'boolean'],
            'booking_default_minimum_km' => ['required', 'numeric', 'min:0', 'max:5000'],
            'booking_search_expiry_hours' => ['required', 'integer', 'min:0', 'max:8760'],
            default => null,
        };
        if ($rules === null) {
            return;
        }

        Validator::make(['value' => $value], ['value' => $rules])->validate();
    }

    /**
     * Get all categorized settings
     */
    public function getAllCategorized(Request $request): JsonResponse
    {
        $categories = match ($request->query('area')) {
            'website' => [
                'general',
                'branding',
                'homepage',
                'header',
                'booking',
                'footer',
                'about',
                'faq',
                'corporate',
                'pointToPoint',
                'seo',
                'social_media',
                'contact',
                'payment',
                'appearance',
            ],
            'application' => [
                'branding',
                'booking',
                'driverMobile',
                'security',
                'email',
            ],
            default => null,
        };

        $settings = $this->settingsService->getAllCategorizedSettings($categories);

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings)),
            'meta' => [
                'theme_options' => $this->releasedThemeOptions(),
                'tour_service_types' => $this->settingsService->getTourServiceOptions(),
                'hotel_transfer_service_types' => $this->settingsService->getHotelTransferServiceOptions(),
            ],
        ]);
    }

    /**
     * Get general settings
     */
    public function general(): JsonResponse
    {
        $settings = $this->settingsService->getGeneralSettings();

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings))
        ]);
    }

    /**
     * Get SEO settings
     */
    public function seo(): JsonResponse
    {
        $settings = $this->settingsService->getSeoSettings();

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings))
        ]);
    }

    /**
     * Get social media settings
     */
    public function socialMedia(): JsonResponse
    {
        $settings = $this->settingsService->getSocialMediaSettings();

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings))
        ]);
    }

    /**
     * Get payment settings
     */
    public function payment(): JsonResponse
    {
        $settings = $this->settingsService->getPaymentSettings();

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings))
        ]);
    }

    /**
     * Get security settings
     */
    public function security(): JsonResponse
    {
        $settings = $this->settingsService->getSecuritySettings();

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings))
        ]);
    }

    /**
     * Get email settings
     */
    public function email(): JsonResponse
    {
        $settings = $this->settingsService->getEmailSettings();

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings))
        ]);
    }

    /**
     * Get booking settings
     */
    public function booking(): JsonResponse
    {
        $settings = $this->settingsService->getBookingSettings();

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings))
        ]);
    }

    /**
     * Get driver mobile app settings
     */
    public function driverMobile(): JsonResponse
    {
        $settings = $this->settingsService->getDriverMobileSettings();

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings))
        ]);
    }

    /**
     * Get appearance settings
     */
    public function appearance(): JsonResponse
    {
        $settings = $this->settingsService->getAppearanceSettings();

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings)),
            'meta' => [
                'theme_options' => $this->releasedThemeOptions(),
                'tour_service_types' => $this->settingsService->getTourServiceOptions(),
                'hotel_transfer_service_types' => $this->settingsService->getHotelTransferServiceOptions(),
            ],
        ]);
    }

    /** @return array<int, array{value:string,label:string,description:string,preview:?string}> */
    private function releasedThemeOptions(): array
    {
        $themes = config('website_themes.themes', []);

        return collect(get_allowed_themes())->map(function (string $identifier) use ($themes): array {
            $theme = $themes[$identifier] ?? [];

            return [
                'value' => $identifier,
                'label' => (string) ($theme['label'] ?? $identifier),
                'description' => (string) ($theme['description'] ?? ''),
                'preview' => isset($theme['preview']) && is_string($theme['preview']) ? $theme['preview'] : null,
            ];
        })->values()->all();
    }

    /**
     * Get branding settings (public endpoint - no auth required)
     */
    public function branding(): JsonResponse
    {
        $settings = $this->settingsService->getBrandingSettings();

        return response()->json([
            'status' => 'success',
            'data' => proxy_s3_urls(WebsiteSettingResource::redactSensitiveValues($settings))
        ]);
    }

    /**
     * Get non-sensitive portal module feature flags (public endpoint).
     */
    public function businessFeatureFlags(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->settingsService->getBusinessFeatureFlags(),
        ]);
    }

    /**
     * Run php artisan optimize:clear and clear website settings cache
     */
    public function optimizeClear(Request $request): JsonResponse
    {
        if ($category === 'booking') {
            if ($tourError = $this->settingsService->validateTourBookingSettings($request->input('settings', []))) {
                return response()->json($tourError, 422);
            }
        }

        try {
            Artisan::call('optimize:clear');
            $this->settingsService->clearAllCache();


            return response()->json([
                'status' => 'success',
                'message' => 'Server caches cleared (optimize:clear executed)'
            ]);
        } catch (\Exception $e) {
            Log::error('Optimize clear failed: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to clear caches'
            ], 500);
        }
    }

    /**
     * QC is a post-return stage and cannot be enabled without return management.
     */
    private function normalizeBookingWorkflowSettings(array $settings): array
    {
        if (
            array_key_exists('feature_vehicle_return_management_enabled', $settings)
            && !$this->settingIsEnabled($settings['feature_vehicle_return_management_enabled'])
        ) {
            $settings['assignment_enable_qc_stage'] = false;
        }

        return $settings;
    }

    private function normalizeBookingWorkflowSettingList(array $settings): array
    {
        $returnSetting = collect($settings)->firstWhere(
            'type',
            'feature_vehicle_return_management_enabled'
        );

        if (!$returnSetting || $this->settingIsEnabled($returnSetting['value'] ?? null)) {
            return $settings;
        }

        $qcFound = false;
        foreach ($settings as &$setting) {
            if (($setting['type'] ?? null) === 'assignment_enable_qc_stage') {
                $setting['value'] = false;
                $qcFound = true;
            }
        }
        unset($setting);

        if (!$qcFound) {
            $settings[] = [
                'type' => 'assignment_enable_qc_stage',
                'value' => false,
            ];
        }

        return $settings;
    }

    private function settingIsEnabled(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        return in_array(strtolower(trim((string) $value)), [
            '1',
            'true',
            'yes',
            'on',
            'enabled',
        ], true);
    }

    private function validateCheckoutVerificationResendDelay(string $type, mixed $value): void
    {
        if ($type !== 'checkout_customer_verification_resend_seconds') {
            return;
        }

        Validator::make([$type => $value], [
            $type => ['required', 'integer', 'between:30,600'],
        ])->validate();
    }

    private function validateInstallationWorkflowSetting(string $type, mixed $value): void
    {
        if (in_array($type, BusinessSetting::INSTALLATION_WIDE_WORKFLOW_KEYS, true)) {
            Validator::make(['value' => $value], ['value' => ['required', 'boolean']])->validate();
        }
    }
}
