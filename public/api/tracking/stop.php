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

try {
    TrackingService::stopTracking((int)$user['id']);
    ActivityLogService::record((int)$user['id'], 'GPS_STOPPED', ['reason' => 'USER_STOP']);
    Response::json(null, 200, 'หยุดการติดตามตำแหน่งเรียบร้อยแล้ว');
} catch (\Throwable $e) {
    error_log('[TRACK_STOP_ERR] ' . $e->getMessage());
    Response::error('เกิดข้อผิดพลาดในการหยุดติดตาม', 500);
}
