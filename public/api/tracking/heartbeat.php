<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$user = AuthMiddleware::authenticate();
$userId = (int)$user['id'];

$body = Request::json();
$connectionStatus = in_array($body['connection_status'] ?? '', ['ONLINE', 'LIVE', 'OFFLINE', 'GPS_ERROR'], true)
    ? ($body['connection_status'] ?? 'ONLINE')
    : 'ONLINE';

// Map ONLINE → LIVE for connection_status check constraint compatibility
$dbStatus = $connectionStatus === 'ONLINE' ? 'LIVE' : $connectionStatus;

$pdo = Database::getConnection();
$now = date('c');

try {
    // Update heartbeat_at in live_locations (upsert — only if row exists for this user)
    $stmt = $pdo->prepare("
        UPDATE live_locations
        SET heartbeat_at = clock_timestamp(),
            connection_status = :status,
            logout_at = NULL,
            logout_reason = NULL
        WHERE user_id = :uid
    ");
    $stmt->execute([':status' => $dbStatus, ':uid' => $userId]);

    $updated = $stmt->rowCount();

    // Also log activity for heartbeat_lost recovery if needed
    if ($updated > 0) {
        Response::json([
            'heartbeat_recorded' => true,
            'server_time' => $now,
            'user_id' => $userId,
        ], 200, 'Heartbeat received');
    } else {
        // No live location row yet — that's OK, GPS not started
        Response::json([
            'heartbeat_recorded' => false,
            'server_time' => $now,
            'user_id' => $userId,
            'note' => 'No active live location row. GPS tracking may not have started.',
        ], 200, 'Heartbeat acknowledged (no GPS row)');
    }
} catch (\Throwable $e) {
    error_log('[HEARTBEAT_ERR] ' . $e->getMessage());
    Response::error('Failed to record heartbeat.', 500);
}
