<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\AuditService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

CsrfMiddleware::handle();
$user = AuthMiddleware::requireRoles([
    'SUPER_ADMIN', 'ADMINISTRATOR', 'COMMANDER', 'OFFICER',
    'TRAINING_COMMANDER', 'UNIT_COMMANDER', 'MONITORING_OFFICER'
]);

$id = (int)Request::input('id', 0);
if ($id <= 0) {
    Response::error('รหัส Geofence ไม่ถูกต้อง', 422);
}

try {
    $pdo = Database::getConnection();
    $stmt = $pdo->prepare("UPDATE geofences SET status = 'INACTIVE' WHERE id = :id");
    $stmt->execute(['id' => $id]);

    if ($stmt->rowCount() === 0) {
        Response::error('ไม่พบ Geofence ที่ต้องการลบ', 404);
    }

    AuditService::log('GEOFENCE_DELETE', 'geofences', $id, null, ['status' => 'INACTIVE'], (int)$user['id']);
    Response::json(['deleted_id' => $id], 200, 'ลบขอบเขต Geofence เรียบร้อยแล้ว');
} catch (\Throwable $e) {
    error_log('[GEOFENCE_DEL_ERR] ' . $e->getMessage());
    Response::error('Failed to delete geofence.', 500);
}
