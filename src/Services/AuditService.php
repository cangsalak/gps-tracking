<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use PDO;

/**
 * Immutable Audit Logging Service (Production PostgreSQL + PostGIS Edition).
 */
class AuditService
{
    public static function log(
        string $action,
        mixed $arg2 = null,
        mixed $arg3 = null,
        mixed $arg4 = null,
        mixed $arg5 = null,
        mixed $arg6 = null,
        ?array $context = null
    ): void {
        try {
            $pdo = Database::getConnection();

            $userId = null;
            $entityType = null;
            $entityId = null;

            if (is_int($arg2)) {
                $userId = $arg2;
                $entityType = is_string($arg3) ? $arg3 : null;
                $entityId = $arg4 !== null ? (string)$arg4 : null;
            } elseif (is_string($arg2)) {
                $entityType = $arg2;
                $entityId = $arg3 !== null ? (string)$arg3 : null;
                if (is_int($arg6)) $userId = $arg6;
                elseif (is_int($arg5)) $userId = $arg5;
                elseif (is_int($arg4)) $userId = $arg4;
            }

            $ip = Request::getClientIp();
            if (empty($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
                $ip = '127.0.0.1';
            }

            $ua = substr(Request::getUserAgent(), 0, 255);
            $isPostgreSQL = Database::isPostgreSQL();
            $contextExpression = $isPostgreSQL ? 'CAST(:context AS JSONB)' : ':context';
            $createdAtExpression = $isPostgreSQL ? 'clock_timestamp()' : 'CURRENT_TIMESTAMP';

            $stmt = $pdo->prepare("
                INSERT INTO audit_logs (
                    user_id, action, entity_type, entity_id, context, ip_address, user_agent, created_at
                ) VALUES (
                    :user_id, :action, :entity_type, :entity_id, {$contextExpression}, :ip_address, :user_agent, {$createdAtExpression}
                )
            ");

            $stmt->execute([
                'user_id' => $userId,
                'action' => substr($action, 0, 80),
                'entity_type' => $entityType ? substr($entityType, 0, 50) : null,
                'entity_id' => $entityId ? substr($entityId, 0, 50) : null,
                'context' => self::encodeContext($context),
                'ip_address' => $ip,
                'user_agent' => $ua,
            ]);
        } catch (\Throwable $e) {
            error_log('[AUDIT_ERROR] Failed to record audit log: ' . $e->getMessage());
        }
    }

    public static function logMany(array $entries): void
    {
        if ($entries === []) {
            return;
        }

        $pdo = Database::getConnection();
        if (!$pdo->inTransaction()) {
            throw new \LogicException('Batch audit logging requires an active transaction.');
        }

        $ip = Request::getClientIp();
        if (empty($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = '127.0.0.1';
        }
        $userAgent = substr(Request::getUserAgent(), 0, 255);
        $isPostgreSQL = Database::isPostgreSQL();
        $values = [];
        $params = [];

        foreach (array_values($entries) as $index => $entry) {
            if (!is_array($entry) || !is_string($entry['action'] ?? null)) {
                throw new \InvalidArgumentException('Each audit entry must include an action string.');
            }

            $contextPlaceholder = ':context_' . $index;
            $contextValue = self::encodeContext($entry['context'] ?? null);
            $contextExpression = $isPostgreSQL
                ? 'CAST(' . $contextPlaceholder . ' AS JSONB)'
                : $contextPlaceholder;

            $values[] = sprintf(
                '(:user_id_%1$d, :action_%1$d, :entity_type_%1$d, :entity_id_%1$d, %2$s, :ip_%1$d, :user_agent_%1$d, %3$s)',
                $index,
                $contextExpression,
                $isPostgreSQL ? 'clock_timestamp()' : 'CURRENT_TIMESTAMP'
            );
            $params['user_id_' . $index] = isset($entry['user_id']) ? (int)$entry['user_id'] : null;
            $params['action_' . $index] = substr($entry['action'], 0, 80);
            $params['entity_type_' . $index] = isset($entry['entity_type'])
                ? substr((string)$entry['entity_type'], 0, 50)
                : null;
            $params['entity_id_' . $index] = isset($entry['entity_id'])
                ? substr((string)$entry['entity_id'], 0, 50)
                : null;
            $params['context_' . $index] = $contextValue;
            $params['ip_' . $index] = $ip;
            $params['user_agent_' . $index] = $userAgent;
        }

        $sql = '
            INSERT INTO audit_logs (
                user_id, action, entity_type, entity_id, context, ip_address, user_agent, created_at
            ) VALUES ' . implode(', ', $values);

        try {
            $pdo->prepare($sql)->execute($params);
        } catch (\Throwable $e) {
            error_log('[AUDIT_ERROR] Failed to record batch audit logs: ' . $e->getMessage());
            throw $e;
        }
    }

    private static function encodeContext(?array $context): ?string
    {
        if ($context === null) {
            return null;
        }

        return json_encode(
            $context,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }
}
