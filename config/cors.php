<?php

$isDevEnvironment = in_array(env('APP_ENV', 'production'), ['local', 'development', 'testing'], true);
$configuredUrlOrigins = array_values(array_filter(array_map(static function ($url) {
    $parts = parse_url((string) $url);
    if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
        return null;
    }

    $host = strtolower(trim($parts['host'], '[]'));
    $host = str_contains($host, ':') ? '[' . $host . ']' : $host;

    return strtolower($parts['scheme']) . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
}, [env('APP_URL'), env('PORTAL_URL')])));
$configuredOrigins = array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
));

return [
    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Restrict API access to known frontend origins only.
    | Wildcard '*' is intentionally NOT used.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'broadcasting/auth'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_unique([
        ...$configuredUrlOrigins,
        ...$configuredOrigins,
    ])),

    'allowed_origins_patterns' => $isDevEnvironment ? [
        '#^https?://localhost(:[0-9]+)?$#',
        '#^https?://127\.0\.0\.1(:[0-9]+)?$#',
        '#^https?://.*\.test(:[0-9]+)?$#',
    ] : [],

    'allowed_headers' => $isDevEnvironment ? ['*'] : [
        'Content-Type',
        'Authorization',
        'X-Requested-With',
        'Accept',
        'X-XSRF-TOKEN',
        'user-location',
        'X-Req-Domain',
        'X-Active-Context-Type',
        'X-Active-Context-Id',
        'X-Active-Portal-Profile',
        'X-Currency-Code',
        'X-Display-Currency',
        'X-Selected-Currency',
    ],

    'exposed_headers' => [],

    'max_age' => 3600,

    'supports_credentials' => true,
];
