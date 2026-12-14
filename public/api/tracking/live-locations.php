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

// Only Officers and Commanders can observe Live Dashboard
AuthMiddleware::requireRoles(['SUPER_ADMIN', 'COMMANDER', 'OFFICER']);

$unitId = Request::input('unit_id') ? (int)Request::input('unit_id') : null;
$sessionId = Request::input('session_id') ? (int)Request::input('session_id') : null;

try {
    $locations = TrackingService::getLiveLocations($unitId, $sessionId);
    Response::json($locations, 200, 'Live locations retrieved successfully');
} catch (\Throwable $e) {
    error_log('[LIVE_LOC_ERR] ' . $e->getMessage());
    Response::error('Failed to retrieve live locations.', 500);
}
