<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\ActivityLogService;
use App\Services\TrackingService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

CsrfMiddleware::handle();
$user = AuthMiddleware::authenticate();

$deviceInfo = Request::getUserAgent();

try {
    $result = TrackingService::startTracking((int)$user['id'], $deviceInfo);
    ActivityLogService::record((int)$user['id'], 'GPS_STARTED', [
        'tracking_session_id' => $result['tracking_session_id'] ?? null,
    ], isset($result['tracking_session_id']) ? (int)$result['tracking_session_id'] : null);
    Response::json($result, 200, 'เริ่มการติดตามตำแหน่งเรียบร้อยแล้ว');
} catch (\DomainException $e) {
    Response::error($e->getMessage(), 400);
} catch (\Throwable $e) {
    error_log('[TRACK_START_ERR] ' . $e->getMessage());
    Response::error('เกิดข้อผิดพลาดในการเริ่มติดตาม', 500);
}
