<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\AuditService;

try {
    $user = AuthMiddleware::requirePermission('SYSTEM_MAINTENANCE');
    $body = Request::json();
    $action = $body['action'] ?? '';

    $pdo = Database::getConnection();

    if ($action === 'retention_prune') {
        $days = (int)($body['days'] ?? 90);
        if (Database::isPostgreSQL()) {
            $stmt = $pdo->prepare("DELETE FROM locations WHERE recorded_at < (clock_timestamp() - (:days || ' days')::interval)");
            $stmt->execute(['days' => $days]);
        } else {
            $stmt = $pdo->prepare("DELETE FROM locations WHERE recorded_at < datetime('now', :offset)");
            $stmt->execute(['offset' => "-{$days} days"]);
        }
        $pruned = $stmt->rowCount();

        AuditService::log('MAINTENANCE_PRUNE', 'locations', 0, null, ['days' => $days, 'pruned_count' => $pruned], (int)$user['id']);
        Response::success(['pruned_count' => $pruned], "ล้างข้อมูลพิกัดเก่าเกิน {$days} วัน สำเร็จ ({$pruned} รายการ)");
    } elseif ($action === 'vacuum_analyze') {
        // Vacuum cannot run inside transaction, run analyze
        $pdo->exec("ANALYZE locations; ANALYZE live_locations; ANALYZE audit_logs;");
        AuditService::log('MAINTENANCE_ANALYZE', 'system', 0, null, null, (int)$user['id']);
        Response::success(null, 'ดำเนินการ Analyze & Optimize Index ฐานข้อมูลสำเร็จ');
    } else {
        Response::error('คำสั่งไม่ถูกต้อง', 400);
    }
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
