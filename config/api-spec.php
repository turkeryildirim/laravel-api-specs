<?php

declare(strict_types=1);

return [
    'auto_discovery' => true,
    'route_blocklist' => [
        '_debug*',
    ],

    // Response macros (Response::macro) read from controller return statements; [] disables inference.
    // Per macro: 'status' (fixed int) or 'status_argument' (index of a literal int argument), 'envelope' (schema),
    // 'data_argument' (default 0, null for none), 'data_property' (envelope property filled with the data).
    'response_macros' => [],

    // Responses added to every operation without #[Response]; a status already inferred for the operation wins.
    // Entry: 'status' (int), 'description', 'schema' (may be a $ref) and 'when' (all given conditions must match):
    // 'middleware' (fnmatch patterns over aliases or class names), 'request_body' (bool), 'methods' (list).
    // No 'when' means every operation.
    'shared_responses' => [],

    'openapi' => [
        'version' => '3.1.0',
        'info' => [
            'title' => 'Laravel API',
            'version' => '1.0.0',
            'description' => null,
            'termsOfService' => null,
            'contact' => null,
            'license' => null,
        ],
        'servers' => [
            // A null url falls back to config('app.url', 'http://localhost') at runtime.
            ['url' => null, 'description' => 'Default'],
        ],
        'tags' => [],
        'security' => [],
        'components' => [
            'schemas' => [],
            'securitySchemes' => [],
        ],
    ],

    'asyncapi' => [
        'version' => '3.1.0',
        'id' => null,
        'info' => [
            'title' => 'Laravel Async API',
            'version' => '1.0.0',
            'description' => null,
        ],
        'servers' => [],
        'default_content_type' => 'application/json',
    ],

    'postman' => [
        'info' => [
            'name' => 'Laravel API Collection',
            'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        ],
        'variable' => [
            // A null value falls back to config('app.url', 'http://localhost') at runtime.
            ['key' => 'base_url', 'value' => null],
        ],
    ],

    // null scans the default app/* directory; [] disables scanning that category.
    'scan' => [
        'models' => null,
        'events' => null,
        'observers' => null,
        'resources' => null,
        'schemas' => null,
    ],

    // Keys also match parameterized variants by prefix before ':' (e.g., auth:sanctum matches auth:api-token).
    'middleware_map' => [
        'auth:sanctum' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT'],
        'auth:api' => ['type' => 'oauth2'],
        'auth.basic' => ['type' => 'http', 'scheme' => 'basic'],
        'auth.session' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'laravel_session'],
    ],
];
