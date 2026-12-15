<?php

beforeEach(function () {
    $projectRoot = dirname(__DIR__, 2);

    $this->home = file_get_contents($projectRoot . '/resources/views/home.blade.php');
    $this->theme04 = file_get_contents($projectRoot . '/resources/views/partials/themes/theme-04/faq.blade.php');
    $this->theme04Styles = file_get_contents($projectRoot . '/public/assets/css/themes/theme-04/theme-04.css');
});

it('keeps the existing FAQ visibility condition and released theme branch', function () {
    expect($this->home)
        ->toContain('@if ($faqs->count() > 0)')
        ->toContain("@include('partials.themes.theme-04.faq')")
        ->toContain('<div class="home4-faq-section mb-100">');
});

it('preserves the managed FAQ content and Bootstrap collapse behavior in Theme 04', function () {
    expect($this->theme04)
            ->toContain("\$settings['faq_section_title']")
            ->toContain('@foreach ($faqs as $index => $faq)')
            ->toContain('{{ $faq->question }}')
            ->toContain('{!! $faq->answer !!}')
            ->toContain('id="accordionFlushExample"')
            ->toContain('id="flush-heading{{ \\Str::camel($faq->id) }}"')
            ->toContain('data-bs-toggle="collapse"')
            ->toContain('data-bs-target="#flush-collapse{{ \\Str::camel($faq->id) }}"')
            ->toContain("{{ \$index === 0 ? 'show' : '' }}")
            ->toContain('data-bs-parent="#accordionFlushExample"')
            ->toContain("\$settings['faq_section_vector']")
            ->not->toContain('<script');
});

it('isolates the retained FAQ presentation to the Theme 04 body', function () {
    expect($this->theme04Styles)
        ->toContain('body.theme-theme-04 .t4-faq')
        ->not->toContain('body.theme-theme-03');
});
