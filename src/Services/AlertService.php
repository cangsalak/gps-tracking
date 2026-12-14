<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Services\AuditService;
use PDO;

class AlertService
{
    public static function listRules(?int $sessionId = null): array
    {
        $pdo = Database::getConnection();
        $sql = "
            SELECT r.*, s.session_name, g.name as geofence_name, a.area_name
            FROM alert_rules r
            LEFT JOIN training_sessions s ON r.training_session_id = s.id
            LEFT JOIN geofences g ON r.geofence_id = g.id
            LEFT JOIN training_areas a ON r.area_id = a.id
        ";
        if ($sessionId !== null && $sessionId > 0) {
            $sql .= " WHERE r.training_session_id = :sid";
            $stmt = $pdo->prepare($sql . " ORDER BY r.id DESC");
            $stmt->execute(['sid' => $sessionId]);
        } else {
            $stmt = $pdo->query($sql . " ORDER BY r.id DESC");
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function createRule(array $data, int $actorId): int
    {
        $pdo = Database::getConnection();
        $isPgsql = Database::isPostgreSQL();
        $activeExpr = $isPgsql ? ':active::boolean' : ':active';
        $stmt = $pdo->prepare("
            INSERT INTO alert_rules (
                rule_name, rule_type, severity, training_session_id, geofence_id, area_id,
                threshold_value, debounce_seconds, is_active, created_by
            ) VALUES (
                :name, :type, :severity, :sid, :gid, :aid,
                :thresh, :debounce, {$activeExpr}, :created_by
            )
        ");
        $stmt->execute([
            'name' => trim($data['rule_name'] ?? 'กฎการแจ้งเตือนใหม่'),
            'type' => $data['rule_type'] ?? 'GEOFENCE_EXIT',
            'severity' => $data['severity'] ?? 'MEDIUM',
            'sid' => !empty($data['training_session_id']) ? (int)$data['training_session_id'] : null,
            'gid' => !empty($data['geofence_id']) ? (int)$data['geofence_id'] : null,
            'aid' => !empty($data['area_id']) ? (int)$data['area_id'] : null,
            'thresh' => isset($data['threshold_value']) ? (float)$data['threshold_value'] : null,
            'debounce' => (int)($data['debounce_seconds'] ?? 30),
            'active' => !empty($data['is_active']) ? ($isPgsql ? true : 1) : ($isPgsql ? false : 0),
            'created_by' => $actorId
        ]);
        $ruleId = (int)$pdo->lastInsertId();

        AuditService::log('ALERT_RULE_CREATE', 'alert_rules', $ruleId, null, $data, $actorId);
        return $ruleId;
    }

    public static function updateRule(int $ruleId, array $data, int $actorId): bool
    {
        $pdo = Database::getConnection();
        $isPgsql = Database::isPostgreSQL();
        $activeExpr = $isPgsql ? ':active::boolean' : ':active';
        $stmt = $pdo->prepare("
            UPDATE alert_rules SET
                rule_name = :name,
                rule_type = :type,
                severity = :severity,
                training_session_id = :sid,
                geofence_id = :gid,
                area_id = :aid,
                threshold_value = :thresh,
                debounce_seconds = :debounce,
                is_active = {$activeExpr},
                updated_at = clock_timestamp()
            WHERE id = :id
        ");
        $stmt->execute([
            'name' => trim($data['rule_name'] ?? 'กฎการแจ้งเตือน'),
            'type' => $data['rule_type'] ?? 'GEOFENCE_EXIT',
            'severity' => $data['severity'] ?? 'MEDIUM',
            'sid' => !empty($data['training_session_id']) ? (int)$data['training_session_id'] : null,
            'gid' => !empty($data['geofence_id']) ? (int)$data['geofence_id'] : null,
            'aid' => !empty($data['area_id']) ? (int)$data['area_id'] : null,
            'thresh' => isset($data['threshold_value']) ? (float)$data['threshold_value'] : null,
            'debounce' => (int)($data['debounce_seconds'] ?? 30),
            'active' => !empty($data['is_active']) ? true : false,
            'id' => $ruleId
        ]);

        AuditService::log('ALERT_RULE_UPDATE', 'alert_rules', $ruleId, null, $data, $actorId);
        return true;
    }

    public static function deleteRule(int $ruleId, int $actorId): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("DELETE FROM alert_rules WHERE id = :id");
        $stmt->execute(['id' => $ruleId]);
        AuditService::log('ALERT_RULE_DELETE', 'alert_rules', $ruleId, null, null, $actorId);
        return true;
    }

    public static function listEvents(int $page = 1, int $limit = 25, ?string $status = null, ?string $severity = null, ?int $sessionId = null): array
    {
        $pdo = Database::getConnection();
        $offset = max(0, ($page - 1) * $limit);

        $conditions = ["1=1"];
        $params = [];

        if ($status !== null && $status !== '') {
            $conditions[] = "e.status = :status";
            $params['status'] = $status;
        }
        if ($severity !== null && $severity !== '') {
            $conditions[] = "e.severity = :severity";
            $params['severity'] = $severity;
        }
        if ($sessionId !== null && $sessionId > 0) {
            $conditions[] = "e.training_session_id = :sid";
            $params['sid'] = $sessionId;
        }

        $whereClause = implode(' AND ', $conditions);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM alert_events e WHERE {$whereClause}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT 
                e.*,
                u.full_name as personnel_name, u.personnel_id as personnel_code,
                s.session_name,
                ack.notes as ack_notes, ack.acknowledged_at, ack_user.full_name as ack_by_name
            FROM alert_events e
            JOIN users u ON e.user_id = u.id
            LEFT JOIN training_sessions s ON e.training_session_id = s.id
            LEFT JOIN alert_acknowledgements ack ON e.id = ack.alert_event_id
            LEFT JOIN users ack_user ON ack.acknowledged_by = ack_user.id
            WHERE {$whereClause}
            ORDER BY e.triggered_at DESC
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'pages' => ceil($total / max(1, $limit)),
            'data' => $items
        ];
    }

    public static function acknowledgeEvent(int $eventId, string $notes, int $actorId): bool
    {
        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare("
                UPDATE alert_events 
                SET status = 'ACKNOWLEDGED'
                WHERE id = :id AND status = 'TRIGGERED'
            ");
            $stmt->execute(['id' => $eventId]);

            $ackStmt = $pdo->prepare("
                INSERT INTO alert_acknowledgements (alert_event_id, acknowledged_by, notes)
                VALUES (:eid, :by, :notes)
            ");
            $ackStmt->execute(['eid' => $eventId, 'by' => $actorId, 'notes' => $notes]);

            AuditService::log('ALERT_ACKNOWLEDGE', 'alert_events', $eventId, null, ['notes' => $notes], $actorId);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function resolveEvent(int $eventId, string $resolutionNotes, int $actorId): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            UPDATE alert_events 
            SET status = 'RESOLVED', resolved_at = clock_timestamp(), resolved_by = :by, resolution_notes = :notes
            WHERE id = :id
        ");
        $stmt->execute(['by' => $actorId, 'notes' => $resolutionNotes, 'id' => $eventId]);

        AuditService::log('ALERT_RESOLVE', 'alert_events', $eventId, null, ['resolution_notes' => $resolutionNotes], $actorId);
        return true;
    }

    public static function recordGeofenceTransitions(
        int $userId,
        int $trainingSessionId,
        array $transitions
    ): array {
        if ($transitions === []) {
            return [];
        }

        $pdo = Database::getConnection();
        if (!$pdo->inTransaction()) {
            return Database::transaction(
                static fn(PDO $_pdo): array => self::recordGeofenceTransitions(
                    $userId,
                    $trainingSessionId,
                    $transitions
                )
            );
        }

        $ruleStmt = $pdo->prepare("
            SELECT id, rule_name, severity, debounce_seconds
            FROM alert_rules
            WHERE is_active = TRUE
              AND rule_type = 'GEOFENCE_EXIT'
              AND (training_session_id IS NULL OR training_session_id = :session_id)
              AND (geofence_id IS NULL OR geofence_id = :geofence_id)
            ORDER BY id ASC
        ");
        $dedupeRadius = self::getDedupeRadiusMeters($pdo);
        $createdEvents = [];

        foreach ($transitions as $transition) {
            if (($transition['event_type'] ?? null) !== 'EXIT') {
                continue;
            }

            $ruleStmt->execute([
                'session_id' => $trainingSessionId,
                'geofence_id' => (int)$transition['geofence_id'],
            ]);

            foreach ($ruleStmt->fetchAll(PDO::FETCH_ASSOC) as $rule) {
                $event = self::persistRuleEvent(
                    $pdo,
                    $rule,
                    $userId,
                    $trainingSessionId,
                    'GEOFENCE_EXIT',
                    sprintf(
                        'กำลังพลออกนอกขอบเขต Geofence: %s',
                        (string)$transition['geofence_name']
                    ),
                    (float)$transition['lat'],
                    (float)$transition['lon'],
                    $dedupeRadius
                );

                if ($event !== null) {
                    $createdEvents[] = $event;
                }
            }
        }

        return $createdEvents;
    }

    public static function evaluateNoSignalAlerts(): int
    {
        if (!Database::isPostgreSQL()) {
            return Database::transaction(static function (PDO $pdo): int {
                $defaultThresh = (float)(AdminService::getSystemSetting('online_timeout_seconds', 15));
                $rules = $pdo->query("
                    SELECT id, rule_name, severity, debounce_seconds, training_session_id, threshold_value
                    FROM alert_rules
                    WHERE is_active = 1 AND rule_type = 'NO_SIGNAL'
                ")->fetchAll(PDO::FETCH_ASSOC);

                $createdCount = 0;
                foreach ($rules as $r) {
                    $thresh = $r['threshold_value'] !== null ? (float)$r['threshold_value'] : $defaultThresh;
                    $sql = "
                        SELECT ts.user_id, ts.id AS tracking_session_id, ts.training_session_id,
                               u.full_name,
                               COALESCE(ll.heartbeat_at, ll.received_at, ts.started_at) AS last_signal_at,
                               ll.latitude, ll.longitude
                        FROM tracking_sessions ts
                        JOIN training_sessions s ON s.id = ts.training_session_id
                          AND s.status = 'ACTIVE'
                          AND CURRENT_TIMESTAMP BETWEEN s.start_datetime AND s.end_datetime
                        JOIN users u ON u.id = ts.user_id
                        LEFT JOIN live_locations ll ON ll.user_id = ts.user_id AND ll.tracking_session_id = ts.id
                        WHERE ts.tracking_status = 'ACTIVE'
                    ";
                    $params = [];
                    if ($r['training_session_id'] !== null) {
                        $sql .= " AND ts.training_session_id = :sid";
                        $params['sid'] = (int)$r['training_session_id'];
                    }
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $cand) {
                        $lastTs = strtotime((string)$cand['last_signal_at'] . ' UTC') ?: strtotime((string)$cand['last_signal_at']);
                        if (!$lastTs || (time() - $lastTs) < $thresh) {
                            continue;
                        }
                        $msg = sprintf('ไม่มีสัญญาณจาก %s เกิน %d วินาที ทั้งที่รอบติดตามยังทำงานอยู่', (string)$cand['full_name'], (int)round($thresh));
                        $ev = self::persistRuleEvent(
                            $pdo,
                            $r,
                            (int)$cand['user_id'],
                            (int)$cand['training_session_id'],
                            'NO_SIGNAL',
                            $msg,
                            $cand['latitude'] !== null ? (float)$cand['latitude'] : null,
                            $cand['longitude'] !== null ? (float)$cand['longitude'] : null,
                            20.0
                        );
                        if ($ev !== null) {
                            $createdCount++;
                        }
                    }
                }
                return $createdCount;
            });
        }

        return Database::transaction(static function (PDO $pdo): int {
            $dedupeRadius = self::getDedupeRadiusMeters($pdo);
            $stmt = $pdo->query("
                WITH applicable_rules AS (
                    SELECT r.id, r.rule_name, r.severity, r.debounce_seconds,
                           r.training_session_id,
                           COALESCE(
                               r.threshold_value,
                               (
                                   SELECT (ss.value #>> '{}')::double precision
                                   FROM system_settings ss
                                   WHERE ss.key = 'online_timeout_seconds'
                               ),
                               15.0
                           ) AS threshold_seconds
                    FROM alert_rules r
                    WHERE r.is_active = TRUE AND r.rule_type = 'NO_SIGNAL'
                ),
                candidates AS (
                    SELECT r.id AS rule_id, r.rule_name, r.severity, r.debounce_seconds,
                           r.threshold_seconds,
                           ts.user_id, ts.id AS tracking_session_id, ts.training_session_id,
                           u.full_name,
                           COALESCE(ll.heartbeat_at, ll.received_at, ts.started_at) AS last_signal_at,
                           ll.latitude, ll.longitude
                    FROM applicable_rules r
                    JOIN tracking_sessions ts
                      ON ts.tracking_status = 'ACTIVE'
                     AND (r.training_session_id IS NULL OR r.training_session_id = ts.training_session_id)
                    JOIN training_sessions s
                      ON s.id = ts.training_session_id
                     AND s.status = 'ACTIVE'
                     AND CURRENT_TIMESTAMP BETWEEN s.start_datetime AND s.end_datetime
                    JOIN users u ON u.id = ts.user_id
                    LEFT JOIN live_locations ll
                      ON ll.user_id = ts.user_id AND ll.tracking_session_id = ts.id
                )
                SELECT *
                FROM candidates
                WHERE last_signal_at <= CLOCK_TIMESTAMP() - make_interval(secs => threshold_seconds)
                ORDER BY rule_id ASC, user_id ASC, tracking_session_id ASC
            ");

            $createdCount = 0;
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $candidate) {
                $thresholdSeconds = max(0.0, (float)$candidate['threshold_seconds']);
                $latitude = $candidate['latitude'] !== null ? (float)$candidate['latitude'] : null;
                $longitude = $candidate['longitude'] !== null ? (float)$candidate['longitude'] : null;
                $message = sprintf(
                    'ไม่มีสัญญาณจาก %s เกิน %d วินาที ทั้งที่รอบติดตามยังทำงานอยู่',
                    (string)$candidate['full_name'],
                    (int)ceil($thresholdSeconds)
                );

                $event = self::persistRuleEvent(
                    $pdo,
                    [
                        'id' => (int)$candidate['rule_id'],
                        'rule_name' => $candidate['rule_name'],
                        'severity' => $candidate['severity'],
                        'debounce_seconds' => (int)$candidate['debounce_seconds'],
                    ],
                    (int)$candidate['user_id'],
                    (int)$candidate['training_session_id'],
                    'NO_SIGNAL',
                    $message,
                    $latitude,
                    $longitude,
                    $dedupeRadius
                );

                if ($event !== null) {
                    $createdCount++;
                }
            }

            return $createdCount;
        });
    }

    public static function evaluateGpsBreach(int $userId, float $lat, float $lon, float $speed, ?int $sessionId): array
    {
        $pdo = Database::getConnection();
        if (!$pdo->inTransaction()) {
            return Database::transaction(
                static fn(PDO $_pdo): array => self::evaluateGpsBreach($userId, $lat, $lon, $speed, $sessionId)
            );
        }

        if ($sessionId === null || $sessionId <= 0) {
            return [];
        }

        $ruleStmt = $pdo->prepare("
            SELECT id, rule_name, severity, threshold_value, debounce_seconds
            FROM alert_rules
            WHERE is_active = TRUE
              AND rule_type = 'SPEED_EXCEEDED'
              AND (training_session_id IS NULL OR training_session_id = :session_id)
            ORDER BY id ASC
        ");
        $ruleStmt->execute(['session_id' => $sessionId]);
        $dedupeRadius = self::getDedupeRadiusMeters($pdo);
        $createdEvents = [];
        $speedKmh = $speed * 3.6;

        foreach ($ruleStmt->fetchAll(PDO::FETCH_ASSOC) as $rule) {
            $thresholdKmh = $rule['threshold_value'] !== null ? (float)$rule['threshold_value'] : 40.0;
            if ($speedKmh <= $thresholdKmh) {
                continue;
            }

            $event = self::persistRuleEvent(
                $pdo,
                $rule,
                $userId,
                $sessionId,
                'SPEED_EXCEEDED',
                sprintf('ตรวจพบความเร็วเกินกฎ %.1f กม./ชม. (ปัจจุบัน %.1f กม./ชม.)', $thresholdKmh, $speedKmh),
                $lat,
                $lon,
                $dedupeRadius
            );
            if ($event !== null) {
                $createdEvents[] = $event;
            }
        }

        return $createdEvents;
    }

    private static function getDedupeRadiusMeters(PDO $pdo): float
    {
        if (!Database::isPostgreSQL()) {
            return max(0.0, (float)AdminService::getSystemSetting('geofence_dedupe_radius_meters', 30.0));
        }
        $stmt = $pdo->query("
            SELECT COALESCE(
                (
                    SELECT (value #>> '{}')::double precision
                    FROM system_settings
                    WHERE key = 'gps_min_accuracy_meters'
                ),
                30.0
            )
        ");
        return max(0.0, (float)$stmt->fetchColumn());
    }

    private static function persistRuleEvent(
        PDO $pdo,
        array $rule,
        int $userId,
        int $trainingSessionId,
        string $eventType,
        string $message,
        ?float $latitude,
        ?float $longitude,
        float $dedupeRadiusMeters
    ): ?array {
        if (($latitude === null) !== ($longitude === null)) {
            throw new \InvalidArgumentException('Alert event coordinates must both be present or both be null.');
        }

        $ruleId = (int)$rule['id'];
        $ruleName = (string)$rule['rule_name'];
        $severity = (string)$rule['severity'];
        $debounceSeconds = max(0, (int)$rule['debounce_seconds']);

        if (Database::isPostgreSQL()) {
            $lockStmt = $pdo->prepare("
                SELECT pg_advisory_xact_lock(hashtextextended(:lock_key, 0))
            ");
            $lockStmt->execute([
                'lock_key' => "alert-event:{$userId}:{$ruleId}:{$eventType}",
            ]);
        }

        $hasLocation = $latitude !== null && $longitude !== null;
        if (!Database::isPostgreSQL()) {
            $dupStmt = $pdo->prepare("
                SELECT id FROM alert_events
                WHERE user_id = :user_id AND rule_id = :rule_id AND event_type = :event_type
                  AND triggered_at >= datetime('now', :offset)
                LIMIT 1
            ");
            $dupStmt->execute([
                'user_id' => $userId,
                'rule_id' => $ruleId,
                'event_type' => $eventType,
                'offset' => "-{$debounceSeconds} seconds",
            ]);
            if ($dupStmt->fetchColumn() !== false) {
                return null;
            }
            $ins = $pdo->prepare("
                INSERT INTO alert_events (rule_id, user_id, training_session_id, event_type, severity, message, latitude, longitude)
                VALUES (:rule_id, :user_id, :session_id, :event_type, :severity, :message, :latitude, :longitude)
            ");
            $ins->execute([
                'rule_id' => $ruleId, 'user_id' => $userId, 'session_id' => $trainingSessionId,
                'event_type' => $eventType, 'severity' => $severity, 'message' => $message,
                'latitude' => $latitude, 'longitude' => $longitude,
            ]);
            return [
                'id' => (int)$pdo->lastInsertId(),
                'rule_id' => $ruleId,
                'rule_name' => $ruleName,
                'event_type' => $eventType,
                'severity' => $severity,
                'message' => $message,
                'latitude' => $latitude,
                'longitude' => $longitude,
            ];
        }

        $duplicateStmt = $pdo->prepare("
            SELECT id
            FROM alert_events
            WHERE user_id = :user_id
              AND rule_id = :rule_id
              AND event_type = :event_type
              AND triggered_at >= CLOCK_TIMESTAMP() - make_interval(secs => :debounce_seconds)
              AND (
                  (:location_missing = TRUE AND geom IS NULL)
                  OR (
                      :location_present = TRUE
                      AND geom IS NOT NULL
                      AND ST_DWithin(
                          geom::geography,
                          ST_SetSRID(ST_MakePoint(:check_lon, :check_lat), 4326)::geography,
                          :radius_meters
                      )
                  )
              )
            LIMIT 1
        ");
        $duplicateStmt->execute([
            'user_id' => $userId,
            'rule_id' => $ruleId,
            'event_type' => $eventType,
            'debounce_seconds' => $debounceSeconds,
            'location_missing' => $hasLocation ? 0 : 1,
            'location_present' => $hasLocation ? 1 : 0,
            'check_lon' => $longitude,
            'check_lat' => $latitude,
            'radius_meters' => $dedupeRadiusMeters,
        ]);

        if ($duplicateStmt->fetchColumn() !== false) {
            return null;
        }

        $insertStmt = $pdo->prepare("
            INSERT INTO alert_events (
                rule_id, user_id, training_session_id, event_type, severity, message,
                latitude, longitude, geom
            ) VALUES (
                :rule_id, :user_id, :session_id, :event_type, :severity, :message,
                :latitude, :longitude,
                ST_SetSRID(ST_MakePoint(:geom_lon, :geom_lat), 4326)
            )
            RETURNING id
        ");
        $insertStmt->execute([
            'rule_id' => $ruleId,
            'user_id' => $userId,
            'session_id' => $trainingSessionId,
            'event_type' => $eventType,
            'severity' => $severity,
            'message' => $message,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'geom_lon' => $longitude,
            'geom_lat' => $latitude,
        ]);

        $eventId = (int)$insertStmt->fetchColumn();
        AuditService::log('ALERT_TRIGGERED', $userId, 'ALERT_EVENT', (string)$eventId);

        return [
            'id' => $eventId,
            'rule_id' => $ruleId,
            'rule_name' => $ruleName,
            'event_type' => $eventType,
            'severity' => $severity,
            'message' => $message,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];
    }
}
