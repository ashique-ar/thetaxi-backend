<?php

// app/Http/Controllers/Api/BusinessSettingController.php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BusinessSetting\CreateBusinessSettingRequest;
use App\Http\Requests\BusinessSetting\UpdateBusinessSettingRequest;
use App\Http\Resources\BusinessSettingResource;
use App\Models\BusinessSetting;
use App\Models\Driver\Driver;
use App\Models\Website\WebsiteSetting;
use App\Services\Driver\NotificationTriggerService;
use App\Services\Hr\Attendance\AttendanceIngestionActivationGuard;
use App\Services\WebsiteSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class BusinessSettingController extends Controller
{
    private const CATEGORY_KEYS = [
        'general' => [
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
        ],
        'branding' => [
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
        ],
        'booking' => [
            'booking_base_currency',
            'booking_default_minimum_km',
            'booking_search_expiry_hours',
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
            'feature_vehicle_return_management_enabled',
            'feature_gate_pass_enabled',
            'gate_pass_approval_required',
            'gate_pass_return_inspection_required',
            'gate_pass_odometer_required',
            'gate_pass_photo_required_for_exceptions',
            'feature_hr_management_enabled',
            'feature_hr_attendance_ingestion_enabled',
            'feature_sales_management_enabled',
            'feature_respond_io_enabled',
            'feature_3cx_enabled',
            'feature_driver_management_enabled',
            'tour_ai_itinerary_enabled',
            'tour_round_trip_default',
            'tours_enabled',
            'tour_service_type_id',
            'hotel_transfers_enabled',
            'hotel_transfer_service_type_id',
            'driver_form_public_enabled',
            'assignment_enable_qc_stage',
            'assignment_enable_maintenance_stage',
            'booking_signed_agreement_required',
            'add_trip_vehicle_group_pricing_enabled',
        ],
        'pricing' => [
            'internal_pricing_mode',
        ],
        'numbering' => [
            'customer_code_prefix', 'customer_code_suffix', 'customer_code_digits', 'customer_code_start_number',
            'staff_code_prefix', 'staff_code_suffix', 'staff_code_digits', 'staff_code_start_number',
            'driver_code_prefix', 'driver_code_suffix', 'driver_code_digits', 'driver_code_start_number',
        ],
        'driverMobile' => [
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
        ],
        'security' => [
            'ssl_force',
            'security_headers_enabled',
            'content_security_policy',
            'content_security_policy_report_only',
            'rate_limiting_enabled',
            'rate_limit_per_minute',
            'maintenance_mode',
            'maintenance_message',
        ],
        'email' => [
            'mail_from_name',
            'mail_from_address',
            'booking_confirmation_enabled',
            'booking_reminder_enabled',
            'email_copy_recipient',
            'contact_form_notification',
            'corporate_booking_notification_email',
            'email_footer_text',
            'email_header_subtitle',
        ],
    ];

    public function __construct(
        private WebsiteSettingsService $websiteSettingsService,
        private AttendanceIngestionActivationGuard $attendanceActivation,
    ) {
        $this->middleware('permission:business-settings.view')->only([
            'index',
            'show',
            'getAllCategorized',
        ]);
        $this->middleware('permission:business-settings.create')->only(['store']);
        $this->middleware('permission:business-settings.edit')->only([
            'update',
            'updateCategory',
        ]);
        $this->middleware('permission:business-settings.delete')->only(['destroy']);
    }

    public function getAllCategorized(): JsonResponse
    {
        $allCategoryKeys = collect(self::CATEGORY_KEYS)->flatten()->unique()->values()->all();
        $businessValues = BusinessSetting::query()
            ->whereIn('type', $allCategoryKeys)
            ->pluck('value', 'type')
            ->all();

        // Warm the per-request settings cache in one batch before resolving each category.
        $this->websiteSettingsService->getMultiple($allCategoryKeys);

        $categories = [];
        foreach (self::CATEGORY_KEYS as $category => $keys) {
            $legacyValues = $this->websiteSettingsService->getCategorySettings($category);
            $categories[$category] = [];

            foreach ($keys as $key) {
                $categories[$category][$key] = array_key_exists($key, $businessValues)
                    && ! in_array($key, BusinessSetting::INSTALLATION_WIDE_WEBSITE_KEYS, true)
                    ? $businessValues[$key]
                    : ($legacyValues[$key] ?? $businessValues[$key] ?? null);
            }
        }
        $categories['booking']['feature_gate_pass_enabled'] ??= false;
        $categories['booking']['gate_pass_approval_required'] ??= true;
        $categories['booking']['gate_pass_return_inspection_required'] ??= true;
        $categories['booking']['gate_pass_odometer_required'] ??= false;
        $categories['booking']['gate_pass_photo_required_for_exceptions'] ??= false;
        $categories['booking']['customer_portal_booking_advance_hours'] ??= $categories['booking']['booking_advance_hours'];
        $categories['booking']['corporate_portal_booking_advance_hours'] ??= $categories['booking']['booking_advance_hours'];
        $categories['booking']['feature_hr_attendance_ingestion_enabled'] =
            $this->websiteSettingsService->get('feature_hr_attendance_ingestion_enabled', false);
        $categories['booking']['feature_respond_io_enabled'] ??= false;
        $categories['booking']['feature_3cx_enabled'] ??= false;
        $categories['booking']['feature_driver_management_enabled'] ??= true;
        $categories['booking']['driver_form_public_enabled'] ??= false;
        $categories['booking']['booking_signed_agreement_required'] ??= true;
        $categories['general']['business_support_24_7'] = filter_var(
            $categories['general']['business_support_24_7'] ?? true,
            FILTER_VALIDATE_BOOLEAN,
        );
        $categories['general']['business_support_offline_text'] ??= 'Contact the team to confirm availability.';
        $categories['booking']['booking_approvals_enabled'] ??= false;
        $categories['booking']['booking_approval_steps'] ??= 1;
        $tourServices = $this->websiteSettingsService->getTourServiceOptions();
        $tourStartDestinations = $this->websiteSettingsService->getTourStartDestinationOptions();
        $hotelTransferServices = $this->websiteSettingsService->getHotelTransferServiceOptions();
        $categories['booking']['tour_service_type_id'] ??= null;
        $categories['booking']['tour_default_start_destination_id'] ??= null;
        $categories['booking']['tours_enabled'] ??= false;
        $categories['booking']['hotel_transfers_enabled'] ??= false;
        $categories['booking']['hotel_transfer_service_type_id'] ??= null;
        foreach ([
            'approval_manual_discount_enabled', 'approval_pricing_override_enabled',
            'approval_custom_addon_enabled', 'approval_concurrent_assignment_enabled',
            'approval_service_rule_enabled', 'approval_corporate_booking_enabled',
            'approval_credit_limit_enabled', 'approval_allocation_exception_enabled',
            'approval_resource_swap_enabled',
        ] as $approvalSetting) {
            $categories['booking'][$approvalSetting] ??= false;
        }

        return response()->json([
            'status' => 'success',
            'data' => $categories,
            'meta' => [
                'tour_service_types' => $tourServices,
                'tour_start_destinations' => $tourStartDestinations,
                'hotel_transfer_service_types' => $hotelTransferServices,
            ],
        ]);
    }

    public function updateCategory(Request $request, string $category): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($category === 'booking') {
            $timingValidator = Validator::make($request->input('settings', []), [
                'customer_portal_booking_advance_hours' => ['sometimes', 'nullable', 'integer'],
                'corporate_portal_booking_advance_hours' => ['sometimes', 'nullable', 'numeric'],
                'booking_default_minimum_km' => ['sometimes', 'numeric', 'min:0', 'max:5000'],
                'booking_search_expiry_hours' => ['sometimes', 'integer', 'min:0', 'max:8760'],
                'feature_vehicle_return_management_enabled' => ['sometimes', 'boolean'],
                'feature_gate_pass_enabled' => ['sometimes', 'boolean'],
                'gate_pass_approval_required' => ['sometimes', 'boolean'],
                'gate_pass_return_inspection_required' => ['sometimes', 'boolean'],
                'gate_pass_odometer_required' => ['sometimes', 'boolean'],
                'gate_pass_photo_required_for_exceptions' => ['sometimes', 'boolean'],
                'assignment_enable_qc_stage' => ['sometimes', 'boolean'],
                'assignment_enable_maintenance_stage' => ['sometimes', 'boolean'],
                'booking_signed_agreement_required' => ['sometimes', 'boolean'],
                'booking_approvals_enabled' => ['sometimes', 'boolean'],
                'booking_approval_steps' => ['sometimes', 'integer', 'between:1,3'],
                'approval_manual_discount_enabled' => ['sometimes', 'boolean'],
                'approval_pricing_override_enabled' => ['sometimes', 'boolean'],
                'approval_custom_addon_enabled' => ['sometimes', 'boolean'],
                'approval_concurrent_assignment_enabled' => ['sometimes', 'boolean'],
                'approval_service_rule_enabled' => ['sometimes', 'boolean'],
                'approval_corporate_booking_enabled' => ['sometimes', 'boolean'],
                'approval_credit_limit_enabled' => ['sometimes', 'boolean'],
                'approval_allocation_exception_enabled' => ['sometimes', 'boolean'],
                'approval_resource_swap_enabled' => ['sometimes', 'boolean'],
                'tour_ai_itinerary_enabled' => ['sometimes', 'boolean'],
                'tour_round_trip_default' => ['sometimes', 'boolean'],
                'tour_default_start_destination_id' => ['sometimes', 'nullable', 'uuid', 'exists:tour_destinations,id'],
                'add_trip_vehicle_group_pricing_enabled' => ['sometimes', 'boolean'],
            ]);
            if ($timingValidator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Booking timing, expiry, and minimum-distance settings are invalid.',
                    'errors' => $timingValidator->errors(),
                ], 422);
            }
            if ($tourError = $this->websiteSettingsService->validateTourBookingSettings($request->input('settings', []))) {
                return response()->json($tourError, 422);
            }
            if ($hotelTransferError = $this->websiteSettingsService->validateHotelTransferBookingSettings($request->input('settings', []))) {
                return response()->json($hotelTransferError, 422);
            }
        }

        if ($category === 'general') {
            $countryValidator = Validator::make($request->input('settings', []), [
                'default_country_code' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha'],
                'business_support_24_7' => ['sometimes', 'boolean'],
                'business_support_offline_text' => ['sometimes', 'nullable', 'string', 'max:500'],
                'business_address_street' => ['sometimes', 'nullable', 'string', 'max:255'],
                'business_address_locality' => ['sometimes', 'nullable', 'string', 'max:255'],
                'business_address_region' => ['sometimes', 'nullable', 'string', 'max:255'],
                'business_address_postal_code' => ['sometimes', 'nullable', 'string', 'max:32'],
                'business_address_country' => ['sometimes', 'nullable', 'string', 'max:100'],
                'business_opening_hours' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:10000',
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        try {
                            \App\Support\BusinessOpeningHours::normalize($value);
                        } catch (\InvalidArgumentException $exception) {
                            $fail($exception->getMessage());
                        }
                    },
                ],
            ]);
            $countryValidator->after(function ($validator) use ($request): void {
                $settings = $request->input('settings', []);
                foreach (\App\Support\BusinessPostalAddress::missingRequiredSettings($settings) as $key) {
                    $validator->errors()->add($key, 'Enter the street, city or locality, and country to publish a structured business address.');
                }
            });
            if ($countryValidator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Business settings are invalid. Check the country code, support options, public address, and opening hours.',
                    'errors' => $countryValidator->errors(),
                ], 422);
            }
        }

        if ($category === 'email') {
            $emailValidator = Validator::make($request->input('settings', []), [
                'email_copy_recipient' => ['sometimes', 'nullable', 'email:rfc', 'max:255'],
                'corporate_booking_notification_email' => ['sometimes', 'nullable', 'email:rfc', 'max:255'],
            ]);
            if ($emailValidator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Enter a valid corporate booking notification email address.',
                    'errors' => $emailValidator->errors(),
                ], 422);
            }
        }

        if ($category === 'numbering') {
            $numberingRules = [];
            foreach (['customer', 'staff', 'driver'] as $entity) {
                $numberingRules["{$entity}_code_prefix"] = ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]*$/'];
                $numberingRules["{$entity}_code_suffix"] = ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]*$/'];
                $numberingRules["{$entity}_code_digits"] = ['sometimes', 'nullable', 'integer', 'min:1', 'max:12'];
                $numberingRules["{$entity}_code_start_number"] = ['sometimes', 'nullable', 'integer', 'min:1'];
            }
            $numberingValidator = Validator::make($request->input('settings', []), $numberingRules);
            if ($numberingValidator->fails()) {
                return response()->json(['status' => 'error', 'message' => 'Invalid numbering settings.', 'errors' => $numberingValidator->errors()], 422);
            }
        }

        $validKeys = self::CATEGORY_KEYS[$category] ?? null;
        if ($validKeys === null) {
            return response()->json([
                'status' => 'error',
                'message' => "Invalid business settings category: {$category}",
            ], 404);
        }

        $settings = $category === 'booking'
            ? $this->normalizeBookingWorkflowSettings($request->input('settings', []))
            : $request->input('settings', []);
        if (array_key_exists('driver_mobile_app_enabled', $settings)) {
            Validator::make(['enabled' => $settings['driver_mobile_app_enabled']], [
                'enabled' => ['required', 'boolean'],
            ])->validate();
        }
        if ($category === 'driverMobile') {
            $releaseValidator = Validator::make($settings, [
                'driver_mobile_mandatory_update' => ['nullable', 'boolean'],
                'driver_mobile_android_package_id' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_.]+$/'],
                'driver_mobile_android_latest_build' => ['nullable', 'integer', 'min:0'],
                'driver_mobile_android_minimum_build' => ['nullable', 'integer', 'min:0'],
                'driver_mobile_android_update_url' => ['nullable', 'url:https', 'max:2048'],
                'driver_mobile_ios_latest_build' => ['nullable', 'integer', 'min:0'],
                'driver_mobile_ios_minimum_build' => ['nullable', 'integer', 'min:0'],
                'driver_mobile_ios_update_url' => ['nullable', 'url:https', 'max:2048'],
                'driver_mobile_release_commit_sha' => ['nullable', 'string', 'max:64'],
                'driver_mobile_play_track' => ['nullable', 'string', 'max:50'],
                'driver_mobile_rollout_percentage' => ['nullable', 'integer', 'between:0,100'],
                'driver_mobile_release_date' => ['nullable', 'date'],
                'driver_mobile_published_releases' => ['nullable', 'string', 'max:2000'],
                'driver_mobile_release_notes' => ['nullable', 'string', 'max:5000'],
                'driver_mobile_mandatory_release_validated' => ['nullable', 'boolean'],
            ]);
            $releaseValidator->after(function ($validator) use ($settings): void {
                foreach (['android', 'ios'] as $platform) {
                    $minimum = (int) ($settings["driver_mobile_{$platform}_minimum_build"] ?? 0);
                    $latest = (int) ($settings["driver_mobile_{$platform}_latest_build"] ?? 0);
                    if ($minimum > 0 && $latest > 0 && $minimum > $latest) {
                        $validator->errors()->add("driver_mobile_{$platform}_minimum_build", 'Minimum build cannot exceed latest build.');
                    }
                }
            });
            $releaseValidator->validate();
            $hasMinimumBuildLimit = max(
                (int) ($settings['driver_mobile_android_minimum_build'] ?? 0),
                (int) ($settings['driver_mobile_ios_minimum_build'] ?? 0),
            ) > 0;
            if (
                ($this->settingIsEnabled($settings['driver_mobile_mandatory_update'] ?? false) || $hasMinimumBuildLimit)
                && ! $this->settingIsEnabled($settings['driver_mobile_mandatory_release_validated'] ?? false)
            ) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Confirm the app release was checked before enforcing driver updates.',
                    'errors' => ['driver_mobile_mandatory_release_validated' => ['Release validation is required.']],
                ], 422);
            }
        }
        if (array_key_exists('feature_hr_attendance_ingestion_enabled', $settings)) {
            $this->attendanceActivation->assertCanEnable(
                $request->user(), 'feature_hr_attendance_ingestion_enabled', $settings['feature_hr_attendance_ingestion_enabled'],
            );
        }

        if (
            $category === 'pricing'
            && isset($settings['internal_pricing_mode'])
            && ! in_array($settings['internal_pricing_mode'], ['inherit_website', 'separate'], true)
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid internal pricing mode.',
                'errors' => [
                    'settings.internal_pricing_mode' => [
                        'Choose Website inheritance or separate Internal pricing.',
                    ],
                ],
            ], 422);
        }
        $invalidKeys = array_values(array_diff(array_keys($settings), $validKeys));

        if ($invalidKeys !== []) {
            return response()->json([
                'status' => 'error',
                'message' => "Invalid settings for business category: {$category}",
                'errors' => ['settings' => $invalidKeys],
            ], 422);
        }

        $previousDriverVersion = $category === 'driverMobile'
            ? trim((string) $this->websiteSettingsService->get('driver_mobile_latest_version', ''))
            : '';
        $userId = $request->user()?->id;
        foreach ($settings as $type => $value) {
            if (in_array($type, ['tours_enabled', 'tour_service_type_id', 'hotel_transfers_enabled', 'hotel_transfer_service_type_id'], true)) {
                continue;
            }
            $normalizedValue = WebsiteSetting::normalizeValue($value);
            if (in_array($type, BusinessSetting::INSTALLATION_WIDE_WEBSITE_KEYS, true)) {
                WebsiteSetting::updateOrCreate(['type' => $type], [
                    'value' => $normalizedValue,
                    'updated_user_id' => $userId,
                ]);
                $this->websiteSettingsService->clearCache($type);

                continue;
            }
            BusinessSetting::updateOrCreate(
                ['type' => $type],
                [
                    'value' => $normalizedValue,
                    'updated_user_id' => $userId,
                ]
            );

            // Keep existing runtime consumers working while business-owned reads migrate.
            if ($type === 'feature_hr_attendance_ingestion_enabled') {
                $this->websiteSettingsService->setGlobal($type, $normalizedValue);
            } else {
                $this->websiteSettingsService->set($type, $normalizedValue);
            }
        }

        if ($category === 'booking') {
            $this->websiteSettingsService->saveTourBookingSettings($settings, $userId);
            $this->websiteSettingsService->saveHotelTransferBookingSettings($settings, $userId);
        }

        if ($category === 'driverMobile' && array_key_exists('driver_mobile_latest_version', $settings)) {
            $this->notifyDriversAboutAppUpdate(
                $previousDriverVersion,
                (string) $settings['driver_mobile_latest_version'],
                (string) ($settings['driver_mobile_update_message'] ?? ''),
                $settings['driver_mobile_mandatory_update'] ?? false
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Business settings updated successfully',
            'data' => $settings,
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $q = BusinessSetting::query();
        if ($request->filled('search')) {
            $q->whereLikeInsensitive('type', $request->search);
        }

        return BusinessSettingResource::collection(
            $q->paginate($request->per_page ?? 15)
        );
    }

    public function store(CreateBusinessSettingRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->validateInstallationWorkflowSetting($data['type'], $data['value'] ?? null);
        $this->attendanceActivation->assertCanEnable($request->user(), $data['type'], $data['value'] ?? null);
        $this->validateCorporateNotificationEmail($data['type'], $data['value'] ?? null);
        if (in_array($data['type'], BusinessSetting::INSTALLATION_WIDE_WEBSITE_KEYS, true)) {
            $setting = WebsiteSetting::updateOrCreate(['type' => $data['type']], [
                'value' => WebsiteSetting::normalizeValue($data['value'] ?? null),
                'created_user_id' => $request->user()->id,
                'updated_user_id' => $request->user()->id,
            ]);
            $this->websiteSettingsService->clearCache($setting->type);

            return response()->json(['status' => 'success', 'message' => 'Business setting created',
                'data' => ['business_setting' => new BusinessSettingResource($setting)]], 201);
        }
        $data['created_user_id'] = $request->user()->id;
        $setting = BusinessSetting::updateOrCreate(['type' => $data['type']], $data);
        $this->websiteSettingsService->set($setting->type, $setting->value);
        if ($setting->type === 'feature_hr_attendance_ingestion_enabled') {
            $this->websiteSettingsService->setGlobal($setting->type, $setting->value);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Business setting created',
            'data' => ['business_setting' => new BusinessSettingResource($setting)],
        ], 201);
    }

    public function show(BusinessSetting $businessSetting): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ['business_setting' => new BusinessSettingResource($businessSetting)],
        ]);
    }

    public function update(UpdateBusinessSettingRequest $request, BusinessSetting $businessSetting): JsonResponse
    {
        $previousValue = (string) $businessSetting->value;
        $data = $request->validated();
        $targetType = $data['type'] ?? $businessSetting->type;
        $targetValue = $data['value'] ?? $businessSetting->value;
        $mandatoryUpdate = $targetType === 'driver_mobile_mandatory_update'
            ? $this->settingIsEnabled($targetValue)
            : $this->settingIsEnabled($this->websiteSettingsService->get('driver_mobile_mandatory_update', false));
        $minimumBuilds = [
            'android' => (int) $this->websiteSettingsService->get('driver_mobile_android_minimum_build', 0),
            'ios' => (int) $this->websiteSettingsService->get('driver_mobile_ios_minimum_build', 0),
        ];
        foreach (['android', 'ios'] as $platform) {
            if ($targetType === "driver_mobile_{$platform}_minimum_build") {
                $minimumBuilds[$platform] = (int) $targetValue;
            }
        }
        $willRequireUpdate = $mandatoryUpdate || max($minimumBuilds) > 0;
        $releaseValidated = $targetType === 'driver_mobile_mandatory_release_validated'
            ? $this->settingIsEnabled($targetValue)
            : $this->settingIsEnabled($this->websiteSettingsService->get('driver_mobile_mandatory_release_validated', false));
        if (
            ($targetType === 'driver_mobile_mandatory_update'
                || $targetType === 'driver_mobile_mandatory_release_validated'
                || in_array($targetType, ['driver_mobile_android_minimum_build', 'driver_mobile_ios_minimum_build'], true))
            && $willRequireUpdate
            && ! $releaseValidated
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Confirm the app release was checked before enforcing driver updates.',
            ], 422);
        }
        $this->validateInstallationWorkflowSetting(
            $targetType,
            array_key_exists('value', $data) ? $data['value'] : $businessSetting->value,
        );
        $this->validateCorporateNotificationEmail($targetType, $data['value'] ?? $businessSetting->value);
        $this->attendanceActivation->assertTypeCanChange($businessSetting->type, $data['type'] ?? $businessSetting->type);
        $this->attendanceActivation->assertCanEnable(
            $request->user(), $data['type'] ?? $businessSetting->type,
            array_key_exists('value', $data) ? $data['value'] : $businessSetting->value,
        );
        if (in_array($targetType, BusinessSetting::INSTALLATION_WIDE_WEBSITE_KEYS, true)) {
            $setting = WebsiteSetting::updateOrCreate(['type' => $targetType], [
                'value' => WebsiteSetting::normalizeValue($data['value'] ?? $businessSetting->value),
                'updated_user_id' => $request->user()->id,
            ]);
            $businessSetting->delete();
            $this->websiteSettingsService->clearCache($targetType);

            return response()->json(['status' => 'success', 'message' => 'Business setting updated',
                'data' => ['business_setting' => new BusinessSettingResource($setting)]]);
        }
        $data['updated_user_id'] = $request->user()->id;
        $businessSetting->update($data);
        $this->websiteSettingsService->set($businessSetting->type, $businessSetting->value);
        if ($businessSetting->type === 'feature_hr_attendance_ingestion_enabled') {
            $this->websiteSettingsService->setGlobal($businessSetting->type, $businessSetting->value);
        }
        if ($businessSetting->type === 'driver_mobile_latest_version') {
            $this->notifyDriversAboutAppUpdate(
                $previousValue,
                (string) $businessSetting->value,
                (string) $this->websiteSettingsService->get('driver_mobile_update_message', ''),
                $this->websiteSettingsService->get('driver_mobile_mandatory_update', false)
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Business setting updated',
            'data' => ['business_setting' => new BusinessSettingResource($businessSetting)],
        ]);
    }

    public function destroy(BusinessSetting $businessSetting): JsonResponse
    {
        $this->attendanceActivation->assertNotDeletable($businessSetting->type);
        $settingType = $businessSetting->type;
        $businessSetting->delete();
        $this->websiteSettingsService->clearCache($settingType);

        return response()->json([
            'status' => 'success',
            'message' => 'Business setting deleted',
        ]);
    }

    private function validateCorporateNotificationEmail(string $type, mixed $value): void
    {
        if ($type !== 'corporate_booking_notification_email') {
            return;
        }

        Validator::make(['value' => $value], ['value' => ['nullable', 'email:rfc', 'max:255']])->validate();
    }

    private function normalizeBookingWorkflowSettings(array $settings): array
    {
        if (
            array_key_exists('feature_vehicle_return_management_enabled', $settings)
            && ! $this->settingIsEnabled($settings['feature_vehicle_return_management_enabled'])
        ) {
            $settings['assignment_enable_qc_stage'] = false;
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

    private function validateInstallationWorkflowSetting(string $type, mixed $value): void
    {
        if (in_array($type, BusinessSetting::INSTALLATION_WIDE_WORKFLOW_KEYS, true)) {
            Validator::make(['value' => $value], ['value' => ['required', 'boolean']])->validate();
        }
    }

    private function notifyDriversAboutAppUpdate(string $previousVersion, string $configuredVersion, string $message, mixed $mandatory): void
    {
        $latestVersion = ltrim(trim($configuredVersion), 'vV');
        $previousVersion = ltrim(trim($previousVersion), 'vV');
        if ($latestVersion === '' || ! version_compare($latestVersion, $previousVersion, '>')) {
            return;
        }

        $updateMessage = trim($message) ?: 'A new driver app version is available. Please update your app.';
        $mandatoryUpdate = in_array(strtolower((string) $mandatory), ['1', 'true', 'yes', 'on', 'enabled'], true);
        Driver::query()
            ->where('is_active', true)
            ->whereHas('activeDevices', fn ($query) => $query->whereNotNull('push_token')->whereNotNull('app_version'))
            ->with('activeDevices')
            ->chunkById(100, function ($drivers) use ($latestVersion, $updateMessage, $mandatoryUpdate): void {
                $notifications = app(NotificationTriggerService::class);
                foreach ($drivers as $driver) {
                    $hasOutdatedDevice = $driver->activeDevices->contains(fn ($device) => $device->push_token
                        && $device->app_version
                        && version_compare(ltrim(trim((string) $device->app_version), 'vV'), $latestVersion, '<')
                    );
                    if (! $hasOutdatedDevice) {
                        continue;
                    }
                    $notifications->sendDriverPushNotification(
                        $driver,
                        'driver_app_update_available',
                        'Driver app update available',
                        $updateMessage,
                        [
                            'latest_version' => $latestVersion,
                            'mandatory_update' => $mandatoryUpdate ? 'true' : 'false',
                            'action' => 'update_driver_app',
                        ]
                    );
                }
            });
    }
}
