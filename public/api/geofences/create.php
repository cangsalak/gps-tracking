<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\GeofenceService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

CsrfMiddleware::handle();
$user = AuthMiddleware::requireRoles([
    'SUPER_ADMIN', 'ADMINISTRATOR', 'COMMANDER', 'OFFICER',
    'TRAINING_COMMANDER', 'UNIT_COMMANDER', 'MONITORING_OFFICER'
]);

$trainingSessionId = (int)Request::input('training_session_id', 0);
$name = trim((string)Request::input('name', ''));
$type = strtoupper(trim((string)Request::input('geometry_type', '')));
$data = Request::input('geometry_data');
$radius = Request::input('radius') !== null ? (float)Request::input('radius') : null;

if ($trainingSessionId <= 0 || empty($name) || !in_array($type, ['CIRCLE', 'POLYGON'], true) || empty($data)) {
    Response::error('ข้อมูล Geofence ไม่ถูกต้องหรือกรอกไม่ครบถ้วน', 422);
}

try {
    $newId = GeofenceService::createGeofence([
        'training_session_id' => $trainingSessionId,
        'name' => $name,
        'geometry_type' => $type,
        'geometry_data' => $data,
        'radius' => $radius,
    ], (int)$user['id']);

    Response::json(['id' => $newId], 201, 'สร้างขอบเขต Geofence สำเร็จ');
} catch (\Throwable $e) {
    error_log('[GEOFENCE_CREATE_ERR] ' . $e->getMessage());
    Response::error('Failed to create geofence.', 500);
}
