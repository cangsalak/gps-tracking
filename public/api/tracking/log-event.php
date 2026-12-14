<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\ActivityLogService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$user = AuthMiddleware::authenticate();
$body = Request::json();

$eventType = strtoupper(trim((string)($body['event_type'] ?? 'GPS_ERROR')));
$allowed = ['GPS_ERROR', 'GPS_PERMISSION_DENIED', 'GPS_GRANTED', 'NETWORK_ONLINE', 'NETWORK_OFFLINE'];
if (!in_array($eventType, $allowed, true)) {
    $eventType = 'GPS_ERROR';
}

$detail = is_array($body['detail'] ?? null) ? $body['detail'] : [];
ActivityLogService::record((int)$user['id'], $eventType, $detail);

Response::json(['logged' => true, 'event_type' => $eventType], 200, 'Event logged');
