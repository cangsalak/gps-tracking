<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\GeofenceService;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

$viewer = AuthMiddleware::authenticate();

$sessionId = (int)Request::input('session_id', 0);
if ($sessionId <= 0) {
    Response::error('กรุณาระบุ session_id ของการฝึก', 422);
}

$roleName = strtoupper((string)($viewer['role_name'] ?? ''));
$privilegedRoles = ['SUPER_ADMIN', 'ADMINISTRATOR', 'TRAINING_COMMANDER', 'MONITORING_OFFICER', 'AUDITOR'];
try {
    if (!in_array($roleName, $privilegedRoles, true)) {
        $viewerUnitId = (int)($viewer['unit_id'] ?? 0);
        if ($viewerUnitId <= 0) {
            Response::error('The authenticated user is not assigned to a unit.', 403);
        }

        $pdo = Database::getConnection();
        $membershipStmt = $pdo->prepare("
            SELECT 1
            FROM training_session_members tsm
            JOIN users member ON member.id = tsm.user_id
            WHERE tsm.training_session_id = :session_id
              AND member.unit_id = :unit_id
            LIMIT 1
        ");
        $membershipStmt->execute([
            'session_id' => $sessionId,
            'unit_id' => $viewerUnitId,
        ]);
        if (!$membershipStmt->fetchColumn()) {
            Response::error('The requested training session is not available to your unit.', 403);
        }
    }

    $fences = GeofenceService::listGeofences($sessionId);
    Response::json($fences, 200, 'Geofences retrieved successfully');
} catch (\Throwable $e) {
    error_log('[GEOFENCE_LIST_ERR] ' . $e->getMessage());
    Response::error('Failed to retrieve geofences.', 500);
}
