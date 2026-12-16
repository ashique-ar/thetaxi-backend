<?php

use Illuminate\Http\Request;

it('requires authentication and an appropriate permission for performance details', function () {
    $routes = app('router')->getRoutes();

    foreach ([
        '/api/system/performance' => 'permission:system.view',
        '/api/reports/performance-metrics' => 'permission:reports.view',
    ] as $path => $permission) {
        $route = $routes->match(Request::create($path, 'GET'));
        $middleware = $route->gatherMiddleware();

        expect($middleware)
            ->toContain('auth:api')
            ->toContain($permission);
    }
});
