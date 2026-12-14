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

AuthMiddleware::authenticate();

try {
    $pdo = Database::getConnection();
    $stmt = $pdo->query("SELECT key, value FROM system_settings");
    $config = [];
    foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
        $config[$row['key']] = json_decode($row['value'], true);
    }

    Response::json($config, 200, 'System runtime configuration');
} catch (\Throwable $e) {
    error_log('[SYS_CONFIG_ERR] ' . $e->getMessage());
    Response::error('Failed to load system config.', 500);
}
