<?php

use App\Http\Controllers\Api\Booking\BookingFlowController;
use App\Http\Controllers\Api\Tours\TourCatalogueController;
use App\Http\Controllers\Api\Tours\TourItineraryController;
use App\Http\Controllers\Api\Booking\BookingLifecycleController;
use App\Http\Controllers\Api\Booking\CustomerMobileActivityController;
use App\Http\Controllers\Api\Customer\Mobile\DeviceController as CustomerMobileDeviceController;
use App\Http\Controllers\Api\AssignmentController;
use App\Http\Controllers\Api\CollectionCommissionController;
use App\Http\Controllers\Api\BookingRouteUsageController;
use App\Http\Controllers\Api\AgreementController;
use App\Http\Controllers\Api\AuditLogController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Agent\AgentController;
use App\Http\Controllers\Api\Agent\AgentApiController;
use App\Http\Controllers\Api\Agent\AgentApiSessionController;
use App\Http\Controllers\Api\Agent\AgentCommissionController;
use App\Http\Controllers\Api\Agent\AgentOperationalController;
use App\Http\Controllers\Api\AccountActivityController;
use App\Http\Controllers\Api\Admin\BookingAssignmentController;
use App\Http\Controllers\Api\Admin\BookingFormTabController;
use App\Http\Controllers\Api\Admin\FAQCategoryController;
use App\Http\Controllers\Api\Admin\FAQController;
use App\Http\Controllers\Api\Admin\PopupController;
use App\Http\Controllers\Api\Admin\PageController;
use App\Http\Controllers\Api\Admin\PromoCodeController;
use App\Http\Controllers\Api\AirportController;
use App\Http\Controllers\Api\HotelTransferController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\SocialAuthController;
use App\Http\Controllers\Api\Auth\TwoFactorController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\Booking\BookingChannelController;
use App\Http\Controllers\Api\Booking\BookingStatusController;
use App\Http\Controllers\Api\BookingObservabilityController;
use App\Http\Controllers\Api\BusinessSettingController;
use App\Http\Controllers\Api\CMS\FooterLinkController;
use App\Http\Controllers\Api\CMS\NavigationMenuController;
use App\Http\Controllers\Api\Company\RegionController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\Corporate\AdminCorporateBookingController;
use App\Http\Controllers\Api\Corporate\AdminCorporateDepartmentController;
use App\Http\Controllers\Api\Corporate\AdminCorporateDivisionController;
use App\Http\Controllers\Api\Corporate\AdminCorporateEmployeeController;
use App\Http\Controllers\Api\Corporate\AdminCorporateRoleController;
use App\Http\Controllers\Api\Corporate\CorporateApprovalController;
use App\Http\Controllers\Api\Corporate\CorporateAuditLogController;
use App\Http\Controllers\Api\Corporate\CorporateBookingController;
use App\Http\Controllers\Api\Corporate\CorporateController;
use App\Http\Controllers\Api\Corporate\CorporateDepartmentController;
use App\Http\Controllers\Api\Corporate\CorporateDistancePolicyController;
use App\Http\Controllers\Api\Corporate\CorporateDivisionController;
use App\Http\Controllers\Api\Corporate\CorporateEmployeeController;
use App\Http\Controllers\Api\Corporate\CorporateFinanceController;
use App\Http\Controllers\Api\Corporate\CorporateManagementReportController;
use App\Http\Controllers\Api\Corporate\CorporateMonthlyBillingController;
use App\Http\Controllers\Api\Corporate\CorporateReportController;
use App\Http\Controllers\Api\Corporate\CorporateReportScheduleController;
use App\Http\Controllers\Api\Corporate\CorporateRoleController;
use App\Http\Controllers\Api\Corporate\CorporateStaffTransportController;
use App\Http\Controllers\Api\Corporate\CorporateWorkspaceController;
use App\Http\Controllers\Api\CountryController;
use App\Http\Controllers\Api\Integration\RespondIoIntegrationController;
use App\Http\Controllers\Api\Integration\ThreeCxCrmController;
use App\Http\Controllers\Api\CurrencyController;
use App\Http\Controllers\Api\RolePermissionAssistantController;
use App\Http\Controllers\Api\Driver\DriverController;
use App\Http\Controllers\Api\Driver\DriverBattaRuleController;
use App\Http\Controllers\Api\Driver\DriverHireSettlementController;
use App\Http\Controllers\Api\Driver\Mobile\OnboardingController;
use App\Http\Controllers\Api\Driver\DriverLogController;
use App\Http\Controllers\Api\Driver\DriverTimeOffController;
use App\Http\Controllers\Api\MedicalRecordController;
use App\Http\Controllers\Api\DrivingLicenseController;
use App\Http\Controllers\Api\DrivingLicenseTypeController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\EmailTestController;
use App\Http\Controllers\Api\FileUploadController;
use App\Http\Controllers\Api\FinancialSettlementController;
use App\Http\Controllers\Api\GamificationController;
use App\Http\Controllers\Api\GooglePlacesController;
use App\Http\Controllers\Api\PublicRuntimeConfigController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\Hr\ActingAppointmentController;
use App\Http\Controllers\Api\Hr\AssetOperationsController;
use App\Http\Controllers\Api\Hr\AttendanceDeviceController;
use App\Http\Controllers\Api\Hr\AttendanceIngestionController;
use App\Http\Controllers\Api\Hr\AttendanceResultController;
use App\Http\Controllers\Api\Hr\EngagementController;
use App\Http\Controllers\Api\Hr\EssController;
use App\Http\Controllers\Api\Hr\HikvisionManagementController;
use App\Http\Controllers\Api\Hr\HrAnalyticsController;
use App\Http\Controllers\Api\Hr\HrGovernanceController;
use App\Http\Controllers\Api\Hr\HrIntegrationDeliveryController;
use App\Http\Controllers\Api\Hr\HrNotificationController;
use App\Http\Controllers\Api\Hr\HrReportingController;
use App\Http\Controllers\Api\Hr\KnowledgeController;
use App\Http\Controllers\Api\Hr\LearningController;
use App\Http\Controllers\Api\Hr\LifecycleController;
use App\Http\Controllers\Api\Hr\MealProgrammeController;
use App\Http\Controllers\Api\Hr\MealVarianceController;
use App\Http\Controllers\Api\Hr\PayrollStatutoryController;
use App\Http\Controllers\Api\Hr\PeopleCoreController;
use App\Http\Controllers\Api\Hr\PerformanceController;
use App\Http\Controllers\Api\Hr\RecruitmentController;
use App\Http\Controllers\Api\Hr\RelationsCaseController;
use App\Http\Controllers\Api\Hr\ReportingLineController;
use App\Http\Controllers\Api\Hr\SafetyController;
use App\Http\Controllers\Api\Hr\ServiceOperationsController;
use App\Http\Controllers\Api\Hr\TalentController;
use App\Http\Controllers\Api\Hr\TravelController;
use App\Http\Controllers\Api\Hr\WorkforceController;
use App\Http\Controllers\Api\Hr\WorkforcePlanningController;
use App\Http\Controllers\Api\ImageGalleryController;
use App\Http\Controllers\Api\InquiryController;
use App\Http\Controllers\Api\InquiryFormController;
use App\Http\Controllers\Api\InquiryServicePageController;
use App\Http\Controllers\Api\InquiryServicePageSectionController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\LoyaltyController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\NotificationLogController;
use App\Http\Controllers\Api\NotificationTemplateController;
use App\Http\Controllers\Api\ObservabilityController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PaymentMethodController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\PhoneCallController;
use App\Http\Controllers\Api\PublicInquiryServiceController;
use App\Http\Controllers\Api\ReportsController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\Sales\BookingPaymentAdjustmentController;
use App\Http\Controllers\Api\Sales\CollectionScheduleWorkflowController;
use App\Http\Controllers\Api\Sales\CommissionConfigurationController;
use App\Http\Controllers\Api\Sales\SalesPolicySettingsController;
use App\Http\Controllers\Api\Sales\CommissionDecisionController;
use App\Http\Controllers\Api\Sales\CommissionHoldController;
use App\Http\Controllers\Api\Sales\CommissionRecoveryController;
use App\Http\Controllers\Api\Sales\CommissionStatementController;
use App\Http\Controllers\Api\Sales\BankStatementMatchingController;
use App\Http\Controllers\Api\Sales\PaymentFinalityController;
use App\Http\Controllers\Api\Sales\PaymentLedgerReconciliationController;
use App\Http\Controllers\Api\Sales\SalesBookingAttributionController;
use App\Http\Controllers\Api\Sales\SalesCrmController;
use App\Http\Controllers\Api\Sales\SalesDashboardController;
use App\Http\Controllers\Api\Sales\SalesEvidenceController;
use App\Http\Controllers\Api\Sales\SalesPerformanceController;
use App\Http\Controllers\Api\Sales\SalesProfileController;
use App\Http\Controllers\Api\Sales\SalesReportingAssignmentController;
use App\Http\Controllers\Api\Service\ServiceFormConfigController;
use App\Http\Controllers\Api\Service\ServicePackageController;
use App\Http\Controllers\Api\ServiceTypeController;
use App\Http\Controllers\Api\Sms\SmsManagementController;
use App\Http\Controllers\Api\StaffSensitivePaymentMethodController;
use App\Http\Controllers\Api\StateController;
use App\Http\Controllers\Api\SystemBackupController;
use App\Http\Controllers\Api\BackgroundTaskController;
use App\Http\Controllers\Api\BookingExtensionController;
use App\Http\Controllers\Api\SystemController;
use App\Http\Controllers\Api\TermsController;
use App\Http\Controllers\Api\UserContextController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UtilityController;
use App\Http\Controllers\Api\Vehicle\VehicleAddonCategoryController;
use App\Http\Controllers\Api\Vehicle\VehicleAddonController;
use App\Http\Controllers\Api\Vehicle\VehicleCategoryController;
use App\Http\Controllers\Api\Vehicle\VehicleClassController;
use App\Http\Controllers\Api\Vehicle\VehicleCommissionController;
use App\Http\Controllers\Api\Vehicle\VehicleContractTypeController;
use App\Http\Controllers\Api\Vehicle\VehicleController;
use App\Http\Controllers\Api\Vehicle\VehicleGatePassController;
use App\Http\Controllers\Api\Vehicle\FleetTrackingController;
use App\Http\Controllers\Api\Vehicle\VehicleDiscountController;
use App\Http\Controllers\Api\Vehicle\VehicleDistanceMultiplierController;
use App\Http\Controllers\Api\Vehicle\VehicleFinanceProviderController;
use App\Http\Controllers\Api\Vehicle\VehicleFuelTypeController;
use App\Http\Controllers\Api\Vehicle\VehicleGradeController;
use App\Http\Controllers\Api\Vehicle\VehicleGroupController;
use App\Http\Controllers\Api\Vehicle\VehicleImageController;
use App\Http\Controllers\Api\Vehicle\VehicleInsuranceClaimController;
use App\Http\Controllers\Api\Vehicle\VehicleInsuranceController;
use App\Http\Controllers\Api\Vehicle\VehicleInsuranceProviderController;
use App\Http\Controllers\Api\Vehicle\VehicleInsuranceTypeController;
use App\Http\Controllers\Api\Vehicle\VehicleLeaseController;
use App\Http\Controllers\Api\Vehicle\VehicleDispositionController;
use App\Http\Controllers\Api\Vehicle\VehicleMaintenanceRecordController;
use App\Http\Controllers\Api\Vehicle\VehicleMaintenanceScheduleController;
use App\Http\Controllers\Api\Vehicle\VehicleMakeController;
use App\Http\Controllers\Api\Vehicle\VehicleModelController;
use App\Http\Controllers\Api\Vehicle\VehicleOwnerController;
use App\Http\Controllers\Api\Vehicle\VehicleOwnerTypeController;
use App\Http\Controllers\Api\Vehicle\VehiclePricing\KmRangePricingController;
use App\Http\Controllers\Api\Vehicle\VehiclePricing\PriceAdjustmentController;
use App\Http\Controllers\Api\Vehicle\VehiclePricing\VehicleUnavailabilityRuleController;
use App\Http\Controllers\Api\Vehicle\VehiclePricing\PricingContextPolicyController;
use App\Http\Controllers\Api\Vehicle\VehiclePricing\VehicleGroupPricingController;
use App\Http\Controllers\Api\Vehicle\VehiclePricing\VehiclePricingCalculationDefinitionController;
use App\Http\Controllers\Api\Vehicle\VehiclePricing\VehiclePricingCommonRateDefinitionController;
use App\Http\Controllers\Api\Vehicle\VehiclePricing\VehiclePricingSlabDefinitionController;
use App\Http\Controllers\Api\Vehicle\VehicleRevenueLicenseController;
use App\Http\Controllers\Api\Vehicle\VehicleTransmissionController;
use App\Http\Controllers\Api\VipTypeController;
use App\Http\Controllers\Api\Website\AIContentController;
use App\Http\Controllers\Api\Website\CmsContentController;
use App\Http\Controllers\Api\Website\CmsContentTypeController;
use App\Http\Controllers\Api\Website\WebsiteSettingController;
use App\Services\WebsiteSettingsService;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerPortalBookingController;
use App\Http\Middleware\DenyCustomerPortalLegacyBookingActions;
use App\Http\Middleware\RedactCustomerPortalBookingData;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\StaffWorkloadController;
use App\Http\Controllers\Api\MyWorkController;
use App\Http\Controllers\Api\Service\ServiceVehicleClassController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CartController;
use App\Http\Resources\ServiceTypeResource;
use App\Models\Corporate\Corporate;
use App\Models\Service\ServiceType;
use App\Services\Pricing\PricingContextPolicyService;
use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
|
| These routes handle user authentication including registration, login,
| logout, password reset, email verification, and two-factor authentication
|
*/
// Dynamic service configuration API routes

