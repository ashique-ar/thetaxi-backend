@if (get_active_theme() === 'theme-04')
    @include('partials.themes.theme-04.homepage-vehicle-section', ['section' => $section, 'sectionIndex' => $sectionIndex])
@else
    @include('partials.themes.shared.homepage-vehicle-section', ['section' => $section, 'sectionIndex' => $sectionIndex])
@endif
