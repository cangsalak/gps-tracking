<?php
declare(strict_types=1);

/**
 * SQLite Safe Online Backup Script.
 * 
 * Safely creates a frozen, consistent snapshot of the active SQLite database
 * including all unflushed WAL transactions without locking writers or corrupting data.
 *
 * Usage: php scripts/backup_sqlite.php [destination_directory]
 */

require_once __DIR__ . '/../src/init.php';

use App\Core\Database;

$backupDir = $argv[1] ?? __DIR__ . '/../backups';

if (!is_dir($backupDir)) {
    if (!mkdir($backupDir, 0750, true) && !is_dir($backupDir)) {
        fwrite(STDERR, "Error: Cannot create backup directory: {$backupDir}\n");
        exit(1);
    }
}

$timestamp = gmdate('Ymd_His');
$targetFile = rtrim($backupDir, '/') . "/personnel_tracking_{$timestamp}.sqlite";

echo "Starting SQLite Safe Online Backup...\n";
echo "Target: {$targetFile}\n";

$startTime = microtime(true);

try {
    $pdo = Database::getConnection();

    // Use VACUUM INTO for atomic, transactionally-consistent snapshot of DB + WAL
    $escapedPath = str_replace("'", "''", $targetFile);
    $pdo->exec("VACUUM INTO '{$escapedPath}'");

    $elapsed = round((microtime(true) - $startTime) * 1000, 2);
    $fileSizeKb = round(filesize($targetFile) / 1024, 2);

    echo "✔ Backup completed successfully in {$elapsed} ms!\n";
    echo "✔ Backup File Size: {$fileSizeKb} KB\n";
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, "❌ Backup failed: " . $e->getMessage() . "\n");
    if (file_exists($targetFile)) {
        @unlink($targetFile);
    }
    exit(1);
}
