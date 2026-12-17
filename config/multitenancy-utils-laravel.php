<?php

// config for IVR/MultiTenancyUtils
return [
    'tenant_key' => env('TENANT_KEY','italia-va-in-rete'),
    'crm-api' => [
        'base_url' => env('CRM_API_BASE_URL', 'https://api.crm.italiavainrete.it'),
        // Seconds. Keep them short: a PHP worker is busy for the whole wait.
        'timeout' => env('TENANT_API_TIMEOUT', 3),
        'connect_timeout' => env('TENANT_API_CONNECT_TIMEOUT', 1),
    ],
    'cache' => [
        'ttl' => env('CACHE_TTL', 600),
        // Seconds crm-api is not asked again after it said the network does not exist...
        'not_found_ttl' => env('TENANT_CACHE_NOT_FOUND_TTL', 60),
        // ...and after a failure (timeout, 5xx): keep it to a few seconds.
        'error_ttl' => env('TENANT_CACHE_ERROR_TTL', 5),
        // How long the last good answer can replace a failing crm-api.
        'stale_ttl' => env('TENANT_CACHE_STALE_TTL', 86400),
    ],
    'colors' => [
        'lighten_percentage' => env('COLORS_LIGHTEN_PERCENTAGE', 40),
        'darken_percentage' => env('COLORS_DARKENEN_PERCENTAGE', 15),
    ],
    'cdn' => env('CDN_BASE_URL', 'https://d3vk0yr71svhiq.cloudfront.net/ivr'),
    'domain_discovery' => [
        'enable' => env('TENANT_DOMAIN_DISCOVERY', false),
        'fallback_tenant' => \IVR\MultiTenancyUtils\Constants\Tenants::DEFAULT_TENANT_KEY,
    ],
    /*
     * OAuth token stored on the local user. When the identity provider rejects
     * it, the EnsureValidUserToken middleware logs the user out and either
     * serves the page as a guest ('anonymous') or redirects ('redirect').
     */
    'user_token' => [
        'attribute' => 'oauth_token',
        'guard' => null,
        'on_invalid' => env('USER_TOKEN_ON_INVALID', 'anonymous'),
        'redirect_route' => env('USER_TOKEN_REDIRECT_ROUTE', 'login'),
        'timeout' => env('USER_TOKEN_TIMEOUT', 10),
        // Seconds a successful validation is cached (0 = check on every request).
        'validation_ttl' => env('USER_TOKEN_VALIDATION_TTL', 0),
    ],

    'force_static_tenant' => env('TENANT_FORCE_STATIC', false),

    'dev_mode' => [
        'force_localhost_links' => env('TENANT_DEV_MODE', false),
        'links' => [
            'main' => env('TENANT_DEV_LINK_MAIN', "http://localhost:7000"),
            'account' => env('TENANT_DEV_LINK_ACCOUNT', "http://localhost:9000"),
            'marketplace' => env('TENANT_DEV_LINK_MARKETPLACE', "http://localhost:8000"),
        ],
    ]

];
