<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Utils\GeoUtils;
use PDO;

/**
 * Real-time GPS Tracking Engine (SQLite Edition with Concurrency Retry).
 */
class TrackingService
{
    public static function startTracking(int $userId, string $deviceInfo): array
    {
        $activeSession = TrainingService::getActiveSessionForUser($userId);
        if (!$activeSession) {
            throw new \DomainException('ไม่พบรอบการฝึกซ้อมที่เปิดใช้งานและมอบหมายให้คุณในขณะนี้');
        }

        $pdo = Database::getConnection();

        // Reuse existing ACTIVE tracking session for the same training_session_id
        // so page navigation does not churn sessions or spam GPS_STARTED logs.
        $existingStmt = $pdo->prepare("
            SELECT id FROM tracking_sessions
            WHERE user_id = :uid AND training_session_id = :sid AND tracking_status = 'ACTIVE'
            ORDER BY started_at DESC LIMIT 1
        ");
        $existingStmt->execute(['uid' => $userId, 'sid' => $activeSession['id']]);
        $existingId = $existingStmt->fetchColumn();
        if ($existingId) {
            return [
                'tracking_session_id' => (int)$existingId,
                'training_session' => $activeSession,
                'reused' => true,
            ];
        }

        // Close any prior orphaned active sessions from other training sessions
        $closeStmt = $pdo->prepare("
            UPDATE tracking_sessions 
            SET tracking_status = 'STOPPED', ended_at = CURRENT_TIMESTAMP
            WHERE user_id = :uid AND tracking_status = 'ACTIVE'
        ");
        $closeStmt->execute(['uid' => $userId]);

        // Start new tracking session
        $insertStmt = $pdo->prepare("
            INSERT INTO tracking_sessions (
                user_id, training_session_id, started_at, tracking_status, device_info
            ) VALUES (
                :uid, :sid, CURRENT_TIMESTAMP, 'ACTIVE', :device_info
            )
        ");
        $insertStmt->execute([
            'uid' => $userId,
            'sid' => $activeSession['id'],
            'device_info' => $deviceInfo,
        ]);

        $trackingSessionId = (int)$pdo->lastInsertId();

        AuditService::log('TRACKING_START', $userId, 'TRACKING_SESSION', (string)$trackingSessionId);

        return [
            'tracking_session_id' => $trackingSessionId,
            'training_session' => $activeSession,
        ];
    }

    public static function stopTracking(int $userId): void
    {
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare("
            UPDATE tracking_sessions 
            SET tracking_status = 'STOPPED', ended_at = CURRENT_TIMESTAMP
            WHERE user_id = :uid AND tracking_status = 'ACTIVE'
        ");
        $stmt->execute(['uid' => $userId]);

        $liveStmt = $pdo->prepare("
            UPDATE live_locations 
            SET connection_status = 'OFFLINE'
            WHERE user_id = :uid
        ");
        $liveStmt->execute(['uid' => $userId]);

        AuditService::log('TRACKING_STOP', $userId, 'USER', (string)$userId);
    }

    public static function getActiveTrackingSession(int $userId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT ts.id, ts.user_id, ts.training_session_id, ts.started_at, ts.tracking_status,
                   tr.session_name
            FROM tracking_sessions ts
            JOIN training_sessions tr ON ts.training_session_id = tr.id
            WHERE ts.user_id = :uid AND ts.tracking_status = 'ACTIVE'
            ORDER BY ts.id DESC
            LIMIT 1
        ");
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function updateLocation(
        int $userId,
        float $latitude,
        float $longitude,
        float $accuracy,
        ?float $altitude,
        ?float $speed,
        ?float $heading,
        int $clientTimestampMs,
        ?float $batteryLevel = null
    ): array {
        // Defensive Coordinate Validation
        if (!GeoUtils::isValidCoordinate($latitude, $longitude, $accuracy)) {
            throw new \InvalidArgumentException('พิกัดหรือค่าความแม่นยำทางภูมิศาสตร์ไม่ถูกต้อง');
        }

        // Replay Attack & Timestamp Staleness Defense
        $clientTimeSec = (int)($clientTimestampMs / 1000);
        $currentTimeSec = time();
        $timeDiff = $currentTimeSec - $clientTimeSec;

        if ($timeDiff > 300 || $timeDiff < -60) {
            throw new \InvalidArgumentException('Timestamp ของข้อมูลพิกัดเก่าเกินไปหรือไม่อยู่ในช่วงเวลาที่ยอมรับได้');
        }

        $recordedAt = gmdate('Y-m-d H:i:s', $clientTimeSec)
            . sprintf('.%06d+00:00', ($clientTimestampMs % 1000) * 1000);

        $activeSession = self::getActiveTrackingSession($userId);
        if (!$activeSession) {
            throw new \DomainException('ไม่พบ Session การติดตามที่กำลัง ACTIVE กรุณากดเริ่มติดตามใหม่');
        }

        $trackingSessionId = (int)$activeSession['id'];
        $trainingSessionId = (int)$activeSession['training_session_id'];

        // High-concurrency transaction execution with automatic retry
        return Database::transaction(function (PDO $pdo) use (
            $userId, $trackingSessionId, $trainingSessionId, $latitude, $longitude,
            $accuracy, $altitude, $speed, $heading, $recordedAt, $batteryLevel
        ) {
            $isPgsql = Database::isPostgreSQL();
            $sequenceNo = 0;
            if ($isPgsql) {
                $sessionLockStmt = $pdo->prepare("
                    SELECT id
                    FROM tracking_sessions
                    WHERE id = :tsid
                    FOR UPDATE
                ");
                $sessionLockStmt->execute(['tsid' => $trackingSessionId]);

                $sequenceStmt = $pdo->prepare("
                    SELECT COALESCE(MAX(sequence_no), 0) + 1
                    FROM locations
                    WHERE tracking_session_id = :tsid
                ");
                $sequenceStmt->execute(['tsid' => $trackingSessionId]);
                $sequenceNo = (int)$sequenceStmt->fetchColumn();
            }

            $liveSequenceColumn = $isPgsql ? 'sequence_no, ' : '';
            $liveSequenceValue = $isPgsql ? ':sequence_no, ' : '';
            $liveSequenceUpdate = $isPgsql ? 'sequence_no = excluded.sequence_no, ' : '';

            // 1. Insert into locations
            $locStmt = $pdo->prepare("
                INSERT INTO locations (
                    user_id, tracking_session_id, sequence_no, latitude, longitude, accuracy,
                    altitude, speed, heading, recorded_at, received_at
                ) VALUES (
                    :uid, :tsid, :sequence_no, :lat, :lon, :acc, :alt, :spd, :hdg, :recorded_at, CURRENT_TIMESTAMP
                )
            ");
            $locStmt->execute([
                'uid' => $userId,
                'tsid' => $trackingSessionId,
                'sequence_no' => $sequenceNo,
                'lat' => $latitude,
                'lon' => $longitude,
                'acc' => $accuracy,
                'alt' => $altitude,
                'spd' => $speed,
                'hdg' => $heading,
                'recorded_at' => $recordedAt,
            ]);

            // 2. Upsert into live_locations
            $liveStmt = $pdo->prepare("
                INSERT INTO live_locations (
                    user_id, tracking_session_id, {$liveSequenceColumn}latitude, longitude, accuracy,
                    speed, heading, recorded_at, received_at, connection_status
                ) VALUES (
                    :uid, :tsid, {$liveSequenceValue}:lat, :lon, :acc, :spd, :hdg, :recorded_at, CURRENT_TIMESTAMP, 'ONLINE'
                ) ON CONFLICT(user_id) DO UPDATE SET
                    tracking_session_id = excluded.tracking_session_id,
                    {$liveSequenceUpdate}
                    latitude = excluded.latitude,
                    longitude = excluded.longitude,
                    accuracy = excluded.accuracy,
                    speed = excluded.speed,
                    heading = excluded.heading,
                    recorded_at = excluded.recorded_at,
                    received_at = CURRENT_TIMESTAMP,
                    connection_status = 'ONLINE'
                WHERE excluded.tracking_session_id <> live_locations.tracking_session_id
                   OR excluded.recorded_at > live_locations.recorded_at
            ");
            $liveParams = [
                'uid' => $userId,
                'tsid' => $trackingSessionId,
                'lat' => $latitude,
                'lon' => $longitude,
                'acc' => $accuracy,
                'spd' => $speed,
                'hdg' => $heading,
                'recorded_at' => $recordedAt,
            ];
            if ($isPgsql) {
                $liveParams['sequence_no'] = $sequenceNo;
            }
            $liveStmt->execute($liveParams);
            $locationIsNewest = $liveStmt->rowCount() > 0;

            $geofenceAlerts = [];
            if ($locationIsNewest) {
                $geofenceAlerts = GeofenceService::checkGeofenceTransitions(
                    $userId,
                    $trackingSessionId,
                    $trainingSessionId,
                    $latitude,
                    $longitude,
                    $accuracy,
                    $recordedAt,
                    $batteryLevel
                );

                AlertService::evaluateGpsBreach(
                    $userId,
                    $latitude,
                    $longitude,
                    $speed ?? 0.0,
                    $trainingSessionId
                );
                AlertService::recordGeofenceTransitions(
                    $userId,
                    $trainingSessionId,
                    $geofenceAlerts
                );
            }

            return [
                'recorded_at' => $recordedAt,
                'geofence_alerts' => $geofenceAlerts,
            ];
        });
    }

    public static function getLiveLocations(?int $unitId = null, ?int $trainingSessionId = null): array
    {
        $pdo = Database::getConnection();
        $isPgsql = Database::isPostgreSQL();
        $timeDiffSql = $isPgsql
            ? 'EXTRACT(EPOCH FROM (CLOCK_TIMESTAMP() - ll.received_at))'
            : '(strftime("%s", "now") - strftime("%s", ll.received_at))';

        $sql = "
            SELECT ll.user_id, u.personnel_id, u.full_name, u.unit_id, un.unit_name, un.unit_code,
                   ll.tracking_session_id, ts.training_session_id, tr.session_name,
                   ll.latitude, ll.longitude, ll.accuracy, ll.speed, ll.heading,
                   ll.recorded_at, ll.received_at, ll.connection_status,
                   {$timeDiffSql} as seconds_since_last_seen
            FROM live_locations ll
            JOIN users u ON ll.user_id = u.id
            JOIN units un ON u.unit_id = un.id
            JOIN tracking_sessions ts ON (ts.user_id = ll.user_id AND ts.tracking_status = 'ACTIVE')
            JOIN training_sessions tr ON ts.training_session_id = tr.id
        ";
        $params = [];

        if ($unitId !== null) {
            $sql .= ' AND u.unit_id = :unit_id';
            $params['unit_id'] = $unitId;
        }

        if ($trainingSessionId !== null) {
            $sql .= ' AND ts.training_session_id = :training_session_id';
            $params['training_session_id'] = $trainingSessionId;
        }

        $sql .= ' ORDER BY u.unit_id ASC, u.id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll();

        foreach ($records as &$rec) {
            $elapsed = (int)($rec['seconds_since_last_seen'] ?? 0);
            if ($elapsed > 60) {
                $rec['computed_status'] = 'OFFLINE';
            } elseif ($elapsed > 15) {
                $rec['computed_status'] = 'STALE';
            } else {
                $rec['computed_status'] = 'ONLINE';
            }
        }

        return $records;
    }

    public static function getRouteHistory(
        int $userId,
        ?int $trackingSessionId = null,
        ?string $startDate = null,
        ?string $endDate = null
    ): array {
        $pdo = Database::getConnection();
        $sql = '
            SELECT id, user_id, tracking_session_id, latitude, longitude,
                   accuracy, altitude, speed, heading, recorded_at
            FROM locations
            WHERE user_id = :uid
        ';
        $params = ['uid' => $userId];

        if ($trackingSessionId !== null) {
            $sql .= ' AND tracking_session_id = :tsid';
            $params['tsid'] = $trackingSessionId;
        }

        if ($startDate !== null) {
            $sql .= ' AND recorded_at >= :start_date';
            $params['start_date'] = $startDate;
        }

        if ($endDate !== null) {
            $sql .= ' AND recorded_at <= :end_date';
            $params['end_date'] = $endDate;
        }

        $sql .= ' ORDER BY recorded_at ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
