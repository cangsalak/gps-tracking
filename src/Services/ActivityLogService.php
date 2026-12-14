<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * ActivityLogService
 *
 * Records and queries detailed personnel activity events
 * (LOGIN, LOGOUT, GPS_STARTED, GPS_STOPPED, GPS_ERROR, NETWORK_ONLINE, NETWORK_OFFLINE, HEARTBEAT_LOST, ADMIN_ACTION)
 */
class ActivityLogService
{
    /**
     * Record a personnel activity event into activity_logs_detail.
     */
    public static function record(
        int $userId,
        string $eventType,
        array $eventDetail = [],
        ?int $trackingSessionId = null,
        ?string $clientIp = null,
        ?string $deviceInfo = null
    ): void {
        try {
            $pdo = Database::getConnection();
            $isPgsql = Database::isPostgreSQL();
            $sql = $isPgsql
                ? "INSERT INTO activity_logs_detail (user_id, tracking_session_id, event_type, event_detail, occurred_at, client_ip, device_info)
                   VALUES (:uid, :tsid, :etype, :detail::jsonb, clock_timestamp(), :ip, :dev)"
                : "INSERT INTO activity_logs_detail (user_id, tracking_session_id, event_type, event_detail, occurred_at, client_ip, device_info)
                   VALUES (:uid, :tsid, :etype, :detail, clock_timestamp(), :ip, :dev)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':uid'    => $userId,
                ':tsid'   => $trackingSessionId,
                ':etype'  => strtoupper(substr($eventType, 0, 50)),
                ':detail' => json_encode($eventDetail, JSON_UNESCAPED_UNICODE),
                ':ip'     => $clientIp ?: ($_SERVER['REMOTE_ADDR'] ?? null),
                ':dev'    => $deviceInfo ? substr($deviceInfo, 0, 255) : substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
            ]);
        } catch (\Throwable $e) {
            error_log('[ACTIVITY_LOG_ERR] ' . $e->getMessage());
        }
    }

    /**
     * Query activity logs for a specific user with optional filters.
     */
    public static function getByUser(
        int $userId,
        ?string $eventType = null,
        ?string $from = null,
        ?string $to = null,
        ?string $search = null,
        int $page = 1,
        int $perPage = 25
    ): array {
        $pdo = Database::getConnection();
        $isPgsql = Database::isPostgreSQL();
        $where = ['a.user_id = :uid'];
        $params = [':uid' => $userId];

        if ($eventType !== null && $eventType !== '') {
            $where[] = 'a.event_type = :etype';
            $params[':etype'] = $eventType;
        }
        if ($from !== null && $from !== '') {
            $where[] = 'a.occurred_at >= :from_dt';
            $params[':from_dt'] = $from;
        }
        if ($to !== null && $to !== '') {
            $where[] = 'a.occurred_at <= :to_dt';
            $params[':to_dt'] = $to;
        }
        if ($search !== null && $search !== '') {
            $where[] = $isPgsql
                ? '(a.event_type ILIKE :q OR a.event_detail::text ILIKE :q OR COALESCE(a.device_info, \'\') ILIKE :q)'
                : '(a.event_type LIKE :q OR a.event_detail LIKE :q OR COALESCE(a.device_info, \'\') LIKE :q)';
            $params[':q'] = '%' . $search . '%';
        }

        $whereSql = implode(' AND ', $where);

        // Total count
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs_detail a WHERE {$whereSql}");
        $cntStmt->execute($params);
        $total = (int)$cntStmt->fetchColumn();

        $offset = max(0, ($page - 1) * $perPage);
        $ipExpr = $isPgsql ? 'a.client_ip::text AS client_ip' : 'a.client_ip AS client_ip';
        $sql = "
            SELECT
                a.id,
                a.user_id,
                a.tracking_session_id,
                a.event_type,
                a.event_detail,
                a.occurred_at,
                {$ipExpr},
                a.device_info
            FROM activity_logs_detail a
            WHERE {$whereSql}
            ORDER BY a.occurred_at DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $bkkTz = new \DateTimeZone('Asia/Bangkok');
        $utcTz = new \DateTimeZone('UTC');
        foreach ($rows as &$r) {
            $r['event_detail'] = is_string($r['event_detail']) ? json_decode($r['event_detail'], true) : ($r['event_detail'] ?? []);
            if (!empty($r['occurred_at'])) {
                try {
                    $r['occurred_at'] = (new \DateTimeImmutable((string)$r['occurred_at'], $utcTz))
                        ->setTimezone($bkkTz)
                        ->format('c');
                } catch (\Throwable $e) {
                    // keep raw
                }
            }
        }
        unset($r);

        return [
            'logs'       => $rows,
            'total'      => $total,
            'page'       => $page,
            'per_page'   => $perPage,
            'total_pages'=> max(1, (int)ceil($total / $perPage)),
        ];
    }
}
