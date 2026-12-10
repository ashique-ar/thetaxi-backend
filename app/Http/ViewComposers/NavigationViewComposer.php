<?php

namespace App\Http\ViewComposers;

use App\Models\NavigationMenu;
use Illuminate\View\View;
use Illuminate\Support\Facades\Cache;

class NavigationViewComposer
{
    public function compose(View $view): void
    {
        $navigation = Cache::remember(
            NavigationMenu::headerNavigationCacheKey(),
            now()->addMinutes(5),
            fn () => NavigationMenu::headerNavigation()
                ->with(['children' => fn ($query) => $query->where('show_in_header', true)])
                ->get(),
        );

        $view->with('headerNavigation', $navigation);
    }
}
