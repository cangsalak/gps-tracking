<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\TrackingService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

CsrfMiddleware::handle();
$user = AuthMiddleware::authenticate();

$lat = (float)Request::input('latitude');
$lon = (float)Request::input('longitude');
$accuracy = (float)Request::input('accuracy');
$altitude = Request::input('altitude') !== null ? (float)Request::input('altitude') : null;
$speed = Request::input('speed') !== null ? (float)Request::input('speed') : null;
$heading = Request::input('heading') !== null ? (float)Request::input('heading') : null;
$batteryInput = Request::input('battery_level');
$batteryLevel = $batteryInput !== null && is_numeric($batteryInput)
    ? (float)$batteryInput
    : null;
$clientTimestampMs = (int)Request::input('recorded_at_timestamp_ms', (time() * 1000));

if (
    ($batteryInput !== null && !is_numeric($batteryInput))
    || ($batteryLevel !== null && (!is_finite($batteryLevel) || $batteryLevel < 0.0 || $batteryLevel > 100.0))
) {
    Response::error('Battery level must be a number between 0 and 100.', 422);
}

try {
    $result = TrackingService::updateLocation(
        (int)$user['id'],
        $lat,
        $lon,
        $accuracy,
        $altitude,
        $speed,
        $heading,
        $clientTimestampMs,
        $batteryLevel
    );

    Response::json($result, 200, 'Location recorded successfully');
} catch (\InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422);
} catch (\DomainException $e) {
    Response::error($e->getMessage(), 400);
} catch (\Throwable $e) {
    error_log('[UPDATE_LOC_ERR] ' . $e->getMessage());
    Response::error('Failed to record location data.', 500);
}
