<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Utils\GeoUtils;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Hybrid Offline-First GPS Ingestion & Sync Engine.
 * 
 * Implements:
 * 1. Batch chunked processing (At-least-once delivery guarantee)
 * 2. Idempotent deduplication (UUID idempotency keys)
 * 3. Partitioned table ingestion
 * 4. Non-reverting live_location state management
 * 5. Spatial backfill evaluation
 */
class IngestionService
{
    /**
     * Process a batch of GPS records received from Online or Offline Sync.
     */
    public static function processSyncBatch(
        int $userId,
        int $trackingSessionId,
        string $batchIdempotencyKey,
        array $records,
        string $syncSource = 'INTERNET',
        string $clientIp = '127.0.0.1'
    ): array {
        if (empty($records)) {
            return [
                'accepted_ids' => [],
                'duplicate_ids' => [],
                'rejected_ids' => [],
                'total_accepted' => 0,
            ];
        }
        foreach ($records as $record) {
            if (!is_array($record)) {
                throw new \InvalidArgumentException('Each GPS sync record must be an object.');
            }
        }

        $pdo = Database::getConnection();
        $isPgsql = Database::isPostgreSQL();

        return Database::transaction(function (PDO $pdo) use (
            $userId, $trackingSessionId, $batchIdempotencyKey, $records, $syncSource, $clientIp, $isPgsql
        ) {
            $acceptedIds = [];
            $duplicateIds = [];
            $rejectedIds = [];
            $geofencePoints = [];

            $sessionSql = "
                SELECT training_session_id
                FROM tracking_sessions
                WHERE id = :tracking_session_id
                  AND user_id = :user_id
                  AND tracking_status = 'ACTIVE'
            ";
            if ($isPgsql) {
                $sessionSql .= ' FOR UPDATE';
            }
            $sessionStmt = $pdo->prepare($sessionSql);
            $sessionStmt->execute([
                'tracking_session_id' => $trackingSessionId,
                'user_id' => $userId,
            ]);
            $trainingSessionId = $sessionStmt->fetchColumn();
            if ($trainingSessionId === false) {
                throw new \DomainException('The tracking session is no longer active.');
            }
            $trainingSessionId = (int)$trainingSessionId;

            $orderedRecords = array_values($records);
            foreach ($orderedRecords as &$record) {
                try {
                    $record['_sort_recorded_at'] = (new DateTimeImmutable(
                        (string)($record['recorded_at'] ?? 'now'),
                        new DateTimeZone('UTC')
                    ))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
                } catch (\Throwable) {
                    $record['_sort_recorded_at'] = null;
                }
            }
            unset($record);
            usort($orderedRecords, static function (array $left, array $right): int {
                $leftAt = $left['_sort_recorded_at'];
                $rightAt = $right['_sort_recorded_at'];
                if ($leftAt === null || $rightAt === null) {
                    return ($leftAt === null) <=> ($rightAt === null)
                        ?: ((int)($left['sequence_no'] ?? 0) <=> (int)($right['sequence_no'] ?? 0));
                }
                return strcmp($leftAt, $rightAt)
                    ?: ((int)($left['sequence_no'] ?? 0) <=> (int)($right['sequence_no'] ?? 0));
            });
            foreach ($orderedRecords as &$record) {
                unset($record['_sort_recorded_at']);
            }
            unset($record);

            // 1. Register Batch in location_ingestion_batches
            if ($isPgsql) {
                $batchStmt = $pdo->prepare("
                    INSERT INTO location_ingestion_batches (
                        idempotency_key, user_id, tracking_session_id, batch_size, status, client_ip
                    ) VALUES (
                        :batch_key, :uid, :tsid, :bsize, 'PROCESSED', :ip
                    ) ON CONFLICT (idempotency_key) DO NOTHING
                ");
                $batchStmt->execute([
                    'batch_key' => $batchIdempotencyKey,
                    'uid' => $userId,
                    'tsid' => $trackingSessionId,
                    'bsize' => count($records),
                    'ip' => $clientIp,
                ]);
            }

            // Prepared statements for high-throughput execution
            $dedupCheck = null;
            $insertDedup = null;
            if ($isPgsql) {
                $insertDedup = $pdo->prepare('
                    INSERT INTO location_deduplication (
                        idempotency_key, tracking_session_id, sequence_no, recorded_at
                    ) VALUES (
                        :idemp, :tsid, :seq, :rec_at
                    ) ON CONFLICT (idempotency_key) DO NOTHING
                ');
            }

            foreach ($orderedRecords as $item) {
                $localId = $item['local_id'] ?? $item['idempotency_key'];
                $idempotencyKey = $item['idempotency_key'] ?? null;
                $sequenceNo = (int)($item['sequence_no'] ?? 0);
                $lat = (float)($item['latitude'] ?? 0.0);
                $lon = (float)($item['longitude'] ?? 0.0);
                $acc = (float)($item['accuracy'] ?? 0.0);
                $alt = isset($item['altitude']) ? (float)$item['altitude'] : null;
                $altAcc = isset($item['altitude_accuracy']) ? (float)$item['altitude_accuracy'] : null;
                $speed = isset($item['speed']) ? (float)$item['speed'] : null;
                $heading = isset($item['heading']) ? (float)$item['heading'] : null;
                $batteryLevel = isset($item['battery_level']) && is_numeric($item['battery_level'])
                    ? (float)$item['battery_level']
                    : null;
                $recordedAt = (string)($item['recorded_at'] ?? gmdate('Y-m-d H:i:s'));
                try {
                    $recordedAt = (new DateTimeImmutable($recordedAt, new DateTimeZone('UTC')))
                        ->setTimezone(new DateTimeZone('UTC'))
                        ->format('Y-m-d H:i:s.uP');
                } catch (\Throwable) {
                    $rejectedIds[] = $localId;
                    continue;
                }

                // Sanity validation: reject invalid bounds or null coordinates (0,0) without accuracy
                if (
                    !GeoUtils::isValidCoordinate($lat, $lon, $acc)
                    || ($lat === 0.0 && $lon === 0.0)
                    || (isset($item['battery_level']) && !is_numeric($item['battery_level']))
                    || ($batteryLevel !== null && (!is_finite($batteryLevel) || $batteryLevel < 0.0 || $batteryLevel > 100.0))
                ) {
                    $rejectedIds[] = $localId;
                    continue;
                }

                // Tier 1 Deduplication Check
                if ($isPgsql && $idempotencyKey) {
                    $insertDedup->execute([
                        'idemp' => $idempotencyKey,
                        'tsid' => $trackingSessionId,
                        'seq' => $sequenceNo,
                        'rec_at' => $recordedAt,
                    ]);

                    if ($insertDedup->rowCount() === 0) {
                        // Already exists -> duplicate!
                        $duplicateIds[] = $localId;
                        continue;
                    }
                }

                // 2. Insert into locations (Partitioned Table)
                if ($isPgsql) {
                    $locStmt = $pdo->prepare('
                        INSERT INTO locations (
                            user_id, tracking_session_id, sequence_no, latitude, longitude,
                            accuracy, altitude, altitude_accuracy, speed, heading, recorded_at, sync_mode
                        ) VALUES (
                            :uid, :tsid, :seq, :lat, :lon, :acc, :alt, :alt_acc, :spd, :hdg, :rec_at, :smode
                        ) ON CONFLICT (tracking_session_id, sequence_no, recorded_at) DO NOTHING
                    ');
                    $locStmt->execute([
                        'uid' => $userId,
                        'tsid' => $trackingSessionId,
                        'seq' => $sequenceNo,
                        'lat' => $lat,
                        'lon' => $lon,
                        'acc' => $acc,
                        'alt' => $alt,
                        'alt_acc' => $altAcc,
                        'spd' => $speed,
                        'hdg' => $heading,
                        'rec_at' => $recordedAt,
                        'smode' => ($syncSource === 'INTERNET') ? 'ONLINE' : 'BATCH_OFFLINE',
                    ]);
                    if ($locStmt->rowCount() === 0) {
                        $duplicateIds[] = $localId;
                        continue;
                    }
                } else {
                    // SQLite Ingestion
                    $locStmt = $pdo->prepare('
                        INSERT INTO locations (
                            user_id, tracking_session_id, latitude, longitude,
                            accuracy, altitude, speed, heading, recorded_at
                        ) VALUES (
                            :uid, :tsid, :lat, :lon, :acc, :alt, :spd, :hdg, :rec_at
                        )
                    ');
                    $locStmt->execute([
                        'uid' => $userId,
                        'tsid' => $trackingSessionId,
                        'lat' => $lat,
                        'lon' => $lon,
                        'acc' => $acc,
                        'alt' => $alt,
                        'spd' => $speed,
                        'hdg' => $heading,
                        'rec_at' => $recordedAt,
                    ]);
                }

                // 3. Upsert live_locations with NON-REVERTING protection:
                // Only update if the incoming point has recorded_at >= current stored recorded_at!
                if ($isPgsql) {
                    $liveStmt = $pdo->prepare("
                        INSERT INTO live_locations (
                            user_id, tracking_session_id, sequence_no, latitude, longitude,
                            accuracy, speed, heading, recorded_at, received_at, heartbeat_at,
                            logout_at, logout_reason, connection_status
                        ) VALUES (
                            :uid, :tsid, :seq, :lat, :lon, :acc, :spd, :hdg, :rec_at,
                            CLOCK_TIMESTAMP(), CLOCK_TIMESTAMP(), NULL, NULL, 'LIVE'
                        ) ON CONFLICT (user_id) DO UPDATE SET
                            tracking_session_id = EXCLUDED.tracking_session_id,
                            sequence_no = EXCLUDED.sequence_no,
                            latitude = EXCLUDED.latitude,
                            longitude = EXCLUDED.longitude,
                            accuracy = EXCLUDED.accuracy,
                            speed = EXCLUDED.speed,
                            heading = EXCLUDED.heading,
                            recorded_at = EXCLUDED.recorded_at,
                            received_at = CLOCK_TIMESTAMP(),
                            heartbeat_at = CLOCK_TIMESTAMP(),
                            logout_at = NULL,
                            logout_reason = NULL,
                            connection_status = 'LIVE'
                        WHERE EXCLUDED.tracking_session_id <> live_locations.tracking_session_id
                           OR EXCLUDED.recorded_at > live_locations.recorded_at
                    ");
                    $liveStmt->execute([
                        'uid' => $userId,
                        'tsid' => $trackingSessionId,
                        'seq' => $sequenceNo,
                        'lat' => $lat,
                        'lon' => $lon,
                        'acc' => $acc,
                        'spd' => $speed,
                        'hdg' => $heading,
                        'rec_at' => $recordedAt,
                    ]);
                } else {
                    // SQLite Non-reverting upsert
                    $liveStmt = $pdo->prepare("
                        INSERT INTO live_locations (
                            user_id, tracking_session_id, latitude, longitude,
                            accuracy, speed, heading, recorded_at, received_at, heartbeat_at,
                            logout_at, logout_reason, connection_status
                        ) VALUES (
                            :uid, :tsid, :lat, :lon, :acc, :spd, :hdg, :rec_at,
                            CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, NULL, NULL, 'LIVE'
                        ) ON CONFLICT(user_id) DO UPDATE SET
                            tracking_session_id = excluded.tracking_session_id,
                            latitude = excluded.latitude,
                            longitude = excluded.longitude,
                            accuracy = excluded.accuracy,
                            speed = excluded.speed,
                            heading = excluded.heading,
                            recorded_at = excluded.recorded_at,
                            received_at = CURRENT_TIMESTAMP,
                            heartbeat_at = CURRENT_TIMESTAMP,
                            logout_at = NULL,
                            logout_reason = NULL,
                            connection_status = 'LIVE'
                        WHERE excluded.tracking_session_id <> live_locations.tracking_session_id
                           OR excluded.recorded_at > live_locations.recorded_at
                    ");
                    $liveStmt->execute([
                        'uid' => $userId,
                        'tsid' => $trackingSessionId,
                        'lat' => $lat,
                        'lon' => $lon,
                        'acc' => $acc,
                        'spd' => $speed,
                        'hdg' => $heading,
                        'rec_at' => $recordedAt,
                    ]);
                }

                if ($liveStmt->rowCount() > 0) {
                    $geofencePoints[] = [
                        'latitude' => $lat,
                        'longitude' => $lon,
                        'accuracy' => $acc,
                        'recorded_at' => $recordedAt,
                        'battery_level' => $batteryLevel,
                    ];
                }

                $acceptedIds[] = $localId;
            }

            if ($geofencePoints !== []) {
                $transitions = GeofenceService::checkGeofenceTransitionsBatch(
                    $userId,
                    $trackingSessionId,
                    $trainingSessionId,
                    $geofencePoints,
                    'BACKFILL_SYNC'
                );
                AlertService::recordGeofenceTransitions(
                    $userId,
                    $trainingSessionId,
                    $transitions
                );
            }

            // 4. Record Audit Log for this sync batch
            if ($isPgsql && $idempotencyKey) {
                $auditStmt = $pdo->prepare('
                    INSERT INTO sync_audit_logs (
                        user_id, idempotency_key, batch_size, accepted_records,
                        duplicate_records, rejected_records, sync_source, sync_duration_ms
                    ) VALUES (
                        :uid, :bkey, :bsize, :acc, :dup, :rej, :src, 0
                    )
                ');
                $auditStmt->execute([
                    'uid' => $userId,
                    'bkey' => $batchIdempotencyKey,
                    'bsize' => count($records),
                    'acc' => count($acceptedIds),
                    'dup' => count($duplicateIds),
                    'rej' => count($rejectedIds),
                    'src' => $syncSource,
                ]);
            }

            return [
                'accepted_ids' => $acceptedIds,
                'duplicate_ids' => $duplicateIds,
                'rejected_ids' => $rejectedIds,
                'total_accepted' => count($acceptedIds),
                'total_duplicates' => count($duplicateIds),
                'total_rejected' => count($rejectedIds),
            ];
        });
    }
}
