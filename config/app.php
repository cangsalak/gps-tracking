<?php
declare(strict_types=1);

/**
 * Global Application Configuration.
 */

return [
    'app_name' => 'Personnel Live GPS Tracking System',
    'app_env' => getenv('APP_ENV') ?: 'production',
    'debug' => (bool)(getenv('APP_DEBUG') ?: false),
    'base_url' => getenv('APP_URL') ?: '',
    'timezone' => 'UTC',
    'display_timezone' => 'Asia/Bangkok',
    
    // Security & Session Settings
    'session' => [
        'name' => 'GPS_TRACK_SESS',
        'lifetime' => 28800, // 8 hours (standard operational shift)
        'path' => '/',
        'domain' => '',
        'secure' => true, // Enforce HTTPS
        'httponly' => true,
        'samesite' => 'Strict',
    ],
    
    // Tracking Constants
    'tracking' => [
        'upload_interval_ms' => 5000, // 5 seconds
        'stale_timeout_seconds' => 15, // 15 seconds -> Stale (Yellow)
        'offline_timeout_seconds' => 60, // 60 seconds -> Offline (Gray)
        'max_location_age_seconds' => 300, // Max 5 minutes age for incoming GPS
        'min_accuracy_meters' => 100.0, // GPS readings with accuracy > 100m are flagged as low accuracy
    ],
];
