<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\TrackingService;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

$user = AuthMiddleware::authenticate();
$activeSession = TrackingService::getActiveTrackingSession((int)$user['id']);

Response::json([
    'is_tracking' => $activeSession !== null,
    'session' => $activeSession,
], 200, 'Tracking status retrieved');
