<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

$viewer = AuthMiddleware::requireRoles([
    'SUPER_ADMIN', 'ADMINISTRATOR', 'COMMANDER', 'OFFICER',
    'TRAINING_COMMANDER', 'UNIT_COMMANDER', 'MONITORING_OFFICER', 'AUDITOR'
]);

$q = trim((string)Request::input('q', ''));
if ($q === '') {
    Response::json([], 200, 'Empty query');
}

try {
    $pdo = Database::getConnection();
    $isPgsql = Database::isPostgreSQL();
    $like = '%' . $q . '%';
    $secSql = $isPgsql
        ? 'EXTRACT(EPOCH FROM (clock_timestamp() - ll.heartbeat_at))::int'
        : "CAST((strftime('%s', 'now') - strftime('%s', ll.heartbeat_at)) AS INTEGER)";
    $likeOp = $isPgsql ? 'ILIKE' : 'LIKE';

    $sql = "
        SELECT
            u.id,
            u.personnel_id,
            u.full_name,
            u.username,
            un.unit_name,
            un.unit_code,
            r.role_name,
            ll.latitude,
            ll.longitude,
            ll.heartbeat_at,
            ll.logout_at,
            {$secSql} AS seconds_since_heartbeat
        FROM users u
        LEFT JOIN units un ON u.unit_id = un.id
        LEFT JOIN roles r ON u.role_id = r.id
        LEFT JOIN live_locations ll ON ll.user_id = u.id
        WHERE (u.full_name {$likeOp} :q
           OR u.personnel_id {$likeOp} :q
           OR u.username {$likeOp} :q
           OR COALESCE(un.unit_name, '') {$likeOp} :q)
    ";
    $params = [':q' => $like];
    if (($viewer['role_name'] ?? '') !== 'SUPER_ADMIN') {
        $viewerUnitId = (int)($viewer['unit_id'] ?? 0);
        if ($viewerUnitId <= 0) {
            Response::error('The authenticated user is not assigned to a unit.', 403);
        }
        $sql .= ' AND u.unit_id = :unit_id';
        $params[':unit_id'] = $viewerUnitId;
    }
    $sql .= ' ORDER BY u.id ASC LIMIT 12';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    foreach ($rows as &$row) {
        if ($row['logout_at'] !== null) {
            $row['computed_status'] = 'LOGOUT';
        } elseif ($row['heartbeat_at'] !== null && (int)$row['seconds_since_heartbeat'] <= 15) {
            $row['computed_status'] = 'ONLINE';
        } else {
            $row['computed_status'] = 'OFFLINE';
        }
    }
    unset($row);

    Response::json($rows, 200, 'Search results');
} catch (\Throwable $e) {
    error_log('[PERSONNEL_SEARCH_ERR] ' . $e->getMessage());
    Response::error('Search failed.', 500);
}
