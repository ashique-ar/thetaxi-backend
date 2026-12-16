<?php

it('lets visitors use the page once its document is ready', function () {
    $script = file_get_contents(public_path('assets/js/site-loader.js'));
    $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));

    expect($script)
        ->toContain("document.readyState !== 'loading'")
        ->toContain("document.addEventListener('DOMContentLoaded', hideLoader, { once: true })")
        ->toContain('var maximumVisibleMs = 2500')
        ->toContain('window.clearTimeout(failsafeTimer)')
        ->not->toContain("window.addEventListener('load', hideLoader");

    expect($layout)
        ->toContain('window.__siteLoaderFailsafeTimer')
        ->toContain('}, 2200);');
});
