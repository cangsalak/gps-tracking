<?php
declare(strict_types=1);

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$publicRoot = realpath(__DIR__);
$target = is_string($requestPath) ? realpath(__DIR__ . $requestPath) : false;

if ($publicRoot !== false && $target !== false) {
    $isInsidePublic = $target === $publicRoot
        || str_starts_with($target, $publicRoot . DIRECTORY_SEPARATOR);
    $hasIndex = is_dir($target) && is_file($target . DIRECTORY_SEPARATOR . 'index.php');

    if ($isInsidePublic && (is_file($target) || $hasIndex)) {
        return false;
    }
}

require_once __DIR__ . '/../src/init.php';
\App\Core\ErrorHandler::renderHttpError(404);
