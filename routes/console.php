<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('gps:sync-fleet')->everyFiveMinutes()->withoutOverlapping();

Schedule::command('drivers:monitor-notifications')
    ->everyMinute()
    ->withoutOverlapping(2);

Schedule::command('sitemap:generate-and-ping')->daily();
Schedule::command('performance:prune-telemetry')->dailyAt('03:50')->withoutOverlapping();

// Schedule::command('drivers:process-auto-offline')->everyFiveMinutes();

Schedule::command('short-urls:cleanup')->daily();

Schedule::command('staff-payment-links:expire')->everyMinute()->withoutOverlapping();
Schedule::command('staff-payment-links:reconcile')->everyFiveMinutes()->withoutOverlapping(4);

if (config('sms.retention.enabled')) {
    Schedule::command('sms:apply-retention --execute')
        ->dailyAt('02:30')
        ->withoutOverlapping();
}

Schedule::command('bookings:generate-recurring')
    ->dailyAt('01:00')
    ->withoutOverlapping();

Schedule::command('maintenance:check-scheduled')
    ->dailyAt('06:00')
    ->withoutOverlapping();

Schedule::command('bookings:process-payment-schedules')
    ->dailyAt('07:00')
    ->withoutOverlapping();

Schedule::command('bookings:process-payment-schedules --follow-ups-only')
    ->hourly()
    ->withoutOverlapping();

//until we go for production will comment this out if not corporates will aget mails
// Schedule::command('corporate:generate-monthly-billing --months=12 --issue')
//     ->dailyAt('05:30')
//     ->withoutOverlapping();

if (config('corporate_portal.scheduled_reports_enabled')) {
    Schedule::command('corporate:deliver-management-reports')
        ->dailyAt('06:00')
        ->withoutOverlapping();
}

// Schedule::command('corporate:process-collection-follow-ups')
//     ->hourly()
//     ->withoutOverlapping();

Schedule::call(fn() => app(\App\Services\FinancialAccountSettlementService::class)->markOverdueSettlements())
    ->dailyAt('00:05')
    ->name('mark-overdue-account-settlements')
    ->withoutOverlapping();
Schedule::command('sales:process-tasks')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_sales_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));

Schedule::command('sales:project-effective-changes')
    ->everyMinute()
    ->withoutOverlapping()
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_sales_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));

Schedule::command('sales:expire-profile-exports')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_sales_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));

Schedule::command('sales:process-performance-alerts --commit')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_sales_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));

Schedule::command('foundation:publish-outbox-events --commit')
    ->everyMinute()
    ->withoutOverlapping();

if (config('hr.system_user_id')) {
    Schedule::command('hr:process-leave-accruals --commit')
        ->dailyAt('00:30')
        ->withoutOverlapping()
        ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
}
if (config('hr.system_user_id')) {
    Schedule::command('hr:process-scheduled-exits --commit')->dailyAt('00:45')->withoutOverlapping()
        ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
    Schedule::command('hr:route-approval-owners --commit')->everyFiveMinutes()->withoutOverlapping()
        ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
}
if (config('hr.system_user_id')) {
    Schedule::command('hr:process-report-schedules --commit')->everyFifteenMinutes()->withoutOverlapping()
        ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
    Schedule::command('hr:expire-report-artifacts --commit')->dailyAt('02:15')->withoutOverlapping()
        ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
    Schedule::command('hr:process-notifications --commit')->everyMinute()->withoutOverlapping()
        ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
}
Schedule::command('hr:hikvision-sync --lookback-minutes=15')->everyFiveMinutes()->withoutOverlapping(10)
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
Schedule::command('hr:hikvision-sync --days=2')->dailyAt('01:30')->withoutOverlapping(30)
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
Schedule::command('hr:hikvision-people-sync')->everyFifteenMinutes()->withoutOverlapping(15)
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
Schedule::command('hr:hikvision-monitor')->everyFiveMinutes()->withoutOverlapping(5)
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
Schedule::command('hr:attendance-calculate --days=2')->everyFifteenMinutes()->withoutOverlapping(15)
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
Schedule::command('hr:attendance-calculate --days=31')->dailyAt('02:00')->withoutOverlapping(30)
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
Schedule::command('hr:hikvision-access-deliver')->everyMinute()->withoutOverlapping(5)
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
Schedule::command('hr:hikvision-maintenance')->everyMinute()->withoutOverlapping(5)
    ->when(fn () => (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('feature_hr_management_enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));

Schedule::command('vehicles:process-lease-schedules')
    ->dailyAt('07:15')
    ->withoutOverlapping();

Schedule::command('drivers:send-license-reminders')
    ->dailyAt('07:30')
    ->withoutOverlapping();

Schedule::command('documents:send-expiry-reminders')
    ->dailyAt('07:40')
    ->withoutOverlapping();

Schedule::command('corporate-transport:generate-bookings')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10);

// Closes out booking items whose driver has already completed the trip
// (driver_assignments.trip_phase = completed) but whose booking item never
// got marked completed — otherwise these keep showing as "active" hires
// indefinitely in the ongoing-hire-management operations queue.
Schedule::command('bookings:reconcile-driver-completions')
    ->everyTwoMinutes()
    ->withoutOverlapping(5);

// Schedule::command('bookings:retry-final-pricing')
//     ->everyFifteenMinutes()
//     ->withoutOverlapping(10);

if (config('queue.scheduled_worker.enabled')) {
    Schedule::command(sprintf(
        'queue:work %s --stop-when-empty --queue=%s --tries=%d --timeout=%d --sleep=%d --max-time=%d',
        config('queue.default', 'database'),
        config('queue.scheduled_worker.queues'),
        config('queue.scheduled_worker.tries'),
        config('queue.scheduled_worker.timeout'),
        config('queue.scheduled_worker.sleep'),
        config('queue.scheduled_worker.max_time'),
    ))
        ->everyMinute()
        ->withoutOverlapping(10)
        ->runInBackground();
}
