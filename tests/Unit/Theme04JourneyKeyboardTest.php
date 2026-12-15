<?php

it('lets keyboard users activate a Theme 04 journey tab with Enter or Space', function () {
    $script = file_get_contents(public_path('assets/js/themes/theme-04/shell.js'));

    expect($script)
        ->toContain("fallbackLink.setAttribute('role', 'presentation')")
        ->toContain("fallbackLink.setAttribute('tabindex', '-1')")
        ->toContain("event.key === 'Enter' || event.key === ' '")
        ->toContain('event.preventDefault();')
        ->toContain('tab.click();');
});
