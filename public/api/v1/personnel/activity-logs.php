<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\ActivityLogService;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

$viewer = AuthMiddleware::requireRoles([
    'SUPER_ADMIN', 'ADMINISTRATOR', 'COMMANDER', 'OFFICER',
    'TRAINING_COMMANDER', 'UNIT_COMMANDER', 'MONITORING_OFFICER', 'AUDITOR'
]);

$userId = (int)Request::input('user_id', 0);
if ($userId <= 0) {
    Response::error('Missing or invalid user_id parameter.', 422);
}

$eventType = Request::input('event_type');
$from      = Request::input('from');
$to        = Request::input('to');
$search    = Request::input('search');
$page      = max(1, (int)Request::input('page', 1));
$perPage   = min(100, max(5, (int)Request::input('per_page', 25)));
$exportCsv = Request::input('export') === 'csv';

try {
    $pdo = Database::getConnection();
    $userSql = "
        SELECT u.id, u.personnel_id, u.full_name, u.username, un.unit_name, un.unit_code,
               ll.latitude, ll.longitude, ll.heartbeat_at, ll.logout_at, ll.logout_reason, ll.received_at
        FROM users u
        LEFT JOIN units un ON u.unit_id = un.id
        LEFT JOIN live_locations ll ON ll.user_id = u.id
        WHERE u.id = :uid
    ";
    $userParams = [':uid' => $userId];
    $viewerRole = strtoupper((string)($viewer['role_name'] ?? ''));
    if (!in_array($viewerRole, ['SUPER_ADMIN', 'ADMINISTRATOR', 'TRAINING_COMMANDER', 'AUDITOR'], true)) {
        $viewerUnitId = (int)($viewer['unit_id'] ?? 0);
        if ($viewerUnitId <= 0) {
            Response::error('The authenticated user is not assigned to a unit.', 403);
        }
        $userSql .= ' AND u.unit_id = :unit_id';
        $userParams[':unit_id'] = $viewerUnitId;
    }

    $userStmt = $pdo->prepare($userSql);
    $userStmt->execute($userParams);
    $personnel = $userStmt->fetch(\PDO::FETCH_ASSOC);

    if (!$personnel) {
        Response::error('Personnel not found.', 404);
    }

    if ($exportCsv) {
        $data = ActivityLogService::getByUser($userId, $eventType, $from, $to, $search, 1, 2000);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="activity_log_' . ($personnel['personnel_id'] ?? $userId) . '_' . date('Ymd_His') . '.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID', 'Occurred At', 'Event Type', 'Detail', 'Client IP', 'Device Info']);
        foreach ($data['logs'] as $row) {
            fputcsv($out, [
                $row['id'],
                $row['occurred_at'],
                $row['event_type'],
                json_encode($row['event_detail'], JSON_UNESCAPED_UNICODE),
                $row['client_ip'] ?? '',
                $row['device_info'] ?? '',
            ]);
        }
        fclose($out);
        exit;
    }

    $result = ActivityLogService::getByUser($userId, $eventType, $from, $to, $search, $page, $perPage);
    $result['personnel'] = $personnel;

    Response::json($result, 200, 'Activity logs retrieved');
} catch (\Throwable $e) {
    error_log('[ACTIVITY_API_ERR] ' . $e->getMessage());
    Response::error('Failed to retrieve activity logs: ' . $e->getMessage(), 500);
}