Route::prefix('auth')->group(function () {
    // Public authentication routes — strict throttle to prevent brute-force / enumeration
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    // Route::post('login', [AuthController::class, 'login']);
    Route::post('login', [AuthController::class, 'loginWithRefresh'])->middleware('throttle:10,1');
    Route::get('lockout-status', [AuthController::class, 'lockoutStatus'])->middleware('throttle:30,1');
    Route::post('refresh', [AuthController::class, 'refreshToken'])->middleware('throttle:30,1');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');

    // Social authentication routes
    Route::prefix('social')->group(function () {
        Route::get('{provider}/redirect', [SocialAuthController::class, 'redirect']);
        Route::get('{provider}/callback', [SocialAuthController::class, 'callback']);
    });

    // Email verification routes
    Route::get('verify-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware('signed')->name('verification.verify');

    // Protected authentication routes
    Route::middleware(['auth:api', 'update.api.session'])->group(function () {
        Route::get('profile', [AuthController::class, 'profile']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('logout-all', [AuthController::class, 'logoutAll']);
        Route::post('change-password', [AuthController::class, 'changePassword']);
        Route::post('resend-verification', [AuthController::class, 'resendEmailVerification']);
        Route::get('sessions', [AuthController::class, 'sessions']);
        Route::delete('sessions/{tokenId}', [AuthController::class, 'revokeSession']);

        // Two-factor authentication routes
        Route::prefix('2fa')->group(function () {
            Route::post('enable', [TwoFactorController::class, 'enable']);
            Route::post('disable', [TwoFactorController::class, 'disable']);
            Route::post('verify', [TwoFactorController::class, 'verify']);
            Route::get('qr-code', [TwoFactorController::class, 'qrCode']);
            Route::get('recovery-codes', [TwoFactorController::class, 'recoveryCodes']);
            Route::post('recovery-codes/regenerate', [TwoFactorController::class, 'regenerateRecoveryCodes']);
        });
    });
});

Route::prefix('agent-api')
    ->middleware(['agent.api'])
    ->group(function () {
        Route::get('me', [AgentOperationalController::class, 'profile'])->middleware('agent.api.access:read');
        Route::get('usage', [AgentOperationalController::class, 'usage'])->middleware('agent.api.access:read');
        Route::get('bookings', [AgentOperationalController::class, 'bookings'])->middleware('agent.api.access:read');
        Route::get('bookings/{booking}', [AgentOperationalController::class, 'showBooking'])->middleware('agent.api.access:read');
        Route::post('bookings/{booking}/status', [AgentOperationalController::class, 'updateBookingStatus'])->middleware('agent.api.access:write');
        Route::get('customers', [AgentOperationalController::class, 'customers'])->middleware('agent.api.access:read');
    });

/*
|--------------------------------------------------------------------------
| Public Inquiry Service Page Routes
|--------------------------------------------------------------------------
*/
Route::prefix('public')->group(function () {
    Route::get('runtime-config', PublicRuntimeConfigController::class)->middleware('throttle:60,1');
    Route::get('hotel-transfers/options', [HotelTransferController::class, 'options'])->middleware('throttle:60,1');
    Route::post('hotel-transfers/quote', [HotelTransferController::class, 'quote'])->middleware('throttle:30,1');
    Route::post('hotel-transfers/quote-options', [HotelTransferController::class, 'quoteOptions'])->middleware('throttle:30,1');
    Route::prefix('tours')->middleware('tours.schema')->group(function (): void {
        Route::get('services', [TourCatalogueController::class, 'publishedServices'])->middleware('throttle:60,1');
        Route::get('catalogue', [TourCatalogueController::class, 'published'])->middleware('throttle:60,1');
        Route::post('route-preview', [TourCatalogueController::class, 'previewRoute'])->middleware('throttle:30,1');
        Route::post('route-suggestion', [TourCatalogueController::class, 'suggestRoute'])->middleware('throttle:30,1');
        Route::post('suggestions', [TourCatalogueController::class, 'suggestPublicItinerary'])->middleware('throttle:20,1');
    });
    Route::get('inquiry-services', [PublicInquiryServiceController::class, 'index']);
    Route::get('inquiry-services/{slug}', [PublicInquiryServiceController::class, 'show']);
    Route::get('service-form-configs/{serviceCode}', [ServiceFormConfigController::class, 'publicByCode']);

    // Return trip pricing calculator (public)
    Route::post('return-trip/calculate', [ServicePackageController::class, 'calculateReturnPrice']);

    // Branding settings (public - no auth required)
    Route::get('branding', [WebsiteSettingController::class, 'branding']);

    // Non-sensitive module availability flags used before portal route authorization.
    Route::get('business-feature-flags', [WebsiteSettingController::class, 'businessFeatureFlags']);
});

Route::match(['get', 'post'], 'sms/webhooks/delivery-report', [SmsManagementController::class, 'deliveryCallback'])
    ->middleware('throttle:sms-webhook');

Route::post('webhooks/respond-io/{connection}/{token}', [RespondIoIntegrationController::class, 'receive'])
    ->whereUuid('connection')->where('token', '[a-f0-9]{64}')->middleware(['throttle:120,1', 'business.module:respond-io']);

Route::prefix('integrations/3cx')->middleware(['throttle:600,1', 'business.module:3cx'])->group(function (): void {
    Route::get('contact-by-number', [ThreeCxCrmController::class, 'contactByNumber']);
    Route::get('call-context-by-number', [ThreeCxCrmController::class, 'callContextByNumber']);
    Route::get('contact-by-email', [ThreeCxCrmController::class, 'contactByEmail']);
    Route::get('search-contacts', [ThreeCxCrmController::class, 'searchContacts']);
    Route::post('report-call', [ThreeCxCrmController::class, 'reportCall']);
});

/*
|--------------------------------------------------------------------------
| User Management Routes
|--------------------------------------------------------------------------
|
| These routes handle user management operations including CRUD operations
| for users, roles, and permissions
|
*/

/*
|--------------------------------------------------------------------------
| Protected API Routes
|--------------------------------------------------------------------------
|
| All routes below require authentication and appropriate permissions
|
*/

Route::prefix('utility')->group(function () {
    Route::get('countries', [UtilityController::class, 'countries']);
    Route::get('searchStates', [UtilityController::class, 'states']);
    Route::get('states', [UtilityController::class, 'searchStates']);
    Route::get('constants', [UtilityController::class, 'constants']);
});
Route::prefix('places')->middleware(['throttle:60,1'])->group(function () {
    Route::get('config', [GooglePlacesController::class, 'getConfig']);
    Route::get('search', [GooglePlacesController::class, 'searchPlaces']);
    Route::get('airports', [GooglePlacesController::class, 'searchAirports']);
    Route::get('details', [GooglePlacesController::class, 'getPlaceDetails']);
    Route::get('reverse-geocode', [GooglePlacesController::class, 'reverseGeocode']);
});

Route::post('observability/frontend-log', [ObservabilityController::class, 'frontend'])
    ->middleware('throttle:30,1');

Route::middleware(['auth:api'])->group(function () {

    Route::get('vehicle-gate-passes', [VehicleGatePassController::class, 'index'])->middleware('permission:gate-passes.view');
    Route::post('vehicle-gate-passes', [VehicleGatePassController::class, 'store'])->middleware('permission:gate-passes.create');
    Route::get('vehicle-gate-passes/{gatePass}', [VehicleGatePassController::class, 'show'])->middleware('permission:gate-passes.view');
    Route::post('vehicle-gate-passes/{gatePass}/attachments', [VehicleGatePassController::class, 'uploadAttachment'])->middleware('permission:gate-passes.create|gate-passes.release|gate-passes.return');
    foreach (['approve' => 'gate-passes.approve', 'reject' => 'gate-passes.approve', 'depart' => 'gate-passes.release', 'return' => 'gate-passes.return', 'exception' => 'gate-passes.exception', 'resolve' => 'gate-passes.resolve', 'cancel' => 'gate-passes.cancel'] as $gatePassAction => $permission) {
        Route::post("vehicle-gate-passes/{gatePass}/{$gatePassAction}", [VehicleGatePassController::class, 'action'])->middleware("permission:{$permission}");
    }

    Route::get('website-settings/driver-mobile/settings', [WebsiteSettingController::class, 'driverMobile']);

    Route::post('customer-portal/tours/suggestions', [TourCatalogueController::class, 'suggestItinerary'])->middleware(['tours.schema', 'throttle:10,1']);

    Route::prefix('tours')->middleware('tours.schema')->group(function (): void {
        Route::get('manage-catalogue', [TourCatalogueController::class, 'manageIndex']);
        Route::post('locations', [TourCatalogueController::class, 'storeLocation']);
        Route::put('locations/{location}', [TourCatalogueController::class, 'updateLocation']);
        Route::post('destinations', [TourCatalogueController::class, 'storeDestination']);
        Route::put('destinations/{destination}', [TourCatalogueController::class, 'updateDestination']);
        Route::post('activities', [TourCatalogueController::class, 'storeActivity']);
        Route::put('activities/{activity}', [TourCatalogueController::class, 'updateActivity']);
    });

    Route::prefix('tours/drafts')->middleware(['tours.schema', 'permission:bookings.create'])->group(function (): void {
        Route::post('', [TourItineraryController::class, 'store'])->defaults('tour_pricing_context', 'portal')->middleware('throttle:20,1');
        Route::get('{id}', [TourItineraryController::class, 'show'])->whereUuid('id')->middleware('throttle:60,1');
        Route::put('{id}', [TourItineraryController::class, 'update'])->whereUuid('id')->middleware('throttle:20,1');
        Route::post('{id}/route-options', [TourItineraryController::class, 'routeOptions'])->whereUuid('id')->middleware('throttle:20,1');
        Route::post('{id}/apply-route', [TourItineraryController::class, 'applyRoute'])->whereUuid('id')->middleware('throttle:20,1');
        Route::post('{id}/quote', [TourItineraryController::class, 'quote'])->whereUuid('id')->middleware('throttle:10,1');
        Route::post('{id}/quotes/{quoteId}/accept', [TourItineraryController::class, 'acceptQuote'])->whereUuid('id')->whereUuid('quoteId')->middleware('throttle:10,1');
        Route::post('{id}/convert-to-booking', [TourItineraryController::class, 'convertToBooking'])->defaults('tour_booking_context', 'internal')->whereUuid('id')->middleware('throttle:5,1');
    });

    Route::prefix('customer-portal/tours/drafts')->middleware('tours.schema')->group(function (): void {
        Route::post('', [TourItineraryController::class, 'store'])->defaults('tour_pricing_context', 'public')->middleware('throttle:20,1');
        Route::get('', [TourItineraryController::class, 'index'])->defaults('tour_booking_context', 'customer')->middleware('throttle:30,1');
        Route::get('{id}', [TourItineraryController::class, 'show'])->defaults('tour_booking_context', 'customer')->whereUuid('id')->middleware('throttle:60,1');
        Route::put('{id}', [TourItineraryController::class, 'update'])->defaults('tour_booking_context', 'customer')->whereUuid('id')->middleware('throttle:20,1');
        Route::post('{id}/route-options', [TourItineraryController::class, 'routeOptions'])->defaults('tour_booking_context', 'customer')->whereUuid('id')->middleware('throttle:20,1');
        Route::post('{id}/apply-route', [TourItineraryController::class, 'applyRoute'])->defaults('tour_booking_context', 'customer')->whereUuid('id')->middleware('throttle:20,1');
        Route::post('{id}/quote', [TourItineraryController::class, 'quote'])->defaults('tour_booking_context', 'customer')->whereUuid('id')->middleware('throttle:10,1');
        Route::post('{id}/quotes/{quoteId}/accept', [TourItineraryController::class, 'acceptQuote'])->defaults('tour_booking_context', 'customer')->whereUuid('id')->whereUuid('quoteId')->middleware('throttle:10,1');
        Route::post('{id}/request-quotation', [TourItineraryController::class, 'requestQuotation'])->defaults('tour_booking_context', 'customer')->whereUuid('id')->middleware('throttle:5,1');
        Route::post('{id}/convert-to-booking', [TourItineraryController::class, 'convertToBooking'])->defaults('tour_booking_context', 'customer')->whereUuid('id')->middleware('throttle:5,1');
    });

    Route::prefix('integrations/respond-io')->middleware('business.module:respond-io')->group(function (): void {
        Route::get('assignee-options', [RespondIoIntegrationController::class, 'assigneeOptions'])->middleware('permission:communication.view');
        Route::get('agent-mappings', [RespondIoIntegrationController::class, 'agentMappings'])->middleware('permission:communication.manage');
        Route::delete('agent-mappings/{mapping}', [RespondIoIntegrationController::class, 'removeAgentMapping'])->middleware('permission:communication.manage')->whereUuid('mapping');
        Route::get('connection', [RespondIoIntegrationController::class, 'connection'])->middleware('permission:communication.view');
        Route::post('connection', [RespondIoIntegrationController::class, 'createConnection'])->middleware('permission:communication.manage');
        Route::put('connection', [RespondIoIntegrationController::class, 'updateConnection'])->middleware('permission:communication.manage');
        Route::post('connection/rotate-secret', [RespondIoIntegrationController::class, 'rotateSecret'])->middleware('permission:communication.manage');
        Route::get('events', [RespondIoIntegrationController::class, 'events'])->middleware('permission:communication.view');
        Route::get('events/{event}', [RespondIoIntegrationController::class, 'event'])->middleware('permission:communication.view');
        Route::get('events/{event}/booking-request-context', [RespondIoIntegrationController::class, 'bookingRequestContext'])->middleware(['permission:communication.manage', 'permission:bookings.create']);
        Route::get('events/{event}/inquiry-options', [RespondIoIntegrationController::class, 'inquiryOptions'])->middleware('permission:communication.manage');
        Route::post('events/{event}/link-inquiry', [RespondIoIntegrationController::class, 'linkInquiry'])->middleware('permission:communication.manage');
        Route::post('events/{event}/lookup-contact', [RespondIoIntegrationController::class, 'lookupContact'])->middleware(['permission:communication.manage', 'throttle:30,1']);
        Route::post('events/{event}/map-assignee', [RespondIoIntegrationController::class, 'mapContactAssignee'])->middleware(['permission:communication.manage', 'throttle:20,1']);
        Route::get('events/{event}/contact-history', [RespondIoIntegrationController::class, 'contactHistory'])->middleware(['permission:communication.manage', 'throttle:10,1']);
        Route::post('events/{event}/sync-contact-history', [RespondIoIntegrationController::class, 'syncContactHistory'])->middleware(['permission:communication.manage', 'throttle:5,1']);
        Route::post('inquiries/{inquiry}/reply', [RespondIoIntegrationController::class, 'sendInquiryReply'])->middleware(['permission:inquiries.edit', 'throttle:10,1'])->whereUuid('inquiry');
        Route::post('events/{event}/create-inquiry', [RespondIoIntegrationController::class, 'createInquiry'])->middleware('permission:communication.manage');
        Route::post('events/{event}/create-booking-request', [RespondIoIntegrationController::class, 'createBookingRequest'])->middleware(['permission:communication.manage', 'permission:bookings.create']);
        Route::post('events/{event}/create-support-request', [RespondIoIntegrationController::class, 'createSupportRequest'])->middleware('permission:communication.manage');
        Route::post('events/{event}/mark-not-lead', [RespondIoIntegrationController::class, 'markNotLead'])->middleware('permission:communication.manage');
        Route::post('events/{event}/apply-contact-assignee', [RespondIoIntegrationController::class, 'applyContactAssignee'])->middleware('permission:communication.manage');
    });

    Route::prefix('integrations/3cx')->middleware('business.module:3cx')->group(function (): void {
        Route::get('connection', [ThreeCxCrmController::class, 'connection'])->middleware('permission:communication.view');
        Route::post('connection', [ThreeCxCrmController::class, 'createConnection'])->middleware('permission:communication.manage');
        Route::put('connection', [ThreeCxCrmController::class, 'updateConnection'])->middleware('permission:communication.manage');
        Route::post('connection/rotate-api-key', [ThreeCxCrmController::class, 'rotateApiKey'])->middleware('permission:communication.manage');
    });

    Route::get('system/client-cache-clears', [SystemController::class, 'pendingClientCacheClears'])
        ->middleware('throttle:30,1');

    // Customer requests are always owned by the authenticated customer's
    // active context; this route does not accept a client-selected owner.
    Route::get('customer-portal/bookings', [CustomerPortalBookingController::class, 'index'])
        ->middleware('throttle:60,1');
    Route::get('customer-portal/bookings/{id}', [CustomerPortalBookingController::class, 'show'])
        ->whereUuid('id')->middleware('throttle:60,1');
    Route::post('customer-portal/bookings', [CustomerPortalBookingController::class, 'store'])
        ->middleware('throttle:10,1');
    Route::post('customer-portal/bookings/{id}/change-request', [CustomerPortalBookingController::class, 'requestChange'])
        ->whereUuid('id')->middleware('throttle:5,1');
    Route::get('customer-portal/bookings/{id}/invoices', [CustomerPortalBookingController::class, 'customerInvoices'])
        ->whereUuid('id')->middleware('throttle:30,1');
    Route::get('customer-portal/bookings/{bookingId}/invoices/{invoiceId}/download', [CustomerPortalBookingController::class, 'downloadCustomerInvoice'])
        ->whereUuid('bookingId')->whereUuid('invoiceId')->middleware('throttle:20,1');

    // Customer mobile telemetry is authenticated by ownership, not staff
    // permissions. Rates and charges cannot be submitted through this route.
    Route::post(
        'customer-mobile/bookings/{bookingId}/items/{bookingItemId}/activity',
        [CustomerMobileActivityController::class, 'store']
    )->middleware('throttle:120,1');

    // Rider device/push-token registration & corporate/employee profile switching.
    Route::prefix('customer-mobile/profiles')->group(function () {
        Route::get('', [\App\Http\Controllers\Api\Customer\Mobile\ProfileController::class, 'index']);
        Route::post('switch', [\App\Http\Controllers\Api\Customer\Mobile\ProfileController::class, 'switchProfile']);
    });

    Route::prefix('customer-mobile/devices')->group(function () {
        Route::get('', [CustomerMobileDeviceController::class, 'index']);
        Route::put('', [CustomerMobileDeviceController::class, 'update']);
        Route::post('push-token', [CustomerMobileDeviceController::class, 'updatePushToken']);
        Route::post('{deviceUuid}/deactivate', [CustomerMobileDeviceController::class, 'deactivate']);
        Route::delete('{deviceUuid}', [CustomerMobileDeviceController::class, 'destroy']);
    });

    /*
    |--------------------------------------------------------------------------
    | User Management Routes
    |--------------------------------------------------------------------------
    */

    Route::get('service-types/{serviceType}/form-config', [ServiceFormConfigController::class, 'getFormConfig'])
        ->middleware(['permission:bookings.view|bookings.create|create_bookings|view_all_bookings|corporate.view|system.view', RedactCustomerPortalBookingData::class]);
    Route::get('booking-flow/service-types', function (Request $request) {
        $requestedContext = strtolower(trim((string) $request->input('context', 'portal')));
        $context = app(PricingContextPolicyService::class)
            ->effectiveContext((string) $request->input('context', 'portal'));
        $fallbackContext = (string) $request->input('fallback_context', '');
        $perPage = (int) ($request->input('per_page', 100));

        $query = ServiceType::query()
            ->where('is_active', true);
        app(WebsiteSettingsService::class)->scopeVisibleServiceTypes($query);

        if ($request->boolean('portal_view') || in_array($requestedContext, ['portal', 'corporate'], true)) {
            $query->where(fn ($builder) => $builder->where('is_portal_hidden', false)->orWhereNull('is_portal_hidden'));
        }

        if ($context !== 'all') {
            $query->forContext($context);
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($builder) use ($search) {
                $builder->whereLikeInsensitive('name', $search)
                    ->orWhereLikeInsensitive('code', $search);
            });
        }

        if ($fallbackContext !== '' && !(clone $query)->exists()) {
            $query = ServiceType::query()
                ->where('is_active', true)
                ->forContext($fallbackContext);
            app(WebsiteSettingsService::class)->scopeVisibleServiceTypes($query);
        }

        if ($context === 'corporate' && $request->filled('corporate_account_id')) {
            $request->validate([
                'corporate_account_id' => ['required', 'uuid', 'exists:corporates,id'],
            ]);
            $corporate = Corporate::findOrFail($request->input('corporate_account_id'));
            $query->whereIn('id', $corporate->serviceTypes()->select('service_types.id'));
        }

        $serviceTypes = $query
            ->orderBy('priority')
            ->orderBy('name')
            ->paginate(min(max($perPage, 1), 500));

        return ServiceTypeResource::collection($serviceTypes);
    })->middleware(['pricing.context', RedactCustomerPortalBookingData::class]);
    Route::get('booking-flow/service-types/{serviceType}/form-config', [ServiceFormConfigController::class, 'getFormConfig'])
        ->middleware(['auth:api', RedactCustomerPortalBookingData::class]);

    Route::get('users/lookup-by-mobile', [UserController::class, 'lookupByMobile'])
        ->middleware('permission:customers.create|staff.create|drivers.create');
    Route::post('business-codes/{entity}/reserve', [UserController::class, 'reserveBusinessCode'])
        ->middleware('permission:customers.create|staff.create|drivers.create');

    Route::middleware('ensure.internal')->group(function () {
        Route::middleware(['permission:users.view'])->group(function () {
            Route::get('users', [UserController::class, 'index']);
            Route::get('users/filter-options', [UserController::class, 'filterOptions']);
            Route::post('users/search/advanced', [UserController::class, 'advancedSearch']);
            Route::get('users/export', [UserController::class, 'export'])->middleware('permission:users.manage');
        });
        Route::get('users/{user}', [UserController::class, 'show'])->middleware('permission:users.view|users.edit');
        Route::get('users/{user}/permissions', [UserController::class, 'permissions'])
            ->middleware('permission:users.view|users.edit|permissions.manage');
        Route::get('users/{user}/roles', [UserController::class, 'roles'])->middleware('permission:users.edit');
        Route::get('users/{user}/contexts', [UserController::class, 'contexts'])->middleware('permission:users.edit');
        Route::post('users', [UserController::class, 'store'])->middleware('permission:users.create');
        Route::post('users/import', [UserController::class, 'import'])->middleware('permission:users.manage');
        Route::post('users/bulk', [UserController::class, 'bulk'])->middleware('permission:users.manage');
        Route::put('users/{user}', [UserController::class, 'update'])->middleware('permission:users.edit');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->middleware('permission:users.delete');
        Route::post('users/{user}/activate', [UserController::class, 'activate'])->middleware('permission:users.manage');
        Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->middleware('permission:users.manage');
        Route::post('users/{user}/unlock', [UserController::class, 'unlock'])->middleware('permission:users.manage');
        Route::post('users/{user}/impersonate', [UserController::class, 'impersonate'])->middleware('permission:users.manage');
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->middleware('permission:users.manage');
        Route::post('users/{user}/permissions', [UserController::class, 'assignPermissions'])->middleware('permission:permissions.manage');
        Route::delete('users/{user}/permissions', [UserController::class, 'revokePermissions'])->middleware('permission:permissions.manage');
        Route::put('users/{user}/permissions/sync-direct', [UserController::class, 'syncDirectPermissions'])->middleware('permission:permissions.manage');
        Route::post('users/{user}/roles', [UserController::class, 'assignRoles'])->middleware('permission:users.edit');
        Route::delete('users/{user}/roles', [UserController::class, 'revokeRoles'])->middleware('permission:users.edit');
        Route::post('users/{user}/contexts/activate', [UserController::class, 'activateContext'])->middleware('permission:users.edit');
        Route::post('users/{user}/contexts/deactivate', [UserController::class, 'deactivateContext'])->middleware('permission:users.edit');
        Route::post('users/{user}/contexts/{context}/roles', [UserController::class, 'assignContextRoles'])->middleware('permission:users.edit');
        Route::delete('users/{user}/contexts/{context}/roles', [UserController::class, 'revokeContextRole'])->middleware('permission:users.edit');
    });

    /*
    |--------------------------------------------------------------------------
    | User Profile Management Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('profile')->group(function () {
        Route::get('', [UserController::class, 'profile']);
        Route::put('', [UserController::class, 'updateProfile']);
        Route::post('email-change', [UserController::class, 'requestEmailChange'])->middleware('throttle:5,1');
        Route::post('email-change/verify', [UserController::class, 'verifyEmailChange'])->middleware('throttle:10,1');
        Route::post('/change-password', [UserController::class, 'changePassword']);
        Route::put('/status', [UserController::class, 'updateStatus']);
    });

    Route::prefix('sms')->group(function () {
        Route::get('overview', [SmsManagementController::class, 'overview']);
        Route::get('settings', [SmsManagementController::class, 'settings']);
        Route::put('settings', [SmsManagementController::class, 'updateSettings']);
        Route::post('credentials/test', [SmsManagementController::class, 'testCredentials'])->middleware('throttle:sms-test');
        Route::get('booking-options', [SmsManagementController::class, 'bookingOptions']);
        Route::post('admin-booking-summary/preview', [SmsManagementController::class, 'previewAdminBookingSummary'])->middleware('throttle:sms-preview');
        Route::post('templates/preview', [SmsManagementController::class, 'previewTransactionalTemplate'])->middleware('throttle:sms-preview');
        Route::post('send', [SmsManagementController::class, 'send'])->middleware('throttle:sms-send');
        Route::post('test', [SmsManagementController::class, 'sendTest'])->middleware('throttle:sms-test');
        Route::get('messages', [SmsManagementController::class, 'messages']);
        Route::get('reports/compliance', [SmsManagementController::class, 'complianceReport']);
        Route::get('messages/{smsMessage}', [SmsManagementController::class, 'showMessage']);
        Route::post('messages/{smsMessage}/retry', [SmsManagementController::class, 'retryMessage'])->middleware('throttle:sms-retry');
        Route::get('messages/{smsMessage}/status', [SmsManagementController::class, 'checkMessageStatus']);
        Route::post('messages/reconcile-processing', [SmsManagementController::class, 'reconcileProcessing']);
        Route::get('campaigns', [SmsManagementController::class, 'campaigns']);
        Route::post('campaigns', [SmsManagementController::class, 'createCampaign'])->middleware('throttle:sms-campaign');
        Route::get('campaigns/{smsCampaign}', [SmsManagementController::class, 'showCampaign']);
        Route::post('campaigns/{smsCampaign}/launch', [SmsManagementController::class, 'launchCampaign'])->middleware('throttle:sms-campaign');
        Route::get('balance', [SmsManagementController::class, 'balance']);
        Route::get('masks', [SmsManagementController::class, 'masks']);
    });

    /*
    |--------------------------------------------------------------------------
    | Role Management Routes
    |--------------------------------------------------------------------------
    */

    Route::middleware('ensure.internal')->group(function () {
        Route::post('roles/ai-permission-suggestions', [RolePermissionAssistantController::class, 'suggest'])
            ->middleware('permission:roles.edit|roles.manage');
        Route::apiResource('roles', RoleController::class);
        Route::get('roles/{role}/permissions', [RoleController::class, 'permissions'])
            ->middleware('permission:roles.view|roles.edit|roles.manage');
        Route::put('roles/{role}/permissions/sync', [RoleController::class, 'syncPermissions'])
            ->middleware('permission:roles.edit|roles.manage');
        Route::post('roles/{role}/permissions/apply-template', [RoleController::class, 'applyTemplate'])
            ->middleware('permission:roles.edit|roles.manage');
        Route::post('roles/{role}/permissions', [RoleController::class, 'assignPermissions'])
            ->middleware('permission:roles.edit|roles.manage');
        Route::delete('roles/{role}/permissions', [RoleController::class, 'revokePermissions'])
            ->middleware('permission:roles.edit|roles.manage');
        Route::get('roles/{role}/users', [RoleController::class, 'users'])
            ->middleware('permission:roles.view|roles.edit|roles.manage');

        /*
        |--------------------------------------------------------------------------
        | Permission Management Routes
        |--------------------------------------------------------------------------
        */

        Route::get('permissions/registry', [PermissionController::class, 'registry'])
            ->middleware('permission:permissions.view|permissions.manage|roles.create|roles.edit|roles.manage|users.edit');
        Route::get('permissions', [PermissionController::class, 'index'])
            ->middleware('permission:permissions.view|permissions.create|permissions.edit|permissions.delete|permissions.manage');
        Route::get('permissions/{permission}', [PermissionController::class, 'show'])
            ->middleware('permission:permissions.view|permissions.create|permissions.edit|permissions.delete|permissions.manage');
        Route::post('permissions', [PermissionController::class, 'store'])->middleware('permission:permissions.create|permissions.manage');
        Route::put('permissions/{permission}', [PermissionController::class, 'update'])->middleware('permission:permissions.edit|permissions.manage');
        Route::delete('permissions/{permission}', [PermissionController::class, 'destroy'])->middleware('permission:permissions.delete|permissions.manage');
        Route::get('permissions/{permission}/roles', [PermissionController::class, 'roles'])->middleware('permission:permissions.view|permissions.manage');
        Route::get('permissions/{permission}/users', [PermissionController::class, 'users'])->middleware('permission:permissions.view|permissions.manage');
    });

    /*
    |--------------------------------------------------------------------------
    | User Context Management Routes (Multi-Role Support)
    |--------------------------------------------------------------------------
    */

    Route::prefix('user-context')->group(function () {
        Route::get('available', [UserContextController::class, 'getAvailableContexts']);
        Route::post('switch', [UserContextController::class, 'switchContext']);
        Route::post('deactivate', [UserContextController::class, 'deactivateContext']);
        Route::get('profile', [UserContextController::class, 'getUserProfile']);
    });

    Route::prefix('contexts')->group(function () {
        Route::get('available', [UserContextController::class, 'getAvailableContexts']);
        Route::post('switch', [UserContextController::class, 'switchContext']);
        Route::post('deactivate', [UserContextController::class, 'deactivateContext']);
        Route::get('profile', [UserContextController::class, 'getUserProfile']);
    });

    /*
    |--------------------------------------------------------------------------
    | Customer Management Routes
    |--------------------------------------------------------------------------
    */

    Route::apiResource('payment-methods', PaymentMethodController::class)
        ->middleware('permission:payment-methods.manage')
        ->except(['index', 'show']);
    Route::get('payment-methods', [PaymentMethodController::class, 'index'])->middleware('permission:payment-methods.view');
    Route::get('payment-methods/{payment_method}', [PaymentMethodController::class, 'show'])->middleware('permission:payment-methods.view');

    Route::prefix('staff/{staff}/sensitive-payment-methods')->whereUuid('staff')->group(function () {
        Route::get('/', [StaffSensitivePaymentMethodController::class, 'index'])
            ->middleware('permission:staff-sensitive-payment-methods.view');
        Route::get('changes', [StaffSensitivePaymentMethodController::class, 'changes'])
            ->middleware('permission:staff-sensitive-payment-methods.view');
        Route::post('changes', [StaffSensitivePaymentMethodController::class, 'requestChange'])
            ->middleware('permission:staff-sensitive-payment-methods.request');
    });
    Route::post('staff-sensitive-payment-method-changes/{change}/approve', [StaffSensitivePaymentMethodController::class, 'approve'])
        ->whereUuid('change')
        ->middleware('permission:staff-sensitive-payment-methods.approve');
    Route::post('staff-sensitive-payment-method-changes/{change}/reject', [StaffSensitivePaymentMethodController::class, 'reject'])
        ->whereUuid('change')
        ->middleware('permission:staff-sensitive-payment-methods.approve');

    Route::middleware('ensure.internal:staff')->prefix('staff-payment-links')->group(function () {
        Route::get('/', [\App\Http\Controllers\StaffPaymentLinkController::class, 'index'])->middleware('permission:payments.initiate');
        Route::post('/', [\App\Http\Controllers\StaffPaymentLinkController::class, 'store'])->middleware(['permission:payments.initiate', 'throttle:20,1']);
        Route::post('/{link}/reconcile', [\App\Http\Controllers\StaffPaymentLinkController::class, 'reconcile'])->whereUuid('link')->middleware(['permission:payments.initiate', 'throttle:20,1']);
    });

    Route::prefix('sales')->middleware(['ensure.internal:staff', 'business.module:sales'])->group(function () {
        Route::get('me', [SalesProfileController::class, 'me'])->middleware('permission:sales.self.view');
        Route::get('profiles', [SalesProfileController::class, 'index'])->middleware('permission:sales.profiles.view');
        Route::post('profiles/exports', [SalesProfileController::class, 'export'])->middleware('permission:sales.profiles.export');
        Route::get('profile-exports/{export}/download', [SalesProfileController::class, 'downloadExport'])
            ->whereUuid('export')->middleware('permission:sales.profiles.export');
        Route::get('profile-administration-context', [SalesProfileController::class, 'administrationContext'])->middleware('permission:sales.profiles.view');
        Route::get('profile-staff-options', [SalesProfileController::class, 'staffOptions'])->middleware('permission:sales.profiles.manage');
        Route::get('reporting-profile-options', [SalesProfileController::class, 'reportingProfileOptions'])->middleware('permission:sales.profiles.manage');
        Route::post('profiles', [SalesProfileController::class, 'store'])->middleware('permission:sales.profiles.manage');
        Route::put('profiles/{profile}/configuration', [SalesProfileController::class, 'updateConfiguration'])
            ->whereUuid('profile')->middleware('permission:sales.profiles.manage');
        Route::post('profiles/{profile}/transition', [SalesProfileController::class, 'transition'])
            ->whereUuid('profile')->middleware('permission:sales.profiles.manage');
        Route::get('profiles/{profile}/events', [SalesProfileController::class, 'events'])
            ->whereUuid('profile')->middleware('permission:sales.profiles.view');
        Route::get('reporting-assignments', [SalesReportingAssignmentController::class, 'index'])->middleware('permission:sales.profiles.view');
        Route::post('reporting-assignments', [SalesReportingAssignmentController::class, 'store'])->middleware('permission:sales.profiles.manage');
        Route::post('reporting-assignments/{assignment}/end', [SalesReportingAssignmentController::class, 'end'])
            ->whereUuid('assignment')->middleware('permission:sales.profiles.manage');
        Route::get('attributions', [SalesBookingAttributionController::class, 'index'])->middleware('permission:sales.attributions.view');
        Route::get('attribution-exceptions', [SalesBookingAttributionController::class, 'exceptions'])->middleware('permission:sales.attributions.view');
        Route::get('attribution-administration-context', [SalesBookingAttributionController::class, 'administrationContext'])->middleware('permission:sales.attributions.view');
        Route::get('attribution-profile-options', [SalesBookingAttributionController::class, 'profileOptions'])->middleware('permission:sales.attributions.correct');
        Route::post('attributions/dry-run', [SalesBookingAttributionController::class, 'dryRun'])->middleware('permission:sales.attributions.correct');
        Route::post('attributions/historical-batch', [SalesBookingAttributionController::class, 'applyHistoricalBatch'])->middleware('permission:sales.attributions.correct');
        Route::post('attributions/{attribution}/transfer-handler', [SalesBookingAttributionController::class, 'transferHandler'])
            ->whereUuid('attribution')->middleware('permission:sales.attributions.correct');
        Route::post('attributions/{attribution}/correct-owner', [SalesBookingAttributionController::class, 'correctOwner'])
            ->whereUuid('attribution')->middleware('permission:sales.attributions.correct');
        Route::post('attributions/{attribution}/correct-collection-handler', [SalesBookingAttributionController::class, 'correctCollectionHandler'])
            ->whereUuid('attribution')->middleware('permission:sales.attributions.correct');
        Route::get('attributions/{attribution}/plan-family-correction-preview', [SalesBookingAttributionController::class, 'previewPlanFamilyCorrection'])
            ->whereUuid('attribution')->middleware('permission:sales.attributions.correct');
        Route::post('attributions/{attribution}/correct-plan-family', [SalesBookingAttributionController::class, 'correctPlanFamily'])
            ->whereUuid('attribution')->middleware('permission:sales.attributions.correct');
        Route::get('attributions/{attribution}/commercial-value-adjustments', [SalesBookingAttributionController::class, 'commercialValueAdjustmentHistory'])
            ->whereUuid('attribution')->middleware('permission:sales.attributions.view');
        Route::post('attributions/{attribution}/commercial-value-adjustments/preview', [SalesBookingAttributionController::class, 'previewCommercialValueAdjustment'])
            ->whereUuid('attribution')->middleware('permission:sales.attributions.adjust-value');
        Route::post('attributions/{attribution}/commercial-value-adjustments', [SalesBookingAttributionController::class, 'applyCommercialValueAdjustment'])
            ->whereUuid('attribution')->middleware('permission:sales.attributions.adjust-value');
        Route::post('profiles/{profile}/close-leaver', [SalesBookingAttributionController::class, 'closeLeaver'])
            ->whereUuid('profile')->middleware('permission:sales.attributions.correct');
        Route::post('bookings/{booking}/payment-adjustments', [BookingPaymentAdjustmentController::class, 'store'])
            ->whereUuid('booking')->middleware('permission:sales.payment-adjustments.create');
        Route::post('bookings/{booking}/payment-adjustments/preview', [BookingPaymentAdjustmentController::class, 'preview'])
            ->whereUuid('booking')->middleware('permission:sales.payment-adjustments.create');
        Route::post('bookings/{booking}/payment-adjustments/fx-establishment', [BookingPaymentAdjustmentController::class, 'establishFxSnapshot'])
            ->whereUuid('booking')->middleware('permission:sales.payment-adjustments.create');
        Route::post('bookings/{booking}/payment-adjustments/fx-establishment/preview', [BookingPaymentAdjustmentController::class, 'previewFxEstablishment'])
            ->whereUuid('booking')->middleware('permission:sales.payment-adjustments.create');
        Route::get('payment-adjustment-context', [BookingPaymentAdjustmentController::class, 'context'])
            ->middleware('permission:sales.payment-adjustments.create');
        Route::post('bookings/{booking}/collection-schedule/revise', [CollectionScheduleWorkflowController::class, 'revise'])
            ->whereUuid('booking')->middleware('permission:sales.collection-schedules.revise');
        Route::post('bookings/{booking}/collection-schedule/revision-preview', [CollectionScheduleWorkflowController::class, 'previewRevision'])
            ->whereUuid('booking')->middleware('permission:sales.collection-schedules.revise');
        Route::post('bookings/{booking}/collection-schedule/rolling-rule', [CollectionScheduleWorkflowController::class, 'createRollingRule'])
            ->whereUuid('booking')->middleware(['permission:sales.collection-schedules.revise']);
        Route::post('bookings/{booking}/collection-schedule/rolling-rule/transition', [CollectionScheduleWorkflowController::class, 'transitionRollingRule'])
            ->whereUuid('booking')->middleware(['permission:sales.collection-schedules.revise']);
        Route::get('collection-schedule-bookings', [CollectionScheduleWorkflowController::class, 'scheduleBookings'])
            ->middleware('permission:sales.collection-schedules.revise');
        Route::get('bookings/{booking}/collection-schedule', [CollectionScheduleWorkflowController::class, 'schedule'])
            ->whereUuid('booking')->middleware('permission:sales.collection-schedules.revise');
        Route::get('collection-work-items', [CollectionScheduleWorkflowController::class, 'workItems'])
            ->middleware('permission:sales.collections.view');
        Route::post('collection-work-items/{workItem}/follow-up', [CollectionScheduleWorkflowController::class, 'recordFollowUp'])
            ->whereUuid('workItem')->middleware('permission:sales.collections.submit');
        Route::post('bookings/{booking}/collection-submissions', [CollectionScheduleWorkflowController::class, 'submit'])
            ->whereUuid('booking')->middleware('permission:sales.collections.submit');
        Route::post('evidence-files', [SalesEvidenceController::class, 'store'])
            ->middleware('permission:sales.collections.submit|sales.payment-ledger.reconcile|sales.payment-finality.transition|sales.commission-disputes.raise|sales.commission-payouts.pay|sales.commission-payouts.reverse');
        Route::get('evidence-files', [SalesEvidenceController::class, 'index'])
            ->middleware('permission:sales.collections.submit|sales.payment-ledger.reconcile|sales.payment-finality.transition|sales.commission-disputes.raise|sales.commission-payouts.pay|sales.commission-payouts.reverse');
        Route::get('evidence-file-options', [SalesEvidenceController::class, 'options'])
            ->middleware('permission:sales.collections.submit|sales.payment-ledger.reconcile|sales.payment-finality.transition|sales.commission-disputes.raise|sales.commission-payouts.pay|sales.commission-payouts.reverse');
        Route::get('evidence-files/{evidence}/download', [SalesEvidenceController::class, 'download'])
            ->whereUuid('evidence')->middleware('permission:sales.collections.submit|sales.collections.verify|sales.payment-ledger.reconcile|sales.payment-finality.transition|sales.commission-disputes.raise|sales.commission-disputes.resolve|sales.commission-payouts.pay|sales.commission-payouts.reverse|sales.commission-accounting.acknowledge');
        Route::get('collection-submissions', [CollectionScheduleWorkflowController::class, 'submissions'])
            ->middleware('permission:sales.collections.view');
        Route::post('collection-submissions/{submission}/verify', [CollectionScheduleWorkflowController::class, 'verify'])
            ->whereUuid('submission')->middleware('permission:sales.collections.verify');
        Route::get('payment-finality-policies', [PaymentFinalityController::class, 'index'])
            ->middleware('permission:sales.payment-finality.manage|sales.payment-finality.approve');
        Route::get('payment-finality-receipts', [PaymentFinalityController::class, 'receipts'])
            ->middleware('permission:sales.payment-finality.transition');
        Route::post('payment-finality-policies', [PaymentFinalityController::class, 'store'])
            ->middleware('permission:sales.payment-finality.manage');
        Route::post('payment-finality-policies/{policy}/approve', [PaymentFinalityController::class, 'approve'])
            ->whereUuid('policy')->middleware('permission:sales.payment-finality.approve');
        Route::post('payment-receipts/{receipt}/finality', [PaymentFinalityController::class, 'transition'])
            ->whereUuid('receipt')->middleware('permission:sales.payment-finality.transition');
        Route::get('payment-ledger/reconciliation-preview', [PaymentLedgerReconciliationController::class, 'preview'])
            ->middleware('permission:sales.payment-ledger.reconcile');
        Route::get('payment-ledger/receipt-component-options', [PaymentLedgerReconciliationController::class, 'receiptComponentOptions'])
            ->middleware('permission:sales.payment-ledger.reconcile');
        Route::get('payment-ledger/legacy-receipt-booking-options', [PaymentLedgerReconciliationController::class, 'legacyReceiptBookingOptions'])
            ->middleware('permission:sales.payment-ledger.reconcile');
        Route::get('payment-ledger/legacy-receipt-repair-history', [PaymentLedgerReconciliationController::class, 'legacyReceiptRepairHistory'])
            ->middleware('permission:sales.payment-ledger.reconcile');
        Route::post('bookings/{booking}/payment-ledger/repair-legacy', [PaymentLedgerReconciliationController::class, 'repairLegacyBooking'])
            ->whereUuid('booking')->middleware('permission:sales.payment-ledger.reconcile');
        Route::post('payment-receipts/{receipt}/repair-components', [PaymentLedgerReconciliationController::class, 'repairComponents'])
            ->whereUuid('receipt')->middleware('permission:sales.payment-ledger.reconcile');
        Route::get('bank-statements/lines', [BankStatementMatchingController::class, 'lines'])
            ->middleware('permission:sales.payment-ledger.reconcile|payments.transactions');
        Route::post('bank-statements/import', [BankStatementMatchingController::class, 'import'])
            ->middleware('permission:sales.payment-ledger.reconcile');
        Route::post('bank-statements/lines/{line}/assign', [BankStatementMatchingController::class, 'assign'])
            ->whereUuid('line')->middleware('permission:sales.payment-ledger.reconcile');
        Route::post('bank-statements/lines/{line}/resolve', [BankStatementMatchingController::class, 'resolve'])
            ->whereUuid('line')->middleware('permission:sales.payment-ledger.reconcile');
        Route::get('policy-settings', [SalesPolicySettingsController::class, 'index'])
            ->middleware('permission:sales.policy-settings.view');
        Route::post('policy-settings', [SalesPolicySettingsController::class, 'store'])
            ->middleware('permission:sales.policy-settings.manage');
        Route::post('policy-settings/{setting}/approve', [SalesPolicySettingsController::class, 'approve'])
            ->whereUuid('setting')->middleware('permission:sales.policy-settings.approve');
        Route::post('policy-settings/features', [SalesPolicySettingsController::class, 'storeFeature'])
            ->middleware('permission:sales.policy-settings.manage');
        Route::post('policy-settings/features/{feature}/approve', [SalesPolicySettingsController::class, 'approveFeature'])
            ->whereUuid('feature')->middleware('permission:sales.policy-settings.approve');
        Route::post('policy-settings/staff-categories', [SalesPolicySettingsController::class, 'storeStaffCategory'])
            ->middleware('permission:sales.policy-settings.manage');
        Route::post('policy-settings/staff-categories/{category}/approve', [SalesPolicySettingsController::class, 'approveStaffCategory'])
            ->whereUuid('category')->middleware('permission:sales.policy-settings.approve');
        Route::post('policy-settings/staff-categories/{category}/retire', [SalesPolicySettingsController::class, 'retireStaffCategory'])
            ->whereUuid('category')->middleware('permission:sales.policy-settings.manage');
        Route::get('commission-configuration/reference-options', [CommissionConfigurationController::class, 'referenceOptions'])
            ->middleware('permission:sales.commission-config.manage');
        Route::get('commission-configuration/version-options', [CommissionConfigurationController::class, 'versionOptions'])
            ->middleware('permission:sales.commission-config.view');
        Route::get('commission-configuration', [CommissionConfigurationController::class, 'index'])
            ->middleware('permission:sales.commission-config.view');
        Route::post('commission-plan-families', [CommissionConfigurationController::class, 'storeFamily'])
            ->middleware('permission:sales.commission-config.manage');
        Route::post('commission-plan-families/{family}/approve', [CommissionConfigurationController::class, 'approveFamily'])
            ->whereUuid('family')->middleware('permission:sales.commission-config.approve');
        Route::post('commission-plan-families/{family}/versions', [CommissionConfigurationController::class, 'storeVersion'])
            ->whereUuid('family')->middleware('permission:sales.commission-config.manage');
        Route::post('commission-plan-versions/{version}/approve', [CommissionConfigurationController::class, 'approveVersion'])
            ->whereUuid('version')->middleware('permission:sales.commission-config.approve');
        Route::post('commission-plan-versions/{version}/preview', [CommissionConfigurationController::class, 'preview'])
            ->whereUuid('version')->middleware('permission:sales.commission-config.view');
        Route::post('commission-plan-assignments', [CommissionConfigurationController::class, 'storeAssignment'])
            ->middleware('permission:sales.commission-config.manage');
        Route::post('commission-plan-assignments/{assignment}/approve', [CommissionConfigurationController::class, 'approveAssignment'])
            ->whereUuid('assignment')->middleware('permission:sales.commission-config.approve');
        Route::post('commission-staff-overrides', [CommissionConfigurationController::class, 'storeOverride'])
            ->middleware('permission:sales.commission-config.manage');
        Route::post('commission-staff-overrides/{override}/approve', [CommissionConfigurationController::class, 'approveOverride'])
            ->whereUuid('override')->middleware('permission:sales.commission-config.approve');
        Route::post('commission-cycles', [CommissionConfigurationController::class, 'storeCycle'])
            ->middleware('permission:sales.commission-config.manage');
        Route::post('commission-business-calendars', [CommissionConfigurationController::class, 'storeBusinessCalendar'])
            ->middleware('permission:sales.commission-config.manage');
        Route::post('commission-business-calendars/{calendar}/dates', [CommissionConfigurationController::class, 'storeBusinessCalendarDate'])
            ->whereUuid('calendar')->middleware('permission:sales.commission-config.manage');
        Route::post('commission-business-calendars/{calendar}/approve', [CommissionConfigurationController::class, 'approveBusinessCalendar'])
            ->whereUuid('calendar')->middleware('permission:sales.commission-config.approve');
        Route::delete('commission-business-calendar-dates/{calendarDate}', [CommissionConfigurationController::class, 'destroyBusinessCalendarDate'])
            ->whereUuid('calendarDate')->middleware('permission:sales.commission-config.manage');
        Route::post('commission-cycles/{cycle}/approve', [CommissionConfigurationController::class, 'approveCycle'])
            ->whereUuid('cycle')->middleware('permission:sales.commission-config.approve');
        Route::post('commission-cycle-assignments', [CommissionConfigurationController::class, 'storeCycleAssignment'])
            ->middleware('permission:sales.commission-config.manage');
        Route::post('commission-cycle-assignments/{assignment}/approve', [CommissionConfigurationController::class, 'approveCycleAssignment'])
            ->whereUuid('assignment')->middleware('permission:sales.commission-config.approve');
        Route::get('commission-decisions', [CommissionDecisionController::class, 'index'])
            ->middleware('permission:sales.commission-decisions.view');
        Route::get('commission-decisions/{decision}', [CommissionDecisionController::class, 'show'])
            ->whereUuid('decision')->middleware('permission:sales.commission-decisions.view');
        Route::get('commission-earnings', [CommissionDecisionController::class, 'index'])
            ->middleware('permission:sales.commission-decisions.view');
        Route::get('commission-earnings/{decision}', [CommissionDecisionController::class, 'show'])
            ->whereUuid('decision')->middleware('permission:sales.commission-decisions.view');
        Route::get('commission-holds', [CommissionHoldController::class, 'index'])
            ->middleware('permission:sales.commission-decisions.view');
        Route::post('commission-earnings/{earning}/release-preview', [CommissionHoldController::class, 'preview'])
            ->whereUuid('earning')->middleware('permission:sales.commission-decisions.view');
        Route::post('commission-earnings/{earning}/release', [CommissionHoldController::class, 'release'])
            ->whereUuid('earning')->middleware(['permission:sales.commission-decisions.view', 'permission:sales.commission_holds.release']);
        Route::post('commission-earnings/{earning}/adjustment-preview', [CommissionHoldController::class, 'adjustmentPreview'])
            ->whereUuid('earning')->middleware('permission:sales.commission-decisions.view');
        Route::post('commission-earnings/{earning}/adjustment', [CommissionHoldController::class, 'appendAdjustment'])
            ->whereUuid('earning')->middleware(['permission:sales.commission-decisions.view', 'permission:sales.commission-recoveries.decide']);
        Route::get('commission-recoveries', [CommissionRecoveryController::class, 'index'])
            ->middleware('permission:sales.commission-recoveries.view');
        Route::post('commission-refund-reviews/{case}/preview', [CommissionRecoveryController::class, 'previewDecision'])
            ->whereUuid('case')->middleware('permission:sales.commission-recoveries.view');
        Route::post('commission-refund-reviews/{case}/decision', [CommissionRecoveryController::class, 'decide'])
            ->whereUuid('case')->middleware('permission:sales.commission-recoveries.view');
        Route::post('commission-recoveries/{case}/decide', [CommissionRecoveryController::class, 'decide'])
            ->whereUuid('case')->middleware('permission:sales.commission-recoveries.view');
        Route::get('commission-statements', [CommissionStatementController::class, 'index'])
            ->middleware('permission:sales.commission-statements.view');
        Route::get('commission-statement-profile-options', [CommissionStatementController::class, 'profileOptions'])
            ->middleware('permission:sales.commission-statements.generate');
        Route::get('commission-statement-schedule', [CommissionStatementController::class, 'schedule'])
            ->middleware('permission:sales.commission-statements.generate');
        Route::get('commission-statements/{statement}', [CommissionStatementController::class, 'show'])
            ->whereUuid('statement')->middleware('permission:sales.commission-statements.view');
        Route::post('commission-statements/preview', [CommissionStatementController::class, 'preview'])
            ->middleware('permission:sales.commission-statements.generate');
        Route::post('commission-statements/generate', [CommissionStatementController::class, 'generate'])
            ->middleware('permission:sales.commission-statements.generate');
        Route::post('commission-statements/{statement}/transition', [CommissionStatementController::class, 'transition'])
            ->whereUuid('statement')->middleware('permission:sales.commission-statements.approve');
        Route::post('commission-statement-lines/{line}/disputes', [CommissionStatementController::class, 'raiseDispute'])
            ->whereUuid('line')->middleware('permission:sales.commission-disputes.raise');
        Route::post('commission-disputes/{dispute}/resolve', [CommissionStatementController::class, 'resolveDispute'])
            ->whereUuid('dispute')->middleware('permission:sales.commission-disputes.resolve');
        Route::get('commission-disputes', [CommissionStatementController::class, 'disputes'])
            ->middleware('permission:sales.commission-disputes.resolve');
        Route::get('commission-payouts', [CommissionStatementController::class, 'payouts'])
            ->middleware('permission:sales.commission-payouts.pay|sales.commission-payouts.reverse|sales.commission-accounting.acknowledge');
        Route::get('commission-accounting/reconciliation', [CommissionStatementController::class, 'accountingReconciliation'])
            ->middleware('permission:sales.payment-ledger.reconcile|sales.commission-accounting.acknowledge');
        Route::post('commission-payouts', [CommissionStatementController::class, 'pay'])
            ->middleware('permission:sales.commission-payouts.pay');
        Route::post('commission-payouts/{payout}/reverse', [CommissionStatementController::class, 'reversePayout'])
            ->whereUuid('payout')->middleware('permission:sales.commission-payouts.reverse');
        Route::post('commission-payouts/{payout}/accounting-delivery', [CommissionStatementController::class, 'recordAccountingDelivery'])
            ->whereUuid('payout')->middleware('permission:sales.commission-accounting.acknowledge');
        Route::post('commission-payouts/{payout}/accounting-delivery/verify-quickbooks', [CommissionStatementController::class, 'verifyQuickBooksDelivery'])
            ->whereUuid('payout')->middleware('permission:sales.commission-accounting.acknowledge');
        Route::post('commission-statements/{statement}/exports', [CommissionStatementController::class, 'export'])
            ->whereUuid('statement')->middleware('permission:sales.commission-statements.export');
        Route::get('commission-statement-exports/{export}/download', [CommissionStatementController::class, 'downloadExport'])
            ->whereUuid('export')->middleware('permission:sales.commission-statements.export');

        Route::get('opportunities', [SalesCrmController::class, 'opportunities'])->middleware('permission:sales.crm.view');
        Route::get('opportunity-owner-options', [SalesCrmController::class, 'opportunityOwnerOptions'])->middleware('permission:sales.crm.manage');
        Route::get('opportunity-source-options', [SalesCrmController::class, 'opportunitySourceOptions'])->middleware('permission:sales.crm.manage');
        Route::get('opportunity-booking-options', [SalesCrmController::class, 'linkableBookingOptions'])->middleware('permission:sales.crm.manage');
        Route::get('opportunities/{opportunity}', [SalesCrmController::class, 'showOpportunity'])
            ->whereUuid('opportunity')->middleware('permission:sales.crm.view');
        Route::post('opportunities', [SalesCrmController::class, 'createOpportunity'])->middleware('permission:sales.crm.manage');
        Route::post('opportunities/{opportunity}/transition', [SalesCrmController::class, 'transitionOpportunity'])
            ->whereUuid('opportunity')->middleware('permission:sales.crm.manage');
        Route::post('opportunities/{opportunity}/transfer', [SalesCrmController::class, 'transferOpportunity'])
            ->whereUuid('opportunity')->middleware('permission:sales.crm.manage');
        Route::post('opportunities/{opportunity}/link-booking', [SalesCrmController::class, 'linkBooking'])
            ->whereUuid('opportunity')->middleware('permission:sales.crm.manage');
        Route::get('activities', [SalesCrmController::class, 'activities'])->middleware('permission:sales.crm.view');
        Route::post('activities', [SalesCrmController::class, 'recordActivity'])->middleware('permission:sales.crm.manage');
        Route::get('tasks', [SalesCrmController::class, 'tasks'])->middleware('permission:sales.crm.view');
        Route::get('task-booking-options', [SalesCrmController::class, 'taskBookingOptions'])->middleware('permission:sales.crm.manage');
        Route::get('task-inquiry-options', [SalesCrmController::class, 'taskInquiryOptions'])->middleware('permission:sales.crm.manage');
        Route::get('task-customer-options', [SalesCrmController::class, 'taskCustomerOptions'])->middleware('permission:sales.crm.manage');
        Route::post('tasks', [SalesCrmController::class, 'createTask'])->middleware('permission:sales.crm.manage');
        Route::post('tasks/{task}/transition', [SalesCrmController::class, 'transitionTask'])
            ->whereUuid('task')->middleware('permission:sales.crm.manage');
        Route::post('tasks/{task}/reschedule', [SalesCrmController::class, 'rescheduleTask'])
            ->whereUuid('task')->middleware('permission:sales.crm.manage');
        Route::post('tasks/{task}/transfer', [SalesCrmController::class, 'transferTask'])
            ->whereUuid('task')->middleware('permission:sales.crm.manage');
        Route::get('targets/versions', [SalesPerformanceController::class, 'targets'])->middleware('permission:sales.performance.view');
        Route::post('targets/versions', [SalesPerformanceController::class, 'createTarget'])->middleware('permission:sales.performance.targets.manage');
        Route::post('targets/copy-preview', [SalesPerformanceController::class, 'previewTargetCopy'])
            ->middleware('permission:sales.performance.targets.manage');
        Route::post('targets/copy', [SalesPerformanceController::class, 'copyTargets'])
            ->middleware('permission:sales.performance.targets.manage');
        Route::post('targets/import-preview', [SalesPerformanceController::class, 'previewTargetImport'])
            ->middleware('permission:sales.performance.targets.manage');
        Route::post('targets/import', [SalesPerformanceController::class, 'importTargets'])
            ->middleware('permission:sales.performance.targets.manage');
        Route::post('targets/versions/{target}/approve', [SalesPerformanceController::class, 'approveTarget'])
            ->whereUuid('target')->middleware('permission:sales.performance.targets.approve');

        // Compatibility aliases retained while callers move to the canonical /sales/targets ownership.
        Route::get('performance/targets', [SalesPerformanceController::class, 'targets'])->middleware('permission:sales.performance.view');
        Route::get('performance/administration-context', [SalesPerformanceController::class, 'administrationContext'])->middleware('permission:sales.performance.view');
        Route::get('performance/profile-options', [SalesPerformanceController::class, 'profileOptions'])->middleware('permission:sales.performance.view');
        Route::get('performance/alert-owner-options', [SalesPerformanceController::class, 'alertOwnerOptions'])
            ->middleware('permission:sales.performance.alert-policies.manage');
        Route::post('performance/targets', [SalesPerformanceController::class, 'createTarget'])->middleware('permission:sales.performance.targets.manage');
        Route::post('performance/targets/copy-preview', [SalesPerformanceController::class, 'previewTargetCopy'])
            ->middleware('permission:sales.performance.targets.manage');
        Route::post('performance/targets/copy', [SalesPerformanceController::class, 'copyTargets'])
            ->middleware('permission:sales.performance.targets.manage');
        Route::post('performance/targets/import-preview', [SalesPerformanceController::class, 'previewTargetImport'])
            ->middleware('permission:sales.performance.targets.manage');
        Route::post('performance/targets/import', [SalesPerformanceController::class, 'importTargets'])
            ->middleware('permission:sales.performance.targets.manage');
        Route::post('performance/targets/{target}/approve', [SalesPerformanceController::class, 'approveTarget'])
            ->whereUuid('target')->middleware('permission:sales.performance.targets.approve');
        Route::post('performance/preview', [SalesPerformanceController::class, 'preview'])->middleware('permission:sales.performance.view');
        Route::post('performance/snapshots', [SalesPerformanceController::class, 'freeze'])->middleware('permission:sales.performance.snapshots.generate');
        Route::post('performance/period-close-preview', [SalesPerformanceController::class, 'previewPeriodClose'])
            ->middleware('permission:sales.performance.snapshots.generate');
        Route::post('performance/period-close', [SalesPerformanceController::class, 'closePeriod'])
            ->middleware('permission:sales.performance.snapshots.generate');
        Route::get('performance/period-locks', [SalesPerformanceController::class, 'periodLocks'])
            ->middleware('permission:sales.performance.view');
        Route::post('performance/period-locks/{periodLock}/reopen', [SalesPerformanceController::class, 'reopenPeriod'])
            ->whereUuid('periodLock')->middleware('permission:sales.performance.snapshots.reopen');
        Route::get('performance/snapshots', [SalesPerformanceController::class, 'snapshots'])->middleware('permission:sales.performance.view');
        Route::get('performance/alerts', [SalesPerformanceController::class, 'alerts'])->middleware('permission:sales.performance.view');
        Route::get('performance/alerts/{alert}/reconciliation', [SalesPerformanceController::class, 'reconcileAlert'])
            ->whereUuid('alert')->middleware('permission:sales.performance.view');
        Route::post('performance/alerts/{alert}/transition', [SalesPerformanceController::class, 'transitionAlert'])
            ->whereUuid('alert')->middleware(['permission:sales.performance.alerts.manage']);
        Route::post('performance/alerts/{alert}/actions', [SalesPerformanceController::class, 'actOnAlert'])
            ->whereUuid('alert')->middleware(['permission:sales.performance.alerts.manage']);
        Route::post('performance/alerts/{alert}/escalate', [SalesPerformanceController::class, 'escalateAlert'])
            ->whereUuid('alert')->middleware(['permission:sales.performance.alerts.escalate']);
        Route::post('performance/alert-policies', [SalesPerformanceController::class, 'createAlertPolicy'])
            ->middleware('permission:sales.performance.alert-policies.manage');
        Route::post('performance/alert-policies/{policy}/approve', [SalesPerformanceController::class, 'approveAlertPolicy'])
            ->whereUuid('policy')->middleware('permission:sales.performance.alert-policies.approve');
        Route::get('performance/portfolio-status-policies', [SalesPerformanceController::class, 'portfolioStatusPolicies'])
            ->middleware('permission:sales.performance.portfolio-status-policies.manage|sales.performance.portfolio-status-policies.approve');
        Route::post('performance/portfolio-status-policies', [SalesPerformanceController::class, 'createPortfolioStatusPolicy'])
            ->middleware('permission:sales.performance.portfolio-status-policies.manage');
        Route::post('performance/portfolio-status-policies/{policy}/approve', [SalesPerformanceController::class, 'approvePortfolioStatusPolicy'])
            ->whereUuid('policy')->middleware('permission:sales.performance.portfolio-status-policies.approve');
        Route::get('dashboard', [SalesDashboardController::class, 'show'])->middleware('permission:sales.performance.view');
        Route::get('dashboard/staff/{staffId}', [SalesDashboardController::class, 'staff'])
            ->whereUuid('staffId')->middleware('permission:sales.performance.view-team|sales.performance.view-all');
        Route::get('portfolio', [SalesDashboardController::class, 'portfolio'])->middleware('permission:sales.performance.view');
    });

    Route::prefix('sales-performance')->middleware(['ensure.internal:staff', 'business.module:sales'])->group(function () {
        Route::get('kpis/facts', [SalesDashboardController::class, 'kpiFacts'])
            ->middleware('permission:sales.performance.view');
        Route::get('commission-status', [SalesDashboardController::class, 'commissionStatus'])
            ->middleware('permission:sales.performance.view');
        Route::get('collection-aging', [SalesDashboardController::class, 'collectionAging'])
            ->middleware('permission:sales.performance.view');
        Route::get('active-portfolio', [SalesDashboardController::class, 'activePortfolio'])
            ->middleware('permission:sales.performance.view');
        Route::get('snapshots/{snapshot}/facts', [SalesDashboardController::class, 'trendFacts'])
            ->whereUuid('snapshot')->middleware('permission:sales.performance.view');
        Route::get('snapshots/{snapshot}/targets', [SalesDashboardController::class, 'trendTargets'])
            ->whereUuid('snapshot')->middleware('permission:sales.performance.view');
        Route::get('snapshots/{snapshot}/aging', [SalesDashboardController::class, 'trendAging'])
            ->whereUuid('snapshot')->middleware('permission:sales.performance.view');
        Route::get('pipeline/facts', [SalesDashboardController::class, 'pipelineFacts'])
            ->middleware('permission:sales.performance.view');
        Route::get('schedules/{schedule}/facts', [SalesDashboardController::class, 'scheduleFacts'])
            ->whereUuid('schedule')->middleware('permission:sales.performance.view');
        Route::get('management', [SalesDashboardController::class, 'show'])
            ->middleware('permission:sales.performance.view-team|sales.performance.view-all');
        Route::get('me', [SalesDashboardController::class, 'show'])
            ->middleware('permission:sales.performance.view');
        Route::get('staff/{staffId}', [SalesDashboardController::class, 'staff'])
            ->whereUuid('staffId')->middleware('permission:sales.performance.view-team|sales.performance.view-all');
    });

    Route::prefix('medical-records')->middleware(['ensure.internal', 'business.module:hr'])->group(function () {
        Route::get('/', [MedicalRecordController::class, 'index'])->middleware('permission:hr.medical-records.view');
        Route::get('report-summary', [MedicalRecordController::class, 'reportSummary'])->middleware('permission:hr.medical-records.view');
        Route::get('categories', [MedicalRecordController::class, 'categories'])->middleware('permission:hr.medical-records.view');
        Route::post('/', [MedicalRecordController::class, 'store'])->middleware('permission:hr.medical-records.manage');
        Route::get('{id}/document/{documentId}', [MedicalRecordController::class, 'downloadDocument'])->whereUuid('id')->whereUuid('documentId')->middleware('permission:hr.medical-records.view');
        Route::post('{id}/upload', [MedicalRecordController::class, 'uploadDocument'])->whereUuid('id')->middleware('permission:hr.medical-records.manage');
        Route::get('{id}', [MedicalRecordController::class, 'show'])->whereUuid('id')->middleware('permission:hr.medical-records.view');
        Route::put('{id}', [MedicalRecordController::class, 'update'])->whereUuid('id')->middleware('permission:hr.medical-records.manage');
        Route::delete('{id}', [MedicalRecordController::class, 'destroy'])->whereUuid('id')->middleware('permission:hr.medical-records.manage');
    });

    Route::prefix('hr/people')->middleware(['ensure.internal', 'business.module:hr'])->group(function () {
        Route::get('reconciliation', [PeopleCoreController::class, 'reconciliation'])->middleware('permission:hr.people.view-all');
        Route::post('imports/preview', [PeopleCoreController::class, 'previewImport'])->middleware('permission:hr.people.manage');
        Route::get('imports/{job}', [PeopleCoreController::class, 'importJob'])->whereUuid('job')->middleware('permission:hr.people.manage');
        Route::post('imports/{job}/commit', [PeopleCoreController::class, 'commitImport'])->whereUuid('job')->middleware('permission:hr.people.manage');
        Route::post('exports', [PeopleCoreController::class, 'export'])->middleware('permission:hr.people.view-all');
        Route::get('exports/{export}/download', [PeopleCoreController::class, 'downloadExport'])->whereUuid('export')->middleware('permission:hr.people.view-all');
        Route::post('duplicate-reviews/detect', [PeopleCoreController::class, 'detectDuplicates'])->middleware('permission:hr.people.manage');
        Route::get('duplicate-reviews', [PeopleCoreController::class, 'duplicateReviews'])->middleware('permission:hr.people.view-all');
        Route::get('duplicate-reviews/{reviewId}/candidate-options', [PeopleCoreController::class, 'duplicateReviewCandidateOptions'])->whereUuid('reviewId')->middleware('permission:hr.people.rehire.approve');
        Route::post('duplicate-reviews/{review}/decide', [PeopleCoreController::class, 'decideDuplicate'])->whereUuid('review')->middleware('permission:hr.people.rehire.approve');
        Route::post('duplicate-reviews/{review}/consolidate', [PeopleCoreController::class, 'consolidateDuplicate'])->whereUuid('review')->middleware('permission:hr.people.rehire.approve');
        Route::get('directory', [PeopleCoreController::class, 'index'])->middleware('permission:hr.people.view');
        Route::get('organization', [PeopleCoreController::class, 'organization'])->middleware('permission:hr.people.view');
        Route::post('organization-units', [PeopleCoreController::class, 'storeOrganizationUnit'])->middleware('permission:hr.people.manage');
        Route::get('staff/{staffId}/employment-history', [PeopleCoreController::class, 'employmentHistory'])->whereUuid('staffId')->middleware('permission:hr.people.view');
        Route::get('staff/{staffId}/timeline', [PeopleCoreController::class, 'timeline'])->whereUuid('staffId')->middleware('permission:hr.people.view');
        Route::post('staff/{staffId}/rehire-cases', [PeopleCoreController::class, 'prepareRehire'])->whereUuid('staffId')->middleware('permission:hr.people.rehire.prepare');
        Route::post('rehire-cases/{case}/approve', [PeopleCoreController::class, 'approveRehire'])->whereUuid('case')->middleware('permission:hr.people.rehire.approve');
        Route::get('staff/{staffId}/profile-versions', [PeopleCoreController::class, 'profileVersions'])->whereUuid('staffId')->middleware('permission:hr.people.view');
        Route::post('staff/{staffId}/profile-versions', [PeopleCoreController::class, 'storeProfileVersion'])->whereUuid('staffId')->middleware('permission:hr.people.manage');
        Route::get('staff/{staffId}/records', [PeopleCoreController::class, 'records'])->whereUuid('staffId')->middleware('permission:hr.people.view');
        Route::post('staff/{staffId}/records', [PeopleCoreController::class, 'storeRecord'])->whereUuid('staffId')->middleware('permission:hr.people.manage');
    });
    Route::prefix('hr/employees')->middleware(['ensure.internal', 'business.module:hr'])->group(function () {
        Route::get('', [PeopleCoreController::class, 'index'])->middleware('permission:hr.people.view');
        Route::get('{staffId}', [PeopleCoreController::class, 'show'])->whereUuid('staffId')->middleware('permission:hr.people.view');
        Route::get('{staffId}/employment-history', [PeopleCoreController::class, 'employmentHistory'])->whereUuid('staffId')->middleware('permission:hr.people.view');
        Route::get('{staffId}/employment-spell-options', [PeopleCoreController::class, 'employmentSpellOptions'])->whereUuid('staffId')->middleware('permission:hr.people.view');
        Route::get('{staffId}/timeline', [PeopleCoreController::class, 'timeline'])->whereUuid('staffId')->middleware('permission:hr.people.view');
        Route::get('{staffId}/profile-versions', [PeopleCoreController::class, 'profileVersions'])->whereUuid('staffId')->middleware('permission:hr.people.view');
        Route::get('{staffId}/records', [PeopleCoreController::class, 'records'])->whereUuid('staffId')->middleware('permission:hr.people.view');
        Route::put('{staffId}/custom-fields/{definitionId}', [PeopleCoreController::class, 'putStaffCustomFieldValue'])->whereUuid('staffId')->whereUuid('definitionId')->middleware('permission:hr.custom-fields.values.manage');
    });
    Route::prefix('hr/organization')->middleware(['ensure.internal', 'business.module:hr'])->group(function () {
        Route::get('units', [PeopleCoreController::class, 'organization'])->middleware('permission:hr.organization.view');
        Route::get('reference-options', [PeopleCoreController::class, 'organizationReferenceOptions'])->middleware('permission:hr.organization.view');
        Route::get('chart', [PeopleCoreController::class, 'organizationChart'])->middleware('permission:hr.organization.view');
        Route::post('units', [PeopleCoreController::class, 'storeOrganizationUnit'])->middleware('permission:hr.organization.manage');
        Route::put('units/{unitId}', [PeopleCoreController::class, 'updateOrganizationUnit'])->whereUuid('unitId')->middleware('permission:hr.organization.manage');
        Route::get('job-families', [PeopleCoreController::class, 'jobFamilies'])->middleware('permission:hr.organization.view');
        Route::post('job-families', [PeopleCoreController::class, 'storeJobFamily'])->middleware('permission:hr.organization.manage');
        Route::put('job-families/{familyId}', [PeopleCoreController::class, 'updateJobFamily'])->whereUuid('familyId')->middleware('permission:hr.organization.manage');
        Route::get('job-grades', [PeopleCoreController::class, 'jobGrades'])->middleware('permission:hr.organization.view');
        Route::post('job-grades', [PeopleCoreController::class, 'storeJobGrade'])->middleware('permission:hr.organization.manage');
        Route::put('job-grades/{gradeId}', [PeopleCoreController::class, 'updateJobGrade'])->whereUuid('gradeId')->middleware('permission:hr.organization.manage');
        Route::get('designations', [PeopleCoreController::class, 'designations'])->middleware('permission:hr.organization.view');
        Route::post('designations', [PeopleCoreController::class, 'storeDesignation'])->middleware('permission:hr.organization.manage');
        Route::put('designations/{designationId}', [PeopleCoreController::class, 'updateDesignation'])->whereUuid('designationId')->middleware('permission:hr.organization.manage');
        Route::get('positions', [PeopleCoreController::class, 'positions'])->middleware('permission:hr.organization.view');
        Route::post('positions', [PeopleCoreController::class, 'storePosition'])->middleware('permission:hr.organization.manage');
        Route::put('positions/{positionId}', [PeopleCoreController::class, 'updatePosition'])->whereUuid('positionId')->middleware('permission:hr.organization.manage');
        Route::get('payroll-groups', [PeopleCoreController::class, 'payrollGroups'])->middleware('permission:hr.organization.view');
        Route::post('payroll-groups', [PeopleCoreController::class, 'storePayrollGroup'])->middleware('permission:hr.organization.manage');
        Route::put('payroll-groups/{groupId}', [PeopleCoreController::class, 'updatePayrollGroup'])->whereUuid('groupId')->middleware('permission:hr.organization.manage');
        Route::get('document-types', [PeopleCoreController::class, 'documentTypes'])->middleware('permission:hr.organization.view');
        Route::post('document-types', [PeopleCoreController::class, 'storeDocumentType'])->middleware('permission:hr.organization.manage');
        Route::put('document-types/{typeId}', [PeopleCoreController::class, 'updateDocumentType'])->whereUuid('typeId')->middleware('permission:hr.organization.manage');
        Route::get('work-calendars', [PeopleCoreController::class, 'workCalendars'])->middleware('permission:hr.organization.view');
        Route::post('work-calendars', [PeopleCoreController::class, 'storeWorkCalendar'])->middleware('permission:hr.organization.manage');
        Route::get('work-calendars/{calendarId}/days', [PeopleCoreController::class, 'workCalendarDays'])->whereUuid('calendarId')->middleware('permission:hr.organization.view');
        Route::post('work-calendars/{calendarId}/days', [PeopleCoreController::class, 'storeWorkCalendarDay'])->whereUuid('calendarId')->middleware('permission:hr.organization.manage');
        Route::get('reporting-lines', [ReportingLineController::class, 'index'])->middleware('permission:hr.reporting-lines.view');
        Route::get('reporting-line-staff-options', [ReportingLineController::class, 'staffOptions'])->middleware('permission:hr.reporting-lines.view');
        Route::get('reporting-line-staff-selector-options', [ReportingLineController::class, 'staffSelectorOptions'])->middleware('permission:hr.reporting-lines.manage');
        Route::post('reporting-lines', [ReportingLineController::class, 'store'])->middleware('permission:hr.reporting-lines.manage');
        Route::post('reporting-lines/{lineId}/end', [ReportingLineController::class, 'end'])->whereUuid('lineId')->middleware('permission:hr.reporting-lines.manage');
        Route::get('acting-appointments', [ActingAppointmentController::class, 'index'])->middleware('permission:hr.acting-appointments.view');
        Route::get('acting-appointment-reference-options', [ActingAppointmentController::class, 'referenceOptions'])->middleware('permission:hr.acting-appointments.manage');
        Route::post('acting-appointments', [ActingAppointmentController::class, 'store'])->middleware('permission:hr.acting-appointments.manage');
        Route::post('acting-appointments/{appointmentId}/approve', [ActingAppointmentController::class, 'approve'])->whereUuid('appointmentId')->middleware('permission:hr.acting-appointments.approve');
        Route::get('custom-fields', [PeopleCoreController::class, 'customFieldDefinitions'])->middleware('permission:hr.custom-fields.view');
        Route::post('custom-fields', [PeopleCoreController::class, 'storeCustomFieldDefinition'])->middleware('permission:hr.custom-fields.manage');
        Route::put('custom-fields/{definitionId}', [PeopleCoreController::class, 'updateCustomFieldDefinition'])->whereUuid('definitionId')->middleware('permission:hr.custom-fields.manage');
        Route::get('subjects/{ownerType}/{ownerId}/custom-fields', [PeopleCoreController::class, 'subjectCustomFieldValues'])->whereUuid('ownerId')->middleware('permission:hr.custom-fields.values.view');
        Route::put('subjects/{ownerType}/{ownerId}/custom-fields/{definitionId}', [PeopleCoreController::class, 'putSubjectCustomFieldValue'])->whereUuid('ownerId')->whereUuid('definitionId')->middleware('permission:hr.custom-fields.values.manage');
    });
    Route::prefix('hr/attendance')->middleware('business.module:hr')->group(function () {
        Route::get('device-options', [AttendanceDeviceController::class, 'deviceOptions'])->middleware('permission:hr.attendance.devices.view|hr.attendance.devices.manage');
        Route::get('devices', [AttendanceDeviceController::class, 'index'])->middleware('permission:hr.attendance.devices.view');
        Route::post('connectors', [AttendanceDeviceController::class, 'storeConnector'])->middleware('permission:hr.attendance.devices.manage');
        Route::post('devices', [AttendanceDeviceController::class, 'storeDevice'])->middleware('permission:hr.attendance.devices.manage');
        Route::put('devices/{deviceId}', [AttendanceDeviceController::class, 'updateDevice'])->whereUuid('deviceId')->middleware('permission:hr.attendance.devices.manage');
        Route::delete('devices/{deviceId}', [AttendanceDeviceController::class, 'destroyDevice'])->whereUuid('deviceId')->middleware('permission:hr.attendance.devices.manage');
        Route::post('devices/{deviceId}/probe', [AttendanceDeviceController::class, 'probe'])->whereUuid('deviceId')->middleware('permission:hr.attendance.devices.manage');
        Route::post('devices/{deviceId}/sync', [AttendanceDeviceController::class, 'sync'])->whereUuid('deviceId')->middleware('permission:hr.attendance.devices.manage');
        Route::get('devices/{deviceId}/people', [AttendanceDeviceController::class, 'devicePeople'])->whereUuid('deviceId')->middleware('permission:hr.attendance.devices.view');
        Route::post('devices/{deviceId}/people', [AttendanceDeviceController::class, 'provisionDevicePerson'])->whereUuid('deviceId')->middleware('permission:hr.attendance.mappings.manage');
        Route::put('devices/{deviceId}/people/{employeeNumber}', [AttendanceDeviceController::class, 'updateDevicePerson'])->whereUuid('deviceId')->middleware('permission:hr.attendance.mappings.manage');
        Route::put('devices/{deviceId}/people/{employeeNumber}/status', [AttendanceDeviceController::class, 'updateDevicePersonStatus'])->whereUuid('deviceId')->middleware('permission:hr.attendance.mappings.manage');
        Route::get('devices/{deviceId}/people/{employeeNumber}/credentials', [AttendanceDeviceController::class, 'credentials'])->whereUuid('deviceId')->middleware('permission:hr.attendance.mappings.manage');
        Route::post('devices/{deviceId}/people/{employeeNumber}/cards', [AttendanceDeviceController::class, 'setCard'])->whereUuid('deviceId')->middleware('permission:hr.attendance.mappings.manage');
        Route::delete('devices/{deviceId}/people/{employeeNumber}/cards/{fingerprint}', [AttendanceDeviceController::class, 'deleteCard'])->whereUuid('deviceId')->middleware('permission:hr.attendance.mappings.manage');
        Route::post('devices/{deviceId}/people/{employeeNumber}/pin', [AttendanceDeviceController::class, 'setPin'])->whereUuid('deviceId')->middleware('permission:hr.attendance.mappings.manage');
        Route::put('devices/{deviceId}/people/{employeeNumber}/disposition', [AttendanceDeviceController::class, 'disposition'])->whereUuid('deviceId')->middleware('permission:hr.attendance.mappings.manage');
        Route::post('devices/{deviceId}/people/bulk-mapping', [AttendanceDeviceController::class, 'bulkMapping'])->whereUuid('deviceId')->middleware('permission:hr.attendance.mappings.manage');
        Route::get('sync-runs', [AttendanceDeviceController::class, 'syncRuns'])->middleware('permission:hr.attendance.devices.view');
        Route::get('mapping-candidates', [AttendanceDeviceController::class, 'mappingCandidates'])->middleware('permission:hr.attendance.mappings.manage|hr.attendance.results.calculate|hr.attendance.access.request|hr.attendance.config.manage');
        Route::get('legacy-staff-gaps', [AttendanceDeviceController::class, 'legacyStaffGaps'])->middleware('permission:staff.edit-all');
        Route::get('person-mappings', [AttendanceDeviceController::class, 'mappings'])->middleware('permission:hr.attendance.devices.view');
        Route::post('person-mappings', [AttendanceDeviceController::class, 'storeMapping'])->middleware('permission:hr.attendance.mappings.manage');
        Route::post('person-mappings/{mappingId}/approve', [AttendanceDeviceController::class, 'approveMapping'])->whereUuid('mappingId')->middleware('permission:hr.attendance.mappings.approve');
        Route::get('health', [AttendanceDeviceController::class, 'health'])->middleware('permission:hr.attendance.devices.view');
        Route::get('raw-events', [AttendanceDeviceController::class, 'rawEvents'])->middleware('permission:hr.attendance.devices.view');
        Route::get('quarantine', [AttendanceDeviceController::class, 'quarantine'])->middleware('permission:hr.attendance.devices.view');
        Route::get('quarantine/{itemId}/mapping-options', [AttendanceDeviceController::class, 'quarantineMappingOptions'])->whereUuid('itemId')->middleware('permission:hr.attendance.quarantine.resolve');
        Route::post('quarantine/{itemId}/resolve', [AttendanceDeviceController::class, 'resolveQuarantine'])->whereUuid('itemId')->middleware('permission:hr.attendance.quarantine.resolve');
        Route::get('access-commands', [AttendanceDeviceController::class, 'accessCommands'])->middleware('permission:hr.attendance.access.request');
        Route::post('access-commands', [AttendanceDeviceController::class, 'requestAccess'])->middleware('permission:hr.attendance.access.request');
        Route::post('access-commands/{commandId}/approve', [AttendanceDeviceController::class, 'approveAccess'])->whereUuid('commandId')->middleware('permission:hr.attendance.access.approve');
        Route::get('access-groups', [HikvisionManagementController::class, 'groups'])->middleware('permission:hr.attendance.access.request');
        Route::post('access-groups', [HikvisionManagementController::class, 'storeGroup'])->middleware('permission:hr.attendance.access.approve');
        Route::post('access-commands/{id}/retry', [HikvisionManagementController::class, 'retryCommand'])->whereUuid('id')->middleware('permission:hr.attendance.access.approve');
        Route::get('devices/{id}/diagnostics', [HikvisionManagementController::class, 'diagnostics'])->whereUuid('id')->middleware('permission:hr.attendance.devices.manage');
        Route::put('devices/{id}/time-configuration', [HikvisionManagementController::class, 'updateTime'])->whereUuid('id')->middleware('permission:hr.attendance.devices.manage');
        Route::put('devices/{id}/safe-settings', [HikvisionManagementController::class, 'updateSettings'])->whereUuid('id')->middleware('permission:hr.attendance.devices.manage');
        Route::post('devices/{id}/rotate-credentials', [HikvisionManagementController::class, 'rotateCredentials'])->whereUuid('id')->middleware('permission:hr.attendance.devices.manage');
        Route::get('device-alerts', [HikvisionManagementController::class, 'alerts'])->middleware('permission:hr.attendance.devices.view');
        Route::post('device-alerts/{id}/resolve', [HikvisionManagementController::class, 'resolveAlert'])->whereUuid('id')->middleware('permission:hr.attendance.devices.manage');
        Route::get('maintenance-commands', [HikvisionManagementController::class, 'maintenanceCommands'])->middleware('permission:hr.attendance.maintenance.execute');
        Route::post('devices/{id}/reboot-requests', [HikvisionManagementController::class, 'requestReboot'])->whereUuid('id')->middleware('permission:hr.attendance.maintenance.execute');
        Route::post('maintenance-commands/{id}/approve', [HikvisionManagementController::class, 'approveReboot'])->whereUuid('id')->middleware('permission:hr.attendance.maintenance.approve');
        Route::get('results', [AttendanceResultController::class, 'index'])->middleware('permission:hr.attendance.results.view');
        Route::get('reports/summary', [AttendanceResultController::class, 'report'])->middleware('permission:hr.attendance.results.view');
        Route::get('reports/department-options', [AttendanceResultController::class, 'departmentOptions'])->middleware('permission:hr.attendance.results.view');
        Route::post('results/calculate', [AttendanceResultController::class, 'calculate'])->middleware('permission:hr.attendance.results.calculate');
        Route::get('calendars', [AttendanceResultController::class, 'calendars'])->middleware('permission:hr.attendance.config.manage|hr.attendance.config.approve');
        Route::get('calendars/{calendarId}/days', [AttendanceResultController::class, 'calendarDays'])->whereUuid('calendarId')->middleware('permission:hr.attendance.config.manage|hr.attendance.config.approve');
        Route::post('calendars', [AttendanceResultController::class, 'storeCalendar'])->middleware('permission:hr.attendance.config.manage');
        Route::put('calendars/{calendarId}', [AttendanceResultController::class, 'updateCalendar'])->whereUuid('calendarId')->middleware('permission:hr.attendance.config.manage');
        Route::post('calendars/{calendarId}/days', [AttendanceResultController::class, 'storeCalendarDay'])->whereUuid('calendarId')->middleware('permission:hr.attendance.config.manage');
        Route::put('calendars/{calendarId}/days/{dayId}', [AttendanceResultController::class, 'updateCalendarDay'])->whereUuid(['calendarId', 'dayId'])->middleware('permission:hr.attendance.config.manage');
        Route::get('shifts', [AttendanceResultController::class, 'shifts'])->middleware('permission:hr.attendance.config.manage|hr.attendance.config.approve');
        Route::post('shifts', [AttendanceResultController::class, 'storeShift'])->middleware('permission:hr.attendance.config.manage');
        Route::put('shifts/{shiftId}', [AttendanceResultController::class, 'updateShift'])->whereUuid('shiftId')->middleware('permission:hr.attendance.config.manage');
        Route::get('policies', [AttendanceResultController::class, 'policies'])->middleware('permission:hr.attendance.config.manage|hr.attendance.config.approve');
        Route::post('policies', [AttendanceResultController::class, 'storePolicy'])->middleware('permission:hr.attendance.config.manage');
        Route::put('policies/{policyId}', [AttendanceResultController::class, 'updatePolicy'])->whereUuid('policyId')->middleware('permission:hr.attendance.config.manage');
        Route::post('policies/{policyId}/approve', [AttendanceResultController::class, 'approvePolicy'])->whereUuid('policyId')->middleware('permission:hr.attendance.config.approve');
        Route::get('rosters', [AttendanceResultController::class, 'rosters'])->middleware('permission:hr.attendance.results.view');
        Route::post('rosters', [AttendanceResultController::class, 'storeRoster'])->middleware('permission:hr.attendance.config.manage');
        Route::put('rosters/{rosterId}', [AttendanceResultController::class, 'updateRoster'])->whereUuid('rosterId')->middleware('permission:hr.attendance.config.manage');
        Route::post('rosters/bulk', [AttendanceResultController::class, 'storeRosterBulk'])->middleware('permission:hr.attendance.config.manage');
        Route::post('rosters/{rosterId}/approve', [AttendanceResultController::class, 'approveRoster'])->whereUuid('rosterId')->middleware('permission:hr.attendance.config.approve');
        Route::get('corrections', [AttendanceResultController::class, 'corrections'])->middleware('permission:hr.attendance.results.view');
        Route::get('correction-options', [AttendanceResultController::class, 'correctionOptions'])->middleware('permission:hr.attendance.corrections.request');
        Route::post('corrections', [AttendanceResultController::class, 'requestCorrection'])->middleware('permission:hr.attendance.corrections.request');
        Route::post('corrections/{correctionId}/approve', [AttendanceResultController::class, 'approveCorrection'])->whereUuid('correctionId')->middleware('permission:hr.attendance.corrections.approve');
        Route::post('corrections/{correctionId}/reject', [AttendanceResultController::class, 'rejectCorrection'])->whereUuid('correctionId')->middleware('permission:hr.attendance.corrections.approve');
        Route::get('exceptions', [AttendanceResultController::class, 'exceptions'])->middleware('permission:hr.attendance.results.view');
        Route::post('exceptions/{exceptionId}/resolve', [AttendanceResultController::class, 'resolveException'])->whereUuid('exceptionId')->middleware('permission:hr.attendance.exceptions.resolve');
        Route::get('periods', [AttendanceResultController::class, 'periods'])->middleware('permission:hr.attendance.periods.manage|hr.attendance.periods.reopen');
        Route::post('periods', [AttendanceResultController::class, 'storePeriod'])->middleware('permission:hr.attendance.periods.manage');
        Route::post('periods/{periodId}/transition', [AttendanceResultController::class, 'transitionPeriod'])->whereUuid('periodId')->middleware('permission:hr.attendance.periods.manage|hr.attendance.periods.reopen');
    });
    Route::prefix('hr/workforce')->middleware('business.module:hr')->group(function () {
        Route::get('staff-options', [WorkforceController::class, 'staffOptions'])->middleware('permission:hr.leave.view|hr.leave.request|hr.leave.config.manage|hr.leave.config.approve|hr.work-requests.view|hr.work-requests.request|hr.work-requests.config.manage|hr.work-requests.config.approve|hr.timesheets.view|hr.timesheets.manage|hr.payroll-inputs.view');
        Route::get('leave-policy-options', [WorkforceController::class, 'leavePolicyOptions'])->middleware('permission:hr.leave.view|hr.leave.request|hr.leave.config.manage|hr.leave.config.approve');
        Route::get('leave-assignment-policy-options', [WorkforceController::class, 'leaveAssignmentPolicyOptions'])->middleware('permission:hr.leave.config.manage|hr.leave.config.approve');
        Route::get('leave-type-options', [WorkforceController::class, 'leaveTypeOptions'])->middleware('permission:hr.leave.config.manage|hr.leave.config.approve|hr.work-requests.config.manage|hr.work-requests.config.approve');
        Route::get('work-request-policy-options', [WorkforceController::class, 'workRequestPolicyOptions'])->middleware('permission:hr.work-requests.view|hr.work-requests.request|hr.work-requests.config.manage|hr.work-requests.config.approve');
        Route::get('leave/requests', [WorkforceController::class, 'leaveRequests'])->middleware('permission:hr.leave.view');
        Route::get('leave/balances', [WorkforceController::class, 'leaveBalances'])->middleware('permission:hr.leave.view');
        Route::get('leave/team-calendar', [WorkforceController::class, 'teamCalendar'])->middleware('permission:hr.leave.view');
        Route::post('leave/requests', [WorkforceController::class, 'submitLeave'])->middleware('permission:hr.leave.request');
        Route::post('leave/requests/{id}/decide', [WorkforceController::class, 'decideLeave'])->whereUuid('id')->middleware('permission:hr.leave.approve');
        Route::post('leave/requests/{id}/cancel', [WorkforceController::class, 'cancelLeave'])->whereUuid('id')->middleware('permission:hr.leave.request');
        Route::post('leave/requests/{id}/confirm-return', [WorkforceController::class, 'confirmLeaveReturn'])->whereUuid('id')->middleware('permission:hr.leave.request');
        Route::post('leave/requests/{id}/extend', [WorkforceController::class, 'extendLeave'])->whereUuid('id')->middleware('permission:hr.leave.request');
        Route::post('leave/requests/{id}/recall', [WorkforceController::class, 'recallLeave'])->whereUuid('id')->middleware('permission:hr.leave.approve');
        Route::post('leave/balance-accounts/{accountId}/entries', [WorkforceController::class, 'postBalance'])->whereUuid('accountId')->middleware('permission:hr.leave.balances.post');
        Route::get('leave/types', [WorkforceController::class, 'leaveTypes'])->middleware('permission:hr.leave.config.manage|hr.leave.config.approve');
        Route::post('leave/types', [WorkforceController::class, 'storeLeaveType'])->middleware('permission:hr.leave.config.manage');
        Route::get('leave/policies', [WorkforceController::class, 'leavePolicies'])->middleware('permission:hr.leave.config.manage|hr.leave.config.approve');
        Route::post('leave/policies', [WorkforceController::class, 'storeLeavePolicy'])->middleware('permission:hr.leave.config.manage');
        Route::post('leave/policies/{id}/approve', [WorkforceController::class, 'approveLeavePolicy'])->whereUuid('id')->middleware('permission:hr.leave.config.approve');
        Route::get('leave/policy-assignments', [WorkforceController::class, 'leavePolicyAssignments'])->middleware('permission:hr.leave.view');
        Route::post('leave/policy-assignments', [WorkforceController::class, 'assignLeavePolicy'])->middleware('permission:hr.leave.config.manage');
        Route::post('leave/policy-assignments/{id}/approve', [WorkforceController::class, 'approveLeaveAssignment'])->whereUuid('id')->middleware('permission:hr.leave.config.approve');
        Route::get('work-requests', [WorkforceController::class, 'workRequests'])->middleware('permission:hr.work-requests.view');
        Route::post('work-requests', [WorkforceController::class, 'submitWork'])->middleware('permission:hr.work-requests.request');
        Route::post('work-requests/{id}/decide', [WorkforceController::class, 'decideWork'])->whereUuid('id')->middleware('permission:hr.work-requests.approve');
        Route::get('work-request-policies', [WorkforceController::class, 'workRequestPolicies'])->middleware('permission:hr.work-requests.config.manage|hr.work-requests.config.approve');
        Route::post('work-request-policies', [WorkforceController::class, 'storeWorkPolicy'])->middleware('permission:hr.work-requests.config.manage');
        Route::post('work-request-policies/{id}/approve', [WorkforceController::class, 'approveWorkPolicy'])->whereUuid('id')->middleware('permission:hr.work-requests.config.approve');
        Route::get('timesheets', [WorkforceController::class, 'timesheets'])->middleware('permission:hr.timesheets.view');
        Route::post('timesheets', [WorkforceController::class, 'saveTimesheet'])->middleware('permission:hr.timesheets.manage');
        Route::post('timesheets/{id}/transition', [WorkforceController::class, 'transitionTimesheet'])->whereUuid('id')->middleware('permission:hr.timesheets.view');
        Route::get('payroll-inputs', [WorkforceController::class, 'payrollInputs'])->middleware('permission:hr.payroll-inputs.view');
        Route::get('payroll-inputs/reconciliation', [WorkforceController::class, 'payrollInputReconciliation'])->middleware('permission:hr.payroll-inputs.view');
        Route::post('payroll-inputs/submit', [WorkforceController::class, 'submitPayrollInputs'])->middleware('permission:hr.payroll-inputs.manage');
    });
    Route::prefix('hr/payroll')->middleware(['ensure.internal', 'business.module:hr'])->group(function () {
        Route::get('epf-etf-policies', [PayrollStatutoryController::class, 'epfEtfPolicies'])->middleware('permission:hr.payroll.statutory.view');
        Route::post('epf-etf-policies', [PayrollStatutoryController::class, 'storeEpfEtfPolicy'])->middleware('permission:hr.payroll.statutory.manage');
        Route::post('epf-etf-policies/{policy}/approve', [PayrollStatutoryController::class, 'approveEpfEtfPolicy'])->whereUuid('policy')->middleware('permission:hr.payroll.statutory.approve');
        Route::post('epf-etf-policies/preview', [PayrollStatutoryController::class, 'previewEpfEtfContribution'])->middleware('permission:hr.payroll.statutory.view');
        Route::get('gratuity-policies', [PayrollStatutoryController::class, 'gratuityPolicies'])->middleware('permission:hr.payroll.statutory.view');
        Route::post('gratuity-policies', [PayrollStatutoryController::class, 'storeGratuityPolicy'])->middleware('permission:hr.payroll.statutory.manage');
        Route::post('gratuity-policies/{policy}/approve', [PayrollStatutoryController::class, 'approveGratuityPolicy'])->whereUuid('policy')->middleware('permission:hr.payroll.statutory.approve');
        Route::post('gratuity-policies/preview', [PayrollStatutoryController::class, 'previewGratuityEntitlement'])->middleware('permission:hr.payroll.statutory.view');
    });
    Route::prefix('hr/ess')->middleware('business.module:hr')->group(function () {
        Route::get('my-requests', [EssController::class, 'myRequests'])->middleware('permission:hr.ess.use');
        Route::get('my-requests/{id}', [EssController::class, 'requestHistory'])->whereUuid('id')->middleware('permission:hr.ess.use');
        Route::get('approval-inbox', [EssController::class, 'inbox'])->middleware('permission:hr.mss.approve|hr.leave.approve|hr.work-requests.approve|hr.timesheets.approve|hr.attendance.corrections.approve');
        Route::post('approval-inbox/{id}/claim', [EssController::class, 'claimInboxRequest'])->whereUuid('id')->middleware('permission:staff.view-all');
        Route::get('delegations', [EssController::class, 'delegations'])->middleware('permission:hr.mss.approve|hr.mss.delegate|hr.mss.delegations.approve');
        Route::get('delegate-options', [EssController::class, 'delegationOptions'])->middleware('permission:hr.mss.delegate');
        Route::post('delegations', [EssController::class, 'delegate'])->middleware('permission:hr.mss.delegate');
        Route::post('delegations/{id}/approve', [EssController::class, 'approveDelegation'])->whereUuid('id')->middleware('permission:hr.mss.delegations.approve');
    });
    Route::prefix('hr/recruitment')->middleware('business.module:hr')->group(function () {
        Route::get('requisitions', [RecruitmentController::class, 'requisitions'])->middleware('permission:hr.recruitment.view');
        Route::get('position-options', [RecruitmentController::class, 'positionOptions'])->middleware('permission:hr.recruitment.manage');
        Route::post('requisitions', [RecruitmentController::class, 'storeRequisition'])->middleware('permission:hr.recruitment.manage');
        Route::post('requisitions/{id}/approve', [RecruitmentController::class, 'approveRequisition'])->whereUuid('id')->middleware('permission:hr.recruitment.approve');
        Route::get('candidates', [RecruitmentController::class, 'candidates'])->middleware('permission:hr.recruitment.view');
        Route::post('candidates', [RecruitmentController::class, 'storeCandidate'])->middleware('permission:hr.recruitment.manage');
        Route::get('applications', [RecruitmentController::class, 'applications'])->middleware('permission:hr.recruitment.view');
        Route::post('applications', [RecruitmentController::class, 'apply'])->middleware('permission:hr.recruitment.manage');
        Route::post('applications/{id}/transition', [RecruitmentController::class, 'transition'])->whereUuid('id')->middleware('permission:hr.recruitment.manage');
        Route::get('applications/{id}/interviews', [RecruitmentController::class, 'interviews'])->whereUuid('id')->middleware('permission:hr.recruitment.view');
        Route::get('interview-panel-options', [RecruitmentController::class, 'interviewPanelOptions'])->middleware('permission:hr.recruitment.manage');
        Route::post('applications/{id}/interviews', [RecruitmentController::class, 'storeInterview'])->whereUuid('id')->middleware('permission:hr.recruitment.manage');
        Route::post('applications/{id}/offers', [RecruitmentController::class, 'storeOffer'])->whereUuid('id')->middleware('permission:hr.recruitment.manage');
        Route::post('offers/{offerId}/decide', [RecruitmentController::class, 'decideOffer'])->whereUuid('offerId')->middleware('permission:hr.recruitment.approve');
        Route::get('applications/{id}/conversion', [RecruitmentController::class, 'conversion'])->whereUuid('id')->middleware('permission:hr.recruitment.convert');
        Route::get('interviews/mine', [RecruitmentController::class, 'myInterviews'])->middleware('permission:hr.ess.use');
        Route::post('interviews/{interviewId}/action', [RecruitmentController::class, 'interviewAction'])->whereUuid('interviewId')->middleware('permission:hr.recruitment.manage');
        Route::post('interviews/{interviewId}/feedback', [RecruitmentController::class, 'storeInterviewFeedback'])->whereUuid('interviewId')->middleware('permission:hr.ess.use');
        Route::get('interviews/{interviewId}/feedback', [RecruitmentController::class, 'interviewFeedback'])->whereUuid('interviewId')->middleware('permission:hr.recruitment.approve');
        Route::get('analytics', [RecruitmentController::class, 'analytics'])->middleware('permission:hr.recruitment.view');
    });
    Route::prefix('hr/lifecycle')->middleware('business.module:hr')->group(function () {
        Route::get('cases', [LifecycleController::class, 'cases'])->middleware('permission:hr.lifecycle.view');
        Route::get('templates', [LifecycleController::class, 'templates'])->middleware('permission:hr.lifecycle.manage|hr.lifecycle.approve');
        Route::get('template-options', [LifecycleController::class, 'templateOptions'])->middleware('permission:hr.lifecycle.manage');
        Route::get('case-subject-options', [LifecycleController::class, 'caseSubjectOptions'])->middleware('permission:hr.lifecycle.manage');
        Route::post('templates', [LifecycleController::class, 'storeTemplate'])->middleware('permission:hr.lifecycle.manage');
        Route::post('templates/{id}/approve', [LifecycleController::class, 'approveTemplate'])->whereUuid('id')->middleware('permission:hr.lifecycle.approve');
        Route::post('cases', [LifecycleController::class, 'openCase'])->middleware('permission:hr.lifecycle.manage');
        Route::post('tasks/{id}/complete', [LifecycleController::class, 'completeTask'])->whereUuid('id')->middleware('permission:hr.lifecycle.manage');
        Route::post('probation', [LifecycleController::class, 'startProbation'])->middleware('permission:hr.lifecycle.manage');
        Route::get('probation', [LifecycleController::class, 'probationCases'])->middleware('permission:hr.lifecycle.approve');
        Route::post('probation/{id}/decide', [LifecycleController::class, 'decideProbation'])->whereUuid('id')->middleware('permission:hr.lifecycle.approve');
        Route::post('custody', [LifecycleController::class, 'assignCustody'])->middleware('permission:hr.lifecycle.manage');
        Route::post('staff/{staffId}/changes', [LifecycleController::class, 'requestChange'])->whereUuid('staffId')->middleware('permission:hr.lifecycle.change.request');
        Route::post('changes/{id}/approve', [LifecycleController::class, 'approveChange'])->whereUuid('id')->middleware('permission:hr.lifecycle.change.approve');
        Route::post('exits', [LifecycleController::class, 'openExit'])->middleware('permission:hr.lifecycle.exit.request');
        Route::post('exits/{id}/approve', [LifecycleController::class, 'approveExit'])->whereUuid('id')->middleware('permission:hr.lifecycle.exit.approve');
        Route::get('clearance', [LifecycleController::class, 'clearanceItems'])->middleware('permission:hr.lifecycle.clearance');
        Route::post('clearance/{id}/complete', [LifecycleController::class, 'completeClearance'])->whereUuid('id')->middleware('permission:hr.lifecycle.clearance');
        Route::post('exits/{id}/finalize', [LifecycleController::class, 'finalizeExit'])->whereUuid('id')->middleware('permission:hr.lifecycle.exit.finalize');
    });
    Route::prefix('hr/performance')->middleware('business.module:hr')->group(function () {
        Route::get('reviews', [PerformanceController::class, 'index'])->middleware('permission:hr.performance.view');
        Route::get('reviews/{id}', [PerformanceController::class, 'show'])->whereUuid('id')->middleware('permission:hr.performance.view');
        Route::get('reviews/{id}/sales-kpi-options', [PerformanceController::class, 'salesKpiOptions'])->whereUuid('id')->middleware('permission:hr.performance.view');
        Route::post('cycles', [PerformanceController::class, 'storeCycle'])->middleware('permission:hr.performance.configure');
        Route::post('cycles/{id}/approve', [PerformanceController::class, 'approveCycle'])->whereUuid('id')->middleware('permission:hr.performance.approve-config');
        Route::post('templates', [PerformanceController::class, 'storeTemplate'])->middleware('permission:hr.performance.configure');
        Route::post('templates/{id}/approve', [PerformanceController::class, 'approveTemplate'])->whereUuid('id')->middleware('permission:hr.performance.approve-config');
        Route::post('reviews', [PerformanceController::class, 'assign'])->middleware('permission:hr.performance.manage');
        Route::post('reviews/{id}/sales-kpi', [PerformanceController::class, 'linkSalesKpi'])->whereUuid('id')->middleware('permission:hr.performance.manage');
        Route::post('reviews/{id}/responses', [PerformanceController::class, 'respond'])->whereUuid('id')->middleware('permission:hr.performance.respond');
        Route::post('reviews/{id}/transition', [PerformanceController::class, 'transition'])->whereUuid('id')->middleware('permission:hr.performance.transition');
        Route::post('goals', [PerformanceController::class, 'storeGoal'])->middleware('permission:hr.performance.goals.manage');
        Route::post('achievements', [PerformanceController::class, 'storeAchievement'])->middleware('permission:hr.performance.achievements.submit');
        Route::post('achievements/{id}/decide', [PerformanceController::class, 'decideAchievement'])->whereUuid('id')->middleware('permission:hr.performance.achievements.verify');
    });
    Route::prefix('hr/learning')->middleware('business.module:hr')->group(function () {
        Route::get('courses', [LearningController::class, 'courses'])->middleware('permission:hr.learning.view');
        Route::post('courses', [LearningController::class, 'storeCourse'])->middleware('permission:hr.learning.manage');
        Route::post('sessions', [LearningController::class, 'storeSession'])->middleware('permission:hr.learning.manage');
        Route::get('requirements', [LearningController::class, 'requirements'])->middleware('permission:hr.learning.view');
        Route::post('requirements', [LearningController::class, 'storeRequirement'])->middleware('permission:hr.learning.manage');
        Route::get('compliance', [LearningController::class, 'compliance'])->middleware('permission:hr.learning.view');
        Route::post('enrollments', [LearningController::class, 'enroll'])->middleware('permission:hr.learning.nominate');
        Route::post('enrollments/{id}/approve', [LearningController::class, 'approve'])->whereUuid('id')->middleware('permission:hr.learning.approve');
        Route::post('enrollments/{id}/complete', [LearningController::class, 'complete'])->whereUuid('id')->middleware('permission:hr.learning.complete');
    });
    Route::prefix('hr/service-operations')->middleware('business.module:hr')->group(function () {
        Route::get('expense-claims', [ServiceOperationsController::class, 'claims'])->middleware('permission:hr.expenses.view');
        Route::get('expense-policy-options', [ServiceOperationsController::class, 'expensePolicyOptions'])->middleware('permission:hr.expenses.submit');
        Route::get('expense-policies', [ServiceOperationsController::class, 'expensePolicyVersions'])->middleware('permission:hr.expenses.policy.manage|hr.expenses.policy.approve');
        Route::post('expense-policies', [ServiceOperationsController::class, 'storePolicy'])->middleware('permission:hr.expenses.policy.manage');
        Route::post('expense-policies/{id}/approve', [ServiceOperationsController::class, 'approvePolicy'])->whereUuid('id')->middleware('permission:hr.expenses.policy.approve');
        Route::post('expense-claims', [ServiceOperationsController::class, 'submitClaim'])->middleware('permission:hr.expenses.submit');
        Route::post('expense-claims/{id}/decide', [ServiceOperationsController::class, 'decideClaim'])->whereUuid('id')->middleware('permission:hr.expenses.approve');
        Route::get('requests', [ServiceOperationsController::class, 'tickets'])->middleware('permission:hr.service-desk.view');
        Route::get('requests/assignee-options', [ServiceOperationsController::class, 'ticketAssigneeOptions'])->middleware('permission:hr.service-desk.manage');
        Route::post('requests', [ServiceOperationsController::class, 'openTicket'])->middleware('permission:hr.service-desk.submit');
        Route::post('requests/{id}/transition', [ServiceOperationsController::class, 'transitionTicket'])->whereUuid('id')->middleware('permission:hr.service-desk.manage');
    });
    Route::prefix('hr/assets')->middleware('business.module:hr')->group(function () {
        Route::get('types', [AssetOperationsController::class, 'types'])->middleware('permission:hr.assets.view');
        Route::get('type-options', [AssetOperationsController::class, 'typeOptions'])->middleware('permission:hr.assets.view|hr.assets.request');
        Route::get('items', [AssetOperationsController::class, 'items'])->middleware('permission:hr.assets.view');
        Route::get('custody', [AssetOperationsController::class, 'custody'])->middleware('permission:hr.assets.view');
        Route::get('requests', [AssetOperationsController::class, 'requests'])->middleware('permission:hr.assets.view');
        Route::get('phone-subscriptions', [AssetOperationsController::class, 'phoneSubscriptions'])->middleware('permission:hr.assets.view');
        Route::get('phone-usage', [AssetOperationsController::class, 'phoneUsage'])->middleware('permission:hr.assets.view');
        Route::get('phone-reference-options', [AssetOperationsController::class, 'phoneReferenceOptions'])->middleware('permission:hr.assets.phone.manage|hr.assets.approve');
        Route::post('types', [AssetOperationsController::class, 'storeType'])->middleware('permission:hr.assets.manage');
        Route::post('items', [AssetOperationsController::class, 'storeItem'])->middleware('permission:hr.assets.manage');
        Route::post('requests', [AssetOperationsController::class, 'requestAsset'])->middleware('permission:hr.assets.request');
        Route::post('requests/{id}/decide', [AssetOperationsController::class, 'decideRequest'])->whereUuid('id')->middleware('permission:hr.assets.approve');
        Route::post('requests/{id}/issue', [AssetOperationsController::class, 'issue'])->whereUuid('id')->middleware('permission:hr.assets.issue');
        Route::post('custody/{id}/acknowledge', [AssetOperationsController::class, 'acknowledge'])->whereUuid('id')->middleware('permission:hr.assets.request');
        Route::post('custody/{id}/return', [AssetOperationsController::class, 'returnCustody'])->whereUuid('id')->middleware('permission:hr.assets.return');
        Route::post('custody/{id}/exception-decision', [AssetOperationsController::class, 'decideReturnException'])->whereUuid('id')->middleware('permission:hr.assets.approve');
        Route::post('phone-subscriptions', [AssetOperationsController::class, 'storePhoneSubscription'])->middleware('permission:hr.assets.phone.manage');
        Route::post('phone-usage', [AssetOperationsController::class, 'storePhoneUsage'])->middleware('permission:hr.assets.phone.manage');
        Route::post('phone-usage/{id}/decide', [AssetOperationsController::class, 'decidePhoneUsage'])->whereUuid('id')->middleware('permission:hr.assets.phone.approve');
    });
    Route::prefix('hr/travel')->middleware('business.module:hr')->group(function () {
        Route::get('requests', [TravelController::class, 'index'])->middleware('permission:hr.travel.view');
        Route::get('requests/{id}/settlement-claim-options', [TravelController::class, 'settlementClaimOptions'])->whereUuid('id')->middleware('permission:hr.travel.settle');
        Route::post('requests', [TravelController::class, 'store'])->middleware('permission:hr.travel.request');
        Route::post('requests/{id}/decide', [TravelController::class, 'decide'])->whereUuid('id')->middleware('permission:hr.travel.approve');
        Route::post('requests/{id}/settle', [TravelController::class, 'settle'])->whereUuid('id')->middleware('permission:hr.travel.settle');
    });
    Route::prefix('hr/knowledge')->middleware('business.module:hr')->group(function () {
        Route::get('articles', [KnowledgeController::class, 'index'])->middleware('permission:hr.knowledge.view');
        Route::get('articles/{id}', [KnowledgeController::class, 'show'])->whereUuid('id')->middleware('permission:hr.knowledge.view');
        Route::post('articles', [KnowledgeController::class, 'store'])->middleware('permission:hr.knowledge.manage');
        Route::post('articles/{id}/publish', [KnowledgeController::class, 'publish'])->whereUuid('id')->middleware('permission:hr.knowledge.approve');
        Route::post('articles/{id}/retire', [KnowledgeController::class, 'retire'])->whereUuid('id')->middleware('permission:hr.knowledge.manage');
        Route::post('articles/{id}/acknowledge', [KnowledgeController::class, 'acknowledge'])->whereUuid('id')->middleware('permission:hr.knowledge.view');
    });
    Route::prefix('hr/talent')->middleware('business.module:hr')->group(function () {
        Route::get('development-plans', [TalentController::class, 'developmentPlans'])->middleware('permission:hr.development.view');
        Route::post('development-plans', [TalentController::class, 'storeDevelopmentPlan'])->middleware('permission:hr.development.view');
        Route::post('development-plans/{id}/transition', [TalentController::class, 'transitionDevelopmentPlan'])->whereUuid('id')->middleware('permission:hr.development.view');
        Route::post('reviews/{reviewId}/appeals', [TalentController::class, 'submitAppeal'])->whereUuid('reviewId')->middleware('permission:hr.performance.appeal.submit');
        Route::post('appeals/{id}/decide', [TalentController::class, 'decideAppeal'])->whereUuid('id')->middleware('permission:hr.performance.appeal.resolve');
        Route::post('feedback', [TalentController::class, 'giveFeedback'])->middleware('permission:hr.feedback.give');
        Route::put('profiles/{staffId}', [TalentController::class, 'upsertTalentProfile'])->whereUuid('staffId')->middleware('permission:hr.talent.confidential');
        Route::post('critical-roles', [TalentController::class, 'storeCriticalRole'])->middleware('permission:hr.succession.manage');
        Route::post('critical-roles/{roleId}/successors', [TalentController::class, 'nominateSuccessor'])->whereUuid('roleId')->middleware('permission:hr.succession.manage');
        Route::post('successors/{id}/decide', [TalentController::class, 'decideSuccessor'])->whereUuid('id')->middleware('permission:hr.succession.approve');
        Route::post('recommendations', [TalentController::class, 'recommend'])->middleware('permission:hr.talent.recommendations.manage');
        Route::post('recommendations/{id}/approve', [TalentController::class, 'approveRecommendation'])->whereUuid('id')->middleware('permission:hr.talent.recommendations.approve');
        Route::post('recommendations/{id}/convert-promotion', [TalentController::class, 'convertPromotion'])->whereUuid('id')->middleware('permission:hr.talent.recommendations.convert');
    });
    Route::prefix('hr/meals')->middleware('business.module:hr')->group(function () {
        Route::get('my-orders', [MealProgrammeController::class, 'myOrders'])->middleware('permission:hr.meals.view');
        Route::post('programs', [MealProgrammeController::class, 'storeProgram'])->middleware('permission:hr.meals.configure');
        Route::post('programs/{id}/approve', [MealProgrammeController::class, 'approveProgram'])->whereUuid('id')->middleware('permission:hr.meals.approve-program');
        Route::post('vendors', [MealProgrammeController::class, 'storeVendor'])->middleware('permission:hr.meals.vendor.manage');
        Route::post('vendors/{id}/financial-decision', [MealProgrammeController::class, 'approveVendorFinancials'])->whereUuid('id')->middleware('permission:hr.meals.vendor.approve');
        Route::post('menus', [MealProgrammeController::class, 'storeMenu'])->middleware('permission:hr.meals.configure');
        Route::put('my-dietary-profile', [MealProgrammeController::class, 'saveDietaryProfile'])->middleware('permission:hr.meals.use');
        Route::post('preferences', [MealProgrammeController::class, 'savePreference'])->middleware('permission:hr.meals.use');
        Route::put('order-override', [MealProgrammeController::class, 'overrideOrder'])->middleware('permission:hr.meals.use');
        Route::post('programs/{id}/generate', [MealProgrammeController::class, 'generate'])->whereUuid('id')->middleware('permission:hr.meals.generate');
        Route::post('programs/{id}/consolidate', [MealProgrammeController::class, 'consolidate'])->whereUuid('id')->middleware('permission:hr.meals.generate');
        Route::post('vendor-orders/{id}/approve', [MealProgrammeController::class, 'approveVendorOrder'])->whereUuid('id')->middleware('permission:hr.meals.vendor.approve');
        Route::post('vendor-orders/{id}/delivery', [MealProgrammeController::class, 'recordDelivery'])->whereUuid('id')->middleware('permission:hr.meals.vendor.deliver');
        Route::post('vendor-orders/{id}/variances', [MealVarianceController::class, 'store'])->whereUuid('id')->middleware('permission:hr.meals.reconcile');
        Route::post('variance-cases/{id}/decide', [MealVarianceController::class, 'decide'])->whereUuid('id')->middleware('permission:hr.meals.vendor.approve');
        Route::post('vendor-orders/{id}/reconcile', [MealVarianceController::class, 'reconcile'])->whereUuid('id')->middleware('permission:hr.meals.reconcile');
    });
    Route::prefix('hr/integration-deliveries')->middleware('business.module:hr')->group(function () {
        Route::get('pending', [HrIntegrationDeliveryController::class, 'pending'])->middleware('permission:hr.integrations.deliver');
        Route::post('{id}/acknowledge', [HrIntegrationDeliveryController::class, 'acknowledge'])->whereUuid('id')->middleware('permission:hr.integrations.acknowledge');
    });
    Route::prefix('hr/relations')->middleware('business.module:hr')->group(function () {
        Route::get('cases', [RelationsCaseController::class, 'index'])->middleware('permission:hr.relations.case.view');
        Route::get('cases/{id}', [RelationsCaseController::class, 'show'])->whereUuid('id')->middleware('permission:hr.relations.case.view');
        Route::get('cases/{id}/staff-labels', [RelationsCaseController::class, 'staffLabels'])->whereUuid('id')->middleware('permission:hr.relations.case.view');
        Route::get('cases/{id}/hearing-options', [RelationsCaseController::class, 'hearingOptions'])->whereUuid('id')->middleware('permission:hr.relations.case.transition');
        Route::get('hearing-chair-candidates', [RelationsCaseController::class, 'hearingChairCandidates'])->middleware('permission:hr.relations.case.transition');
        Route::post('cases', [RelationsCaseController::class, 'store'])->middleware('permission:hr.relations.case.open');
        Route::post('cases/{id}/team', [RelationsCaseController::class, 'nominateTeam'])->whereUuid('id')->middleware('permission:hr.relations.team.manage');
        Route::post('case-team/{id}/decide', [RelationsCaseController::class, 'decideTeam'])->whereUuid('id')->middleware('permission:hr.relations.team.approve');
        Route::post('cases/{id}/events', [RelationsCaseController::class, 'addEvent'])->whereUuid('id')->middleware('permission:hr.relations.case.event');
        Route::post('cases/{id}/participants', [RelationsCaseController::class, 'addParticipant'])->whereUuid('id')->middleware('permission:hr.relations.case.event');
        Route::post('cases/{id}/hearings', [RelationsCaseController::class, 'scheduleHearing'])->whereUuid('id')->middleware('permission:hr.relations.case.transition');
        Route::post('hearings/{id}/complete', [RelationsCaseController::class, 'completeHearing'])->whereUuid('id')->middleware('permission:hr.relations.case.transition');
        Route::post('cases/{id}/conflicts', [RelationsCaseController::class, 'declareConflict'])->whereUuid('id')->middleware('permission:hr.relations.case.view');
        Route::post('conflicts/{id}/decide', [RelationsCaseController::class, 'decideConflict'])->whereUuid('id')->middleware('permission:hr.relations.team.approve');
        Route::post('cases/{id}/outcomes', [RelationsCaseController::class, 'storeOutcome'])->whereUuid('id')->middleware('permission:hr.relations.case.transition');
        Route::post('outcomes/{id}/approve', [RelationsCaseController::class, 'approveOutcome'])->whereUuid('id')->middleware('permission:hr.relations.outcome.approve');
        Route::post('cases/{id}/appeals', [RelationsCaseController::class, 'submitAppeal'])->whereUuid('id')->middleware('permission:hr.relations.appeal.submit');
        Route::post('appeals/{id}/decide', [RelationsCaseController::class, 'decideAppeal'])->whereUuid('id')->middleware('permission:hr.relations.appeal.decide');
        Route::post('cases/{id}/transition', [RelationsCaseController::class, 'transition'])->whereUuid('id')->middleware('permission:hr.relations.case.transition');
        Route::post('cases/{id}/legal-hold', [RelationsCaseController::class, 'legalHold'])->whereUuid('id')->middleware('permission:hr.relations.legal-hold');
    });
    Route::prefix('hr/safety')->middleware('business.module:hr')->group(function () {
        Route::get('location-options', [SafetyController::class, 'locationOptions'])->middleware('permission:hr.safety.report|hr.safety.manage');
        Route::get('fitness-employee-options', [SafetyController::class, 'ppeEmployeeOptions'])->middleware('permission:hr.safety.fitness-restricted');
        Route::get('register-employee-options', [SafetyController::class, 'ppeEmployeeOptions'])->middleware('permission:hr.safety.manage');
        Route::get('ppe-employee-options', [SafetyController::class, 'ppeEmployeeOptions'])->middleware('permission:hr.safety.manage');
        Route::get('ppe-custody-options', [SafetyController::class, 'ppeCustodyOptions'])->middleware('permission:hr.safety.manage');
        Route::get('incidents', [SafetyController::class, 'incidents'])->middleware('permission:hr.safety.view');
        Route::get('handler-candidates', [SafetyController::class, 'handlerCandidates'])->middleware('permission:hr.safety.manage');
        Route::get('registers', [SafetyController::class, 'registers'])->middleware('permission:hr.safety.manage');
        Route::get('incidents/{id}', [SafetyController::class, 'show'])->whereUuid('id')->middleware('permission:hr.safety.view');
        Route::get('incidents/{id}/staff-labels', [SafetyController::class, 'incidentStaffLabels'])->whereUuid('id')->middleware('permission:hr.safety.view');
        Route::post('incidents', [SafetyController::class, 'report'])->middleware('permission:hr.safety.report');
        Route::post('incidents/{id}/assign-investigator', [SafetyController::class, 'assignInvestigator'])->whereUuid('id')->middleware('permission:hr.safety.manage');
        Route::post('incidents/{id}/investigations', [SafetyController::class, 'storeInvestigation'])->whereUuid('id')->middleware('permission:hr.safety.investigate');
        Route::post('investigations/{id}/approve', [SafetyController::class, 'approveInvestigation'])->whereUuid('id')->middleware('permission:hr.safety.approve');
        Route::post('actions', [SafetyController::class, 'storeAction'])->middleware('permission:hr.safety.manage');
        Route::post('actions/{id}/complete', [SafetyController::class, 'completeAction'])->whereUuid('id')->middleware('permission:hr.safety.action');
        Route::post('actions/{id}/verify', [SafetyController::class, 'verifyAction'])->whereUuid('id')->middleware('permission:hr.safety.approve');
        Route::post('incidents/{id}/close', [SafetyController::class, 'closeIncident'])->whereUuid('id')->middleware('permission:hr.safety.approve');
        Route::post('fitness-restrictions', [SafetyController::class, 'storeRestriction'])->middleware('permission:hr.safety.fitness-restricted');
        Route::post('hazards', [SafetyController::class, 'storeHazard'])->middleware('permission:hr.safety.manage');
        Route::post('hazards/{id}/transition', [SafetyController::class, 'transitionHazard'])->whereUuid('id')->middleware('permission:hr.safety.manage');
        Route::post('ppe-issuances', [SafetyController::class, 'issuePpe'])->middleware('permission:hr.safety.manage');
        Route::post('inspections', [SafetyController::class, 'storeInspection'])->middleware('permission:hr.safety.manage');
        Route::post('inspections/{id}/complete', [SafetyController::class, 'completeInspection'])->whereUuid('id')->middleware('permission:hr.safety.investigate');
        Route::post('inspections/{id}/verify', [SafetyController::class, 'verifyInspection'])->whereUuid('id')->middleware('permission:hr.safety.approve');
        Route::post('incidents/{id}/external-notifications', [SafetyController::class, 'prepareExternalNotification'])->whereUuid('id')->middleware('permission:hr.safety.external.prepare');
        Route::post('external-notifications/{id}/approve', [SafetyController::class, 'approveExternalNotification'])->whereUuid('id')->middleware('permission:hr.safety.external.approve');
        Route::get('external-notification-queue', [SafetyController::class, 'externalNotificationQueue'])->middleware('permission:hr.safety.external.acknowledge');
        Route::post('external-notifications/{id}/claim', [SafetyController::class, 'claimExternalNotification'])->whereUuid('id')->middleware('permission:hr.safety.external.acknowledge');
        Route::post('external-notifications/{id}/acknowledge', [SafetyController::class, 'acknowledgeExternalNotification'])->whereUuid('id')->middleware('permission:hr.safety.external.acknowledge');
        Route::post('external-notifications/{id}/fail', [SafetyController::class, 'failExternalNotification'])->whereUuid('id')->middleware('permission:hr.safety.external.acknowledge');
    });
    Route::prefix('hr/engagement')->middleware('business.module:hr')->group(function () {
        Route::get('audience-options', [EngagementController::class, 'audienceOptions'])->middleware('permission:hr.engagement.manage|hr.surveys.manage');
        Route::get('announcements', [EngagementController::class, 'announcements'])->middleware('permission:hr.engagement.view');
        Route::post('announcements', [EngagementController::class, 'storeAnnouncement'])->middleware('permission:hr.engagement.manage');
        Route::post('announcements/{id}/approve', [EngagementController::class, 'approveAnnouncement'])->whereUuid('id')->middleware('permission:hr.engagement.approve');
        Route::post('announcements/{id}/reject', [EngagementController::class, 'rejectAnnouncement'])->whereUuid('id')->middleware('permission:hr.engagement.approve');
        Route::post('announcements/{id}/acknowledge', [EngagementController::class, 'acknowledgeAnnouncement'])->whereUuid('id')->middleware('permission:hr.engagement.view');
        Route::post('surveys', [EngagementController::class, 'storeSurvey'])->middleware('permission:hr.surveys.manage');
        Route::get('surveys', [EngagementController::class, 'surveys'])->middleware('permission:hr.surveys.respond');
        Route::post('surveys/{id}/approve', [EngagementController::class, 'approveSurvey'])->whereUuid('id')->middleware('permission:hr.surveys.approve');
        Route::post('surveys/{id}/reject', [EngagementController::class, 'rejectSurvey'])->whereUuid('id')->middleware('permission:hr.surveys.approve');
        Route::post('surveys/{id}/responses', [EngagementController::class, 'respondSurvey'])->whereUuid('id')->middleware('permission:hr.surveys.respond');
        Route::get('surveys/{id}/results', [EngagementController::class, 'surveyResults'])->whereUuid('id')->middleware('permission:hr.surveys.results');
        Route::post('recognition', [EngagementController::class, 'nominateRecognition'])->middleware('permission:hr.recognition.nominate');
        Route::get('recognition', [EngagementController::class, 'recognitionNominations'])->middleware('permission:hr.recognition.nominate');
        Route::get('recognition/nominee-options', [EngagementController::class, 'recognitionNominees'])->middleware('permission:hr.recognition.nominate');
        Route::post('recognition/{id}/decide', [EngagementController::class, 'decideRecognition'])->whereUuid('id')->middleware('permission:hr.recognition.approve');
        Route::post('wellness/programs', [EngagementController::class, 'storeWellnessProgram'])->middleware('permission:hr.wellness.manage');
        Route::get('wellness/programs', [EngagementController::class, 'wellnessPrograms'])->middleware('permission:hr.wellness.view');
        Route::get('wellness/referrals', [EngagementController::class, 'wellnessReferrals'])->middleware('permission:hr.wellness.view');
        Route::get('wellness/handler-options', [EngagementController::class, 'wellnessHandlerOptions'])->middleware('permission:hr.wellness.case.manage');
        Route::get('wellness/referrals/{id}/followup-options', [EngagementController::class, 'wellnessFollowupOptions'])->whereUuid('id')->middleware('permission:hr.wellness.case.manage');
        Route::get('wellness/referrals/{id}', [EngagementController::class, 'wellnessReferral'])->whereUuid('id')->middleware('permission:hr.wellness.view');
        Route::post('wellness/referrals', [EngagementController::class, 'requestWellnessReferral'])->middleware('permission:hr.wellness.request');
        Route::post('wellness/referrals/{id}/consent', [EngagementController::class, 'consentWellnessReferral'])->whereUuid('id')->middleware('permission:hr.wellness.request');
        Route::post('wellness/referrals/{id}/manage', [EngagementController::class, 'manageWellnessReferral'])->whereUuid('id')->middleware('permission:hr.wellness.case.manage');
        Route::post('wellness/referrals/{id}/followups', [EngagementController::class, 'scheduleWellnessFollowup'])->whereUuid('id')->middleware('permission:hr.wellness.case.manage');
        Route::post('wellness/followups/{id}/complete', [EngagementController::class, 'completeWellnessFollowup'])->whereUuid('id')->middleware('permission:hr.wellness.case.manage');
    });
    Route::prefix('hr/analytics')->middleware('business.module:hr')->group(function () {
        Route::get('definitions', [HrAnalyticsController::class, 'definitions'])->middleware('permission:hr.analytics.view');
        Route::post('definitions', [HrAnalyticsController::class, 'storeDefinition'])->middleware('permission:hr.analytics.configure');
        Route::post('definitions/{id}/approve', [HrAnalyticsController::class, 'approveDefinition'])->whereUuid('id')->middleware('permission:hr.analytics.approve');
        Route::post('definitions/{id}/reject', [HrAnalyticsController::class, 'rejectDefinition'])->whereUuid('id')->middleware('permission:hr.analytics.approve');
        Route::post('definitions/{id}/snapshots', [HrAnalyticsController::class, 'generate'])->whereUuid('id')->middleware('permission:hr.analytics.generate');
        Route::get('snapshots', [HrAnalyticsController::class, 'snapshotIndex'])->middleware('permission:hr.analytics.view');
        Route::get('workforce-plans', [WorkforcePlanningController::class, 'index'])->middleware('permission:hr.workforce-planning.view');
        Route::get('workforce-planning/references', [WorkforcePlanningController::class, 'references'])->middleware('permission:hr.workforce-planning.manage');
        Route::get('workforce-planning/reference-options', [WorkforcePlanningController::class, 'referenceOptions'])->middleware('permission:hr.workforce-planning.manage');
        Route::get('workforce-plans/{id}', [WorkforcePlanningController::class, 'show'])->whereUuid('id')->middleware('permission:hr.workforce-planning.view');
        Route::post('workforce-plans', [WorkforcePlanningController::class, 'store'])->middleware('permission:hr.workforce-planning.manage');
        Route::post('workforce-plans/{id}/submit', [WorkforcePlanningController::class, 'submit'])->whereUuid('id')->middleware('permission:hr.workforce-planning.manage');
        Route::post('workforce-plans/{id}/decide', [WorkforcePlanningController::class, 'decide'])->whereUuid('id')->middleware('permission:hr.workforce-planning.approve');
        Route::post('workforce-plans/{id}/snapshots', [WorkforcePlanningController::class, 'snapshot'])->whereUuid('id')->middleware('permission:hr.workforce-planning.generate');
        Route::get('report-views', [HrReportingController::class, 'views'])->middleware('permission:hr.reporting.view');
        Route::get('report-view-options', [HrReportingController::class, 'viewOptions'])->middleware('permission:hr.reporting.view|hr.reporting.manage');
        Route::post('report-views', [HrReportingController::class, 'storeView'])->middleware('permission:hr.reporting.view');
        Route::get('report-recipient-options', [HrReportingController::class, 'recipientOptions'])->middleware('permission:hr.reporting.manage');
        Route::post('report-views/{id}/exports', [HrReportingController::class, 'requestExport'])->whereUuid('id')->middleware('permission:hr.reporting.export');
        Route::get('report-schedules', [HrReportingController::class, 'schedules'])->middleware('permission:hr.reporting.view');
        Route::post('report-schedules', [HrReportingController::class, 'storeSchedule'])->middleware('permission:hr.reporting.manage');
        Route::post('report-schedules/{id}/decide', [HrReportingController::class, 'decideSchedule'])->whereUuid('id')->middleware('permission:hr.reporting.approve');
        Route::get('report-runs', [HrReportingController::class, 'runs'])->middleware('permission:hr.reporting.view');
        Route::get('report-runs/{id}/download', [HrReportingController::class, 'download'])->whereUuid('id')->middleware('permission:hr.reporting.export');
        Route::get('data-quality', [HrReportingController::class, 'dataQuality'])->middleware('permission:hr.data-quality.view');
        Route::post('data-quality/snapshots', [HrReportingController::class, 'snapshotQuality'])->middleware('permission:hr.data-quality.generate');
    });
    Route::prefix('hr/notifications')->middleware('business.module:hr')->group(function () {
        Route::get('templates', [HrNotificationController::class, 'templates'])->middleware('permission:hr.notifications.manage');
        Route::post('templates', [HrNotificationController::class, 'storeTemplate'])->middleware('permission:hr.notifications.manage');
        Route::post('templates/{id}/approve', [HrNotificationController::class, 'approveTemplate'])->whereUuid('id')->middleware('permission:hr.notifications.approve');
        Route::post('templates/{id}/reject', [HrNotificationController::class, 'rejectTemplate'])->whereUuid('id')->middleware('permission:hr.notifications.approve');
        Route::get('preferences', [HrNotificationController::class, 'preferences'])->middleware('permission:hr.notifications.preferences');
        Route::post('preferences', [HrNotificationController::class, 'savePreference'])->middleware('permission:hr.notifications.preferences');
        Route::get('outbox', [HrNotificationController::class, 'outbox'])->middleware('permission:hr.notifications.manage');
        Route::get('delivery-queue', [HrNotificationController::class, 'deliveryQueue'])->middleware('permission:hr.notifications.adapter.read');
        Route::get('receipt-queue', [HrNotificationController::class, 'receiptQueue'])->middleware('permission:hr.notifications.adapter.read');
        Route::post('outbox/{id}/claim', [HrNotificationController::class, 'claimDelivery'])->whereUuid('id')->middleware('permission:hr.notifications.adapter.read');
        Route::post('outbox/{id}/acknowledge', [HrNotificationController::class, 'acknowledge'])->whereUuid('id')->middleware('permission:hr.notifications.adapter.acknowledge');
        Route::post('outbox/{id}/receipt', [HrNotificationController::class, 'recordReceipt'])->whereUuid('id')->middleware('permission:hr.notifications.adapter.acknowledge');
    });
    Route::get('hr/governance/queues', [HrGovernanceController::class, 'queues'])->middleware(['business.module:hr', 'permission:hr.governance.view']);


    Route::get('documents/stats', [DocumentController::class, 'stats']);
    Route::get('documents/owner-options', [DocumentController::class, 'ownerOptions']);
    Route::get('documents', [DocumentController::class, 'index']);
    Route::get('documents/{document}', [DocumentController::class, 'show'])->whereUuid('document');
    Route::get('documents/{document}/download', [DocumentController::class, 'download'])->whereUuid('document');
    Route::post('documents', [DocumentController::class, 'store']);
    Route::post('documents/{document}/verify', [DocumentController::class, 'verify'])->whereUuid('document');
    Route::post('documents/{document}/reject', [DocumentController::class, 'reject'])->whereUuid('document');
    Route::put('documents/{document}/legal-hold', [DocumentController::class, 'setLegalHold'])->whereUuid('document');
    Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->whereUuid('document');

    Route::get('account-activities', [AccountActivityController::class, 'index']);
    Route::post('account-activities/customers/{customer}/restore', [AccountActivityController::class, 'restoreCustomer'])->whereUuid('customer');
    Route::post('account-activities/drivers/{driver}/restore', [AccountActivityController::class, 'restoreDriver'])->whereUuid('driver');

    Route::middleware(['permission:customers.view'])->group(function () {
        Route::get('customers/search', [CustomerController::class, 'search']);
        Route::get('customers/export', [CustomerController::class, 'exportCustomers'])->middleware('permission:customers.export');
        Route::get('customers/{customer}/possible-matches', [CustomerController::class, 'possibleMatches'])->whereUuid('customer');
        Route::get('customers/documents/stats', [CustomerController::class, 'getDocumentStats']);
        Route::get('customers/documents', [CustomerController::class, 'getDocuments']);
        Route::get('customers/documents/{document}', [CustomerController::class, 'showDocument'])->whereUuid('document');
        Route::get('customers/documents/{document}/download', [CustomerController::class, 'downloadDocument'])->whereUuid('document');
        Route::get('customers/{customer}/bookings', [CustomerController::class, 'getCustomerBookings'])->middleware('permission:customers.bookings')->whereUuid('customer');
        Route::get('customers/{customer}/inquiries', [CustomerController::class, 'getCustomerInquiries'])->whereUuid('customer');
        Route::get('customers/{customer}/timeline', [CustomerController::class, 'getCustomerTimeline'])->whereUuid('customer');
        Route::get('customers/{customer}/loyalty', [CustomerController::class, 'getCustomerLoyalty'])->middleware('permission:customers.loyalty')->whereUuid('customer');
        Route::get('customers/{customer}/documents', [CustomerController::class, 'getCustomerDocuments'])->middleware('permission:documents.view')->whereUuid('customer');
    });
    Route::post('customers/{customer}/possible-matches/{matchedCustomerId}/different-people', [CustomerController::class, 'markPossibleMatchAsDifferent'])
        ->middleware('permission:customers.edit')->whereUuid('customer')->whereUuid('matchedCustomerId');
    Route::post('customers/{customer}/possible-matches/{matchedCustomerId}/same-person', [CustomerController::class, 'mergePossibleMatch'])
        ->middleware('permission:customers.edit')->whereUuid('customer')->whereUuid('matchedCustomerId');
    Route::post('customers/documents', [CustomerController::class, 'storeDocument'])->middleware('permission:customers.create');
    Route::post('customers/documents/{document}/verify', [CustomerController::class, 'verifyDocument'])->middleware('permission:customers.edit')->whereUuid('document');
    Route::post('customers/documents/{document}/reject', [CustomerController::class, 'rejectDocument'])->middleware('permission:customers.edit')->whereUuid('document');
    Route::post('customers/{customer}/loyalty/points', [LoyaltyController::class, 'addPoints'])->middleware('permission:customers.loyalty')->whereUuid('customer');
    Route::post('customers/{customer}/loyalty/adjustments', [LoyaltyController::class, 'adjustPoints'])->middleware('permission:customers.loyalty')->whereUuid('customer');
    Route::post('customers/{customer}/send-portal-verification', [CustomerController::class, 'sendPortalVerification'])
        ->middleware(['permission:users.manage', 'throttle:5,1'])->whereUuid('customer');
    Route::post('customers/{customer}/activate-portal', [CustomerController::class, 'activateVerifiedPortal'])
        ->middleware('permission:users.manage')->whereUuid('customer');
    Route::get('customers/check-email', [CustomerController::class, 'checkEmail'])
        ->middleware('permission:customers.create|customers.edit');
    Route::get('customers/stats', [CustomerController::class, 'getCustomerAnalytics'])->middleware('permission:customers.analytics|customers.view');
    Route::get('customers/analytics', [CustomerController::class, 'getCustomerAnalytics'])->middleware('permission:customers.analytics|customers.view');
    Route::get('customers/analytics/growth', [CustomerController::class, 'getCustomerGrowth'])->middleware('permission:customers.analytics|customers.view');
    Route::get('customers/analytics/segments', [CustomerController::class, 'getCustomerSegments'])->middleware('permission:customers.analytics|customers.view');
    Route::get('customers/analytics/cohort', [CustomerController::class, 'getCustomerCohort'])->middleware('permission:customers.analytics|customers.view');
    Route::get('customers/analytics/top-customers', [CustomerController::class, 'getTopCustomers'])->middleware('permission:customers.analytics|customers.view');
    Route::get('customers/feedback/stats', [CustomerController::class, 'getFeedbackStats'])->middleware('permission:customers.feedback');
    Route::get('customers/feedback', [CustomerController::class, 'getAllCustomerFeedback'])->middleware('permission:customers.feedback');
    Route::post('customers/feedback', [CustomerController::class, 'submitCustomerFeedback'])->middleware('permission:customers.feedback');
    Route::post('customers/feedback/{feedbackId}/respond', [CustomerController::class, 'respondToFeedback'])->middleware('permission:customers.feedback');
    Route::get('customers/{customer}/feedback', [CustomerController::class, 'getCustomerFeedback'])->middleware('permission:customers.feedback')->whereUuid('customer');
    Route::post('customers/{customer}/feedback', [CustomerController::class, 'addCustomerFeedback'])->middleware('permission:customers.feedback')->whereUuid('customer');
    Route::get('customers/relationship-owner-options', [CustomerController::class, 'relationshipOwnerOptions'])
        ->middleware('permission:customers.edit');
    Route::put('customers/{customer}/relationship-owner', [CustomerController::class, 'assignRelationshipOwner'])
        ->middleware('permission:customers.edit')->whereUuid('customer');
    Route::apiResource('customers', CustomerController::class)->whereUuid('customer');
    Route::get('booking-customers', [CustomerController::class, 'bookingLookup'])
        ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');
    Route::get('booking-customers/search', [CustomerController::class, 'bookingLookup'])
        ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

    /*
    |--------------------------------------------------------------------------
    | Staff Management Routes
    |--------------------------------------------------------------------------
    */

    Route::get('staff/types', [StaffController::class, 'types'])
        ->middleware('permission:staff.view|staff.create');
    Route::get('staff/available-users', [StaffController::class, 'availableUsers'])
        ->middleware('permission:staff.create');
    Route::get('staff', [StaffController::class, 'index'])
        ->middleware('permission:staff.view');
    Route::get('staff/workload', StaffWorkloadController::class)
        ->middleware('permission:staff.view');
    Route::get('my-work/summary', MyWorkController::class)
        ->middleware('permission:bookings.view|bookings.view-assigned|bookings.view-rep-team|bookings.assign|bookings.assign-reps|bookings.update|inquiries.view|inquiries.edit|phone-calls.view|phone-calls.edit|customers.view|customers.edit|sales.crm.view|hr.mss.approve');
    Route::post('staff', [StaffController::class, 'store'])
        ->middleware('permission:staff.create');
    Route::get('staff/{staff}', [StaffController::class, 'show'])
        ->whereUuid('staff')
        ->middleware('permission:staff.view');
    Route::match(['put', 'patch'], 'staff/{staff}', [StaffController::class, 'update'])
        ->whereUuid('staff')
        ->middleware('permission:staff.edit');
    Route::delete('staff/{staff}', [StaffController::class, 'destroy'])
        ->whereUuid('staff')
        ->withTrashed()
        ->middleware('permission:staff.terminate');
    Route::post('staff/{staff}/terminate', [StaffController::class, 'destroy'])
        ->whereUuid('staff')
        ->withTrashed()
        ->middleware('permission:staff.terminate');

    /*
    |--------------------------------------------------------------------------
    | System Configuration Routes
    |--------------------------------------------------------------------------
    */

        Route::get('system/health', [SystemController::class, 'health'])->middleware('permission:system.view');
        Route::get('system/info', [SystemController::class, 'info'])->middleware('permission:system.view');
        Route::get('system/stats', [SystemController::class, 'stats'])->middleware('permission:system.view');
        Route::get('system/performance', [SystemController::class, 'performance'])->middleware('permission:system.view');
        Route::get('system/cache-clear-users', [SystemController::class, 'cacheClearUserOptions'])->middleware('permission:system.view');
        Route::post('system/clear-cache', [SystemController::class, 'clearCache'])->middleware('permission:system.view');
        Route::post('system/optimize-database', [SystemController::class, 'optimizeDatabase'])->middleware('permission:system.view');
        Route::apiResource('audit-logs', AuditLogController::class)->only(['index', 'show']);

        Route::apiResource('countries', CountryController::class);
        Route::get('countries/{country}/states', [StateController::class, 'index']);
        Route::apiResource('states', StateController::class);
        Route::apiResource('regions', RegionController::class);

        Route::apiResource('business-settings', BusinessSettingController::class);
        Route::apiResource('currencies', CurrencyController::class);
        Route::get('companies/stats', [CompanyController::class, 'stats']);
        Route::get('companies/options', [CompanyController::class, 'options']);
        Route::get('companies/{company}/option', [CompanyController::class, 'option'])->whereUuid('company');
        Route::apiResource('companies', CompanyController::class)->whereUuid('company');

        // Public CMS routes (no authentication required)
        Route::get('public/cms-contents/published', [CmsContentController::class, 'published'])->name('api.cms-contents.published');
        Route::get('public/{contentTypeSlug}/{contentSlug}', [CmsContentController::class, 'getBySlug'])->name('api.cms-contents.public');

        Route::get('business-settings/all/categorized', [BusinessSettingController::class, 'getAllCategorized']);
        Route::put('business-settings/category/{category}', [BusinessSettingController::class, 'updateCategory']);

        Route::post('website-settings/update-multiple', [WebsiteSettingController::class, 'updateMultiple']);
        Route::get('website-settings/homepage/settings', [WebsiteSettingController::class, 'homepage']);
        Route::get('website-settings/homepage/service-types', [WebsiteSettingController::class, 'homepageServiceTypes']);
        Route::get('website-settings/homepage/cms-options', [WebsiteSettingController::class, 'homepageCmsOptions']);
        // Trigger server-side cache clear (optimize:clear) - admin only
        Route::post('website-settings/optimize-clear', [WebsiteSettingController::class, 'optimizeClear']);

        // Category-specific settings routes
        Route::get('website-settings/category/{category}', [WebsiteSettingController::class, 'getCategory']);
        Route::put('website-settings/category/{category}', [WebsiteSettingController::class, 'updateCategory']);
        Route::get('website-settings/all/categorized', [WebsiteSettingController::class, 'getAllCategorized']);

        // Individual category endpoints for better organization
        Route::get('website-settings/general/settings', [WebsiteSettingController::class, 'general']);
        Route::get('website-settings/seo/settings', [WebsiteSettingController::class, 'seo']);
        Route::get('website-settings/social-media/settings', [WebsiteSettingController::class, 'socialMedia']);
        Route::get('website-settings/payment/settings', [WebsiteSettingController::class, 'payment']);
        Route::get('website-settings/security/settings', [WebsiteSettingController::class, 'security']);
        Route::get('website-settings/email/settings', [WebsiteSettingController::class, 'email']);
        Route::get('website-settings/booking/settings', [WebsiteSettingController::class, 'booking']);
        Route::get('website-settings/appearance/settings', [WebsiteSettingController::class, 'appearance']);
        Route::get('website-settings/{section}/{key}', [WebsiteSettingController::class, 'getByKey']);
        Route::put('website-settings/{section}/{key}', [WebsiteSettingController::class, 'updateByKey']);
        Route::apiResource('website-settings', WebsiteSettingController::class);
        Route::apiResource('vip-types', VipTypeController::class);
        Route::post('service-types/workflow-preview', [ServiceTypeController::class, 'previewWorkflow'])->middleware('pricing.context');
        Route::get('service-types/{serviceType}/vehicle-classes', [ServiceVehicleClassController::class, 'index'])
            ->middleware(['ensure.internal:staff', 'pricing.context']);
        Route::put('service-types/{serviceType}/vehicle-classes/{vehicleClass}', [ServiceVehicleClassController::class, 'update'])
            ->middleware(['ensure.internal:staff', 'pricing.context']);
        Route::get('service-types/{serviceType}/workflow-revisions', [ServiceTypeController::class, 'workflowRevisions'])->middleware(['pricing.context', 'permission:service-types.view|service-types.edit']);
        Route::post('service-types/{serviceType}/workflow-revisions/{revision}/review', [ServiceTypeController::class, 'reviewWorkflowRevision'])->middleware('pricing.context');
        Route::post('service-types/reorder', [ServiceTypeController::class, 'reorder'])->middleware('pricing.context');
        Route::post('service-types/{serviceType}/default', [ServiceTypeController::class, 'setDefault'])->middleware('pricing.context');
        Route::post('service-types/{serviceType}/toggle-visibility', [ServiceTypeController::class, 'toggleVisibility'])->middleware('pricing.context');
        Route::apiResource('service-types', ServiceTypeController::class)->middleware('pricing.context');
        Route::post('service-types/{serviceType}/clone', [ServiceTypeController::class, 'clone'])
            ->middleware('pricing.context');
        Route::apiResource('service-packages', ServicePackageController::class)
            ->middleware('pricing.context');

        // Service Form Configuration
        Route::get('service-types/{serviceType}/form-config', [ServiceFormConfigController::class, 'getFormConfig']);
        Route::put('service-types/{serviceType}/form-config', [ServiceFormConfigController::class, 'updateFormConfig']);

        // Airports Management
        Route::get('airports-active', [AirportController::class, 'getActive'])
            ->middleware('permission:airports.view');
        Route::get('airports', [AirportController::class, 'index'])
            ->middleware('permission:airports.view');
        Route::post('airports', [AirportController::class, 'store'])
            ->middleware('permission:airports.create');
        Route::get('airports/{id}', [AirportController::class, 'show'])
            ->middleware('permission:airports.view');
        Route::put('airports/{id}', [AirportController::class, 'update'])
            ->middleware('permission:airports.edit');
        Route::delete('airports/{id}', [AirportController::class, 'destroy'])
            ->middleware('permission:airports.delete');

        // Service Package Return Rules
        Route::get('service-packages/{servicePackage}/return-rules', [ServicePackageController::class, 'getReturnRules'])
            ->middleware('pricing.context');
        Route::post('service-packages/{servicePackage}/return-rules', [ServicePackageController::class, 'storeReturnRule'])
            ->middleware('pricing.context');
        Route::put('service-packages/{servicePackage}/return-rules/{returnRule}', [ServicePackageController::class, 'updateReturnRule'])
            ->middleware('pricing.context');
        Route::delete('service-packages/{servicePackage}/return-rules/{returnRule}', [ServicePackageController::class, 'destroyReturnRule'])
            ->middleware('pricing.context');

        // Inquiry service pages & dynamic forms
        Route::apiResource('inquiry-forms', InquiryFormController::class);
        Route::apiResource('inquiry-service-pages', InquiryServicePageController::class);
        // Manage sections for inquiry service pages (CRUD)
        Route::apiResource('inquiry-service-pages.sections', InquiryServicePageSectionController::class);
        Route::post('inquiry-service-pages/{inquiry_service_page}/sections/reorder', [InquiryServicePageSectionController::class, 'reorder']);

        // Service Configuration API routes for dynamic forms
        Route::get('services/configuration', [BookingController::class, 'getServiceConfiguration'])->name('api.services.configuration');
        Route::get('services/{serviceCode}/form-config', [BookingController::class, 'getServiceFormConfig']);
        Route::get('services/{serviceCode}/validation-rules', [BookingController::class, 'getServiceValidationRules']);

        Route::apiResource('driving-license-types', DrivingLicenseTypeController::class)->except(['index']);
        Route::apiResource('driving-licenses', DrivingLicenseController::class);

    Route::middleware(['permission:system.manage'])->group(function () {
        Route::post('system/manage-cache-clear', [SystemController::class, 'manageCacheClear']);
        Route::get('system/backups', [SystemBackupController::class, 'index']);
        Route::post('system/backups', [SystemBackupController::class, 'store']);
        Route::post('system/backups/queue', [SystemBackupController::class, 'queue']);
        Route::get('system/backups/{backup}', [SystemBackupController::class, 'show']);
        Route::get('system/backups/{backup}/download', [SystemBackupController::class, 'download']);
        Route::post('system/backups/{backup}/verify', [SystemBackupController::class, 'verify']);
        Route::post('system/backups/{backup}/restore', [SystemBackupController::class, 'restore']);
        Route::delete('system/backups/{backup}', [SystemBackupController::class, 'destroy']);
    });
    Route::get('system/background-tasks', [BackgroundTaskController::class, 'index']);
    Route::delete('system/background-tasks/{task}', [BackgroundTaskController::class, 'dismiss']);

    // CMS content management (protected by controller permissions)
    Route::get('pages/stats', [PageController::class, 'stats'])->middleware('permission:pages.view');
    Route::post('pages/bulk-update', [PageController::class, 'bulkUpdate'])->middleware('permission:pages.edit');
    Route::get('pages', [PageController::class, 'index'])->middleware('permission:pages.view');
    Route::post('pages', [PageController::class, 'store'])->middleware('permission:pages.create');
    Route::get('pages/{page}/preview', [PageController::class, 'preview'])->middleware('permission:pages.view');
    Route::get('pages/{page}', [PageController::class, 'show'])->middleware('permission:pages.view');
    Route::put('pages/{page}', [PageController::class, 'update'])->middleware('permission:pages.edit');
    Route::delete('pages/{page}', [PageController::class, 'destroy'])->middleware('permission:pages.delete');
    Route::apiResource('cms-content-types', CmsContentTypeController::class);
    Route::get('cms-contents/filter-users', [CmsContentController::class, 'filterUsers']);
    Route::get('cms-contents/search', [CmsContentController::class, 'search']);
    Route::put('cms-contents/{cms_content}/publish', [CmsContentController::class, 'publish']);
    Route::put('cms-contents/{cms_content}/unpublish', [CmsContentController::class, 'unpublish']);
    Route::apiResource('cms-contents', CmsContentController::class);

    // AI Content Generation Routes
    Route::prefix('ai-content')->group(function () {
        Route::post('content-types', [AIContentController::class, 'suggestContentTypes'])->name('api.ai-content.content-types');
        Route::post('ideas', [AIContentController::class, 'suggestIdeas'])->name('api.ai-content.ideas');
        Route::post('generate', [AIContentController::class, 'generateFromTitle'])->name('api.ai-content.generate');
        Route::post('generate-meta', [AIContentController::class, 'generateMeta'])->name('api.ai-content.generate-meta');
        Route::post('improve', [AIContentController::class, 'improveContent'])->name('api.ai-content.improve');
        Route::get('status', [AIContentController::class, 'status'])->name('api.ai-content.status');
    });

    /*
    |--------------------------------------------------------------------------
    | Vehicle Management Routes
    |--------------------------------------------------------------------------
    */

    Route::get('/vehicle-finance-providers', [VehicleFinanceProviderController::class, 'index'])
        ->middleware('permission:vehicle-leases.view');
    Route::get('/vehicle-finance-providers/lookup', [VehicleFinanceProviderController::class, 'lookup'])
        ->middleware('permission:vehicle-leases.view|vehicle-leases.create|vehicle-leases.edit');
    Route::post('/vehicle-finance-providers', [VehicleFinanceProviderController::class, 'store'])
        ->middleware('permission:vehicle-leases.manage');
    Route::put('/vehicle-finance-providers/{vehicleFinanceProvider}', [VehicleFinanceProviderController::class, 'update'])
        ->middleware('permission:vehicle-leases.manage');
    Route::delete('/vehicle-finance-providers/{vehicleFinanceProvider}', [VehicleFinanceProviderController::class, 'destroy'])
        ->middleware('permission:vehicle-leases.manage');

    Route::prefix('vehicle-leases')->group(function () {
        Route::get('/', [VehicleLeaseController::class, 'index'])
            ->middleware('permission:vehicle-leases.view');
        Route::get('/{vehicleLease}', [VehicleLeaseController::class, 'show'])
            ->middleware('permission:vehicle-leases.view');
        Route::put('/{vehicleLease}', [VehicleLeaseController::class, 'update'])
            ->middleware('permission:vehicle-leases.edit');
        Route::post('/{vehicleLease}/activate', [VehicleLeaseController::class, 'activate'])
            ->middleware('permission:vehicle-leases.manage');
        Route::post('/{vehicleLease}/payments', [VehicleLeaseController::class, 'recordPayment'])
            ->middleware('permission:vehicle-leases.payments');
        Route::post('/{vehicleLease}/payments/{payment}/reverse', [VehicleLeaseController::class, 'reversePayment'])
            ->middleware('permission:vehicle-leases.payments');
        Route::post('/{vehicleLease}/deposit-dispositions', [VehicleLeaseController::class, 'recordDepositDisposition'])
            ->middleware('permission:vehicle-leases.payments');
        Route::post('/{vehicleLease}/deposit-dispositions/{depositDisposition}/reverse', [VehicleLeaseController::class, 'reverseDepositDisposition'])
            ->middleware('permission:vehicle-leases.payments');
        Route::post('/{vehicleLease}/release', [VehicleLeaseController::class, 'release'])
            ->middleware('permission:vehicle-leases.release');
        Route::post('/{vehicleLease}/release-settlement', [VehicleLeaseController::class, 'settleRelease'])
            ->middleware('permission:vehicle-leases.payments');
        Route::post('/{vehicleLease}/close-finance', [VehicleLeaseController::class, 'closeFinance'])
            ->middleware('permission:vehicle-leases.manage');
        Route::post('/{vehicleLease}/transfer-ownership', [VehicleLeaseController::class, 'transferOwnership'])
            ->middleware('permission:vehicle-leases.manage');
        Route::post('/{vehicleLease}/renew', [VehicleLeaseController::class, 'renew'])
            ->middleware('permission:vehicle-leases.create');
    });
    Route::get('/vehicles/{vehicle}/leases', [VehicleLeaseController::class, 'vehicleHistory'])
        ->middleware('permission:vehicle-leases.view');
    Route::post('/vehicles/{vehicle}/leases', [VehicleLeaseController::class, 'store'])
        ->middleware('permission:vehicle-leases.create');

    Route::get('/vehicles/{vehicle}/dispositions', [VehicleDispositionController::class, 'index'])
        ->middleware('permission:vehicles.view');
    Route::get('/vehicle-dispositions', [VehicleDispositionController::class, 'all'])
        ->middleware('permission:vehicles.view|financial-settlements.view');
    Route::post('/vehicles/{vehicle}/dispositions', [VehicleDispositionController::class, 'store'])
        ->middleware('permission:vehicles.edit');
    Route::get('/vehicle-dispositions/{vehicleDisposition}/payment-evidence', [VehicleDispositionController::class, 'paymentEvidence'])
        ->middleware('permission:vehicles.view|financial-settlements.view');
    Route::post('/vehicle-dispositions/{vehicleDisposition}/payment-evidence', [VehicleDispositionController::class, 'attachPaymentEvidence'])
        ->middleware('permission:vehicles.edit|financial-settlements.manage');
    Route::post('/vehicle-dispositions/{vehicleDisposition}/settlements', [VehicleDispositionController::class, 'recordSettlement'])
        ->middleware('permission:vehicles.edit|financial-settlements.manage');
    Route::post('/vehicle-dispositions/{vehicleDisposition}/settlements/{settlement}/reverse', [VehicleDispositionController::class, 'reverseSettlement'])
        ->middleware('permission:vehicles.edit|financial-settlements.manage');

    Route::get('fleet-tracking/units', [FleetTrackingController::class, 'units'])
        ->middleware('permission:vehicles.view|vehicles.create|vehicles.edit');
    Route::get('fleet-tracking/settings', [FleetTrackingController::class, 'settings'])->middleware(['ensure.internal:staff', 'permission:vehicles.edit']);
    Route::get('fleet-tracking/catalog', [FleetTrackingController::class, 'catalog'])->middleware(['ensure.internal:staff', 'permission:vehicles.edit']);
    Route::post('fleet-tracking/catalog', [FleetTrackingController::class, 'catalog'])->middleware(['ensure.internal:staff', 'permission:vehicles.edit', 'throttle:10,1']);
    Route::post('fleet-tracking/groups/{groupId}/units', [FleetTrackingController::class, 'addUnitToGroup'])->whereNumber('groupId')->middleware(['ensure.internal:staff', 'permission:vehicles.edit', 'throttle:10,1']);
    Route::delete('fleet-tracking/groups/{groupId}/units/{unitId}', [FleetTrackingController::class, 'removeUnitFromGroup'])->whereNumber('groupId')->whereNumber('unitId')->middleware(['ensure.internal:staff', 'permission:vehicles.edit', 'throttle:10,1']);
    Route::put('fleet-tracking/settings', [FleetTrackingController::class, 'saveSettings'])->middleware(['ensure.internal:staff', 'permission:vehicles.edit', 'throttle:6,1']);
    Route::post('fleet-tracking/sync', [FleetTrackingController::class, 'sync'])
        ->middleware('permission:vehicles.create|vehicles.edit')->middleware('throttle:6,1');
    Route::put('fleet-tracking/vehicles/{vehicle}/link', [FleetTrackingController::class, 'link'])
        ->middleware('permission:vehicles.edit|vehicles.create');
    Route::put('fleet-tracking/vehicles/{vehicle}/mileage', [FleetTrackingController::class, 'mileage'])
        ->middleware('permission:vehicles.edit');
    Route::put('fleet-tracking/vehicles/{vehicle}/engine-hours', [FleetTrackingController::class, 'engineHours'])
        ->middleware('permission:vehicles.edit')->middleware('throttle:10,1');
    Route::post('fleet-tracking/vehicles/{vehicle}/commands/{commandId}', [FleetTrackingController::class, 'executeCommand'])
        ->whereNumber('commandId')->middleware('permission:vehicles.edit')->middleware('throttle:6,1');
    Route::get('vehicles/vehicle-groups', [VehicleGroupController::class, 'index'])
        ->middleware('permission:vehicle-groups.view');
    Route::get('vehicles/filter-options', [VehicleController::class, 'filterOptions'])
        ->middleware('permission:vehicles.view');
    Route::get('vehicles/vehicle-groups/lookup', [VehicleGroupController::class, 'vehicleLookup'])
        ->middleware('permission:vehicle-groups.view|vehicles.create|vehicles.edit');
    Route::get('vehicles/vehicle-groups/vehicle-filter-options', [VehicleGroupController::class, 'vehicleLookup'])
        ->middleware('permission:vehicle-groups.view|vehicles.view');
    Route::get('vehicles/vehicle-groups/booking-options', [VehicleGroupController::class, 'moduleLookup'])
        ->middleware('permission:vehicle-groups.view|bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');
    Route::get('vehicles/vehicle-groups/logsheet-options', [VehicleGroupController::class, 'moduleLookup'])
        ->middleware('permission:vehicle-groups.view|driver-batta-rules.view|driver-batta-rules.create|driver-batta-rules.edit|driver-hire-settlements.view|driver-hire-settlements.create|driver-hire-settlements.edit');
    Route::get('booking-vehicle-options', [VehicleController::class, 'bookingLookup'])
        ->middleware('permission:bookings.dispatch');
    Route::get('insurance-vehicle-options', [VehicleController::class, 'insuranceLookup'])
        ->middleware('permission:vehicle-insurances.view|vehicle-insurances.create|vehicle-insurances.edit|vehicles.view');
    Route::middleware(['permission:vehicles.view'])->group(function () {
        Route::get('fleet-tracking', [FleetTrackingController::class, 'index'])->middleware('throttle:60,1');
        Route::get('fleet-tracking/vehicles/{vehicle}/telemetry', [FleetTrackingController::class, 'telemetry'])->middleware('throttle:60,1');
        Route::get('fleet-tracking/vehicles/{vehicle}/diagnostics', [FleetTrackingController::class, 'diagnostics'])->middleware('throttle:30,1');
        Route::get('fleet-tracking/vehicles/{vehicle}/commands', [FleetTrackingController::class, 'commands'])->middleware('throttle:30,1');
        Route::get('fleet-tracking/vehicles/{vehicle}/alerts', [FleetTrackingController::class, 'alerts'])->middleware('throttle:30,1');
        Route::get('fleet-tracking/report-templates', [FleetTrackingController::class, 'reportTemplates'])->middleware('throttle:30,1');
        Route::post('fleet-tracking/vehicles/{vehicle}/reports', [FleetTrackingController::class, 'runReport'])->middleware('throttle:12,1');
        Route::get('fleet-tracking/vehicles/{vehicle}/position', [FleetTrackingController::class, 'position'])->middleware('throttle:60,1');
        Route::get('fleet-tracking/units/{unitId}/messages', [FleetTrackingController::class, 'messages'])->whereNumber('unitId')->middleware('throttle:30,1');
        Route::prefix('vehicles')->withoutMiddleware('permission:vehicles.view')->group(function () {
            // Vehicle Addons - Extended routes
            Route::prefix('vehicle-addons')->middleware('pricing.context')->group(function () {
                Route::get('stats', [VehicleAddonController::class, 'stats']);
                Route::get('available', [VehicleAddonController::class, 'available']);
                Route::get('for-service', [VehicleAddonController::class, 'forService']);
                Route::post('calculate-price', [VehicleAddonController::class, 'calculatePrice']);
                Route::post('calculate-multiple', [VehicleAddonController::class, 'calculateMultiple']);
                Route::post('check-availability', [VehicleAddonController::class, 'checkAvailability']);
                Route::post('bulk-update-status', [VehicleAddonController::class, 'bulkUpdateStatus']);
                Route::put('{vehicleAddon}/toggle-status', [VehicleAddonController::class, 'toggleStatus']);
            });
            Route::apiResource('vehicle-addon-categories', VehicleAddonCategoryController::class);
            Route::apiResource('vehicle-addons', VehicleAddonController::class)
                ->middleware('pricing.context');
            Route::apiResource('vehicle-categories', VehicleCategoryController::class);
            Route::apiResource('vehicle-classes', VehicleClassController::class);
            // Route::apiResource('vehicle-common-rates', VehicleCommonRateController::class);
            Route::apiResource('vehicle-contract-types', VehicleContractTypeController::class);
            Route::apiResource('vehicle-distance-multipliers', VehicleDistanceMultiplierController::class);
            Route::apiResource('vehicle-fuel-types', VehicleFuelTypeController::class);
            Route::apiResource('vehicle-grades', VehicleGradeController::class);
            Route::get('vehicle-groups/seo-service-types', [VehicleGroupController::class, 'seoServiceTypes'])->middleware('permission:vehicle-groups.view');
            Route::post('vehicle-groups/{vehicleGroup}/move-vehicles', [VehicleGroupController::class, 'moveVehicles']);
            Route::apiResource('vehicle-groups', VehicleGroupController::class)->except(['index']);
            Route::apiResource('vehicle-images', VehicleImageController::class);
            Route::post('vehicle-insurances/{vehicleInsurance}/renew', [VehicleInsuranceController::class, 'renew']);
            Route::apiResource('vehicle-insurances.claims', VehicleInsuranceClaimController::class)->shallow(false);
            Route::apiResource('vehicle-insurances', VehicleInsuranceController::class);
            Route::post('vehicle-revenue-licenses/{document}/renew', [VehicleRevenueLicenseController::class, 'renew'])->whereUuid('document');
            Route::get('vehicle-revenue-licenses', [VehicleRevenueLicenseController::class, 'index']);
            Route::post('vehicle-revenue-licenses', [VehicleRevenueLicenseController::class, 'store']);
            Route::get('vehicle-revenue-licenses/{document}', [VehicleRevenueLicenseController::class, 'show'])->whereUuid('document');
            Route::put('vehicle-revenue-licenses/{document}', [VehicleRevenueLicenseController::class, 'update'])->whereUuid('document');
            Route::delete('vehicle-revenue-licenses/{document}', [VehicleRevenueLicenseController::class, 'destroy'])->whereUuid('document');
            Route::get('vehicle-insurance-providers/lookup', [VehicleInsuranceProviderController::class, 'vehicleLookup'])->middleware('permission:vehicle-insurance-providers.view|vehicle-insurances.view|vehicle-insurances.create|vehicle-insurances.edit|vehicles.create|vehicles.edit');
            Route::get('vehicle-insurance-types/lookup', [VehicleInsuranceTypeController::class, 'vehicleLookup'])->middleware('permission:vehicle-insurance-types.view|vehicle-insurances.view|vehicle-insurances.create|vehicle-insurances.edit|vehicles.create|vehicles.edit');
            Route::apiResource('vehicle-insurance-providers', VehicleInsuranceProviderController::class);
            Route::apiResource('vehicle-insurance-types', VehicleInsuranceTypeController::class);
            Route::apiResource('vehicle-maintenance-schedules', VehicleMaintenanceScheduleController::class);
            Route::apiResource('vehicle-maintenance-records', VehicleMaintenanceRecordController::class);
            Route::apiResource('maintenance/schedules', VehicleMaintenanceScheduleController::class)
                ->parameters(['schedules' => 'vehicleMaintenanceSchedule']);
            Route::apiResource('maintenance/records', VehicleMaintenanceRecordController::class)
                ->parameters(['records' => 'vehicleMaintenanceRecord']);
            Route::apiResource('vehicle-makes', VehicleMakeController::class);
            Route::apiResource('vehicle-models', VehicleModelController::class);
            Route::get('vehicle-owners/lookup', [VehicleOwnerController::class, 'vehicleLookup'])->middleware('permission:vehicle-owners.view|vehicles.create|vehicles.edit');
            Route::apiResource('vehicle-owners', VehicleOwnerController::class);
            Route::apiResource('vehicle-owner-types', VehicleOwnerTypeController::class);
            // Route::apiResource('slab-definitions', VehiclePricingSlabController::class);
            // Route::apiResource('vehicle-pricing-slab-rates', VehiclePricingSlabRateController::class);
            Route::apiResource('vehicle-transmissions', VehicleTransmissionController::class);
            // Route::apiResource('vehicle-discounts', VehicleDiscountController::class);

            Route::prefix('pricing-slab-definitions')->middleware('pricing.context')->group(function () {
                Route::get('/', [VehiclePricingSlabDefinitionController::class, 'index']);
                Route::post('/', [VehiclePricingSlabDefinitionController::class, 'store']);
                Route::get('/service-types', [VehiclePricingSlabDefinitionController::class, 'getServiceTypes']);
                Route::get('/service-types/{serviceTypeId}/packages', [VehiclePricingSlabDefinitionController::class, 'getServicePackages']);
                Route::get('/health', [VehiclePricingSlabDefinitionController::class, 'health']);
                Route::get('/{id}', [VehiclePricingSlabDefinitionController::class, 'show']);
                Route::put('/{id}', [VehiclePricingSlabDefinitionController::class, 'update']);
                Route::delete('/{id}', [VehiclePricingSlabDefinitionController::class, 'destroy']);
                Route::patch('/{id}/toggle-status', [VehiclePricingSlabDefinitionController::class, 'toggleStatus']);
                Route::post('/find-for-hours', [VehiclePricingSlabDefinitionController::class, 'findForHours']);
            });

            // Vehicle Group Pricing
            Route::prefix('vehicle-group-pricing')->middleware('pricing.context')->group(function () {
                Route::get('/', [VehicleGroupPricingController::class, 'index']);
                Route::post('/', [VehicleGroupPricingController::class, 'store']);
                Route::post('/bulk-store', [VehicleGroupPricingController::class, 'bulkStore']);
                Route::post('/bulk-save', [VehicleGroupPricingController::class, 'bulkSavePricing']);
                Route::post('/pricing-matrix', [VehicleGroupPricingController::class, 'getPricingMatrix'])
                    ->middleware('permission:vehicle-group-pricing.view');
                Route::get('/matrix', [VehicleGroupPricingController::class, 'matrix']);
                Route::get('/unified-pricing', [VehicleGroupPricingController::class, 'unifiedPricing']);
                Route::get('/class-matrix', [VehicleGroupPricingController::class, 'classPricingMatrix']);
                Route::post('/class-matrix/preview', [VehicleGroupPricingController::class, 'previewClassPricingMatrix']);
                Route::get('/class-matrix/history', [VehicleGroupPricingController::class, 'getClassPricingHistory']);
                Route::get('/class-matrix/export', [VehicleGroupPricingController::class, 'exportClassPricingMatrix']);
                Route::post('/class-matrix/import', [VehicleGroupPricingController::class, 'importClassPricingMatrix']);
                Route::post('/copy-pricing', [VehicleGroupPricingController::class, 'copyPricing']);
                Route::post('/{vehicleGroupId}/save-pricing', [VehicleGroupPricingController::class, 'saveVehicleGroupPricing']);
                Route::get('/{vehicleGroupId}/history', [VehicleGroupPricingController::class, 'getVehicleGroupPricingHistory']);
                Route::get('/{id}', [VehicleGroupPricingController::class, 'show']);
                Route::put('/{id}', [VehicleGroupPricingController::class, 'update']);
                Route::delete('/{id}', [VehicleGroupPricingController::class, 'destroy']);
            });

            // Pricing Common Rate Definition endpoints
            Route::prefix('common-rate-definitions')->middleware('pricing.context')->group(function () {
                Route::get('/', [VehiclePricingCommonRateDefinitionController::class, 'index']);
                Route::post('/', [VehiclePricingCommonRateDefinitionController::class, 'store']);
                Route::get('/{id}', [VehiclePricingCommonRateDefinitionController::class, 'show']);
                Route::put('/{id}', [VehiclePricingCommonRateDefinitionController::class, 'update']);
                Route::delete('/{id}', [VehiclePricingCommonRateDefinitionController::class, 'destroy']);
                Route::post('/{id}/toggle-status', [VehiclePricingCommonRateDefinitionController::class, 'toggleStatus']);
                Route::get('/service-type/{serviceTypeId}', [VehiclePricingCommonRateDefinitionController::class, 'getByServiceType']);
                Route::post('/reorder', [VehiclePricingCommonRateDefinitionController::class, 'reorder']);
                Route::get('/statistics/summary', [VehiclePricingCommonRateDefinitionController::class, 'getStats']);
                Route::post('/bulk/toggle-status', [VehiclePricingCommonRateDefinitionController::class, 'bulkToggleStatus']);
                Route::delete('/bulk/delete', [VehiclePricingCommonRateDefinitionController::class, 'bulkDelete']);
                Route::post('/calculate-preview', [VehiclePricingCommonRateDefinitionController::class, 'calculatePreview']);
                Route::post('/validate-name', [VehiclePricingCommonRateDefinitionController::class, 'validateName']);
                Route::get('/export/data', [VehiclePricingCommonRateDefinitionController::class, 'export']);
                Route::post('/import/data', [VehiclePricingCommonRateDefinitionController::class, 'import']);
                Route::get('/import/template', [VehiclePricingCommonRateDefinitionController::class, 'downloadTemplate'])
                    ->middleware('permission:vehicle-pricing-common-rates.manage');
            });

            // Calculation Definitions Management
            Route::prefix('calculation-definitions')->middleware('pricing.context')->group(function () {
                Route::get('/', [VehiclePricingCalculationDefinitionController::class, 'index']);
                Route::post('/', [VehiclePricingCalculationDefinitionController::class, 'store']);
                Route::get('/service-types', [VehiclePricingCalculationDefinitionController::class, 'getServiceTypes']);
                Route::get('/vehicle-groups', [VehiclePricingCalculationDefinitionController::class, 'getVehicleGroups']);
                Route::get('/service-types/{serviceTypeId}/available-variables', [VehiclePricingCalculationDefinitionController::class, 'getAvailableVariables']);
                Route::post('/test-calculation', [VehiclePricingCalculationDefinitionController::class, 'testCalculation']);
                Route::post('/test-definition', [VehiclePricingCalculationDefinitionController::class, 'testDefinitionCalculation']);
                Route::post('/calculate-price', [VehiclePricingCalculationDefinitionController::class, 'calculatePrice']);
                Route::post('/slab-rates', [VehiclePricingCalculationDefinitionController::class, 'getSlabRates']);
                Route::post('/bulk-update-status', [VehiclePricingCalculationDefinitionController::class, 'bulkUpdateStatus']);
                Route::get('/health', [VehiclePricingCalculationDefinitionController::class, 'health']);
                Route::get('/{id}/health', [VehiclePricingCalculationDefinitionController::class, 'definitionHealth']);
                Route::get('/{id}', [VehiclePricingCalculationDefinitionController::class, 'show']);
                Route::put('/{id}', [VehiclePricingCalculationDefinitionController::class, 'update']);
                Route::delete('/{id}', [VehiclePricingCalculationDefinitionController::class, 'destroy']);
            });

            // KM-Range Pricing Management
            Route::prefix('km-range-pricing')->middleware('pricing.context')->group(function () {
                Route::get('/', [KmRangePricingController::class, 'index']);
                Route::post('/', [KmRangePricingController::class, 'store']);
                Route::get('/service-types', [KmRangePricingController::class, 'getServiceTypes']);
                Route::get('/vehicle-groups', [KmRangePricingController::class, 'getVehicleGroups']);
                Route::get('/distance-types', [KmRangePricingController::class, 'getDistanceTypes']);
                Route::post('/applicable-rules', [KmRangePricingController::class, 'getApplicableRules']);
                Route::post('/calculate-pricing', [KmRangePricingController::class, 'calculatePricing']);
                Route::post('/bulk-update-status', [KmRangePricingController::class, 'bulkUpdateStatus']);
                Route::get('/{id}', [KmRangePricingController::class, 'show']);
                Route::put('/{id}', [KmRangePricingController::class, 'update']);
                Route::delete('/{id}', [KmRangePricingController::class, 'destroy']);
                Route::patch('/{id}/toggle-status', [KmRangePricingController::class, 'toggleStatus']);
            });

            // Price Adjustments Management
            Route::prefix('price-adjustments')->middleware('pricing.context')->group(function () {
                Route::get('/', [PriceAdjustmentController::class, 'index']);
                Route::post('/', [PriceAdjustmentController::class, 'store']);
                Route::get('/service-types', [PriceAdjustmentController::class, 'getServiceTypes']);
                Route::get('/vehicle-groups', [PriceAdjustmentController::class, 'getVehicleGroups']);
                Route::post('/applicable-adjustments', [PriceAdjustmentController::class, 'getApplicableAdjustments']);
                Route::post('/apply-adjustments', [PriceAdjustmentController::class, 'applyAdjustments']);
                Route::post('/bulk-update-status', [PriceAdjustmentController::class, 'bulkUpdateStatus']);
                Route::get('/{id}', [PriceAdjustmentController::class, 'show']);
                Route::put('/{id}', [PriceAdjustmentController::class, 'update']);
                Route::delete('/{id}', [PriceAdjustmentController::class, 'destroy']);
                Route::patch('/{id}/toggle-status', [PriceAdjustmentController::class, 'toggleStatus']);
                Route::get('/{id}/usage-statistics', [PriceAdjustmentController::class, 'getUsageStatistics']);
            });

            Route::prefix('vehicle-unavailability-rules')->group(function () {
                Route::get('/', [VehicleUnavailabilityRuleController::class, 'index']);
                Route::post('/', [VehicleUnavailabilityRuleController::class, 'store']);
                Route::put('/{id}', [VehicleUnavailabilityRuleController::class, 'update']);
                Route::delete('/{id}', [VehicleUnavailabilityRuleController::class, 'destroy']);
                Route::patch('/{id}/toggle-status', [VehicleUnavailabilityRuleController::class, 'toggleStatus']);
            });

            // Vehicle Discounts
            Route::prefix('vehicle-discounts')->group(function () {
                Route::get('/vehicle-group-options', [VehicleGroupController::class, 'vehicleLookup'])
                    ->middleware('permission:vehicle-discounts.view|vehicle-discounts.create|vehicle-discounts.edit');
                Route::get('/', [VehicleDiscountController::class, 'index']);
                Route::post('/', [VehicleDiscountController::class, 'store']);
                Route::delete('/bulk', [VehicleDiscountController::class, 'bulkDestroy']);
                Route::post('/bulk/toggle-status', [VehicleDiscountController::class, 'bulkToggleStatus']);
                Route::get('/applicable/search', [VehicleDiscountController::class, 'getApplicable']);
                Route::post('/calculate-preview', [VehicleDiscountController::class, 'calculatePreview']);
                Route::get('/stats/overview', [VehicleDiscountController::class, 'getStats']);
                Route::get('/{vehicleDiscount}', [VehicleDiscountController::class, 'show']);
                Route::put('/{vehicleDiscount}', [VehicleDiscountController::class, 'update']);
                Route::delete('/{vehicleDiscount}', [VehicleDiscountController::class, 'destroy']);
                Route::patch('/{vehicleDiscount}/toggle-status', [VehicleDiscountController::class, 'toggleStatus']);
                Route::get('/{vehicleDiscount}/history', [VehicleDiscountController::class, 'history']);
            });

            // Quick Pricing Calculator
            Route::prefix('pricing')->group(function () {
                Route::get('/analytics', [VehicleGroupPricingController::class, 'getPriceAnalytics'])
                    ->middleware('permission:vehicle-group-pricing.view');

                // Bulk Operations
                Route::post('/bulk-update', [VehicleGroupPricingController::class, 'bulkUpdate']);
                Route::post('/copy-pricing', [VehicleGroupPricingController::class, 'copyPricing']);
                Route::get('/bulk-operations', [VehicleGroupPricingController::class, 'getBulkOperations']);
                Route::post('/bulk-operations/{id}/cancel', [VehicleGroupPricingController::class, 'cancelBulkOperation']);
                Route::post('/bulk-operations/{id}/retry', [VehicleGroupPricingController::class, 'retryBulkOperation']);
                Route::get('/bulk-operations/{id}/report', [VehicleGroupPricingController::class, 'downloadBulkOperationReport']);
                Route::get('/bulk-operations/{id}', [VehicleGroupPricingController::class, 'getBulkOperationStatus']);

                // Import/Export
                Route::post('/import', [VehicleGroupPricingController::class, 'importPricing']);
                Route::get('/export/{format}', [VehicleGroupPricingController::class, 'exportPricing']);
                Route::get('/template/download', [VehicleGroupPricingController::class, 'downloadTemplate'])
                    ->middleware('permission:vehicle-group-pricing.manage');
            });

            Route::get('/available', [VehicleController::class, 'getAvailableVehicles'])->middleware('permission:vehicles.view');
            Route::post('/{id}/complete-maintenance', [VehicleController::class, 'completeMaintenanceSchedule'])
                ->middleware('permission:vehicle-maintenance-schedules.edit');
        });

        Route::get('/vehicles/available', [VehicleController::class, 'getAvailableVehicles']);
        Route::get('/vehicles/operations-dashboard', [VehicleController::class, 'operationsDashboard']);
        Route::get('/vehicles/availability-analytics', [VehicleController::class, 'availabilityAnalytics']);
        Route::get('/vehicles/{vehicle}/commissions', [VehicleCommissionController::class, 'index'])->withoutMiddleware('permission:vehicles.view');
        Route::post('/vehicles/{vehicle}/commissions', [VehicleCommissionController::class, 'store'])->withoutMiddleware('permission:vehicles.view');
        Route::put('/vehicles/{vehicle}/commissions/{commission}', [VehicleCommissionController::class, 'update'])->withoutMiddleware('permission:vehicles.view');
        Route::delete('/vehicles/{vehicle}/commissions/{commission}', [VehicleCommissionController::class, 'destroy'])->withoutMiddleware('permission:vehicles.view');
        Route::get('/vehicles/{id}/availability', [VehicleController::class, 'checkAvailability']);
        Route::get('/vehicles/{id}/maintenance/history', [VehicleController::class, 'getMaintenanceHistory']);
        Route::get('/vehicles/{vehicle}/maintenance/schedules', [VehicleMaintenanceScheduleController::class, 'forVehicle'])
            ->middleware('permission:vehicle-maintenance-schedules.view')->withoutMiddleware('permission:vehicles.view');
        Route::get('/vehicles/maintenance/upcoming', [VehicleController::class, 'getUpcomingMaintenance'])
            ->middleware('permission:vehicle-maintenance-records.view|vehicle-maintenance-schedules.view')
            ->withoutMiddleware('permission:vehicles.view');
        Route::post('/vehicles/maintenance/schedules/{id}/complete', [VehicleController::class, 'completeMaintenanceSchedule'])
            ->middleware('permission:vehicle-maintenance-schedules.edit')->withoutMiddleware('permission:vehicles.view');
        Route::post('/vehicles/{id}/block', [VehicleController::class, 'blockVehicle'])
            ->middleware('permission:vehicles.edit')->withoutMiddleware('permission:vehicles.view');
        Route::patch('/vehicles/{id}/availability', [VehicleController::class, 'updateAvailability'])
            ->middleware('permission:vehicles.edit')->withoutMiddleware('permission:vehicles.view');
        Route::get('/vehicles/service-types', [VehicleController::class, 'getServiceTypes'])
            ->middleware(['pricing.context', 'permission:vehicles.view|vehicles.create|vehicles.edit'])->withoutMiddleware('permission:vehicles.view');
        Route::get('/vehicles/insurance-types', [VehicleController::class, 'getInsuranceTypes'])
            ->middleware('permission:vehicle-insurance-types.view|vehicle-insurances.view|vehicles.view|vehicles.create|vehicles.edit')->withoutMiddleware('permission:vehicles.view');
        Route::get('/vehicles/check-plate-availability', [VehicleController::class, 'checkPlateAvailability'])
            ->middleware('permission:vehicles.create|vehicles.edit')->withoutMiddleware('permission:vehicles.view');
        Route::put('/vehicles/{vehicle}/handover', [VehicleController::class, 'recordHandover'])
            ->middleware('permission:vehicles.edit')->withoutMiddleware('permission:vehicles.view');
        Route::get('/vehicles/{vehicle}/ntr', [VehicleController::class, 'ntrHistory'])
            ->middleware('permission:vehicles.view');
        Route::post('/vehicles/{vehicle}/ntr/start', [VehicleController::class, 'startNtr'])
            ->middleware('permission:vehicles.edit')->withoutMiddleware('permission:vehicles.view');
        Route::post('/vehicles/{vehicle}/ntr/end', [VehicleController::class, 'endNtr'])
            ->middleware('permission:vehicles.edit')->withoutMiddleware('permission:vehicles.view');
        Route::post('/vehicles/{vehicle}/share-links', [VehicleController::class, 'createShareLink']);
        Route::get('/vehicles/{vehicle}/share-links', [VehicleController::class, 'getShareLinks']);
        Route::apiResource('vehicles', VehicleController::class)
            ->withoutMiddleware('permission:vehicles.view');

        // Default driver management for vehicles
        Route::get('vehicles/{vehicle}/default-driver', [BookingAssignmentController::class, 'getVehicleDefaultDriver'])
            ->middleware('permission:vehicles.view|vehicles.edit')->withoutMiddleware('permission:vehicles.view');
        Route::put('vehicles/{vehicle}/default-driver', [BookingAssignmentController::class, 'updateVehicleDefaultDriver'])
            ->middleware('permission:vehicles.edit')->withoutMiddleware('permission:vehicles.view');
    });

    Route::get('pricing-context-policy', [PricingContextPolicyController::class, 'show']);

    Route::group(['prefix' => 'reports'], function () {
        Route::get('/executive-overview', [ReportsController::class, 'getExecutiveOverview'])
            ->middleware('permission:reports.view');
        Route::get('/dashboard-stats', [ReportsController::class, 'getDashboardStats'])
            ->middleware('permission:reports.view');
        Route::get('/departments/performance', [ReportsController::class, 'getDepartmentPerformance'])
            ->middleware(['permission:reports.view', 'permission:staff.view-team|staff.view-all']);
        Route::get('/booking-analytics', [ReportsController::class, 'getBookingAnalytics'])
            ->middleware('permission:reports.view');
        Route::get('/bookings/analytics', [ReportsController::class, 'getBookingAnalytics'])
            ->middleware('permission:reports.view');
        Route::get('/bookings/trends', [ReportsController::class, 'getBookingTrendsEndpoint'])
            ->middleware('permission:reports.view');
        Route::get('/bookings/service-type-performance', [ReportsController::class, 'getServiceTypePerformance'])
            ->middleware('permission:reports.view');
        Route::get('/bookings', [ReportsController::class, 'getBookingReports'])
            ->middleware('permission:reports.view');
        Route::get('/operations', [ReportsController::class, 'getOperationsReports'])
            ->middleware('permission:reports.view');
        Route::get('/staff-options', [ReportsController::class, 'getReportStaffOptions'])
            ->middleware('permission:staff.view-team|staff.view-all');
        Route::get('/department-options', [ReportsController::class, 'getReportDepartmentOptions'])
            ->middleware('permission:staff.view-team|staff.view-all');
        Route::get('/booking-filter-options', [ReportsController::class, 'getBookingFilterOptions']);
        Route::get('/financial-reports', [ReportsController::class, 'getFinancialReports'])
            ->middleware('permission:reports.view');
        Route::get('/financial', [ReportsController::class, 'getFinancialReports'])
            ->middleware('permission:reports.view');
        Route::get('/financial/revenue-analytics', [ReportsController::class, 'getRevenueAnalytics'])
            ->middleware('permission:reports.view');
        Route::get('/financial/profitability', [ReportsController::class, 'getProfitabilityAnalysis'])
            ->middleware('permission:reports.view');
        Route::get('/financial/collections', [ReportsController::class, 'getCashCollectionReport'])
            ->middleware('permission:reports.view');
        Route::get('/customers/analytics', [ReportsController::class, 'getCustomerAnalytics'])
            ->middleware('permission:reports.view');
        Route::get('/customers/segmentation', [ReportsController::class, 'getCustomerSegmentation'])
            ->middleware('permission:reports.view');
        Route::get('/customers/loyalty', [ReportsController::class, 'getLoyaltyMetricsEndpoint'])
            ->middleware('permission:reports.view');
        Route::get('/customers', [ReportsController::class, 'getCustomerReports'])
            ->middleware('permission:reports.view');
        Route::get('/vehicles/analytics', [ReportsController::class, 'getVehicleAnalytics'])
            ->middleware('permission:reports.view');
        Route::get('/vehicles/fleet-performance', [ReportsController::class, 'getFleetPerformance'])
            ->middleware('permission:reports.view');
        Route::get('/vehicles/maintenance', [ReportsController::class, 'getMaintenanceAnalytics'])
            ->middleware('permission:reports.view');
        Route::get('/vehicles', [ReportsController::class, 'getVehicleReports'])
            ->middleware('permission:reports.view');
        Route::get('/drivers', [ReportsController::class, 'getDriverReports'])
            ->middleware('permission:reports.view');
        Route::get('/maintenance', [ReportsController::class, 'getMaintenanceReports'])
            ->middleware('permission:reports.view');
        Route::get('/export/{type}', [ReportsController::class, 'exportReport'])
            ->middleware('permission:reports.generate');
        Route::post('/export', [ReportsController::class, 'exportReport'])
            ->middleware('permission:reports.generate');
        Route::get('/generated', [ReportsController::class, 'generatedReports'])
            ->middleware('permission:reports.view');
        Route::post('/generated', [ReportsController::class, 'storeGeneratedReport'])
            ->middleware('permission:reports.generate');
        Route::get('/download/{report}', [ReportsController::class, 'downloadGeneratedReport'])
            ->middleware('permission:reports.view');
        Route::delete('/{report}', [ReportsController::class, 'deleteGeneratedReport'])
            ->middleware('permission:reports.generate');
        Route::get('/performance-metrics', [ReportsController::class, 'getPerformanceMetrics'])
            ->middleware('permission:reports.view');
        Route::get('/customer-analytics', [ReportsController::class, 'getCustomerAnalytics'])
            ->middleware('permission:reports.view');
    });

    Route::group(['prefix' => 'availability'], function () {
        Route::post('/check-vehicle', [AvailabilityController::class, 'checkVehicleAvailability'])
            ->middleware('permission:vehicle-availability.view');
        Route::post('/check-driver', [AvailabilityController::class, 'checkDriverAvailability'])
            ->middleware('permission:vehicle-availability.view');
        Route::get('/vehicles', [AvailabilityController::class, 'getAvailableVehicles'])
            ->middleware('permission:vehicle-availability.view');
        Route::post('/block-vehicle', [AvailabilityController::class, 'blockVehicle'])
            ->middleware('permission:vehicle-availability.manage');
        Route::delete('/blocks/{id}', [AvailabilityController::class, 'removeVehicleBlock'])
            ->middleware('permission:vehicle-availability.manage');
        Route::get('/calendar', [AvailabilityController::class, 'getAvailabilityCalendar'])
            ->middleware('permission:vehicle-availability.view');
    });

    /*
    |--------------------------------------------------------------------------
    | Agent Management Routes
    |--------------------------------------------------------------------------
    */

    Route::get('agents/dashboard-stats', [AgentController::class, 'dashboardStats']);
    Route::get('agents/top-performers', [AgentController::class, 'topPerformers']);
    Route::get('agents/export', [AgentController::class, 'export']);
    Route::prefix('agents')->group(function () {
        Route::get('api-management/stats', [AgentApiController::class, 'stats']);
        Route::post('api-management/{agentApi}/revoke', [AgentApiController::class, 'revoke']);
        Route::post('api-management/{agentApi}/activate', [AgentApiController::class, 'activate']);
        Route::get('api-management/{agentApi}/usage', [AgentApiController::class, 'usage']);
        Route::get('api-management/{agentApi}/logs', [AgentApiController::class, 'logs']);
        Route::apiResource('api-management', AgentApiController::class)
            ->parameters(['api-management' => 'agentApi']);
        Route::apiResource('agent-api-sessions', AgentApiSessionController::class);
        Route::apiResource('agent-commissions', AgentCommissionController::class);
        Route::post('agent-commissions/settle', [AgentCommissionController::class, 'settle']);
        Route::get('{agentId}/commission-statement', [AgentCommissionController::class, 'statement']);
        Route::get('{agent}/statistics', [AgentController::class, 'statistics']);
        Route::put('{agent}/branding', [AgentController::class, 'updateBranding']);
        Route::post('{agent}/reset-password', [AgentController::class, 'resetPassword']);
    });
    Route::apiResource('agents', AgentController::class);

    /*
    |--------------------------------------------------------------------------
    | Driver Management Routes
    |--------------------------------------------------------------------------
    */

    Route::middleware(['business.module:driver', 'permission:drivers.onboarding.view'])
        ->get('driver-onboarding-applications', [OnboardingController::class, 'index']);
    Route::post('driver-onboarding-applications/{application}/review', [OnboardingController::class, 'review'])
        ->middleware(['business.module:driver', 'permission:drivers.onboarding.view', 'permission:drivers.onboarding.manage']);

    Route::middleware(['business.module:driver', 'permission:drivers.view'])->group(function () {
        Route::get('driving-license-types', [DrivingLicenseTypeController::class, 'index'])
            ->withoutMiddleware('permission:drivers.view');
        // Driver status and location endpoints (place specific routes before resource registration)
        Route::get('drivers/locations', [DriverController::class, 'locations']);
        Route::get('drivers/realtime-status', [DriverController::class, 'realTimeStatus']);
        Route::get('drivers/list-summary', [DriverController::class, 'listSummary']);
        Route::get('drivers/vehicle-options', [DriverController::class, 'vehicleLookup'])
            ->middleware('permission:drivers.view|vehicles.create|vehicles.edit')
            ->withoutMiddleware('permission:drivers.view');
        Route::get('drivers/booking-options', [DriverController::class, 'vehicleLookup'])
            ->middleware('permission:drivers.view|bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned|bookings.dispatch')
            ->withoutMiddleware('permission:drivers.view');
        Route::get('drivers/logsheet-options', [DriverController::class, 'vehicleLookup'])
            ->middleware('permission:drivers.view|driver-logs.view|driver-logs.create|driver-logs.edit|driver-hire-settlements.view|driver-hire-settlements.create|driver-hire-settlements.edit')
            ->withoutMiddleware('permission:drivers.view');
        Route::get('drivers/with-status', [BookingAssignmentController::class, 'driversWithStatus']);
        Route::get('drivers/{driver}/time-off', [DriverTimeOffController::class, 'index'])->middleware('permission:drivers.view');
        Route::post('drivers/{driver}/time-off', [DriverTimeOffController::class, 'store'])->middleware('permission:drivers.edit');
        Route::delete('drivers/{driver}/time-off/{driverTimeOff}', [DriverTimeOffController::class, 'destroy'])->middleware('permission:drivers.edit');
        Route::get('driver-assignments/dashboard-stats', [DriverController::class, 'driverAssignmentDashboardStats']);
        Route::get('driver-assignments/active', [DriverController::class, 'activeDriverAssignments']);
        Route::get('driver-assignments/recent', [DriverController::class, 'recentDriverAssignments']);
        Route::get('drivers/{driver}/status', [DriverController::class, 'status']);
        Route::put('drivers/{driver}/status', [DriverController::class, 'updateStatus'])
            ->withoutMiddleware('permission:drivers.view');
        Route::post('drivers/{driver}/test-notification', [DriverController::class, 'testNotification'])
            ->withoutMiddleware('permission:drivers.view');
        Route::post('drivers/{driver}/notifications/custom', [DriverController::class, 'sendCustomNotification'])
            ->middleware('permission:drivers.edit')->withoutMiddleware('permission:drivers.view');
        Route::post('drivers/notifications/custom', [DriverController::class, 'sendBulkCustomNotifications'])
            ->middleware('permission:drivers.edit')->withoutMiddleware('permission:drivers.view');
        Route::get('drivers/{driver}/activity', [DriverController::class, 'activity']);
        Route::apiResource('drivers', DriverController::class)
            ->withoutMiddleware('permission:drivers.view');
        Route::middleware([])->withoutMiddleware('permission:drivers.view')->group(function () {
        Route::get('logsheets/stats', [DriverLogController::class, 'stats']);
        Route::get('logsheets/dashboard', [DriverLogController::class, 'stats']);
        Route::get('logsheets', [DriverLogController::class, 'index']);
        Route::post('logsheets', [DriverLogController::class, 'store']);
        Route::post('logsheets/bulk-review', [DriverLogController::class, 'bulkReview']);
        Route::post('logsheets/{driverLog}/assign', [DriverLogController::class, 'assign']);
        Route::post('logsheets/{driverLog}/submit', [DriverLogController::class, 'submit']);
        Route::post('logsheets/{driverLog}/verify', [DriverLogController::class, 'verify']);
        Route::get('logsheets/{driverLog}', [DriverLogController::class, 'show']);
        Route::put('logsheets/{driverLog}', [DriverLogController::class, 'update']);
        Route::delete('logsheets/{driverLog}', [DriverLogController::class, 'destroy']);
        Route::apiResource('driver-logs', DriverLogController::class);
        Route::apiResource('driver-batta-rules', DriverBattaRuleController::class);
        Route::get('driver-hire-settlements-dashboard', [DriverHireSettlementController::class, 'dashboard']);
        Route::post('driver-hire-settlements/{driverHireSettlement}/expenses', [DriverHireSettlementController::class, 'addExpense']);
        Route::put('driver-hire-settlements/{driverHireSettlement}/expenses/{expenseId}', [DriverHireSettlementController::class, 'updateExpense']);
        Route::post('driver-hire-settlements/{driverHireSettlement}/iou-advances', [DriverHireSettlementController::class, 'addIou']);
        Route::post('driver-hire-settlements/{driverHireSettlement}/submit', [DriverHireSettlementController::class, 'submit']);
        Route::post('driver-hire-settlements/{driverHireSettlement}/ops-review', [DriverHireSettlementController::class, 'opsReview']);
        Route::post('driver-hire-settlements/{driverHireSettlement}/finalize-accounts', [DriverHireSettlementController::class, 'finalizeAccounts']);
        Route::post('driver-hire-settlements/{driverHireSettlement}/mark-paid', [DriverHireSettlementController::class, 'markPaid']);
        Route::post('driver-hire-settlements/{driverHireSettlement}/mark-recovered', [DriverHireSettlementController::class, 'markRecovered']);
        Route::apiResource('driver-hire-settlements', DriverHireSettlementController::class);
        });
        Route::get('drivers/{driver}/sessions', [DriverController::class, 'sessions']);
        Route::get('drivers/{driver}/sessions/{session}', [DriverController::class, 'session']);
        Route::get('drivers/{driver}/sessions/{session}/route', [DriverController::class, 'sessionRoute']);
        Route::get('drivers/{driver}/movement-map', [DriverController::class, 'movementMap']);
        Route::get('drivers/{driver}/analytics', [DriverController::class, 'analytics']);

        // Default vehicle management for drivers
        Route::get('drivers/{driver}/default-vehicle', [BookingAssignmentController::class, 'getDriverDefaultVehicle'])
            ->middleware('permission:drivers.view|drivers.edit')->withoutMiddleware('permission:drivers.view');
        Route::put('drivers/{driver}/default-vehicle', [BookingAssignmentController::class, 'updateDriverDefaultVehicle'])
            ->middleware('permission:drivers.edit')->withoutMiddleware('permission:drivers.view');

        // Driver device management endpoints
        Route::get('drivers/{driver}/devices', [DriverController::class, 'devices']);
        Route::post('drivers/{driver}/devices/{deviceUuid}/deactivate', [DriverController::class, 'deactivateDevice'])
            ->middleware('permission:drivers.edit')->withoutMiddleware('permission:drivers.view');
        Route::delete('drivers/{driver}/devices/{deviceUuid}', [DriverController::class, 'removeDevice'])
            ->middleware('permission:drivers.delete')->withoutMiddleware('permission:drivers.view');
    });

    /*
    |--------------------------------------------------------------------------
    | Miscellaneous Routes
    |--------------------------------------------------------------------------
    */

    // Inquiry routes use their own view/create/edit/delete permissions in the controller.
    Route::get('inquiries/filter-options', [InquiryController::class, 'filterOptions']);
    Route::get('inquiries/assignee-options', [InquiryController::class, 'assigneeOptions']);
    Route::get('inquiries/customer-options', [InquiryController::class, 'customerOptions']);
    Route::get('inquiries/booking-options', [InquiryController::class, 'bookingOptions']);
    Route::get('inquiries/response-metrics', [InquiryController::class, 'responseMetrics']);
    Route::post('inquiries/{inquiry}/create-customer', [InquiryController::class, 'createCustomerFromInquiry'])->whereUuid('inquiry');
    Route::put('inquiries/{inquiry}/assign', [InquiryController::class, 'assign']);
    Route::put('inquiries/{inquiry}/status', [InquiryController::class, 'updateStatus']);
    Route::post('inquiries/{inquiry}/respond', [InquiryController::class, 'respond']);
    Route::post('inquiries/{inquiry}/send-response', [InquiryController::class, 'sendEmailResponse'])->middleware('throttle:10,1')->whereUuid('inquiry');
    Route::put('inquiries/{inquiry}/mark-read', [InquiryController::class, 'markRead']);
    Route::apiResource('inquiries', InquiryController::class);

    // Communication call records enforce their own granular permissions.
    Route::get('phone-calls/assignment-options', [PhoneCallController::class, 'assignmentOptions'])
        ->middleware('permission:phone-calls.edit');
    Route::apiResource('phone-calls', PhoneCallController::class);
    Route::post('phone-calls/{phoneCall}/follow-up', [PhoneCallController::class, 'scheduleFollowUp'])
        ->middleware('permission:phone-calls.edit');
    Route::post('phone-calls/{phoneCall}/complete-follow-up', [PhoneCallController::class, 'completeFollowUp'])
        ->middleware('permission:phone-calls.edit');
    Route::post('phone-calls/{phoneCall}/create-inquiry', [PhoneCallController::class, 'createInquiryFromCall'])
        ->middleware('permission:inquiries.create');
    Route::put('phone-calls/{phoneCall}/assignment', [PhoneCallController::class, 'assign'])
        ->middleware('permission:phone-calls.edit');

        Route::get('galleries/stats', [ImageGalleryController::class, 'stats'])->middleware('permission:image-galleries.view');
        Route::get('galleries/search', [ImageGalleryController::class, 'search'])->middleware('permission:image-galleries.view');
        Route::get('galleries/categories', [ImageGalleryController::class, 'categories'])->middleware('permission:image-galleries.view');
        Route::apiResource('galleries', ImageGalleryController::class)->parameters(['galleries' => 'imageGallery']);
        Route::apiResource('image-galleries', ImageGalleryController::class);
        Route::post('notifications/send-bulk', [NotificationLogController::class, 'sendBulk']);
        Route::apiResource('notification-logs', NotificationLogController::class);
        Route::post('notification-templates/{notification_template}/preview', [NotificationTemplateController::class, 'preview'])
            ->middleware('permission:notification-templates.view');
        Route::post('notification-templates/{notification_template}/send-test', [NotificationTemplateController::class, 'sendTest']);
        Route::apiResource('notification-templates', NotificationTemplateController::class);

    Route::middleware(['permission:agreements.view'])->group(function () {
        Route::get('agreements/stats', [AgreementController::class, 'stats']);
        Route::get('agreements/reports', [AgreementController::class, 'reports']);
        Route::get('agreements/reports/export', [AgreementController::class, 'exportReport']);
        Route::get('agreements/{agreement}/documents', [AgreementController::class, 'documents']);
        Route::get('agreements/{agreement}/pdf', [AgreementController::class, 'pdf']);
        Route::get('agreements/{agreement}/timeline', [AgreementController::class, 'timeline']);
        Route::post('agreements/bulk-export', [AgreementController::class, 'bulkExport']);
    });

    Route::middleware(['permission:agreements.create'])->group(function () {
        Route::post('agreements/preview', [AgreementController::class, 'preview']);
        Route::post('agreements/{agreement}/documents', [AgreementController::class, 'uploadDocument']);
        Route::post('agreements/{agreement}/duplicate', [AgreementController::class, 'duplicate']);
        Route::post('agreements/{agreement}/renew', [AgreementController::class, 'renew']);
    });

    Route::middleware(['permission:agreement-templates.view'])->group(function () {
        Route::get('agreement-templates', [AgreementController::class, 'templates']);
        Route::get('agreement-templates/{template}', [AgreementController::class, 'showTemplate']);
    });
    Route::post('agreement-templates', [AgreementController::class, 'storeTemplate'])
        ->middleware('permission:agreement-templates.create');
    Route::put('agreement-templates/{template}', [AgreementController::class, 'updateTemplate'])
        ->middleware('permission:agreement-templates.edit');
    Route::delete('agreement-templates/{template}', [AgreementController::class, 'destroyTemplate'])
        ->middleware('permission:agreement-templates.delete');

    Route::middleware(['permission:agreements.edit'])->group(function () {
        Route::post('agreements/bulk-update-status', [AgreementController::class, 'bulkUpdateStatus']);
    });
    Route::middleware(['permission:agreements.delete'])->group(function () {
        Route::post('agreements/bulk-delete', [AgreementController::class, 'bulkDelete']);
    });
    Route::apiResource('agreements', AgreementController::class);

    /*
    |--------------------------------------------------------------------------
    | Booking Management Routes
    |--------------------------------------------------------------------------
    */

    Route::post('bookings/route-usage', [BookingRouteUsageController::class, 'store'])
        ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|dashboard.view|analytics.view|analytics.bookings|reports.view|reports.generate|vehicle-availability.view|vip-types.view', 'throttle:120,1']);

    Route::middleware(['booking.own-scope'])->group(function () {

        Route::group(['prefix' => 'booking-flow', 'middleware' => [RedactCustomerPortalBookingData::class]], function () {
            // Vehicle Availability Routes - Updated to match frontend service
            Route::get('vehicle-groups/availability', [BookingFlowController::class, 'getAvailableVehicleGroups'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');
            Route::get('vehicles/availability', [BookingFlowController::class, 'getAvailableVehiclesInGroup'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');
            Route::get('drivers/availability', [BookingFlowController::class, 'getAvailableDrivers'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

            Route::get('/availability/vehicle', [BookingFlowController::class, 'getAvailableVehicleGroups'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', 'api.deprecated:/api/booking-flow/vehicle-groups/availability']);
            Route::get('/availability/driver', [BookingFlowController::class, 'getAvailableDrivers'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', 'api.deprecated:/api/booking-flow/drivers/availability']);


            // Conflict Checking Routes - Updated to match frontend service
            Route::post('vehicles/{vehicleId}/conflicts', [BookingFlowController::class, 'checkVehicleConflicts'])
                ->middleware('permission:bookings.create|bookings.update');
            Route::post('drivers/{driverId}/conflicts', [BookingFlowController::class, 'checkDriverConflicts'])
                ->middleware('permission:bookings.create|bookings.update');

            // Alternative route names for backward compatibility
            Route::post('check-vehicle-conflicts/{vehicleId}', [BookingFlowController::class, 'checkVehicleConflicts'])
                ->middleware(['permission:bookings.create|bookings.update', 'api.deprecated:/api/booking-flow/vehicles/{vehicleId}/conflicts']);
            Route::post('check-driver-conflicts/{driverId}', [BookingFlowController::class, 'checkDriverConflicts'])
                ->middleware(['permission:bookings.create|bookings.update', 'api.deprecated:/api/booking-flow/drivers/{driverId}/conflicts']);

            // Pricing Routes - Updated to match frontend service
            Route::post('pricing/calculate', [BookingFlowController::class, 'calculatePricing'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

            Route::get('currencies', [BookingFlowController::class, 'getAvailableCurrencies'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

            Route::get('dynamic-pricing-adjustments', [BookingFlowController::class, 'getDynamicPricingAdjustments'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

            // Add-ons Routes - Updated to match frontend service
            Route::get('addons/available', [BookingFlowController::class, 'getAvailableAddons'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', 'pricing.context']);
            Route::post('addons/process-dependencies', [BookingFlowController::class, 'processAddonDependencies'])
                ->middleware(['permission:bookings.create', 'pricing.context']);

            // Alternative route names for backward compatibility
            Route::get('available-addons', [BookingFlowController::class, 'getAvailableAddons'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', 'pricing.context', 'api.deprecated:/api/booking-flow/addons/available']);
            Route::post('process-addon-dependencies', [BookingFlowController::class, 'processAddonDependencies'])
                ->middleware(['permission:bookings.create', 'pricing.context', 'api.deprecated:/api/booking-flow/addons/process-dependencies']);

            // Self-Driven Routes - Updated to match frontend service
            Route::get('customers/{customerId}/self-driven-eligibility', [BookingFlowController::class, 'validateSelfDrivenEligibility'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');
            Route::get('vehicles/{vehicleId}/self-driven-suitability', [BookingFlowController::class, 'getVehicleSelfDrivenSuitability'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

            // Alternative route names for backward compatibility
            Route::get('validate-self-driven-eligibility/{customerId}', [BookingFlowController::class, 'validateSelfDrivenEligibility'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');
            Route::get('vehicle-self-driven-suitability/{vehicleId}', [BookingFlowController::class, 'getVehicleSelfDrivenSuitability'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

            // Booking Submission Routes
            Route::post('submit-for-approval', [BookingFlowController::class, 'submitBookingForApproval'])
                ->middleware(['permission:bookings.create', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('confirm-booking', [BookingFlowController::class, 'confirmBooking'])
                ->middleware(['permission:bookings.create', DenyCustomerPortalLegacyBookingActions::class]);

            // Review & Confirmation Enhancement Routes
            Route::post('booking-summary', [BookingFlowController::class, 'getBookingSummary'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', DenyCustomerPortalLegacyBookingActions::class]);

            // Draft Management Routes - Updated to match frontend service
            Route::post('create-inquiry-from-call', [BookingFlowController::class, 'createCallBookingInquiry'])
                ->middleware(['permission:bookings.create', 'permission:phone-calls.edit']);
            Route::post('create-customer-booking-inquiry', [BookingFlowController::class, 'createCustomerBookingInquiry'])
                ->middleware(['permission:bookings.create', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('save-draft', [BookingFlowController::class, 'saveBookingDraft'])
                ->middleware(['permission:bookings.create', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('request-quotation', [BookingFlowController::class, 'requestBookingQuotation'])
                ->middleware(['permission:bookings.create', DenyCustomerPortalLegacyBookingActions::class]);
            Route::get('draft/{draftId}', [BookingFlowController::class, 'loadBookingDraft'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', DenyCustomerPortalLegacyBookingActions::class]);

            // Alternative route names for backward compatibility
            Route::get('load-draft/{draftId}', [BookingFlowController::class, 'loadBookingDraft'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', DenyCustomerPortalLegacyBookingActions::class]);

            // Approval Workflow Routes - Updated to match frontend service
            Route::get('approval-status/{bookingId}', [BookingFlowController::class, 'getApprovalStatus'])
                ->middleware(['permission:bookings.view|bookings.view-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('request-approval/{bookingId}', [BookingFlowController::class, 'requestManagerApproval'])
                ->middleware('permission:bookings.approve');

            // Alternative route names for backward compatibility
            Route::post('request-manager-approval/{bookingId}', [BookingFlowController::class, 'requestManagerApproval'])
                ->middleware('permission:bookings.approve');

            // Variable Customization Routes - NEW
            Route::get('variables/customizable', [BookingFlowController::class, 'getCustomizableVariables'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('variables/customizations', [BookingFlowController::class, 'storeVariableCustomizations'])
                ->middleware(['permission:bookings.create', DenyCustomerPortalLegacyBookingActions::class]);
            Route::get('variables/customizations', [BookingFlowController::class, 'getVariableCustomizations'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', DenyCustomerPortalLegacyBookingActions::class]);

            // Enhanced Assignment Management Routes
            Route::post('select-vehicle-assignment', [BookingFlowController::class, 'selectVehicleWithAssignmentDetails'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('alternative-assignments', [BookingFlowController::class, 'getAlternativeAssignments'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('process-assignment-confirmation', [BookingFlowController::class, 'processAssignmentConfirmation'])
                ->middleware(['permission:bookings.create', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('approve-assignments', [BookingFlowController::class, 'approveAssignments'])
                ->middleware('permission:bookings.approve');

            Route::post('validate-rules', [BookingFlowController::class, 'validateBookingRules'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');
            Route::post('alternatives', [BookingFlowController::class, 'getAlternativeSuggestions'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

            // Alternative route names for backward compatibility
            Route::post('validate-booking-rules', [BookingFlowController::class, 'validateBookingRules'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');
            Route::get('alternative-suggestions', [BookingFlowController::class, 'getAlternativeSuggestions'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

            // Confirmation Routes - Updated to match frontend service
            Route::post('generate-confirmation/{bookingId}', [BookingFlowController::class, 'generateBookingConfirmation'])
                ->middleware(['permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned', DenyCustomerPortalLegacyBookingActions::class]);

            // Corporate booking context routes
            Route::get('corporates', [BookingFlowController::class, 'getCorporates'])
                ->middleware('permission:bookings.create|bookings.update|bookings.edit-assigned');
            Route::get('corporates/{corporateId}/departments', [BookingFlowController::class, 'getCorporateDepartments'])
                ->middleware('permission:bookings.create|bookings.update|bookings.edit-assigned');
            Route::get('corporates/{corporateId}/department-options', [BookingFlowController::class, 'corporateDepartmentOptions'])
                ->middleware('permission:bookings.create|bookings.update|bookings.edit-assigned');
            Route::post('corporates/{corporateId}/departments', [BookingFlowController::class, 'createCorporateDepartment'])
                ->middleware('permission:bookings.create');
            Route::get('corporates/{corporateId}/departments/{departmentId}/divisions', [BookingFlowController::class, 'getCorporateDivisions'])
                ->middleware('permission:bookings.create|bookings.update|bookings.edit-assigned');
            Route::get('corporates/{corporateId}/departments/{departmentId}/division-options', [BookingFlowController::class, 'corporateDivisionOptions'])
                ->middleware('permission:bookings.create|bookings.update|bookings.edit-assigned');
            Route::post('corporates/{corporateId}/departments/{departmentId}/divisions', [BookingFlowController::class, 'createCorporateDivision'])
                ->middleware('permission:bookings.create');
            Route::get('corporates/{corporateId}/employees', [BookingFlowController::class, 'getCorporateEmployees'])
                ->middleware('permission:bookings.create|bookings.update|bookings.edit-assigned');
            Route::get('corporates/{corporateId}/employee-options', [BookingFlowController::class, 'corporateEmployeeOptions'])
                ->middleware('permission:bookings.create|bookings.update|bookings.edit-assigned');
            Route::post('corporates/{corporateId}/employees', [BookingFlowController::class, 'createCorporateEmployee'])
                ->middleware('permission:bookings.create');
            // Saved location search for booking forms
            Route::get('locations', [BookingFlowController::class, 'getSavedLocations'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

            // Route Calculation for Multiple Locations
            Route::post('calculate-route', [BookingFlowController::class, 'calculateRoute'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

            Route::get('edit/{id}', [BookingFlowController::class, 'getBookingForEdit'])
                ->middleware(['permission:bookings.update|bookings.edit-assigned', DenyCustomerPortalLegacyBookingActions::class]);

            // Update booking and edit history routes expected by frontend
            Route::put('update/{bookingId}', [BookingFlowController::class, 'updateBooking'])
                ->middleware(['permission:bookings.update|bookings.edit-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::get('edit-history/{bookingId}', [BookingFlowController::class, 'getBookingEditHistory'])
                ->middleware(['permission:bookings.view|bookings.view-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::get('{bookingId}/items/{bookingItemId}/price-history', [BookingFlowController::class, 'getTripPriceHistory'])
                ->middleware(['permission:bookings.price_override', DenyCustomerPortalLegacyBookingActions::class]);
            Route::put('{bookingId}/items/{bookingItemId}/price', [BookingFlowController::class, 'updateTripPrice'])
                ->middleware('permission:bookings.price_override');
            Route::post('clone/{bookingId}', [BookingFlowController::class, 'cloneBooking'])
                ->middleware(['permission:bookings.create', DenyCustomerPortalLegacyBookingActions::class]);

            // Pricing override/discount routes expected by frontend

            Route::post('pricing/gamify-discount', [BookingFlowController::class, 'applyGamifyDiscount'])
                ->middleware('permission:bookings.update');
            Route::post('pricing/recalculate/{bookingId}', [BookingFlowController::class, 'calculatePricing'])
                ->middleware(['permission:bookings.view|bookings.view-assigned', DenyCustomerPortalLegacyBookingActions::class]);

            // Enhanced Discount & Loyalty Management Routes
            Route::post('discounts/apply-promo-code', [BookingFlowController::class, 'applyPromoCode'])
                ->middleware('permission:bookings.create|bookings.update');
            Route::get('discounts/customer-loyalty/{customerId}', [BookingFlowController::class, 'getCustomerLoyaltyInfo'])
                ->middleware(['permission:bookings.view|bookings.view-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('discounts/remove', [BookingFlowController::class, 'removeDiscount'])
                ->middleware('permission:bookings.update');
            Route::get('discounts/booking-summary/{bookingId}', [BookingFlowController::class, 'getBookingDiscountSummary'])
                ->middleware(['permission:bookings.view|bookings.view-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('loyalty/process-earning', [BookingFlowController::class, 'processLoyaltyPointsEarning'])
                ->middleware('permission:bookings.update');

            // Approval details and processing routes
            Route::get('approval/details/{bookingId}', [BookingFlowController::class, 'getBookingApprovalDetails'])
                ->middleware(['permission:bookings.view|bookings.view-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('approval/process', [BookingFlowController::class, 'processBookingApproval'])
                ->middleware('permission:bookings.approve');
            Route::post('approval/dismiss', [BookingFlowController::class, 'dismissBookingApproval'])
                ->middleware('permission:bookings.approve');
            Route::post('bookings/{bookingId}/status', [BookingFlowController::class, 'updateBookingStatus'])
                ->middleware(['permission:bookings.update|bookings.delete-assigned', DenyCustomerPortalLegacyBookingActions::class]);

            // ========================
            // BOOKING LIST MANAGEMENT
            // ========================

            // Advanced booking list with filtering
            Route::get('bookings', [BookingFlowController::class, 'getBookingsList'])
                ->middleware('permission:bookings.view|bookings.view-assigned');
            Route::get('bookings/responsible-user-options', [BookingFlowController::class, 'responsibleUserOptions'])
                ->middleware('permission:bookings.assign|bookings.assign-reps');
            Route::put('bookings/{bookingId}/responsible-user', [BookingFlowController::class, 'assignResponsibleUser'])
                ->whereUuid('bookingId')->middleware(['permission:bookings.assign|bookings.assign-reps', DenyCustomerPortalLegacyBookingActions::class]);
            Route::get('return-inspection/options', [BookingFlowController::class, 'getReturnInspectionOptions'])
                ->middleware('permission:bookings.view');
            Route::get('bookings/{bookingId}/items/{bookingItemId}/operations-notes', [BookingFlowController::class, 'getOperationsNotes'])
                ->middleware(['permission:bookings.view|bookings.view-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::put('bookings/{bookingId}/items/{bookingItemId}/operations-notes', [BookingFlowController::class, 'updateOperationsNotes'])
                ->middleware(['permission:bookings.update', DenyCustomerPortalLegacyBookingActions::class]);
            Route::get('bookings/{bookingId}', [BookingFlowController::class, 'getBookingDetails'])
                ->middleware(['permission:bookings.view|bookings.view-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::post('bookings/{bookingId}/recurring/cancel', [BookingFlowController::class, 'cancelRecurringBooking'])
                ->middleware(['permission:bookings.delete|bookings.delete-assigned', DenyCustomerPortalLegacyBookingActions::class]);
            Route::delete('bookings/{bookingId}', [BookingFlowController::class, 'deleteBooking'])
                ->middleware(['permission:bookings.delete|bookings.delete-assigned', DenyCustomerPortalLegacyBookingActions::class]);

            // Bulk operations
            Route::post('bookings/bulk-operations', [BookingFlowController::class, 'bulkOperations'])
                ->middleware(['permission:bookings.manage', DenyCustomerPortalLegacyBookingActions::class]);

            // ========================
            // DASHBOARD & ANALYTICS
            // ========================

            // Dashboard statistics
            Route::get('dashboard/stats', [BookingFlowController::class, 'getDashboardStats'])
                ->middleware('permission:dashboard.view');

            // Trending and analytics
            Route::get('analytics/trends', [BookingFlowController::class, 'getBookingTrends'])
                ->middleware('permission:analytics.view');
            Route::get('analytics/revenue', [BookingFlowController::class, 'getRevenueAnalytics'])
                ->middleware('permission:analytics.view');
            Route::get('analytics/utilization', [BookingFlowController::class, 'getUtilizationReports'])
                ->middleware('permission:analytics.view');
            Route::get('analytics/customers', [BookingFlowController::class, 'getCustomerAnalytics'])
                ->middleware('permission:analytics.view');

            // Reports and exports
            Route::post('reports/generate', [ReportsController::class, 'storeGeneratedReport'])
                ->middleware('permission:reports.generate');
            Route::post('exports/bookings', [BookingFlowController::class, 'exportBookings'])
                ->middleware('permission:bookings.export|exports.create|reports.generate');

            // Individual booking analytics
            Route::get('bookings/{bookingId}/analytics', [BookingFlowController::class, 'getBookingAnalytics'])
                ->middleware(['permission:bookings.view|bookings.view-assigned', DenyCustomerPortalLegacyBookingActions::class]);
        });

        // Assignment Management Routes
        Route::group(['prefix' => 'assignments', 'middleware' => 'booking.operations.telemetry'], function () {
            Route::get('{bookingId}/details', [AssignmentController::class, 'getAssignmentDetails'])
                ->whereUuid('bookingId')
                ->middleware('permission:bookings.view');
            Route::post('{bookingId}/payment-link', [AssignmentController::class, 'createBookingPaymentLink'])
                ->whereUuid('bookingId')->middleware('permission:payments.initiate');
            Route::post('{bookingId}/payments/receive', [AssignmentController::class, 'receivePayment'])
                ->whereUuid('bookingId')
                ->middleware('permission:bookings.update');
            Route::post('{bookingId}/payment-schedule', [AssignmentController::class, 'addPaymentScheduleItem'])
                ->whereUuid('bookingId')
                ->middleware('permission:bookings.update');
            Route::post('{bookingId}/additional-hire-charges', [AssignmentController::class, 'addAdditionalHireCharge'])
                ->whereUuid('bookingId')
                ->middleware('permission:bookings.update');
            Route::post('{bookingId}/payment-schedule/generate', [AssignmentController::class, 'generatePaymentSchedule'])
                ->whereUuid('bookingId')
                ->middleware('permission:bookings.update');
            Route::put('{bookingId}/commission-owner', [AssignmentController::class, 'setCommissionOwner'])
                ->whereUuid('bookingId')
                ->middleware(['business.module:sales', 'permission:collection-commissions.manage']);
            Route::post('{bookingId}/security-deposits/{receipt}/refund', [AssignmentController::class, 'refundSecurityDeposit'])
                ->whereUuid('bookingId')
                ->middleware('permission:bookings.update');
            Route::post('swap', [AssignmentController::class, 'performSwap'])
                ->middleware('permission:bookings.update');
            Route::post('swap-approvals/{approvalId}/decide', [AssignmentController::class, 'decideSwapApproval'])
                ->whereUuid('approvalId')->middleware('permission:bookings.approve');
            Route::post('breakdown', [AssignmentController::class, 'recordBreakdown'])
                ->middleware('permission:bookings.update');
        });
        Route::get('collection-commissions', [CollectionCommissionController::class, 'index'])
            ->middleware(['business.module:sales', 'permission:collection-commissions.view']);
        Route::get('collection-commissions/me', [CollectionCommissionController::class, 'me'])
            ->middleware(['business.module:sales', 'permission:collection-commissions.view']);
        Route::post('collection-commissions/mark-paid', [CollectionCommissionController::class, 'markPaid'])
            ->middleware(['business.module:sales', 'permission:collection-commissions.pay']);

        Route::get('bookings/active-trips', [BookingObservabilityController::class, 'activeTrips'])
            ->middleware('permission:bookings.view');
        Route::get('bookings/pickup-reliability', [BookingObservabilityController::class, 'pickupReliability'])
            ->middleware('permission:analytics.view');
        Route::get('bookings/customer-change-requests', [CustomerPortalBookingController::class, 'changeRequests'])
            ->middleware('permission:bookings.view');
        Route::post('bookings/customer-change-requests/{activityId}/decision', [CustomerPortalBookingController::class, 'decideChangeRequest'])
            ->whereUuid('activityId')->middleware('permission:bookings.update');
        Route::post('bookings/customer-change-requests/{activityId}/claim', [CustomerPortalBookingController::class, 'claimChangeRequest'])
            ->whereUuid('activityId')->middleware('permission:bookings.update');

        Route::prefix('bookings/{booking}')->middleware('booking.operations.telemetry')->group(function () {
            Route::get('trace', [BookingObservabilityController::class, 'trace'])
                ->middleware(['ensure.internal:staff', 'permission:bookings.view|bookings.view-assigned']);
            Route::get('tracking-summary', [BookingObservabilityController::class, 'trackingSummary'])
                ->middleware('permission:bookings.view');
            Route::get('route-replay', [BookingObservabilityController::class, 'routeReplay'])
                ->middleware('permission:bookings.tracking_replay');
            Route::get('route-replay/export', [BookingObservabilityController::class, 'exportRouteReplay'])
                ->middleware('permission:bookings.tracking_export');
            Route::get('communications', [BookingObservabilityController::class, 'communications'])
                ->middleware('permission:bookings.view');
            Route::get('documents', [BookingObservabilityController::class, 'documents'])
                ->middleware('permission:bookings.view');
        });

        Route::prefix('financial-settlements')->middleware('booking.operations.telemetry')->group(function () {
            Route::get('dashboard', [FinancialSettlementController::class, 'dashboard'])->middleware('permission:bookings.view|financial-settlements.view');
            Route::get('report/export', [FinancialSettlementController::class, 'exportBillingPeriods'])->middleware(['permission:bookings.view', 'permission:reports.generate']);
            Route::get('driver-cash/open', [FinancialSettlementController::class, 'driverCash'])->middleware('permission:bookings.view');
            Route::get('accounts/{ownerType}/{ownerId}', [FinancialSettlementController::class, 'account'])->whereIn('ownerType', ['customer', 'corporate'])->whereUuid('ownerId')->middleware('permission:bookings.view');
            Route::post('corporates/{corporate}/remittances', [FinancialSettlementController::class, 'receiveCorporateRemittance'])->middleware('permission:financial-settlements.manage');
            Route::post('corporate-remittances/{remittance}/allocate', [FinancialSettlementController::class, 'allocateCorporateRemittance'])->middleware('permission:financial-settlements.manage');
            Route::post('corporate-remittance-allocations/{allocation}/reverse', [FinancialSettlementController::class, 'reverseCorporateRemittanceAllocation'])->middleware('permission:financial-settlements.manage');
            Route::post('driver-cash/settle', [FinancialSettlementController::class, 'settleDriverCash'])->middleware('permission:bookings.update');
            Route::post('driver-cash/{receipt}/dispute', [FinancialSettlementController::class, 'disputeDriverCash'])->middleware('permission:bookings.update');
            Route::post('driver-cash/{receipt}/resolve-dispute', [FinancialSettlementController::class, 'resolveDriverCashDispute'])->middleware('permission:bookings.update');
            Route::get('{financialSettlement}', [FinancialSettlementController::class, 'show'])->middleware('permission:bookings.view|financial-settlements.view');
            Route::post('', [FinancialSettlementController::class, 'store'])->middleware('permission:bookings.update');
            Route::post('{financialSettlement}/issue', [FinancialSettlementController::class, 'issue'])->middleware('permission:bookings.update');
            Route::post('{financialSettlement}/payments', [FinancialSettlementController::class, 'receivePayment'])->middleware('permission:bookings.update');
            Route::patch('{financialSettlement}/follow-up', [FinancialSettlementController::class, 'followUp'])->middleware('permission:financial-settlements.follow-up');
            Route::post('{financialSettlement}/adjustments', [FinancialSettlementController::class, 'adjust'])->middleware('permission:bookings.update');
            Route::post('{financialSettlement}/dispute', [FinancialSettlementController::class, 'dispute'])->middleware('permission:bookings.update');
            Route::post('{financialSettlement}/resolve-dispute', [FinancialSettlementController::class, 'resolveDispute'])->middleware('permission:bookings.update');
            Route::get('{financialSettlement}/audit', [FinancialSettlementController::class, 'audit'])->middleware('permission:bookings.view|financial-settlements.view');
            Route::get('{financialSettlement}/invoice', [FinancialSettlementController::class, 'downloadInvoice'])->middleware('permission:bookings.view|financial-settlements.view');
        });

        // Booking Item Assignment (inline from booking list)
        Route::post('booking-items/{bookingItem}/assign', [BookingAssignmentController::class, 'createBookingAssignment'])
            ->middleware('permission:bookings.create');

        // Booking Lifecycle Management Routes
        Route::group(['prefix' => 'booking-lifecycle', 'middleware' => 'booking.operations.telemetry'], function () {
            Route::get('extension-requests', [BookingExtensionController::class, 'index'])
                ->middleware(['permission:bookings.view', 'permission:bookings.assign']);
            Route::post('extension-requests/{extensionId}/decision', [BookingExtensionController::class, 'decide'])
                ->middleware('permission:bookings.assign');
            Route::post('booking-items/{bookingItemId}/extension-requests', [BookingExtensionController::class, 'store'])
                ->middleware('permission:bookings.update');
            Route::get('{bookingId}/summary', [BookingLifecycleController::class, 'getLifecycleSummary'])
                ->middleware('permission:bookings.view');
            Route::get('{bookingId}/ongoing-details', [BookingLifecycleController::class, 'getOngoingDetails'])
                ->middleware('permission:bookings.view');
            Route::get('{bookingId}/dispatch-details', [BookingLifecycleController::class, 'getDispatchDetails'])
                ->middleware('permission:bookings.view');
            Route::get('{bookingId}/qc-details', [BookingLifecycleController::class, 'getQCDetails'])
                ->middleware('permission:bookings.view');
            Route::get('inspectors/available', [BookingLifecycleController::class, 'getAvailableInspectors'])
                ->middleware('permission:bookings.view');

            Route::post('dispatch-vehicle', [BookingLifecycleController::class, 'dispatchVehicle'])
                ->middleware('permission:bookings.dispatch');
            Route::post('process-return', [BookingLifecycleController::class, 'processReturn'])
                ->middleware('permission:bookings.process_return');
            Route::post('record-return-no-show', [BookingLifecycleController::class, 'recordReturnNoShow'])
                ->middleware('permission:bookings.process_return');
            Route::post('start-qc-inspection', [BookingLifecycleController::class, 'startQCInspection'])
                ->middleware('permission:bookings.qc_inspect');
            Route::post('complete-qc-inspection', [BookingLifecycleController::class, 'completeQCInspection'])
                ->middleware('permission:bookings.qc_inspect');
            Route::post('complete-repairs', [BookingLifecycleController::class, 'completeRepairs'])
                ->middleware('permission:bookings.complete_repairs');
            Route::post('request-replacement', [BookingLifecycleController::class, 'requestReplacement'])
                ->middleware('permission:bookings.update');
            Route::post('close-replacement-request', [BookingLifecycleController::class, 'closeReplacementRequest'])
                ->middleware('permission:bookings.update');
            Route::post('complete-booking', [BookingLifecycleController::class, 'completeBooking'])
                ->middleware('permission:bookings.complete');
            Route::post('complete-post-trip-maintenance', [BookingLifecycleController::class, 'completePostTripMaintenance'])
                ->middleware('permission:vehicle-maintenance-records.edit');
            Route::post('{bookingId}/force-complete', [BookingLifecycleController::class, 'forceCompleteBooking'])
                ->middleware('permission:bookings.complete');
            Route::post('check-vehicle-availability', [BookingLifecycleController::class, 'checkVehicleAvailability'])
                ->middleware('permission:bookings.view');
            Route::get('maintenance-blocks', [BookingLifecycleController::class, 'getMaintenanceBlocks'])
                ->middleware('permission:bookings.view');
            Route::post('update-availability-pool', [BookingLifecycleController::class, 'updateAvailabilityPool'])
                ->middleware('permission:bookings.update');
        });

        Route::group([
            'prefix' => 'public/booking-flow',
            'middleware' => ['throttle:60,1'], // Rate limiting for public endpoints
        ], function () {

            // Public availability checking (with limited data)
            Route::get('check-availability', [BookingFlowController::class, 'getAvailableVehicleGroups'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');
            Route::post('estimate-pricing', [BookingFlowController::class, 'calculatePricing'])
                ->middleware('permission:bookings.view|bookings.view-assigned|bookings.create|bookings.update|bookings.edit-assigned');

            // Self-service booking submission
            Route::post('submit-booking-request', [BookingFlowController::class, 'submitBookingForApproval'])
                ->middleware('permission:bookings.create');
        });
        Route::apiResource('booking-channels', BookingChannelController::class);
        Route::apiResource('booking-statuses', BookingStatusController::class);
    });

    Route::group([
        'prefix' => 'admin/booking-flow',
        'middleware' => ['role:admin,manager'],
    ], function () {

        // Advanced administrative features
        Route::get('system-availability-overview', [BookingFlowController::class, 'getAvailableVehicleGroups']);
        Route::get('approval-queue', [BookingFlowController::class, 'getApprovalStatus']);

        // Bulk operations
        Route::post('bulk-pricing-updates', [BookingFlowController::class, 'calculatePricing']);
        Route::post('bulk-approval-processing', [BookingFlowController::class, 'requestManagerApproval']);

        // System configuration
        Route::post('update-dynamic-pricing-rules', [BookingFlowController::class, 'getDynamicPricingAdjustments']);
        Route::post('configure-approval-workflows', [BookingFlowController::class, 'getApprovalStatus']);
    });


    Route::group([
        'prefix' => 'mobile/booking-flow',
    ], function () {

        // Mobile-optimized endpoints
        Route::get('quick-availability', [BookingFlowController::class, 'getAvailableVehicleGroups'])
            ->middleware('permission:bookings.view');
        Route::post('quick-booking', [BookingFlowController::class, 'confirmBooking'])
            ->middleware('permission:bookings.create');

        // Mobile-specific features
        Route::post('location-based-suggestions', [BookingFlowController::class, 'getAlternativeSuggestions'])
            ->middleware('permission:bookings.view');
        Route::get('nearby-vehicles', [BookingFlowController::class, 'getAvailableVehiclesInGroup'])
            ->middleware('permission:bookings.view');
        Route::post('instant-booking', [BookingFlowController::class, 'confirmBooking'])
            ->middleware('permission:bookings.create');
    });

    Route::group([
        'prefix' => 'integration/booking-flow',
        'middleware' => ['throttle:api'],
    ], function () {

        // API for external booking systems
        Route::post('external-availability-check', [BookingFlowController::class, 'getAvailableVehicleGroups'])
            ->middleware('permission:api.external');
        Route::post('external-pricing-quote', [BookingFlowController::class, 'calculatePricing'])
            ->middleware('permission:api.external');
        Route::post('external-booking-submission', [BookingFlowController::class, 'submitBookingForApproval'])
            ->middleware('permission:api.external');

        // Webhook endpoints
        Route::post('booking-status-webhook', [BookingFlowController::class, 'getApprovalStatus'])
            ->middleware('permission:api.webhooks');
        Route::post('pricing-update-webhook', [BookingFlowController::class, 'getDynamicPricingAdjustments'])
            ->middleware('permission:api.webhooks');
    });

    if (app()->environment(['local', 'staging'])) {
        Route::group([
            'prefix' => 'dev/booking-flow',
        ], function () {

            // Development utilities
            Route::get('test-availability', [BookingFlowController::class, 'getAvailableVehicleGroups']);
            Route::post('test-pricing', [BookingFlowController::class, 'calculatePricing']);
            Route::post('test-conflicts/{vehicleId}', [BookingFlowController::class, 'checkVehicleConflicts']);
            Route::post('test-approval-flow', [BookingFlowController::class, 'submitBookingForApproval']);

            // Mock data endpoints
            Route::get('mock-vehicle-data', [BookingFlowController::class, 'getAvailableVehiclesInGroup']);
            Route::get('mock-driver-data', [BookingFlowController::class, 'getAvailableDrivers']);
        });
    }
    /*
    |--------------------------------------------------------------------------
    | Gamification Routes
    |--------------------------------------------------------------------------
    */

    Route::prefix('users/{user}')->group(function () {
        Route::get('points', [GamificationController::class, 'getUserPoints']);
        Route::get('reputation', [GamificationController::class, 'getUserReputation']);
        Route::post('points/give', [GamificationController::class, 'givePoints'])->middleware('permission:gamification.give-points');
        Route::post('points/undo', [GamificationController::class, 'undoPoints'])->middleware('permission:gamification.undo-points');
        Route::post('points/reset', [GamificationController::class, 'resetPoints'])->middleware('permission:gamification.reset-points');
        Route::get('badges', [GamificationController::class, 'getUserBadges']);
        Route::get('rank', [GamificationController::class, 'getUserRank']);
    });

    Route::get('badges', [GamificationController::class, 'getAllBadges']);
    Route::get('badges/stats', [GamificationController::class, 'getBadgeStats'])->middleware('permission:gamification.stats');
    Route::get('badges/{id}', [GamificationController::class, 'getBadgeDetails'])->whereNumber('id');
    Route::get('leaderboard', [GamificationController::class, 'getLeaderboard']);
    Route::get('reputation/stats', [GamificationController::class, 'getReputationStats'])->middleware('permission:gamification.stats');
    Route::post('points/bulk-give', [GamificationController::class, 'bulkGivePoints'])->middleware('permission:gamification.bulk-give-points');

    /*
    |--------------------------------------------------------------------------
    | Loyalty Program Routes
    |--------------------------------------------------------------------------
    */

    Route::prefix('customers/{customer}/loyalty')->middleware(['permission:loyalty.view|customers.loyalty'])->group(function () {
        Route::get('points', [LoyaltyController::class, 'getCustomerLoyaltyPoints']);
        Route::get('tier', [LoyaltyController::class, 'getCustomerLoyaltyTier']);
        Route::get('history', [LoyaltyController::class, 'getCustomerLoyaltyHistory']);
        Route::post('redeem', [LoyaltyController::class, 'redeemPoints'])->middleware('permission:loyalty.redeem');
    });

    Route::middleware(['permission:loyalty.view|customers.loyalty'])->group(function () {
        Route::get('customers/loyalty/tiers', [LoyaltyController::class, 'getLoyaltyTiers']);
        Route::get('customers/loyalty/stats', [LoyaltyController::class, 'getLoyaltyStats']);
        Route::get('customers/loyalty/leaderboard', [LoyaltyController::class, 'getLoyaltyLeaderboard']);
        Route::get('customers/loyalty/rewards', [LoyaltyController::class, 'getLoyaltyRewards']);
        Route::post('customers/loyalty/rewards', [LoyaltyController::class, 'storeReward'])->middleware('permission:customers.loyalty');
        Route::put('customers/loyalty/rewards/{reward}', [LoyaltyController::class, 'updateReward'])->middleware('permission:customers.loyalty');
        Route::delete('customers/loyalty/rewards/{reward}', [LoyaltyController::class, 'deleteReward'])->middleware('permission:customers.loyalty');
        Route::post('customers/loyalty/rewards/{reward}/status', [LoyaltyController::class, 'updateRewardStatus'])->middleware('permission:customers.loyalty');
        Route::get('customers/loyalty/rewards/{reward}/redemptions', [LoyaltyController::class, 'getRewardRedemptions']);
        Route::get('customers/loyalty/activity', [LoyaltyController::class, 'getLoyaltyActivity']);
        Route::get('customers/loyalty/export', [LoyaltyController::class, 'exportLoyaltyData']);
    });

    /*
    |--------------------------------------------------------------------------
    | Analytics Routes
    |--------------------------------------------------------------------------
    */

    Route::prefix('analytics')->middleware(['permission:analytics.view'])->group(function () {
        Route::get('dashboard', [AnalyticsController::class, 'getDashboardStats'])->middleware('permission:analytics.dashboard');
        Route::get('booking-trends', [AnalyticsController::class, 'getBookingTrends'])->middleware('permission:analytics.bookings');
        Route::get('revenue-stats', [AnalyticsController::class, 'getRevenueStats'])->middleware('permission:analytics.revenue');
        Route::get('customer-analytics', [AnalyticsController::class, 'getCustomerAnalytics'])->middleware('permission:analytics.customers');
        Route::get('driver-performance', [AnalyticsController::class, 'getDriverPerformance'])->middleware('permission:analytics.drivers');
        Route::get('vehicle-utilization', [AnalyticsController::class, 'getVehicleUtilization'])->middleware('permission:analytics.vehicles');
        Route::get('agent-performance', [AnalyticsController::class, 'getAgentPerformance'])->middleware('permission:analytics.agents');
    });

    /*
    |--------------------------------------------------------------------------
    | Notification Routes
    |--------------------------------------------------------------------------
    */

    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'getUserNotifications']);
        Route::post('mark-read/{id}', [NotificationController::class, 'markAsRead']);
        Route::post('{id}/dismiss', [NotificationController::class, 'dismiss']);
        Route::post('mark-all-read', [NotificationController::class, 'markAllAsRead']);
        Route::delete('{id}', [NotificationController::class, 'deleteNotification']);
        Route::get('unread-count', [NotificationController::class, 'getUnreadCount']);
        Route::post('send', [NotificationController::class, 'sendNotification'])->middleware('permission:notifications.send');
        Route::post('broadcast', [NotificationController::class, 'broadcastNotification'])->middleware('permission:notifications.broadcast');
        Route::post('schedule', [NotificationController::class, 'scheduleNotification'])->middleware('permission:notifications.schedule');
        Route::post('email', [NotificationController::class, 'sendEmailNotification'])->middleware('permission:notifications.email');
        Route::get('email-templates', [NotificationController::class, 'getEmailTemplates'])->middleware('permission:notifications.templates');
        Route::post('email-templates', [NotificationController::class, 'createEmailTemplate'])->middleware('permission:notifications.create-template');
    });

    /*
    |--------------------------------------------------------------------------
    | File Upload Routes
    |--------------------------------------------------------------------------
    */

    Route::prefix('files')->group(function () {
        Route::get('/', [FileUploadController::class, 'index'])->name('api.files.index');
        Route::patch('/{id}', [FileUploadController::class, 'updateFile'])->name('api.files.update');
        Route::post('/upload', [FileUploadController::class, 'uploadFile'])
            ->name('api.files.upload');

        // Get file details
        Route::get('/{id}', [FileUploadController::class, 'getFile'])
            ->name('api.files.show');

        // Delete file
        Route::delete('/{id}', [FileUploadController::class, 'deleteFile'])
            ->name('api.files.delete');

        // Serve/proxy file content (for private files or S3 proxying)
        Route::get('/serve/{path}', [FileUploadController::class, 'serveFile'])
            ->where('path', '.*')
            ->name('api.files.serve');
    });

    /*
    |--------------------------------------------------------------------------
    | Payment Routes
    |--------------------------------------------------------------------------
    */

    Route::prefix('payments')->group(function () {
        Route::post('initiate', [PaymentController::class, 'initiatePayment'])->middleware('permission:payments.initiate');
        Route::post('callback', [PaymentController::class, 'paymentCallback'])->middleware('permission:payments.callback');
        Route::get('{id}/status', [PaymentController::class, 'getPaymentStatus'])->middleware('permission:payments.view');
        Route::post('{id}/refund', [PaymentController::class, 'refundPayment'])->middleware('permission:payments.refund');
        Route::get('methods', [PaymentController::class, 'getPaymentMethods'])->middleware('permission:payments.methods');
    });

    Route::prefix('payment-transactions')->middleware(['permission:payments.transactions'])->group(function () {
        Route::get('/', [PaymentController::class, 'getPaymentTransactions']);
        Route::get('refunds/reconciliation', [PaymentController::class, 'getRefundReconciliationQueue']);
        Route::get('initiations/reconciliation', [PaymentController::class, 'getPaymentInitiationReconciliationQueue']);
        Route::get('{id}', [PaymentController::class, 'getTransactionDetails']);
        Route::post('{id}/refund', [PaymentController::class, 'refundTransaction'])->middleware('permission:payments.refund');
    });

    Route::prefix('invoices')->group(function () {
        Route::get('/', [InvoiceController::class, 'adminIndex']);
        Route::get('{id}', [InvoiceController::class, 'show']);
        Route::get('{id}/download', [InvoiceController::class, 'download']);
        Route::post('{id}/regenerate', [InvoiceController::class, 'regenerate']);
        Route::post('{id}/send', [InvoiceController::class, 'send']);
        Route::post('{id}/void', [InvoiceController::class, 'void']);
    });
    Route::prefix('bookings/{bookingId}/invoices')->group(function () {
        Route::get('/', [InvoiceController::class, 'index']);
        Route::post('generate', [InvoiceController::class, 'generate']);
    });

    /*
    |--------------------------------------------------------------------------
    | Corporate Portal Routes
    |--------------------------------------------------------------------------
    |
    | These routes are for corporate portal users (employees, coordinators,
    | admins). All routes are scoped to the authenticated user's corporate
    | via the EnsureCorporateContext middleware.
    |
    */

    Route::prefix('corporate')->middleware(['ensure.corporate'])->group(function () {
        Route::get('workspace', [CorporateWorkspaceController::class, 'dashboard'])
            ->middleware('permission:corporate.view');
        Route::get('booking-configuration', [CorporateWorkspaceController::class, 'bookingConfiguration']);
        // Department Management
        Route::get('departments', [CorporateDepartmentController::class, 'index']);
        Route::post('departments', [CorporateDepartmentController::class, 'store'])->middleware('permission:manage_departments');
        Route::put('departments/{id}', [CorporateDepartmentController::class, 'update'])->middleware('permission:manage_departments');
        Route::delete('departments/{id}', [CorporateDepartmentController::class, 'destroy'])->middleware('permission:manage_departments');

        // Division Management (nested under departments for index/store)
        Route::get('departments/{department}/divisions', [CorporateDivisionController::class, 'index']);
        Route::post('departments/{department}/divisions', [CorporateDivisionController::class, 'store']);
        Route::put('divisions/{id}', [CorporateDivisionController::class, 'update']);
        Route::delete('divisions/{id}', [CorporateDivisionController::class, 'destroy']);

        // Employee Management
        Route::get('employees', [CorporateEmployeeController::class, 'index']);
        Route::get('employee-reference-options', [CorporateEmployeeController::class, 'referenceOptions']);
        Route::post('employees', [CorporateEmployeeController::class, 'store'])->middleware('permission:manage_employees');
        Route::get('employees/{id}', [CorporateEmployeeController::class, 'show']);
        Route::put('employees/{id}', [CorporateEmployeeController::class, 'update']);
        Route::post('employees/{id}/activate', [CorporateEmployeeController::class, 'activate']);
        Route::post('employees/{id}/deactivate', [CorporateEmployeeController::class, 'deactivate']);
        Route::post('employees/{id}/role', [CorporateEmployeeController::class, 'assignRole']);
        Route::post('employees/{id}/access-link', [CorporateEmployeeController::class, 'sendAccessLink'])->middleware(['permission:manage_employees', 'throttle:5,1']);

        // Role Management
        Route::get('roles', [CorporateRoleController::class, 'index']);
        Route::post('roles', [CorporateRoleController::class, 'store']);
        Route::put('roles/{id}', [CorporateRoleController::class, 'update']);
        Route::delete('roles/{id}', [CorporateRoleController::class, 'destroy']);
        Route::get('permissions', [CorporateRoleController::class, 'permissions']);

        // Corporate Profile
        Route::get('profile', function (Request $request) {
            $corporate = Corporate::findOrFail($request->corporate_id);

            return response()->json([
                'status' => 'success',
                'data' => [
                    'corporate' => [
                        'id' => $corporate->id,
                        'name' => $corporate->name,
                        'contact_email' => $corporate->contact_email,
                        'contact_phone' => $corporate->contact_phone,
                        'billing_address' => $corporate->billing_address,
                        'is_active' => $corporate->is_active,
                        'approval_required' => $corporate->approval_required,
                        'approval_mode' => $corporate->approval_mode ?? 'role',
                        'approval_role_ids' => $corporate->approval_role_ids ?? [],
                        'approval_employee_ids' => $corporate->approval_employee_ids ?? [],
                        'exempt_coordinator_from_approval' => $corporate->exempt_coordinator_from_approval,
                        'coordinator_can_view_payments' => $corporate->coordinator_can_view_payments,
                        'booking_vehicle_display' => $corporate->booking_vehicle_display ?? 'vehicle_class',
                        'portal_setup_complete' => $corporate->departments()->exists()
                            && $corporate->employees()->where('is_active', true)->exists(),
                    ],
                ],
            ]);
        })->middleware('permission:manage_employees');
        Route::patch('profile', [CorporateWorkspaceController::class, 'updateProfile'])
            ->middleware('permission:manage_employees');
        Route::get('approval-options', [CorporateWorkspaceController::class, 'approvalOptions'])
            ->middleware('permission:manage_employees');

        Route::get('service-types', function (Request $request) {
            $corporate = Corporate::findOrFail($request->corporate_id);
            $serviceTypes = $corporate->serviceTypes()
                ->where('service_types.is_active', true)
                ->where(fn ($query) => $query->where('service_types.is_portal_hidden', false)->orWhereNull('service_types.is_portal_hidden'))
                ->where(fn ($query) => $query->where('service_types.is_internal', false)->orWhereNull('service_types.is_internal'))
                ->orderBy('service_types.priority')
                ->orderBy('service_types.name')
                ->get();

            return ServiceTypeResource::collection($serviceTypes);
        })->middleware('permission:create_bookings|bookings.create|staff-transport.view|staff-transport.manage|staff-transport.override|staff-transport.generate|view_all_bookings');

        // Staff Transport
        Route::prefix('staff-transport')->group(function () {
            Route::get('setup-status', [CorporateStaffTransportController::class, 'setupStatus']);
            Route::get('employees', [CorporateStaffTransportController::class, 'employeeOptions']);
            Route::get('locations', [CorporateStaffTransportController::class, 'locations']);
            Route::post('locations', [CorporateStaffTransportController::class, 'storeLocation']);
            Route::get('programs', [CorporateStaffTransportController::class, 'programs']);
            Route::post('programs', [CorporateStaffTransportController::class, 'storeProgram']);
            Route::put('programs/{program}', [CorporateStaffTransportController::class, 'updateProgram']);

            Route::get('programs/{program}/shifts', [CorporateStaffTransportController::class, 'shifts']);
            Route::post('programs/{program}/shifts', [CorporateStaffTransportController::class, 'storeShift']);
            Route::put('programs/{program}/shifts/{shift}', [CorporateStaffTransportController::class, 'updateShift']);
            Route::delete('programs/{program}/shifts/{shift}', [CorporateStaffTransportController::class, 'deleteShift']);

            Route::get('programs/{program}/routes', [CorporateStaffTransportController::class, 'routes']);
            Route::post('programs/{program}/routes', [CorporateStaffTransportController::class, 'storeRoute']);
            Route::put('programs/{program}/routes/{route}', [CorporateStaffTransportController::class, 'updateRoute']);
            Route::delete('programs/{program}/routes/{route}', [CorporateStaffTransportController::class, 'deleteRoute']);

            Route::get('programs/{program}/routes/{route}/members', [CorporateStaffTransportController::class, 'members']);
            Route::post('programs/{program}/routes/{route}/members', [CorporateStaffTransportController::class, 'storeMember']);
            Route::put('programs/{program}/routes/{route}/members/{member}', [CorporateStaffTransportController::class, 'updateMember']);
            Route::delete('programs/{program}/routes/{route}/members/{member}', [CorporateStaffTransportController::class, 'deleteMember']);

            Route::post('roster/build', [CorporateStaffTransportController::class, 'buildRoster']);
            Route::get('roster', [CorporateStaffTransportController::class, 'roster']);
            Route::get('my-calendar', [CorporateStaffTransportController::class, 'myCalendar']);
            Route::post('my-calendar/{participation}/status', [CorporateStaffTransportController::class, 'setMyParticipation']);
            Route::post('roster/{participation}/status', [CorporateStaffTransportController::class, 'setParticipation']);
            Route::post('generate', [CorporateStaffTransportController::class, 'generate']);
            Route::get('logs', [CorporateStaffTransportController::class, 'logs']);
            Route::get('generated-bookings/{booking}', [CorporateStaffTransportController::class, 'generatedBooking']);
        });

        // Booking Management
        Route::get('bookings/my', [CorporateBookingController::class, 'myBookings']);
        Route::get('booking-employees', [CorporateBookingController::class, 'bookingEmployees']);
        Route::get('booking-employee-options', [CorporateBookingController::class, 'bookingEmployeeOptions']);
        Route::get('bookings/export', [CorporateBookingController::class, 'export']);
        Route::get('bookings/stats', [CorporateBookingController::class, 'stats']);
        Route::get('bookings', [CorporateBookingController::class, 'index']);
        Route::post('bookings', [CorporateBookingController::class, 'store']);
        Route::post('bookings/for-employee', [CorporateBookingController::class, 'storeForEmployee']);
        Route::post('bookings/{id}/recurring/cancel', [CorporateBookingController::class, 'cancelRecurring']);
        Route::get('bookings/{id}/live-progress', [CorporateBookingController::class, 'liveProgress']);
        Route::get('bookings/{id}/timeline', [CorporateBookingController::class, 'timeline']);
        Route::post('bookings/{id}/contractual-distance-override', [CorporateBookingController::class, 'overrideContractualDistance'])
            ->middleware('permission:approve_bookings');
        Route::get('bookings/{id}', [CorporateBookingController::class, 'show'])->whereUuid('id');

        // Approval Management
        Route::get('approvals', [CorporateApprovalController::class, 'index']);
        Route::post('approvals/{bookingId}/approve', [CorporateApprovalController::class, 'approve']);
        Route::post('approvals/{bookingId}/reject', [CorporateApprovalController::class, 'reject']);

        // Audit Log
        Route::get('audit-logs', [CorporateAuditLogController::class, 'index']);

        // Reports
        Route::get('reports/employee-options', [CorporateReportController::class, 'employeeOptions']);
        Route::get('reports/booking-history', [CorporateReportController::class, 'bookingHistory']);
        Route::get('reports/summary-stats', [CorporateReportController::class, 'summaryStats']);
        Route::get('reports/export', [CorporateReportController::class, 'exportCsv']);
        Route::get('reports/management', [CorporateManagementReportController::class, 'show']);
        Route::get('reports/management/export/{format}', [CorporateManagementReportController::class, 'export'])->whereIn('format', ['csv', 'xls', 'pdf']);
        Route::get('report-schedules/{schedule}/runs', [CorporateReportScheduleController::class, 'runs'])->whereUuid('schedule');
        Route::apiResource('report-schedules', CorporateReportScheduleController::class)->only(['index', 'store', 'update', 'destroy']);

        // Corporate finance projection (finance-permission protected)
        Route::get('finance/account', [CorporateFinanceController::class, 'account']);
        Route::get('finance/billing-periods', [CorporateFinanceController::class, 'billingPeriods']);
        Route::post('finance/settlements/{settlement}/webxpay', [CorporateFinanceController::class, 'payInvoice'])->whereUuid('settlement');
        Route::get('finance/settlements/{settlement}', [CorporateFinanceController::class, 'show'])->whereUuid('settlement');
        Route::get('finance/settlements/{settlement}/invoice', [CorporateFinanceController::class, 'invoice'])->whereUuid('settlement');
        Route::get('finance/settlements/{settlement}/statement', [CorporateFinanceController::class, 'statement'])->whereUuid('settlement');

        // Vehicle Groups (read-only for corporate users)
        Route::get('vehicle-groups', function (Request $request) {
            $corporate = Corporate::findOrFail($request->corporate_id);
            $vehicleGroups = $corporate->vehicleGroups()->get();

            return response()->json([
                'status' => 'success',
                'data' => ['vehicle_groups' => $vehicleGroups],
            ]);
        })->middleware('permission:staff-transport.view|staff-transport.manage|staff-transport.override|staff-transport.generate|view_all_bookings');
    });

    /*
    |--------------------------------------------------------------------------
    | System Admin — Corporate Management Routes
    |--------------------------------------------------------------------------
    */

    Route::prefix('admin/corporates')->middleware('corporate.business')->group(function () {
        Route::get('/', [CorporateController::class, 'index']);
        Route::post('/', [CorporateController::class, 'store']);
        Route::get('{corporate}', [CorporateController::class, 'show']);
        Route::put('{corporate}', [CorporateController::class, 'update']);
        Route::post('{corporate}/activate', [CorporateController::class, 'activate']);
        Route::post('{corporate}/deactivate', [CorporateController::class, 'deactivate']);
        Route::post('{corporate}/vehicle-groups', [CorporateController::class, 'assignVehicleGroups']);
        Route::delete('{corporate}/vehicle-groups/{vehicleGroupId}', [CorporateController::class, 'removeVehicleGroup']);
        Route::get('{corporate}/service-types', [CorporateController::class, 'serviceTypes'])
            ->middleware('permission:corporates.view');
        Route::post('{corporate}/service-types', [CorporateController::class, 'assignServiceTypes'])
            ->middleware('permission:corporates.manage');
        Route::post('{corporate}/initial-admin', [CorporateController::class, 'createInitialAdmin']);

        Route::middleware('ensure.internal')->group(function () {
            Route::get('{corporate}/billing/terms', [CorporateMonthlyBillingController::class, 'terms'])->middleware('permission:corporates.view|corporates.manage');
            Route::post('{corporate}/billing/terms', [CorporateMonthlyBillingController::class, 'storeTerms'])->middleware('permission:corporates.manage');
            Route::patch('{corporate}/billing/terms/{term}/end', [CorporateMonthlyBillingController::class, 'endTerms'])->whereUuid('term')->middleware('permission:corporates.manage');
            Route::post('{corporate}/billing/preview', [CorporateMonthlyBillingController::class, 'preview'])->middleware('permission:bookings.view');
            Route::post('{corporate}/billing/generate', [CorporateMonthlyBillingController::class, 'generate'])->middleware('permission:bookings.update');
            Route::post('{corporate}/billing/settlements/{settlement}/issue', [CorporateMonthlyBillingController::class, 'issue'])->whereUuid('settlement')->middleware('permission:bookings.update');
            Route::get('{corporate}/distance-pricing-policy', [CorporateDistancePolicyController::class, 'show']);
            Route::put('{corporate}/distance-pricing-policy', [CorporateDistancePolicyController::class, 'update']);
            Route::get('{corporate}/distance-pricing-policy/services', [CorporateDistancePolicyController::class, 'services']);
            Route::get('{corporate}/distance-pricing-policy/locations', [CorporateDistancePolicyController::class, 'locations']);
            Route::get('{corporate}/distance-pricing-policy/location-options', [CorporateDistancePolicyController::class, 'locationOptions']);
            Route::post('{corporate}/distance-pricing-policy/locations', [CorporateDistancePolicyController::class, 'storeLocation']);
            Route::put('{corporate}/distance-pricing-policy/locations/{location}', [CorporateDistancePolicyController::class, 'updateLocation']);
            Route::post('{corporate}/distance-pricing-policy/preview', [CorporateDistancePolicyController::class, 'preview']);
            Route::put('{corporate}/distance-pricing-policy/services/{serviceType}', [CorporateDistancePolicyController::class, 'updateService']);
        });

        // Admin sub-resource routes for departments, divisions, employees, bookings
        Route::get('{corporate}/departments', [AdminCorporateDepartmentController::class, 'index']);
        Route::post('{corporate}/departments', [AdminCorporateDepartmentController::class, 'store']);
        Route::get('{corporate}/departments/{department}', [AdminCorporateDepartmentController::class, 'show']);
        Route::put('{corporate}/departments/{department}', [AdminCorporateDepartmentController::class, 'update']);
        Route::delete('{corporate}/departments/{department}', [AdminCorporateDepartmentController::class, 'destroy']);

        Route::get('{corporate}/departments/{department}/divisions', [AdminCorporateDivisionController::class, 'index']);
        Route::post('{corporate}/departments/{department}/divisions', [AdminCorporateDivisionController::class, 'store']);
        Route::put('{corporate}/divisions/{division}', [AdminCorporateDivisionController::class, 'update']);
        Route::delete('{corporate}/divisions/{division}', [AdminCorporateDivisionController::class, 'destroy']);

        Route::get('{corporate}/employees', [AdminCorporateEmployeeController::class, 'index']);
        Route::post('{corporate}/employees', [AdminCorporateEmployeeController::class, 'store']);
        Route::get('{corporate}/employees/{id}', [AdminCorporateEmployeeController::class, 'show']);
        Route::put('{corporate}/employees/{id}', [AdminCorporateEmployeeController::class, 'update']);
        Route::post('{corporate}/employees/{id}/activate', [AdminCorporateEmployeeController::class, 'activate']);
        Route::post('{corporate}/employees/{id}/deactivate', [AdminCorporateEmployeeController::class, 'deactivate']);
        Route::post('{corporate}/employees/{id}/role', [AdminCorporateEmployeeController::class, 'assignRole']);
        Route::delete('{corporate}/employees/{id}', [AdminCorporateEmployeeController::class, 'destroy']);
        Route::post('{corporate}/employees/{id}/access-link', [AdminCorporateEmployeeController::class, 'sendAccessLink'])->middleware('throttle:5,1');

        Route::get('{corporate}/roles', [AdminCorporateRoleController::class, 'index']);
        Route::post('{corporate}/roles', [AdminCorporateRoleController::class, 'store']);
        Route::get('{corporate}/roles/permissions', [AdminCorporateRoleController::class, 'permissions']);
        Route::put('{corporate}/roles/{id}', [AdminCorporateRoleController::class, 'update']);
        Route::delete('{corporate}/roles/{id}', [AdminCorporateRoleController::class, 'destroy']);

        Route::post('{corporate}/bookings/for-employee', [AdminCorporateBookingController::class, 'storeForEmployee']);

        Route::prefix('{corporate}/staff-transport')->group(function () {
            Route::get('programs', [CorporateStaffTransportController::class, 'programs']);
            Route::post('programs', [CorporateStaffTransportController::class, 'storeProgram']);
            Route::put('programs/{program}', [CorporateStaffTransportController::class, 'updateProgram']);
            Route::get('programs/{program}/shifts', [CorporateStaffTransportController::class, 'shifts']);
            Route::post('programs/{program}/shifts', [CorporateStaffTransportController::class, 'storeShift']);
            Route::put('programs/{program}/shifts/{shift}', [CorporateStaffTransportController::class, 'updateShift']);
            Route::delete('programs/{program}/shifts/{shift}', [CorporateStaffTransportController::class, 'deleteShift']);
            Route::get('programs/{program}/routes', [CorporateStaffTransportController::class, 'routes']);
            Route::post('programs/{program}/routes', [CorporateStaffTransportController::class, 'storeRoute']);
            Route::put('programs/{program}/routes/{route}', [CorporateStaffTransportController::class, 'updateRoute']);
            Route::delete('programs/{program}/routes/{route}', [CorporateStaffTransportController::class, 'deleteRoute']);
            Route::get('programs/{program}/routes/{route}/members', [CorporateStaffTransportController::class, 'members']);
            Route::post('programs/{program}/routes/{route}/members', [CorporateStaffTransportController::class, 'storeMember']);
            Route::put('programs/{program}/routes/{route}/members/{member}', [CorporateStaffTransportController::class, 'updateMember']);
            Route::delete('programs/{program}/routes/{route}/members/{member}', [CorporateStaffTransportController::class, 'deleteMember']);
            Route::post('roster/build', [CorporateStaffTransportController::class, 'buildRoster']);
            Route::get('roster', [CorporateStaffTransportController::class, 'roster']);
            Route::get('my-calendar', [CorporateStaffTransportController::class, 'myCalendar']);
            Route::post('my-calendar/{participation}/status', [CorporateStaffTransportController::class, 'setMyParticipation']);
            Route::post('roster/{participation}/status', [CorporateStaffTransportController::class, 'setParticipation']);
            Route::post('generate', [CorporateStaffTransportController::class, 'generate']);
            Route::get('logs', [CorporateStaffTransportController::class, 'logs']);
            Route::get('generated-bookings/{booking}', [CorporateStaffTransportController::class, 'generatedBooking']);
        });
    });
});

/*
|--------------------------------------------------------------------------
| Health Check & Status Routes
|--------------------------------------------------------------------------
|
| These routes provide system health checks and status information
|
*/

Route::post('hr/attendance/ingest', AttendanceIngestionController::class)->middleware(['business.module:hr', 'business.module:hr-attendance-ingestion', 'throttle:60,1']);
Route::get('health', HealthController::class);

/*
|--------------------------------------------------------------------------
| Fallback Routes
|--------------------------------------------------------------------------
|
| These routes handle any unmatched API requests
|
*/

// Admin FAQ Management Routes
Route::middleware(['auth:api'])->group(function () {
    Route::prefix('admin')->group(function () {
        Route::get('faq-categories', [FAQCategoryController::class, 'index'])
            ->middleware('permission:faq-categories.view');
        Route::get('faq-categories/{faqCategory}', [FAQCategoryController::class, 'show'])
            ->middleware('permission:faq-categories.view');
        Route::post('faq-categories', [FAQCategoryController::class, 'store'])
            ->middleware('permission:faq-categories.create');
        Route::put('faq-categories/{faqCategory}', [FAQCategoryController::class, 'update'])
            ->middleware('permission:faq-categories.edit');
        Route::delete('faq-categories/{faqCategory}', [FAQCategoryController::class, 'destroy'])
            ->middleware('permission:faq-categories.delete');
        Route::post('faq-categories/bulk-sort', [FAQCategoryController::class, 'bulkUpdateSort'])
            ->middleware('permission:faq-categories.edit');
        Route::get('faq-categories/{faqCategory}/faqs', [FAQCategoryController::class, 'faqs'])
            ->middleware('permission:faq-categories.view');

        Route::get('faqs/stats', [FAQController::class, 'stats'])
            ->middleware('permission:faqs.view');
        Route::get('faqs', [FAQController::class, 'index'])
            ->middleware('permission:faqs.view');
        Route::get('faqs/{faq}', [FAQController::class, 'show'])
            ->middleware('permission:faqs.view');
        Route::post('faqs', [FAQController::class, 'store'])
            ->middleware('permission:faqs.create');
        Route::put('faqs/{faq}', [FAQController::class, 'update'])
            ->middleware('permission:faqs.edit');
        Route::delete('faqs/{faq}', [FAQController::class, 'destroy'])
            ->middleware('permission:faqs.delete');
        Route::post('faqs/bulk-update', [FAQController::class, 'bulkUpdate'])
            ->middleware('permission:faqs.edit');
        Route::get('faqs/categories/list', [FAQController::class, 'getCategories'])
            ->middleware('permission:faqs.view');

        Route::get('booking-form-tabs', [BookingFormTabController::class, 'index']);
        Route::get('booking-form-tabs/{id}', [BookingFormTabController::class, 'show']);
        Route::put('booking-form-tabs/{id}', [BookingFormTabController::class, 'update'])
            ->middleware('permission:booking-form-tabs.edit');
        Route::post('booking-form-tabs/{id}/toggle', [BookingFormTabController::class, 'toggle'])
            ->middleware('permission:booking-form-tabs.edit');
        Route::post('booking-form-tabs/{id}/default', [BookingFormTabController::class, 'setDefault'])
            ->middleware('permission:booking-form-tabs.edit');
        Route::post('booking-form-tabs/reorder', [BookingFormTabController::class, 'reorder'])
            ->middleware('permission:booking-form-tabs.edit');
        Route::post('booking-form-tabs/bulk-update', [BookingFormTabController::class, 'bulkUpdate'])
            ->middleware('permission:booking-form-tabs.edit');

        // Service Form Configs — DB-driven overrides for DynamicServiceConfigurationService
        Route::get('service-form-configs', [App\Http\Controllers\Api\Admin\ServiceFormConfigController::class, 'index']);
        Route::get('service-form-configs/{serviceCode}', [App\Http\Controllers\Api\Admin\ServiceFormConfigController::class, 'show']);
        Route::post('service-form-configs', [App\Http\Controllers\Api\Admin\ServiceFormConfigController::class, 'store']);
        Route::put('service-form-configs/{serviceCode}', [App\Http\Controllers\Api\Admin\ServiceFormConfigController::class, 'update']);
        Route::delete('service-form-configs/{serviceCode}', [App\Http\Controllers\Api\Admin\ServiceFormConfigController::class, 'destroy']);
    });
});

// Admin Navigation & Footer Management Routes
Route::middleware(['auth:api'])->group(function () {
    Route::prefix('admin')->group(function () {
        // Navigation Menu Management
        Route::middleware(['permission:navigation-menus.view'])->group(function () {
            Route::get('navigation-menus', [NavigationMenuController::class, 'index']);
            Route::get('navigation-menus/{navigationMenu}', [NavigationMenuController::class, 'show']);
            Route::get('navigation-menus/tree/structure', [NavigationMenuController::class, 'tree']);
        });
        Route::post('navigation-menus', [NavigationMenuController::class, 'store'])
            ->middleware('permission:navigation-menus.create');
        Route::put('navigation-menus/{navigationMenu}', [NavigationMenuController::class, 'update'])
            ->middleware('permission:navigation-menus.edit');
        Route::delete('navigation-menus/{navigationMenu}', [NavigationMenuController::class, 'destroy'])
            ->middleware('permission:navigation-menus.delete');
        Route::post('navigation-menus/sort-order', [NavigationMenuController::class, 'updateSortOrder'])
            ->middleware('permission:navigation-menus.edit');
        Route::post('navigation-menus/{navigationMenu}/duplicate', [NavigationMenuController::class, 'duplicate'])
            ->middleware('permission:navigation-menus.create');

        // Footer Link Management
        Route::middleware(['permission:footer-links.view'])->group(function () {
            Route::get('footer-links', [FooterLinkController::class, 'index']);
            Route::get('footer-links/{footerLink}', [FooterLinkController::class, 'show']);
            Route::get('footer-links/grouped/sections', [FooterLinkController::class, 'grouped']);
            Route::get('footer-links/sections/available', [FooterLinkController::class, 'sections']);
            Route::get('footer-links/social/list', [FooterLinkController::class, 'social']);
            Route::get('footer-links/legal/list', [FooterLinkController::class, 'legal']);
            Route::get('footer-links/contact/list', [FooterLinkController::class, 'contact']);
        });
        Route::post('footer-links', [FooterLinkController::class, 'store'])
            ->middleware('permission:footer-links.create');
        Route::put('footer-links/{footerLink}', [FooterLinkController::class, 'update'])
            ->middleware('permission:footer-links.edit');
        Route::delete('footer-links/{footerLink}', [FooterLinkController::class, 'destroy'])
            ->middleware('permission:footer-links.delete');
        Route::post('footer-links/sort-order', [FooterLinkController::class, 'updateSortOrder'])
            ->middleware('permission:footer-links.edit');
        Route::post('footer-links/{footerLink}/duplicate', [FooterLinkController::class, 'duplicate'])
            ->middleware('permission:footer-links.create');
    });
});

// Public Navigation & Footer Routes (No Authentication Required)
Route::prefix('public')->group(function () {
    Route::get('navigation/header', [NavigationMenuController::class, 'tree'])->name('api.navigation.header');
    Route::get('navigation/footer', [NavigationMenuController::class, 'tree'])->name('api.navigation.footer');
    Route::get('footer-links/grouped', [FooterLinkController::class, 'grouped'])->name('api.footer.grouped');
    Route::get('footer-links/social', [FooterLinkController::class, 'social'])->name('api.footer.social');
    Route::get('footer-links/legal', [FooterLinkController::class, 'legal'])->name('api.footer.legal');
    Route::get('footer-links/contact', [FooterLinkController::class, 'contact'])->name('api.footer.contact');
});

/*
|--------------------------------------------------------------------------
| Popup Management Routes
|--------------------------------------------------------------------------
|
| Admin routes for managing marketing popups and public routes for
| displaying popups on the website.
|
*/

// Admin Popup Management Routes (Requires Authentication and Authorization)
Route::middleware(['auth:api'])->group(function () {
    Route::prefix('admin')->group(function () {
        // Popup CRUD operations
        Route::get('popups/statistics', [PopupController::class, 'statistics'])
            ->middleware('permission:popup.view')
            ->name('api.admin.popups.statistics');
        Route::get('popups', [PopupController::class, 'index'])
            ->middleware('permission:popup.view')
            ->name('api.admin.popups.index');
        Route::get('popups/{popup}', [PopupController::class, 'show'])
            ->middleware('permission:popup.view')
            ->name('api.admin.popups.show');
        Route::post('popups', [PopupController::class, 'store'])
            ->middleware('permission:popup.create')
            ->name('api.admin.popups.store');
        Route::put('popups/{popup}', [PopupController::class, 'update'])
            ->middleware('permission:popup.edit')
            ->name('api.admin.popups.update');
        Route::delete('popups/{popup}', [PopupController::class, 'destroy'])
            ->middleware('permission:popup.delete')
            ->name('api.admin.popups.destroy');
        Route::patch('popups/{popup}/toggle', [PopupController::class, 'toggle'])
            ->middleware('permission:popup.update')
            ->name('api.admin.popups.toggle');

    });
});

Route::middleware(['auth:api'])->prefix('admin')->group(function () {
    Route::get('terms', [TermsController::class, 'index'])
        ->middleware('permission:terms.view')->name('api.admin.terms.index');
    Route::get('terms/{id}', [TermsController::class, 'show'])
        ->middleware('permission:terms.view')->name('api.admin.terms.show');
    Route::post('terms', [TermsController::class, 'store'])
        ->middleware('permission:terms.create')->name('api.admin.terms.store');
    Route::put('terms/{id}', [TermsController::class, 'update'])
        ->middleware('permission:terms.edit')->name('api.admin.terms.update');
    Route::delete('terms/{id}', [TermsController::class, 'destroy'])
        ->middleware('permission:terms.delete')->name('api.admin.terms.destroy');
});

// Public Popup Routes (No Authentication Required)
Route::prefix('popups')->group(function () {
    Route::get('active', [App\Http\Controllers\Api\Website\PopupController::class, 'getActivePopups'])
        ->name('api.popups.active');
    Route::get('highest-priority', [App\Http\Controllers\Api\Website\PopupController::class, 'getHighestPriorityPopup'])
        ->name('api.popups.highest-priority');
});

/*
|--------------------------------------------------------------------------
| Promo Code Management Routes
|--------------------------------------------------------------------------
|
| Admin routes for managing promotional codes and public routes for
| applying/removing promo codes from cart.
|
*/

// Admin Promo Code Management Routes (Requires Authentication and Authorization)
Route::middleware(['auth:api'])->group(function () {
    Route::prefix('admin')->group(function () {
        // Promo Code CRUD operations
        Route::get('promo-codes/statistics', [PromoCodeController::class, 'statistics'])
            ->middleware('permission:promo-code.view')
            ->name('api.admin.promo-codes.statistics');
        Route::get('promo-codes', [PromoCodeController::class, 'index'])
            ->middleware('permission:promo-code.view')
            ->name('api.admin.promo-codes.index');
        Route::get('promo-codes/{promoCode}', [PromoCodeController::class, 'show'])
            ->middleware('permission:promo-code.view')
            ->name('api.admin.promo-codes.show');
        Route::post('promo-codes', [PromoCodeController::class, 'store'])
            ->middleware('permission:promo-code.create')
            ->name('api.admin.promo-codes.store');
        Route::put('promo-codes/{promoCode}', [PromoCodeController::class, 'update'])
            ->middleware('permission:promo-code.update')
            ->name('api.admin.promo-codes.update');
        Route::delete('promo-codes/{promoCode}', [PromoCodeController::class, 'destroy'])
            ->middleware('permission:promo-code.delete')
            ->name('api.admin.promo-codes.destroy');
        Route::patch('promo-codes/{promoCode}/toggle', [PromoCodeController::class, 'toggle'])
            ->middleware('permission:promo-code.update')
            ->name('api.admin.promo-codes.toggle');
        Route::get('promo-codes/{promoCode}/analytics', [PromoCodeController::class, 'analytics'])
            ->middleware('permission:promo-code.view')
            ->name('api.admin.promo-codes.analytics');
    });
});

// Public Promo Code Routes (Cart Integration)
Route::prefix('cart')->group(function () {
    Route::post('apply-promo-code', [CartController::class, 'applyPromoCode'])
        ->name('api.cart.apply-promo-code');
    Route::post('remove-promo-code', [CartController::class, 'removePromoCode'])
        ->name('api.cart.remove-promo-code');
});

/*
|--------------------------------------------------------------------------
| Email Template Testing Routes (Development Only)
|--------------------------------------------------------------------------
|
| These routes allow testing email templates with sample data
| without triggering the complete booking flow
| Access: /api/test-emails/[template-name]
|
*/

if (app()->environment(['local', 'testing', 'staging'])) {
    Route::prefix('test-emails')->group(function () {
        Route::get('/', [EmailTestController::class, 'listAll']);
        Route::get('checkout-confirmation', [EmailTestController::class, 'testCheckoutConfirmation']);
        Route::get('general', [EmailTestController::class, 'testGeneral']);
        Route::get('inquiry-confirmation', [EmailTestController::class, 'testInquiryConfirmation']);
        Route::get('payment-initiated', [EmailTestController::class, 'testPaymentInitiated']);
        Route::get('quotation-request-confirmation', [EmailTestController::class, 'testQuotationRequestConfirmation']);
        Route::get('quotation-request-notification', [EmailTestController::class, 'testQuotationRequestNotification']);
        Route::get('quotation-request', [EmailTestController::class, 'testQuotationRequest']);
    });
}

// Keep every API route in this route file's `/api` group. Loading these files
// from bootstrap's `then` callback can leave cached/production route tables
// without driver routes, allowing the website CMS catch-all to intercept
// `/api/driver/...` requests.
Route::prefix('driver')->group(base_path('routes/api_driver.php'));
Route::prefix('public')->group(base_path('routes/api_public.php'));

// Register the fallback after all API sub-routes so it cannot shadow them.
Route::fallback(function () {
    return response()->json([
        'status' => 'error',
        'message' => 'API endpoint not found',
        'code' => 404,
    ], 404);
});
