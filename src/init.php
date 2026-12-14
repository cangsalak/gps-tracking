<?php
declare(strict_types=1);

/**
 * Global Application Bootstrap and PSR-4 Compatible Autoloader.
 */

// Enforce Asia/Bangkok (+07:00) timezone for all timestamps
date_default_timezone_set('Asia/Bangkok');

// Strict error reporting
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Register PSR-4 Style Class Autoloader for namespace App\
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    $baseDir = __DIR__ . '/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

// Convert uncaught exceptions and fatal PHP errors into safe HTTP responses.
\App\Core\ErrorHandler::register();

// Start secure session automatically
\App\Core\Session::start();

// Global HTTP Security Headers (only for web/HTTP SAPI)
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(self), camera=(), microphone=()');
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}
