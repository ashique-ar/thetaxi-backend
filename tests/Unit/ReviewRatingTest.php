<?php

use App\Support\ReviewRating;

it('does not reuse a Tripadvisor score under a different provider name', function () {
    expect(ReviewRating::resolve([
        'tripadvisor_review' => '4.8',
    ], 'google'))->toBeNull();
});

it('uses the generic current provider score and preserves legacy Tripadvisor scores', function () {
    expect(ReviewRating::resolve([
        'review_rating' => '4.6',
        'tripadvisor_review' => '4.8',
    ], 'google'))->toBe(4.6)
        ->and(ReviewRating::resolve([
            'tripadvisor_review' => '4.8',
        ], 'tripadvisor'))->toBe(4.8);
});

it('omits missing, invalid, and out-of-range provider scores', function () {
    expect(ReviewRating::resolve([], 'google'))->toBeNull()
        ->and(ReviewRating::resolve(['review_rating' => 'many'], 'google'))->toBeNull()
        ->and(ReviewRating::resolve(['review_rating' => '0'], 'google'))->toBeNull()
        ->and(ReviewRating::resolve(['review_rating' => '0.9'], 'google'))->toBeNull()
        ->and(ReviewRating::resolve(['review_rating' => '1'], 'google'))->toBe(1.0)
        ->and(ReviewRating::resolve(['review_rating' => '5.1'], 'google'))->toBeNull()
        ->and(ReviewRating::resolve(['review_rating' => '4.1'], null))->toBeNull();
});

it('uses the provider-safe resolver in both public rating badges', function () {
    foreach ([
        resource_path('views/partials/why-choose-us-showcase.blade.php'),
        resource_path('views/partials/themes/theme-04/why-choose-us.blade.php'),
    ] as $template) {
        $source = file_get_contents($template);

        expect($source)
            ->toContain('\\App\\Support\\ReviewRating::resolve($settings,')
            ->not->toContain('$settings[\'tripadvisor_review\']');
    }
});
