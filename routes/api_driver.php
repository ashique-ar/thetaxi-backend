<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Driver\Mobile\AuthController;
use App\Http\Controllers\Api\Driver\Mobile\StatusController;
use App\Http\Controllers\Api\Driver\Mobile\HeartbeatController;
use App\Http\Controllers\Api\Driver\Mobile\LocationController;
use App\Http\Controllers\Api\Driver\Mobile\SessionController;
use App\Http\Controllers\Api\Driver\Mobile\AssignmentController;
use App\Http\Controllers\Api\Driver\Mobile\DeviceController;
use App\Http\Controllers\Api\Driver\Mobile\TripController;
use App\Http\Controllers\Api\Driver\Mobile\EarningsController;
use App\Http\Controllers\Api\Driver\Mobile\NotificationController;
use App\Http\Controllers\Api\Driver\Mobile\AppSettingsController;
use App\Http\Controllers\Api\Driver\Mobile\OnboardingController;
use App\Http\Controllers\Api\Driver\Mobile\DiagnosticReportController;
use App\Http\Controllers\Api\Driver\Mobile\HireRecoveryController;
use App\Http\Controllers\Api\UtilityController;

/*
|--------------------------------------------------------------------------
| Driver Mobile API Routes
|--------------------------------------------------------------------------
|
| These routes are loaded by the RouteServiceProvider and are prefixed
| with /api/driver. They provide endpoints specifically for the driver
| mobile application using Passport OAuth2 authentication.
|
*/

// Public authentication routes (no auth required)
Route::middleware('business.module:driver')->group(function () {
    Route::get('version-check', [AppSettingsController::class, 'versionCheck']);
    Route::post('version-check', [AppSettingsController::class, 'versionCheck']);

    Route::middleware('business.module:driver-mobile')->group(function () {
        Route::prefix('auth')->group(function () {
        Route::post('login', [AuthController::class, 'login']);
        Route::post('request-otp', [AuthController::class, 'requestOtp'])->middleware('throttle:5,1');
        Route::post('request-onboarding-otp', [AuthController::class, 'requestOnboardingOtp'])->middleware('throttle:5,1');
        Route::post('verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
        Route::post('verify-onboarding-otp', [AuthController::class, 'verifyOnboardingOtp'])->middleware('throttle:10,1');
        Route::post('refresh', [AuthController::class, 'refresh'])->middleware('throttle:30,1');
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
    });

    Route::prefix('onboarding')->middleware('throttle:20,1')->group(function () {
        Route::get('countries', [UtilityController::class, 'countries']);
        Route::get('countries/{country}/states', [UtilityController::class, 'states'])->whereUuid('country');
        Route::get('makes', [OnboardingController::class, 'makes']);
        Route::get('makes/{make}/models', [OnboardingController::class, 'models'])->whereUuid('make');
        Route::get('', [OnboardingController::class, 'show']);
        Route::patch('steps/{step}', [OnboardingController::class, 'updateStep']);
        Route::post('documents', [OnboardingController::class, 'uploadDocument']);
        Route::post('submit', [OnboardingController::class, 'submit']);
    });

    // Protected routes (Passport authentication required)
    Route::middleware(['auth:api', 'ensure.driver'])->group(function () {

        Route::post('diagnostic-reports', [DiagnosticReportController::class, 'store'])
            ->middleware('throttle:driver-diagnostic-reports');
        Route::post('hire-recovery-events', [HireRecoveryController::class, 'store'])
            ->middleware('throttle:driver-hire-recovery');

        // Authentication routes
        Route::prefix('auth')->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::post('change-password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1');
            Route::get('profile', [AuthController::class, 'profile']);
            Route::post('profile/photo', [AuthController::class, 'updateProfilePhoto']);
        });

        // Status management routes
        Route::prefix('status')->group(function () {
            Route::post('online', [StatusController::class, 'goOnline']);
            Route::post('offline', [StatusController::class, 'goOffline']);
            Route::get('', [StatusController::class, 'getStatus']);
        });

        // Heartbeat route
        Route::post('heartbeat', [HeartbeatController::class, 'ping']);

        // Location routes
        Route::prefix('location')->group(function () {
            Route::post('', [LocationController::class, 'update'])->middleware('throttle:driver-location-live');
            Route::post('bulk', [LocationController::class, 'bulkUpdate'])->middleware('throttle:driver-location-bulk');
            Route::post('health', [LocationController::class, 'health']);
            Route::post('tracking-incidents', [LocationController::class, 'trackingIncident'])
                ->middleware('throttle:driver-location-incidents');
            Route::get('history', [LocationController::class, 'history']);
        });

        // Session routes
        Route::prefix('sessions')->group(function () {
            Route::get('', [SessionController::class, 'index']);
            Route::get('{session}', [SessionController::class, 'show']);
        });

        // Device management routes
        Route::prefix('devices')->group(function () {
            Route::get('', [DeviceController::class, 'index']);
            Route::get('current', [DeviceController::class, 'current']);
            Route::put('', [DeviceController::class, 'update']);
            Route::post('push-token', [DeviceController::class, 'updatePushToken']);
            Route::post('{deviceUuid}/deactivate', [DeviceController::class, 'deactivate']);
            Route::delete('{deviceUuid}', [DeviceController::class, 'destroy']);
        });

        // Notification inbox routes
        Route::prefix('notifications')->group(function () {
            Route::get('', [NotificationController::class, 'index']);
            Route::get('unread-count', [NotificationController::class, 'unreadCount']);
            Route::get('{id}', [NotificationController::class, 'show']);
            Route::post('{id}/mark-read', [NotificationController::class, 'markAsRead']);
            Route::post('mark-all-read', [NotificationController::class, 'markAllAsRead']);
            Route::delete('{id}', [NotificationController::class, 'destroy']);
        });

        // Assignment routes
        Route::prefix('assignments')->group(function () {
            Route::get('', [AssignmentController::class, 'index']);
            Route::get('current', [AssignmentController::class, 'current']);
            Route::get('{id}/notification', [AssignmentController::class, 'notified']);
            Route::post('{id}/accept', [AssignmentController::class, 'accept']);
            Route::post('{id}/acknowledge', [AssignmentController::class, 'acknowledge']);
            Route::post('{id}/decline', [AssignmentController::class, 'decline']);
            // Canonical assignment lifecycle (single-track)
            Route::get('{id}/status', [TripController::class, 'statusForAssignment']);
            Route::post('{id}/arrived', [TripController::class, 'pickupArrivedForAssignment']);
            Route::post('{id}/start', [TripController::class, 'startTripForAssignment']);
            Route::post('{id}/complete', [TripController::class, 'endTripForAssignment']);
            Route::post('{id}/collect-payment', [TripController::class, 'collectPaymentForAssignment']);
            Route::post('{id}/stops/{stopId}/arrived', [TripController::class, 'stopArrivedForAssignment']);
            Route::post('{id}/stops/{stopId}/picked-up', [TripController::class, 'pickupStopCompletedForAssignment']);
            Route::post('{id}/stops/{stopId}/dropped-off', [TripController::class, 'dropoffStopCompletedForAssignment']);
            Route::post('{id}/stops/{stopId}/skip', [TripController::class, 'stopSkippedForAssignment']);
        });

        // Hire history route
        Route::get('hires', [AssignmentController::class, 'hires']);

        // Earnings routes
        Route::prefix('earnings')->group(function () {
            Route::get('summary', [EarningsController::class, 'summary']);
            Route::get('daily', [EarningsController::class, 'daily']);
            Route::get('range', [EarningsController::class, 'range']);
        });
    });
    });
});
