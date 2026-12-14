<?php
declare(strict_types=1);

/**
 * Root Front Controller / Fallback Router
 * Allows running from project root (subdomain DocumentRoot = /project_root)
 * without needing /public in the URL.
 */

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uriPath = '/' . ltrim($uriPath, '/');
$renderHttpError = static function (int $statusCode): void {
    require_once __DIR__ . '/src/init.php';
    \App\Core\ErrorHandler::renderHttpError($statusCode);
};

// Prevent accessing internal directories
if (preg_match('#^/(src|config|database|logs|backups|scripts|tests)(/|$)#i', $uriPath)) {
    $renderHttpError(403);
}

// Strip accidental /public prefix if present
if (str_starts_with($uriPath, '/public/')) {
    $uriPath = substr($uriPath, 7);
}

$publicDir = realpath(__DIR__ . '/public');
$target = $uriPath === '/' ? $publicDir . '/index.php' : realpath($publicDir . $uriPath);

if ($target && is_dir($target) && is_file($target . '/index.php')) {
    $target .= '/index.php';
}

// Ensure resolved target stays inside /public
if ($target && str_starts_with($target, $publicDir) && is_file($target)) {
    $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
    if ($ext === 'php') {
        chdir(dirname($target));
        require $target;
        return true;
    }

    $mimeMap = [
        'css'   => 'text/css; charset=utf-8',
        'js'    => 'application/javascript; charset=utf-8',
        'json'  => 'application/json; charset=utf-8',
        'svg'   => 'image/svg+xml',
        'png'   => 'image/png',
        'jpg'   => 'image/jpeg',
        'jpeg'  => 'image/jpeg',
        'woff'  => 'font/woff',
        'woff2' => 'font/woff2',
        'ico'   => 'image/x-icon',
    ];
    header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
    readfile($target);
    return true;
}

$renderHttpError(404);
