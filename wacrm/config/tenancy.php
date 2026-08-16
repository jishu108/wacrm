<?php

declare(strict_types=1);

return [
    'tenant_model' => App\Models\Account::class,

    // We generate ordered UUIDs ourselves in the Account model boot hook.
    'id_generator' => null,

    /**
     * The list of domains hosting your central app.
     *
     * Not used in single-database mode — tenancy is resolved from the
     * authenticated user, not from the request host.
     */
    'central_domains' => [
        '127.0.0.1',
        'localhost',
    ],

    /**
     * Tenancy bootstrappers are executed when tenancy is initialized.
     *
     * Single-database mode: we do NOT switch database connections, so the
     * DatabaseTenancyBootstrapper is disabled. Cache and queue are still
     * scoped per tenant.
     */
    'bootstrappers' => [
        Stancl\Tenancy\Bootstrappers\CacheTenancyBootstrapper::class,
        Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper::class,
    ],

    /**
     * Database tenancy config. Single-database mode keeps every tenant in
     * the central connection, so only the central_connection key matters.
     */
    'database' => [
        'central_connection' => env('DB_CONNECTION', 'mysql'),
    ],

    /**
     * Cache tenancy config. Used by CacheTenancyBootstrapper.
     */
    'cache' => [
        'tag_base' => 'tenant',
    ],

    /**
     * Redis tenancy config. Kept for reference; not used (requires phpredis).
     */
    'redis' => [
        'prefix_base' => 'tenant',
        'prefixed_connections' => [],
    ],

    'features' => [],

    /**
     * Single-database mode has no tenant-specific routes.
     */
    'routes' => false,
];
