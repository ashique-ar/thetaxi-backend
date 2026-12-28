<?php

use App\Services\BookingOperationsHealthMonitor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

it('retains the latest privacy-safe assignment health and the last issue', function () {
    Cache::flush();
    Log::spy();
    $monitor = app(BookingOperationsHealthMonitor::class);
    $context = [
        'driver_id' => 'driver-1',
        'assignment_id' => 'assignment-1',
        'booking_id' => 'booking-1',
        'booking_item_id' => 'item-1',
    ];

    $monitor->recordDriverTrackingHealth($context, [
        'state' => 'queue_pressure',
        'queue_count' => 1200,
        'oldest_queue_age_seconds' => 90,
        'latitude' => 6.9271,
        'longitude' => 79.8612,
    ]);
    $monitor->recordDriverTrackingHealth($context, [
        'state' => 'recovered',
        'queue_count' => 0,
    ]);

    $health = $monitor->latestDriverTrackingHealth('assignment-1');
    expect($health)
        ->state->toBe('recovered')
        ->queue_count->toBe(0)
        ->last_issue->state->toBe('queue_pressure')
        ->not->toHaveKey('latitude')
        ->not->toHaveKey('longitude');
});

it('retains safe GPS recovery diagnostics in the tracking health signal', function () {
    Cache::flush();
    Log::shouldReceive('error')
        ->once()
        ->with('booking_driver_tracking_health', Mockery::on(fn (array $context) =>
            $context['event'] === 'gps_gap_detected'
            && $context['gap_seconds'] === 333
            && $context['location_permission'] === 'whileInUse'
            && $context['battery_optimizations_ignored'] === false
            && $context['network_state'] === 'connected'
            && $context['network_usable'] === true
            && !array_key_exists('latitude', $context)
            && !array_key_exists('longitude', $context)
        ));

    app(BookingOperationsHealthMonitor::class)->recordDriverTrackingHealth([
        'driver_id' => 'driver-1',
        'assignment_id' => 'assignment-1',
    ], [
        'state' => 'severe_gap',
        'event' => 'gps_gap_detected',
        'gap_seconds' => 333,
        'location_permission' => 'whileInUse',
        'battery_optimizations_ignored' => false,
        'network_state' => 'connected',
        'network_usable' => true,
        'latitude' => 6.9,
        'longitude' => 79.8,
    ]);
});

it('projects driver health through tracking summary without changing pricing', function () {
    $controller = file_get_contents(app_path('Http/Controllers/Api/BookingObservabilityController.php'));
    $interface = file_get_contents(base_path('../portal-thetaxi/src/app/modules/booking/interfaces/booking-observability.interface.ts'));

    expect($controller)->toContain("\$data['tracking_health']")
        ->and($interface)->toContain('tracking_health?: BookingDriverTrackingHealth | null')
        ->and($interface)->toContain("pricing_effect: 'none'");
});
