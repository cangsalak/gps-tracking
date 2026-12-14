<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\GeofenceService;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

AuthMiddleware::requireRoles([
    'SUPER_ADMIN',
    'ADMINISTRATOR',
    'COMMANDER',
    'OFFICER',
    'TRAINING_COMMANDER',
    'UNIT_COMMANDER',
    'MONITORING_OFFICER',
]);

$startTime = Request::query('start_time');
$endTime = Request::query('end_time');
if (!is_string($startTime) || !is_string($endTime) || $startTime === '' || $endTime === '') {
    Response::error('start_time and end_time are required RFC 3339 timestamps.', 422);
}

$sessionIdInput = Request::query('session_id');
$sessionId = null;
if ($sessionIdInput !== null) {
    $parsedSessionId = filter_var($sessionIdInput, FILTER_VALIDATE_INT);
    if ($parsedSessionId === false || $parsedSessionId <= 0) {
        Response::error('session_id must be a positive integer.', 422);
    }
    $sessionId = $parsedSessionId;
}

$geofenceIdInput = Request::query('geofence_id');
$geofenceId = null;
if ($geofenceIdInput !== null) {
    $parsedGeofenceId = filter_var($geofenceIdInput, FILTER_VALIDATE_INT);
    if ($parsedGeofenceId === false || $parsedGeofenceId <= 0) {
        Response::error('geofence_id must be a positive integer.', 422);
    }
    $geofenceId = $parsedGeofenceId;
}

try {
    $summary = GeofenceService::getEventSummary(
        $startTime,
        $endTime,
        $sessionId,
        $geofenceId
    );
    Response::success($summary, 'Geofence event summary retrieved successfully');
} catch (\InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422);
} catch (\Throwable $e) {
    error_log('[GEOFENCE_SUMMARY_ERR] ' . $e->getMessage());
    Response::error('Failed to retrieve geofence event summary.', 500);
}
