<?php

namespace App\Http\Controllers\Api\CMS;

use App\Http\Controllers\Controller;
use App\Models\NavigationMenu;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class NavigationMenuController extends Controller
{
    /**
     * Display a listing of navigation menus
     */
    public function index(Request $request): JsonResponse
    {
        // This is also the management list: its status filter must be able to
        // reach inactive records despite the model's active-only global scope.
        $query = NavigationMenu::withInactive();

        // Filter by parent_id
        if ($request->has('parent_id')) {
            if ($request->parent_id === 'null' || $request->parent_id === null) {
                $query->whereNull('parent_id');
            } else {
                $query->where('parent_id', $request->parent_id);
            }
        }

        // Filter by location (header/footer)
        if ($request->has('location')) {
            if ($request->location === 'header') {
                $query->where('show_in_header', true);
            } elseif ($request->location === 'footer') {
                $query->where('show_in_footer', true);
            }
        }

        // Filter by active status
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereLikeInsensitive('title', $search)
                  ->orWhereLikeInsensitive('description', $search)
                  ->orWhereLikeInsensitive('url', $search);
            });
        }

        // Include children if requested
        if ($request->boolean('with_children')) {
            $query->with(['children' => function ($q) use ($request) {
                $q->withInactive();
                if ($request->has('is_active')) {
                    $q->where('is_active', $request->boolean('is_active'));
                }
                $q->orderBy('sort_order');
            }]);
        }

        // Include parent if requested
        if ($request->boolean('with_parent')) {
            $query->with('parent');
        }

        $sortable = ['title', 'url', 'sort_order', 'is_active'];
        $sortBy = $request->get('sort_by');
        $sortDirection = strtolower($request->get('sort_direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        if ($sortBy && in_array($sortBy, $sortable, true)) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('sort_order')
                ->orderBy('title');
        }

        $navigationMenus = $query->paginate($request->get('per_page', 15));

        return response()->json($navigationMenus);
    }

    /**
     * Store a newly created navigation menu
     */
    public function store(Request $request): JsonResponse
    {
        $validatedData = $request->validate([
            'parent_id' => ['nullable', 'exists:navigation_menus,id'],
            'title' => 'required|string|max:255',
            'url' => 'nullable|string|max:500',
            'route_name' => 'nullable|string|max:255',
            'route_params' => 'nullable|array',
            'target' => ['nullable', 'string', Rule::in(['_self', '_blank'])],
            'icon' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
            'show_in_header' => 'boolean',
            'show_in_footer' => 'boolean',
            'permissions' => 'nullable|array'
        ]);

        // Set default sort order if not provided
        if (!isset($validatedData['sort_order'])) {
            $maxOrder = NavigationMenu::withInactive()->where('parent_id', $validatedData['parent_id'] ?? null)->max('sort_order');
            $validatedData['sort_order'] = ($maxOrder ?? 0) + 1;
        }

        $navigationMenu = NavigationMenu::create($validatedData);
        NavigationMenu::clearHeaderNavigationCache();

        return response()->json([
            'message' => 'Navigation menu created successfully',
            'data' => $navigationMenu->load('parent', 'children')
        ], 201);
    }

    /**
     * Display the specified navigation menu
     */
    public function show(NavigationMenu $navigationMenu): JsonResponse
    {
        $navigationMenu->load([
            'parent' => fn ($q) => $q->withInactive(),
            'children' => fn ($q) => $q->withInactive()->orderBy('sort_order'),
        ]);

        return response()->json(['data' => $navigationMenu]);
    }

    /**
     * Update the specified navigation menu
     */
    public function update(Request $request, NavigationMenu $navigationMenu): JsonResponse
    {
        $validatedData = $request->validate([
            'parent_id' => ['nullable', 'exists:navigation_menus,id'],
            'title' => 'required|string|max:255',
            'url' => 'nullable|string|max:500',
            'route_name' => 'nullable|string|max:255',
            'route_params' => 'nullable|array',
            'target' => ['nullable', 'string', Rule::in(['_self', '_blank'])],
            'icon' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
            'show_in_header' => 'boolean',
            'show_in_footer' => 'boolean',
            'permissions' => 'nullable|array'
        ]);

        // Prevent circular reference
        if ($validatedData['parent_id'] === $navigationMenu->id) {
            return response()->json([
                'message' => 'Cannot set menu item as its own parent'
            ], 422);
        }

        $navigationMenu->update($validatedData);
        NavigationMenu::clearHeaderNavigationCache();

        return response()->json([
            'message' => 'Navigation menu updated successfully',
            'data' => $navigationMenu->load([
                'parent' => fn ($q) => $q->withInactive(),
                'children' => fn ($q) => $q->withInactive(),
            ])
        ]);
    }

    /**
     * Remove the specified navigation menu
     */
    public function destroy(NavigationMenu $navigationMenu): JsonResponse
    {
        // Check if menu has children
        if ($navigationMenu->hasChildren()) {
            return response()->json([
                'message' => 'Cannot delete navigation menu with children. Please delete or reassign children first.'
            ], 422);
        }

        $navigationMenu->delete();
        NavigationMenu::clearHeaderNavigationCache();

        return response()->json([
            'message' => 'Navigation menu deleted successfully'
        ]);
    }

    /**
     * Bulk update sort orders
     */
    public function updateSortOrder(Request $request): JsonResponse
    {
        $validatedData = $request->validate([
            'items' => 'required|array',
            'items.*.id' => ['required', 'exists:navigation_menus,id'],
            'items.*.sort_order' => 'required|integer|min:0',
            'items.*.parent_id' => ['nullable', 'exists:navigation_menus,id']
        ]);

        foreach ($validatedData['items'] as $item) {
            NavigationMenu::withInactive()->where('id', $item['id'])->update([
                'sort_order' => $item['sort_order'],
                'parent_id' => $item['parent_id'] ?? null
            ]);
        }
        NavigationMenu::clearHeaderNavigationCache();

        return response()->json([
            'message' => 'Sort order updated successfully'
        ]);
    }

    /**
     * Get navigation tree structure
     */
    public function tree(Request $request): JsonResponse
    {
        $location = $request->get('location'); // header, footer, or all

        $query = NavigationMenu::withInactive()->with(['children' => function ($q) use ($request) {
            $q->withInactive();
            if ($request->has('is_active')) {
                $q->where('is_active', $request->boolean('is_active'));
            }
            $q->orderBy('sort_order');
        }])->whereNull('parent_id');

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($location === 'header') {
            $query->where('show_in_header', true);
        } elseif ($location === 'footer') {
            $query->where('show_in_footer', true);
        }

        $tree = $query->orderBy('sort_order')->get();

        return response()->json(['data' => $tree]);
    }

    /**
     * Duplicate a navigation menu item
     */
    public function duplicate(NavigationMenu $navigationMenu): JsonResponse
    {
        $newMenu = $navigationMenu->replicate();
        $newMenu->title = $navigationMenu->title . ' (Copy)';
        $newMenu->save();
        NavigationMenu::clearHeaderNavigationCache();

        return response()->json([
            'message' => 'Navigation menu duplicated successfully',
            'data' => $newMenu
        ], 201);
    }

}
