<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/init.php';

$statusCode = filter_var(
    $_SERVER['REDIRECT_STATUS'] ?? $_GET['status'] ?? 500,
    FILTER_VALIDATE_INT
);

\App\Core\ErrorHandler::renderHttpError(is_int($statusCode) ? $statusCode : 500);
