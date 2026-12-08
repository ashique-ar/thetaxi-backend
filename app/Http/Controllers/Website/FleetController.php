<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Vehicle\VehicleGroup;
use App\Services\WebsiteSettingsService;
use Illuminate\View\View;

class FleetController extends Controller
{
    public function __construct(
        private readonly WebsiteSettingsService $websiteSettingsService,
    ) {}

    /**
     * Display the public vehicle fleet page listing opted-in vehicle groups.
     */
    public function index(): View
    {
        $enabled = filter_var($this->websiteSettingsService->get('fleet_page_enabled', false), FILTER_VALIDATE_BOOLEAN);
        abort_unless($enabled, 404);

        $vehicleGroups = VehicleGroup::query()
            ->with(['category', 'class', 'make', 'model', 'transmission', 'fuelType', 'grade'])
            ->withCount('vehicles')
            ->where('is_active', true)
            ->where('show_on_fleet_page', true)
            ->orderByDesc('is_featured')
            ->orderBy('name')
            ->get();

        $categories = $vehicleGroups
            ->map(fn (VehicleGroup $group) => $group->category?->name)
            ->filter()
            ->unique()
            ->values();

        return view('fleet', compact('vehicleGroups', 'categories'));
    }
}
