<?php
declare(strict_types=1);

/**
 * PostgreSQL 16 + PostGIS Database Connection Configuration.
 * Optimized for high-throughput spatial ingestion and partitioning.
 */

return [
    'driver' => getenv('DB_DRIVER') ?: 'sqlite',
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => (int)(getenv('DB_PORT') ?: 5432),
    'database' => getenv('DB_NAME') ?: 'gps_tracking',
    'username' => getenv('DB_USER') ?: 'postgres',
    'password' => getenv('DB_PASS') ?: '',
    'options' => [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => (bool)(getenv('DB_PERSISTENT') ?: false),
        PDO::ATTR_TIMEOUT => 5,
    ],
    // SQLite Fallback / Local embedded mode if PostgreSQL is unreachable
    'sqlite_fallback' => [
        'path' => __DIR__ . '/../database/personnel_tracking.sqlite',
    ]
];
