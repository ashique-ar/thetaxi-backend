<?php

it('names content links with the destination content title', function () {
    $root = dirname(__DIR__, 2);
    $cmsCard = file_get_contents($root . '/resources/views/components/cms-card.blade.php');
    $homepageCms = file_get_contents($root . '/resources/views/partials/homepage-cms-section.blade.php');

    expect($cmsCard)->toContain('aria-label="Explore {{ $title }}"')
        ->and($homepageCms)->toContain('aria-label="Explore {{ $item->title }}"');
});

it('names fleet detail links with the actual vehicle group name', function () {
    $fleet = file_get_contents(dirname(__DIR__, 2) . '/resources/views/fleet.blade.php');

    expect($fleet)->toContain('aria-label="View details for {{ $group->name }}"')
        ->toContain('aria-hidden="true"');
});
