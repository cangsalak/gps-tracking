<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Enterprise Database Connection Manager (PostgreSQL 16 + PostGIS / SQLite Hybrid).
 */
class Database
{
    private static ?PDO $instance = null;
    private static string $activeDriver = 'pgsql';

    private function __construct() {}
    private function __clone() {}

    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            $config = require __DIR__ . '/../../config/database.php';
            $driver = $config['driver'];

            if ($driver === 'pgsql') {
                try {
                    $dsn = sprintf(
                        'pgsql:host=%s;port=%d;dbname=%s;options=\'--client_encoding=UTF8\'',
                        $config['host'],
                        $config['port'],
                        $config['database']
                    );

                    $pdo = new PDO($dsn, $config['username'], $config['password'], $config['options']);
                    // Set timezone to UTC and enforce strict isolation
                    $pdo->exec("SET TIME ZONE 'UTC';");
                    self::$instance = $pdo;
                    self::$activeDriver = 'pgsql';
                } catch (PDOException $e) {
                    error_log('[PGSQL_CONNECT_WARN] PostgreSQL unreachable: ' . $e->getMessage() . '. Checking fallback.');
                    // Graceful fallback to SQLite for tactical local resilience
                    if (!empty($config['sqlite_fallback']['path']) && file_exists($config['sqlite_fallback']['path'])) {
                        $sqlitePdo = new PDO('sqlite:' . $config['sqlite_fallback']['path'], null, null, [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                            PDO::ATTR_TIMEOUT => 5,
                        ]);
                        $sqlitePdo->exec('PRAGMA foreign_keys = ON; PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 5000;');
                        self::registerSqliteFunctions($sqlitePdo);
                        self::$instance = $sqlitePdo;
                        self::$activeDriver = 'sqlite';
                    } else {
                        throw new RuntimeException('Database service temporarily unavailable.');
                    }
                }
            } else {
                // Explicit SQLite mode
                $path = $config['sqlite_fallback']['path'];
                $pdo = new PDO('sqlite:' . $path, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
                $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 5000;');
                self::registerSqliteFunctions($pdo);
                self::$instance = $pdo;
                self::$activeDriver = 'sqlite';
            }
        }

        return self::$instance;
    }

    private static function registerSqliteFunctions(PDO $pdo): void
    {
        $fn = fn() => date('Y-m-d H:i:sP');
        if (method_exists($pdo, 'createFunction')) {
            $pdo->createFunction('clock_timestamp', $fn, 0);
        } else {
            @$pdo->sqliteCreateFunction('clock_timestamp', $fn, 0);
        }
    }

    public static function getActiveDriver(): string
    {
        self::getConnection();
        return self::$activeDriver;
    }

    public static function isPostgreSQL(): bool
    {
        return self::getActiveDriver() === 'pgsql';
    }

    /**
     * Executes a transaction with retry mechanism for high-concurrency ingestion.
     */
    public static function transaction(callable $callback, int $maxRetries = 3): mixed
    {
        $pdo = self::getConnection();
        $attempt = 0;

        while (true) {
            $attempt++;
            try {
                $pdo->beginTransaction();
                $result = $callback($pdo);
                $pdo->commit();
                return $result;
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    try {
                        $pdo->rollBack();
                    } catch (\Throwable) {}
                }

                $msg = $e->getMessage();
                $isDeadlockOrBusy = str_contains($msg, 'deadlock') 
                    || str_contains($msg, 'could not serialize access')
                    || str_contains($msg, 'busy')
                    || str_contains($msg, 'locked');

                if ($isDeadlockOrBusy && $attempt < $maxRetries) {
                    $jitter = random_int(10000, 30000); // 10-30ms
                    usleep($jitter * $attempt);
                    continue;
                }

                throw $e;
            }
        }
    }
}
