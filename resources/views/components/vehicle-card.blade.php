@props([
    'vehicle',
    'pricing' => [],
    'enhancedPricing' => [],
    'serviceFeatures' => [],
    'availability' => ['available' => 0, 'total' => 0],
    'searchId' => null,
    'searchContextId' => null,
    'isRecommended' => false,
    'showBookNow' => false,
    'showViewDetails' => true,
    'showImageGallery' => false,
])

@if (is_theme('default'))
    @include('components.vehicle-card-theme-one', get_defined_vars())
@else
    @include('components.vehicle-card-shared', get_defined_vars())
@endif
