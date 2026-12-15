<?php

it('provides a named semantic navigation toggle for the default header', function () {
    $root = dirname(__DIR__, 2);
    $header = file_get_contents($root . '/resources/views/partials/header.blade.php');
    $script = file_get_contents($root . '/public/assets/js/custom.js');

    expect($header)
        ->toContain('<nav class="main-menu" id="primary-navigation" aria-label="Primary navigation"')
        ->toContain('aria-label="{{ $settings[\'header_menu_label\'] ?? \'Open navigation\' }}"')
        ->toContain('aria-controls="primary-navigation"')
        ->toContain('aria-expanded="false"')
        ->toContain('data-default-menu-close')
        ->toContain('$settings[\'header_menu_close_label\'] ?? \'Close navigation\'');

    expect($script)
        ->toContain('mainMenu.setAttribute("aria-hidden", String(!isOpen))')
        ->toContain('mainMenu.toggleAttribute("inert", !isOpen)')
        ->toContain('menuOpenButton.setAttribute("aria-expanded", String(isOpen))')
        ->toContain('event.key === "Escape"')
        ->toContain('event.key === "Tab"');
});
