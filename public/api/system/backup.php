<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

CsrfMiddleware::handle();
// Only Super Admin can initiate database backup
AuthMiddleware::requireRoles(['SUPER_ADMIN']);

$backupDir = __DIR__ . '/../../../backups';
if (!is_dir($backupDir)) {
    @mkdir($backupDir, 0750, true);
}

$timestamp = gmdate('Ymd_His');
$targetFile = $backupDir . "/personnel_tracking_{$timestamp}.sqlite";

try {
    $pdo = Database::getConnection();
    $escapedPath = str_replace("'", "''", $targetFile);
    $pdo->exec("VACUUM INTO '{$escapedPath}'");

    Response::json([
        'backup_file' => basename($targetFile),
        'file_size_kb' => round(filesize($targetFile) / 1024, 2),
        'created_at_utc' => gmdate('Y-m-d H:i:s'),
    ], 200, 'Database backup created successfully using SQLite Online Backup (VACUUM INTO)');
} catch (\Throwable $e) {
    error_log('[BACKUP_ERR] ' . $e->getMessage());
    Response::error('Failed to create database backup: ' . $e->getMessage(), 500);
}
