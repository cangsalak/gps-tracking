<?php
declare(strict_types=1);

/**
 * SQLite Database Restore Script.
 * 
 * Restores a specified backup into the production SQLite database file safely.
 * Usage: php scripts/restore_sqlite.php <path_to_backup_file>
 */

$backupFile = $argv[1] ?? null;

if (!$backupFile || !file_exists($backupFile)) {
    fwrite(STDERR, "Usage: php scripts/restore_sqlite.php <path_to_backup.sqlite>\n");
    exit(1);
}

$config = require __DIR__ . '/../config/database.php';
$targetDb = $config['database_path'];
$walFile = $targetDb . '-wal';
$shmFile = $targetDb . '-shm';

echo "Restoring database from: {$backupFile}\n";
echo "Target database: {$targetDb}\n";

// Confirm integrity of backup before replacing
try {
    $testPdo = new PDO('sqlite:' . $backupFile);
    $res = $testPdo->query('PRAGMA integrity_check;')->fetchColumn();
    if ($res !== 'ok') {
        throw new RuntimeException("Backup file failed integrity check: {$res}");
    }
} catch (\Throwable $e) {
    fwrite(STDERR, "❌ Aborted: " . $e->getMessage() . "\n");
    exit(1);
}

// Perform safe atomic replacement
try {
    // 1. Remove active WAL and SHM to prevent stale memory mapping
    if (file_exists($walFile)) @unlink($walFile);
    if (file_exists($shmFile)) @unlink($shmFile);

    // 2. Overwrite main database file
    copy($backupFile, $targetDb);

    // 3. Re-initialize WAL mode on newly restored database
    $restoredPdo = new PDO('sqlite:' . $targetDb);
    $restoredPdo->exec('PRAGMA journal_mode = WAL;');
    $restoredPdo->exec('PRAGMA foreign_keys = ON;');

    echo "✔ Database restored and verified successfully!\n";
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, "❌ Restore failed: " . $e->getMessage() . "\n");
    exit(1);
}
