<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Utils\GeoUtils;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Enterprise Geofencing Service.
 * Dual-Engine: Native PostGIS Spatial Queries + SQLite Ray-Casting Fallback.
 */
class GeofenceService
{
    public static function listGeofences(int $trainingSessionId): array
    {
        $pdo = Database::getConnection();
        $isPgsql = Database::isPostgreSQL();

        if ($isPgsql) {
            $stmt = $pdo->prepare("
                SELECT id, training_session_id, name, geometry_type, radius_meters as radius,
                       ST_AsGeoJSON(geom) as geojson, status, created_at
                FROM geofences
                WHERE training_session_id = :sid AND status = 'ACTIVE'
                ORDER BY id ASC
            ");
            $stmt->execute(['sid' => $trainingSessionId]);
            $rows = $stmt->fetchAll();

            foreach ($rows as &$row) {
                $geo = json_decode($row['geojson'] ?? '{}', true);
                if ($row['geometry_type'] === 'CIRCLE' && isset($geo['coordinates'])) {
                    // GeoJSON coordinates are [lon, lat] -> Leaflet circle expects [lat, lon]
                    $row['geometry_data'] = [$geo['coordinates'][1], $geo['coordinates'][0]];
                } elseif ($row['geometry_type'] === 'POLYGON' && isset($geo['coordinates'][0])) {
                    // GeoJSON polygon ring is [[lon, lat], ...] -> convert to [[lat, lon], ...]
                    $row['geometry_data'] = array_map(function ($coord) {
                        return [$coord[1], $coord[0]];
                    }, $geo['coordinates'][0]);
                } else {
                    $row['geometry_data'] = [];
                }
            }
            return $rows;
        }

        // SQLite Fallback
        $stmt = $pdo->prepare("
            SELECT id, training_session_id, name, geometry_type, geometry_data, radius, status, created_at
            FROM geofences
            WHERE training_session_id = :sid AND status = 'ACTIVE'
            ORDER BY id ASC
        ");
        $stmt->execute(['sid' => $trainingSessionId]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['geometry_data'] = json_decode($row['geometry_data'] ?? '[]', true);
        }
        return $rows;
    }

    public static function createGeofence(array $data, int $creatorId): int
    {
        $pdo = Database::getConnection();
        $isPgsql = Database::isPostgreSQL();

        if ($isPgsql) {
            if ($data['geometry_type'] === 'CIRCLE') {
                $center = $data['geometry_data']; // [lat, lon]
                $stmt = $pdo->prepare("
                    INSERT INTO geofences (
                        training_session_id, name, geometry_type, geom, radius_meters, status, created_by, created_at
                    ) VALUES (
                        :sid, :name, 'CIRCLE', ST_SetSRID(ST_MakePoint(:lon, :lat), 4326), :radius, 'ACTIVE', :creator_id, CLOCK_TIMESTAMP()
                    )
                ");
                $stmt->execute([
                    'sid' => $data['training_session_id'],
                    'name' => $data['name'],
                    'lat' => $center[0],
                    'lon' => $center[1],
                    'radius' => $data['radius'] ?? 500,
                    'creator_id' => $creatorId,
                ]);
            } else {
                // Polygon: convert [[lat, lon], ...] to GeoJSON Feature/Polygon [[lon, lat], ...]
                $coords = array_map(function ($c) {
                    return [(float)$c[1], (float)$c[0]];
                }, $data['geometry_data']);
                // Ensure polygon is closed (first coord matches last)
                if ($coords[0] !== end($coords)) {
                    $coords[] = $coords[0];
                }
                $geojson = json_encode([
                    'type' => 'Polygon',
                    'coordinates' => [$coords]
                ]);

                $stmt = $pdo->prepare("
                    INSERT INTO geofences (
                        training_session_id, name, geometry_type, geom, radius_meters, status, created_by, created_at
                    ) VALUES (
                        :sid, :name, 'POLYGON', ST_SetSRID(ST_GeomFromGeoJSON(:geojson), 4326), NULL, 'ACTIVE', :creator_id, CLOCK_TIMESTAMP()
                    )
                ");
                $stmt->execute([
                    'sid' => $data['training_session_id'],
                    'name' => $data['name'],
                    'geojson' => $geojson,
                    'creator_id' => $creatorId,
                ]);
            }

            $newId = (int)$pdo->lastInsertId();
            AuditService::log('GEOFENCE_CREATE', $creatorId, 'GEOFENCE', (string)$newId);
            return $newId;
        }

        // SQLite Fallback
        $stmt = $pdo->prepare("
            INSERT INTO geofences (
                training_session_id, name, geometry_type, geometry_data, radius, status, created_by, created_at
            ) VALUES (
                :sid, :name, :type, :data, :radius, 'ACTIVE', :creator_id, CURRENT_TIMESTAMP
            )
        ");

        $stmt->execute([
            'sid' => $data['training_session_id'],
            'name' => $data['name'],
            'type' => $data['geometry_type'],
            'data' => json_encode($data['geometry_data']),
            'radius' => $data['radius'] ?? null,
            'creator_id' => $creatorId,
        ]);

        $newId = (int)$pdo->lastInsertId();
        AuditService::log('GEOFENCE_CREATE', $creatorId, 'GEOFENCE', (string)$newId);
        return $newId;
    }

    public static function checkGeofenceTransitions(
        int $userId,
        int $trackingSessionId,
        int $trainingSessionId,
        float $lat,
        float $lon,
        float $accuracy,
        ?string $recordedAt = null,
        ?float $batteryLevel = null
    ): array {
        return self::checkGeofenceTransitionsBatch(
            $userId,
            $trackingSessionId,
            $trainingSessionId,
            [[
                'latitude' => $lat,
                'longitude' => $lon,
                'accuracy' => $accuracy,
                'recorded_at' => $recordedAt,
                'battery_level' => $batteryLevel,
            ]]
        );
    }

    public static function checkGeofenceTransitionsBatch(
        int $userId,
        int $trackingSessionId,
        int $trainingSessionId,
        array $points,
        string $evaluationMode = 'REALTIME'
    ): array {
        if (!in_array($evaluationMode, ['REALTIME', 'BACKFILL_SYNC'], true)) {
            throw new \InvalidArgumentException('Unsupported geofence evaluation mode.');
        }

        $pdo = Database::getConnection();
        if (!$pdo->inTransaction()) {
            return Database::transaction(
                static fn(PDO $_pdo): array => self::checkGeofenceTransitionsBatch(
                    $userId,
                    $trackingSessionId,
                    $trainingSessionId,
                    $points,
                    $evaluationMode
                )
            );
        }

        $normalizedPoints = [];
        foreach ($points as $index => $point) {
            if (!is_array($point)) {
                throw new \InvalidArgumentException('Each GPS point must be an object.');
            }

            $accuracy = (float)($point['accuracy'] ?? 0.0);
            if ($accuracy > 50.0) {
                continue;
            }

            $batteryLevel = isset($point['battery_level']) ? (float)$point['battery_level'] : null;
            if ($batteryLevel !== null && (!is_finite($batteryLevel) || $batteryLevel < 0.0 || $batteryLevel > 100.0)) {
                throw new \InvalidArgumentException('Battery level must be between 0 and 100.');
            }

            $timestamp = $point['recorded_at'] ?? null;
            if (!is_string($timestamp) || trim($timestamp) === '') {
                $timestamp = 'now';
            }

            try {
                $recordedAt = (new DateTimeImmutable($timestamp, new DateTimeZone('UTC')))
                    ->setTimezone(new DateTimeZone('UTC'))
                    ->format('Y-m-d H:i:s.uP');
            } catch (\Throwable $e) {
                throw new \InvalidArgumentException('GPS point recorded_at must be a valid timestamp.', 0, $e);
            }

            $normalizedPoints[] = [
                'input_order' => (int)$index,
                'latitude' => (float)($point['latitude'] ?? 0.0),
                'longitude' => (float)($point['longitude'] ?? 0.0),
                'accuracy' => $accuracy,
                'recorded_at' => $recordedAt,
                'battery_level' => $batteryLevel,
            ];
        }

        if ($normalizedPoints === []) {
            return [];
        }

        usort($normalizedPoints, static function (array $a, array $b): int {
            return strcmp($a['recorded_at'], $b['recorded_at'])
                ?: ($a['input_order'] <=> $b['input_order']);
        });
        foreach ($normalizedPoints as $index => &$point) {
            $point['point_order'] = $index;
        }
        unset($point);

        $isPgsql = Database::isPostgreSQL();

        if ($isPgsql) {
            $lockStmt = $pdo->prepare("
                SELECT pg_advisory_xact_lock(hashtextextended(:lock_key, 0))
            ");
            $lockStmt->execute([
                'lock_key' => "geofence-transition:{$userId}:{$trackingSessionId}",
            ]);

            $pointsJson = json_encode($normalizedPoints, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $stmt = $pdo->prepare("
                WITH input_points AS MATERIALIZED (
                    SELECT *
                    FROM jsonb_to_recordset(CAST(:points_json AS JSONB)) AS p(
                        point_order INTEGER,
                        latitude DOUBLE PRECISION,
                        longitude DOUBLE PRECISION,
                        accuracy DOUBLE PRECISION,
                        recorded_at TIMESTAMPTZ,
                        battery_level DOUBLE PRECISION
                    )
                ),
                active_fences AS NOT MATERIALIZED (
                    SELECT id, name, geometry_type, geom, radius_meters
                    FROM geofences
                    WHERE training_session_id = :active_session_id
                      AND status = 'ACTIVE'
                ),
                last_states AS MATERIALIZED (
                    SELECT DISTINCT ON (e.geofence_id) e.geofence_id, e.event_type
                    FROM geofence_events e
                    WHERE e.user_id = :last_user_id
                      AND e.tracking_session_id = :last_tracking_session_id
                    ORDER BY e.geofence_id, e.occurred_at DESC, e.id DESC
                ),
                spatial_matches AS MATERIALIZED (
                    SELECT p.point_order, g.id AS geofence_id
                    FROM input_points p
                    JOIN geofences g
                      ON g.training_session_id = :circle_session_id
                     AND g.status = 'ACTIVE'
                     AND g.geometry_type = 'CIRCLE'
                    WHERE p.accuracy <= 50.0
                      AND ST_DWithin(
                          g.geom::geography,
                          ST_SetSRID(ST_MakePoint(p.longitude, p.latitude), 4326)::geography,
                          g.radius_meters
                      )
                    UNION ALL
                    SELECT p.point_order, g.id AS geofence_id
                    FROM input_points p
                    JOIN geofences g
                      ON g.training_session_id = :polygon_session_id
                     AND g.status = 'ACTIVE'
                     AND g.geometry_type = 'POLYGON'
                    WHERE p.accuracy <= 50.0
                      AND ST_Contains(
                          g.geom,
                          ST_SetSRID(ST_MakePoint(p.longitude, p.latitude), 4326)
                      )
                ),
                evaluations AS (
                    SELECT g.id AS geofence_id, g.name AS geofence_name,
                           p.point_order, p.latitude, p.longitude, p.accuracy,
                           p.recorded_at, p.battery_level,
                           (sm.geofence_id IS NOT NULL) AS is_inside,
                           ls.event_type AS previous_event_type
                    FROM active_fences g
                    CROSS JOIN input_points p
                    LEFT JOIN spatial_matches sm
                      ON sm.point_order = p.point_order
                     AND sm.geofence_id = g.id
                    LEFT JOIN last_states ls ON ls.geofence_id = g.id
                    WHERE p.accuracy <= 50.0
                ),
                sequenced AS (
                    SELECT *,
                           COALESCE(
                               LAG(is_inside) OVER (
                                   PARTITION BY geofence_id
                                   ORDER BY point_order
                               ),
                               COALESCE(previous_event_type = 'ENTER', FALSE)
                           ) AS was_inside
                    FROM evaluations
                ),
                transitions AS (
                    SELECT geofence_id, geofence_name, point_order, latitude, longitude,
                           accuracy, recorded_at, battery_level, is_inside,
                           CASE WHEN is_inside THEN 'ENTER' ELSE 'EXIT' END AS new_event
                    FROM sequenced
                    WHERE is_inside IS DISTINCT FROM was_inside
                ),
                inserted_events AS (
                    INSERT INTO geofence_events (
                        geofence_id, user_id, tracking_session_id, event_type, geom,
                        occurred_at, evaluation_mode
                    )
                    SELECT t.geofence_id, :event_user_id, :event_tracking_session_id,
                           t.new_event,
                           ST_SetSRID(ST_MakePoint(t.longitude, t.latitude), 4326),
                           t.recorded_at, :evaluation_mode
                    FROM transitions t
                    ORDER BY t.point_order, t.geofence_id
                    RETURNING id, geofence_id, user_id, tracking_session_id,
                              event_type, geom, occurred_at
                )
                SELECT i.id, i.geofence_id, g.name AS geofence_name,
                       i.user_id, i.tracking_session_id, i.event_type,
                       ST_Y(i.geom) AS latitude, ST_X(i.geom) AS longitude,
                       i.occurred_at, t.accuracy, t.battery_level
                FROM inserted_events i
                JOIN geofences g ON g.id = i.geofence_id
                JOIN transitions t
                  ON t.geofence_id = i.geofence_id
                 AND t.new_event = i.event_type
                 AND t.recorded_at = i.occurred_at
                 AND t.latitude = ST_Y(i.geom)
                 AND t.longitude = ST_X(i.geom)
                ORDER BY i.occurred_at ASC, i.id ASC
            ");
            $stmt->execute([
                'points_json' => $pointsJson,
                'active_session_id' => $trainingSessionId,
                'last_user_id' => $userId,
                'last_tracking_session_id' => $trackingSessionId,
                'circle_session_id' => $trainingSessionId,
                'polygon_session_id' => $trainingSessionId,
                'event_user_id' => $userId,
                'event_tracking_session_id' => $trackingSessionId,
                'evaluation_mode' => $evaluationMode,
            ]);

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $rows = self::evaluateSQLiteTransitions(
                $pdo,
                $userId,
                $trackingSessionId,
                $trainingSessionId,
                $normalizedPoints
            );
        }

        $triggeredEvents = [];
        $auditEntries = [];
        foreach ($rows as $row) {
            $fenceId = (int)$row['geofence_id'];
            $eventType = (string)$row['event_type'];
            $latitude = (float)$row['latitude'];
            $longitude = (float)$row['longitude'];
            $batteryLevel = $row['battery_level'] !== null
                ? (float)$row['battery_level']
                : null;
            $occurredAt = (new DateTimeImmutable((string)$row['occurred_at'], new DateTimeZone('UTC')))
                ->setTimezone(new DateTimeZone('UTC'))
                ->format(DATE_ATOM);

            $triggeredEvents[] = [
                'geofence_id' => $fenceId,
                'geofence_name' => (string)$row['geofence_name'],
                'event_type' => $eventType,
                'lat' => $latitude,
                'lon' => $longitude,
                'occurred_at' => $occurredAt,
            ];
            $auditEntries[] = [
                'action' => "GEOFENCE_{$eventType}",
                'user_id' => $userId,
                'entity_type' => 'GEOFENCE',
                'entity_id' => (string)$fenceId,
                'context' => [
                    'geofence_event_id' => isset($row['id']) ? (int)$row['id'] : null,
                    'geofence_id' => $fenceId,
                    'geofence_name' => (string)$row['geofence_name'],
                    'event_type' => $eventType,
                    'tracking_session_id' => $trackingSessionId,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'accuracy_meters' => (float)$row['accuracy'],
                    'recorded_at' => $occurredAt,
                    'evaluation_mode' => $evaluationMode,
                    'battery_level_percent' => $batteryLevel,
                    'battery_mode' => $batteryLevel === null
                        ? 'UNAVAILABLE'
                        : ($batteryLevel <= 20.0 ? 'LOW' : 'NORMAL'),
                    'battery_source' => $batteryLevel === null ? null : 'CLIENT_REPORTED',
                ],
            ];
        }

        if ($auditEntries !== []) {
            AuditService::logMany($auditEntries);
        }

        return $triggeredEvents;
    }

    private static function evaluateSQLiteTransitions(
        PDO $pdo,
        int $userId,
        int $trackingSessionId,
        int $trainingSessionId,
        array $points
    ): array {
        $geofences = self::listGeofences($trainingSessionId);
        if ($geofences === []) {
            return [];
        }

        $lastEventStmt = $pdo->prepare("
            SELECT event.geofence_id, event.event_type
            FROM geofence_events event
            JOIN (
                SELECT geofence_id, MAX(id) AS last_id
                FROM geofence_events
                WHERE user_id = :user_id AND tracking_session_id = :tracking_session_id
                GROUP BY geofence_id
            ) latest ON latest.last_id = event.id
        ");
        $lastEventStmt->execute([
            'user_id' => $userId,
            'tracking_session_id' => $trackingSessionId,
        ]);
        $lastStates = [];
        foreach ($lastEventStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $lastStates[(int)$row['geofence_id']] = (string)$row['event_type'];
        }

        $transitions = [];
        foreach ($points as $point) {
            foreach ($geofences as $fence) {
                $fenceId = (int)$fence['id'];
                if ($fence['geometry_type'] === 'CIRCLE') {
                    $center = $fence['geometry_data'];
                    $isInside = GeoUtils::isPointInCircle(
                        $point['latitude'],
                        $point['longitude'],
                        (float)$center[0],
                        (float)$center[1],
                        (float)$fence['radius']
                    );
                } elseif ($fence['geometry_type'] === 'POLYGON') {
                    $isInside = GeoUtils::isPointInPolygon(
                        $point['latitude'],
                        $point['longitude'],
                        $fence['geometry_data']
                    );
                } else {
                    continue;
                }

                $lastState = $lastStates[$fenceId] ?? null;
                $eventType = null;
                if ($isInside && $lastState !== 'ENTER') {
                    $eventType = 'ENTER';
                } elseif (!$isInside && $lastState === 'ENTER') {
                    $eventType = 'EXIT';
                }

                if ($eventType === null) {
                    continue;
                }

                $transitions[] = [
                    'geofence_id' => $fenceId,
                    'geofence_name' => (string)$fence['name'],
                    'event_type' => $eventType,
                    'latitude' => $point['latitude'],
                    'longitude' => $point['longitude'],
                    'accuracy' => $point['accuracy'],
                    'recorded_at' => $point['recorded_at'],
                    'battery_level' => $point['battery_level'],
                ];
                $lastStates[$fenceId] = $eventType;
            }
        }

        foreach (array_chunk($transitions, 100) as $chunkIndex => $chunk) {
            $values = [];
            $params = [];
            foreach ($chunk as $index => $transition) {
                $rowIndex = $chunkIndex * 100 + $index;
                $values[] = sprintf(
                    '(:geofence_id_%1$d, :user_id_%1$d, :tracking_session_id_%1$d, :event_type_%1$d, :latitude_%1$d, :longitude_%1$d, :occurred_at_%1$d)',
                    $rowIndex
                );
                $params['geofence_id_' . $rowIndex] = $transition['geofence_id'];
                $params['user_id_' . $rowIndex] = $userId;
                $params['tracking_session_id_' . $rowIndex] = $trackingSessionId;
                $params['event_type_' . $rowIndex] = $transition['event_type'];
                $params['latitude_' . $rowIndex] = $transition['latitude'];
                $params['longitude_' . $rowIndex] = $transition['longitude'];
                $params['occurred_at_' . $rowIndex] = $transition['recorded_at'];
            }

            $insertStmt = $pdo->prepare("
                INSERT INTO geofence_events (
                    geofence_id, user_id, tracking_session_id, event_type, latitude, longitude, occurred_at
                ) VALUES " . implode(', ', $values));
            $insertStmt->execute($params);
        }

        return $transitions;
    }

    public static function getRecentEvents(int $limit = 50): array
    {
        $pdo = Database::getConnection();
        $isPgsql = Database::isPostgreSQL();

        $latLonFields = $isPgsql
            ? 'ST_Y(ge.geom) as latitude, ST_X(ge.geom) as longitude'
            : 'ge.latitude, ge.longitude';

        $stmt = $pdo->prepare("
            SELECT ge.id, ge.geofence_id, gf.name as geofence_name,
                   ge.user_id, ge.tracking_session_id, u.full_name, u.personnel_id, un.unit_name,
                   ge.event_type, {$latLonFields}, ge.occurred_at
            FROM geofence_events ge
            JOIN geofences gf ON ge.geofence_id = gf.id
            JOIN users u ON ge.user_id = u.id
            JOIN units un ON u.unit_id = un.id
            ORDER BY ge.occurred_at DESC, ge.id DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function getEventSummary(
        string $startTime,
        string $endTime,
        ?int $trainingSessionId = null,
        ?int $geofenceId = null
    ): array {
        $start = self::parseReportTimestamp($startTime, 'start_time');
        $end = self::parseReportTimestamp($endTime, 'end_time');
        if ($end <= $start) {
            throw new \InvalidArgumentException('end_time must be later than start_time.');
        }

        $rangeSeconds = $end->getTimestamp() - $start->getTimestamp();
        if ($rangeSeconds > 90 * 24 * 60 * 60) {
            throw new \InvalidArgumentException('The report range cannot exceed 90 days.');
        }

        $pdo = Database::getConnection();
        $isPgsql = Database::isPostgreSQL();
        $startParameter = $isPgsql
            ? $start->format('Y-m-d H:i:s.uP')
            : $start->format('Y-m-d H:i:s.u');
        $endParameter = $isPgsql
            ? $end->format('Y-m-d H:i:s.uP')
            : $end->format('Y-m-d H:i:s.u');

        $sql = "
            SELECT ge.geofence_id, gf.name AS geofence_name,
                   COUNT(*) AS event_count,
                   SUM(CASE WHEN ge.event_type = 'ENTER' THEN 1 ELSE 0 END) AS enter_count,
                   SUM(CASE WHEN ge.event_type = 'EXIT' THEN 1 ELSE 0 END) AS exit_count,
                   SUM(CASE WHEN ge.event_type = 'DWELL' THEN 1 ELSE 0 END) AS dwell_count,
                   COUNT(DISTINCT ge.user_id) AS personnel_count,
                   MIN(ge.occurred_at) AS first_event_at,
                   MAX(ge.occurred_at) AS last_event_at
            FROM geofence_events ge
            JOIN geofences gf ON gf.id = ge.geofence_id
            JOIN tracking_sessions ts ON ts.id = ge.tracking_session_id
            WHERE ge.occurred_at >= :start_time
              AND ge.occurred_at < :end_time
        ";
        $params = [
            'start_time' => $startParameter,
            'end_time' => $endParameter,
        ];

        if ($trainingSessionId !== null) {
            if ($trainingSessionId <= 0) {
                throw new \InvalidArgumentException('session_id must be a positive integer.');
            }
            $sql .= ' AND ts.training_session_id = :training_session_id';
            $params['training_session_id'] = $trainingSessionId;
        }
        if ($geofenceId !== null) {
            if ($geofenceId <= 0) {
                throw new \InvalidArgumentException('geofence_id must be a positive integer.');
            }
            $sql .= ' AND ge.geofence_id = :geofence_id';
            $params['geofence_id'] = $geofenceId;
        }

        $sql .= '
            GROUP BY ge.geofence_id, gf.name
            ORDER BY event_count DESC, gf.name ASC, ge.geofence_id ASC
        ';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $summary = [];
        $totals = [
            'event_count' => 0,
            'enter_count' => 0,
            'exit_count' => 0,
            'dwell_count' => 0,
            'geofence_count' => 0,
        ];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $item = [
                'geofence_id' => (int)$row['geofence_id'],
                'geofence_name' => (string)$row['geofence_name'],
                'event_count' => (int)$row['event_count'],
                'enter_count' => (int)$row['enter_count'],
                'exit_count' => (int)$row['exit_count'],
                'dwell_count' => (int)$row['dwell_count'],
                'personnel_count' => (int)$row['personnel_count'],
                'first_event_at' => self::formatUtcTimestamp((string)$row['first_event_at']),
                'last_event_at' => self::formatUtcTimestamp((string)$row['last_event_at']),
            ];
            $summary[] = $item;
            foreach (['event_count', 'enter_count', 'exit_count', 'dwell_count'] as $key) {
                $totals[$key] += $item[$key];
            }
        }
        $totals['geofence_count'] = count($summary);

        return [
            'range' => [
                'start_time' => $start->format('Y-m-d\TH:i:s.u\Z'),
                'end_time' => $end->format('Y-m-d\TH:i:s.u\Z'),
            ],
            'totals' => $totals,
            'geofences' => $summary,
        ];
    }

    private static function parseReportTimestamp(string $value, string $field): DateTimeImmutable
    {
        $value = trim($value);
        if (!preg_match(
            '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d+)?(Z|[+-]\d{2}:\d{2})$/',
            $value,
            $matches
        )) {
            throw new \InvalidArgumentException("{$field} must be an RFC 3339 timestamp with a timezone.");
        }

        if (
            !checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1])
            || (int)$matches[4] > 23
            || (int)$matches[5] > 59
            || (int)$matches[6] > 59
        ) {
            throw new \InvalidArgumentException("{$field} is not a valid timestamp.");
        }

        try {
            return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException("{$field} is not a valid timestamp.", 0, $e);
        }
    }

    private static function formatUtcTimestamp(string $value): string
    {
        return (new DateTimeImmutable($value, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.u\Z');
    }
}
