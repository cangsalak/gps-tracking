<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Database;
use App\Core\Response;

$startTime = microtime(true);
$dbStatus = 'disconnected';
$driver = 'unknown';

try {
    $pdo = Database::getConnection();
    $driver = Database::getActiveDriver();
    $stmt = $pdo->query('SELECT 1');
    if ($stmt && $stmt->fetch()) {
        $dbStatus = 'connected';
    }
} catch (\Throwable $e) {
    $dbStatus = 'error';
}

$latencyMs = round((microtime(true) - $startTime) * 1000, 2);

$statusCode = ($dbStatus === 'connected') ? 200 : 503;

Response::json([
    'status' => ($dbStatus === 'connected') ? 'healthy' : 'degraded',
    'database' => $dbStatus,
    'engine' => $driver,
    'server_time_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'latency_ms' => $latencyMs,
    'app_version' => '2.0.0-hybrid',
], $statusCode, ($dbStatus === 'connected') ? 'System operational' : 'System degraded');
