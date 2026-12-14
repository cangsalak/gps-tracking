<?php
declare(strict_types=1);
/**
 * Live Locations API — 3-State Status System
 *
 * Status Logic (server-side):
 *   ONLINE  (blue)  — heartbeat_at within online_timeout_seconds (default 15s)
 *   OFFLINE (yellow)— no heartbeat for > online_timeout_seconds, but no explicit logout
 *   LOGOUT  (red)   — logout_at IS NOT NULL (explicit logout recorded)
 *
 * Returns ALL personnel who have an ACTIVE tracking session, plus those without
 * GPS data yet (shown as LOGOUT/OFFLINE). Dashboard can filter client-side.
 */

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\ProfilePhotoService;
use App\Services\TrainingService;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

$viewer = AuthMiddleware::requireRoles(['SUPER_ADMIN', 'ADMINISTRATOR', 'COMMANDER', 'OFFICER',
                                        'TRAINING_COMMANDER', 'UNIT_COMMANDER', 'MONITORING_OFFICER', 'PERSONNEL']);
$roleName = strtoupper((string)($viewer['role_name'] ?? ''));
$isSuperAdmin = $roleName === 'SUPER_ADMIN';
$hasFullDetails = $isSuperAdmin || $roleName === 'UNIT_COMMANDER';
$viewerUnitId = (int)($viewer['unit_id'] ?? 0);

if (!$isSuperAdmin && $viewerUnitId <= 0) {
    Response::error('The authenticated user is not assigned to a unit.', 403);
}

$requestedUnitId = Request::input('unit_id') ? (int)Request::input('unit_id') : null;
$unitId    = $isSuperAdmin ? $requestedUnitId : $viewerUnitId;
$sessionId = Request::input('session_id') ? (int)Request::input('session_id') : null;
$phaseFilter = trim((string)(Request::input('phase') ?? ''));
$since     = Request::input('since');
$includeViewerLocation = Request::input('include_viewer_location') === '1';

$pdo = Database::getConnection();
$isPgsql = Database::isPostgreSQL();

// Ensure phase columns & expired training sessions are synced before querying live map
TrainingService::ensurePhaseSchema();
TrainingService::syncExpiredSessions();
$secHbSql = $isPgsql
    ? 'EXTRACT(EPOCH FROM (clock_timestamp() - ll.heartbeat_at))::int'
    : "CAST((strftime('%s', 'now') - strftime('%s', ll.heartbeat_at)) AS INTEGER)";
$secGpsSql = $isPgsql
    ? 'EXTRACT(EPOCH FROM (clock_timestamp() - ll.received_at))::int'
    : "CAST((strftime('%s', 'now') - strftime('%s', ll.received_at)) AS INTEGER)";
$formatTimestamp = static function (mixed $value): ?string {
    if ($value === null || trim((string)$value) === '') {
        return null;
    }

    return (new \DateTimeImmutable((string)$value, new \DateTimeZone('UTC')))
        ->setTimezone(new \DateTimeZone('Asia/Bangkok'))
        ->format('Y-m-d\TH:i:s.vP');
};

// Fetch online/offline timeouts from system_settings
$settingsStmt = $pdo->query("SELECT key, value FROM system_settings WHERE key IN ('online_timeout_seconds','offline_timeout_seconds')");
$settings = [];
foreach ($settingsStmt->fetchAll() as $row) {
    $settings[$row['key']] = (int)json_decode($row['value'], true);
}
$onlineTimeout  = $settings['online_timeout_seconds']  ?? 15;
$offlineTimeout = $settings['offline_timeout_seconds'] ?? 300;

// Build base query:
// LEFT JOIN live_locations so users without GPS still appear
// INNER JOIN tracking_sessions so only personnel with an active session show up
// Also LEFT JOIN training_sessions for the session name
$selectedFields = $hasFullDetails
    ? "
        u.id AS user_id,
        u.personnel_id,
        u.full_name,
        u.unit_id,
        un.unit_name,
        un.unit_code,
        p.rank,
        p.position,
        p.address,
        p.emergency_contact_phone AS phone,
        p.profile_photo_path,
        ts.id AS tracking_session_id,
        ts.training_session_id,
        COALESCE(tr.session_name, 'ไม่ระบุรอบการฝึก') AS session_name,
        tr.active_phase_label,
        tsm.phase_label,
        tsm.participation_status,
        ll.latitude,
        ll.longitude,
        ll.accuracy,
        ll.speed,
        ll.heading,
        ll.recorded_at,
        ll.received_at,
        ll.heartbeat_at,
        ll.logout_at,
        ll.logout_reason,
        ll.connection_status,
        {$secHbSql} AS seconds_since_heartbeat,
        {$secGpsSql} AS seconds_since_gps
    "
    : "
        u.id AS user_id,
        u.full_name,
        p.rank,
        p.address,
        p.emergency_contact_phone AS phone,
        p.profile_photo_path,
        tsm.phase_label,
        ll.latitude,
        ll.longitude
    ";

$sql = "
    SELECT {$selectedFields}
    FROM users u
    JOIN units un ON u.unit_id = un.id
    LEFT JOIN personnel_profiles p ON p.user_id = u.id
    JOIN tracking_sessions ts ON ts.id = (
        SELECT ts2.id
        FROM tracking_sessions ts2
        WHERE ts2.user_id = u.id
        ORDER BY ts2.started_at DESC, ts2.id DESC
        LIMIT 1
    )
    JOIN training_sessions tr ON ts.training_session_id = tr.id
    LEFT JOIN training_session_members tsm ON tsm.training_session_id = ts.training_session_id AND tsm.user_id = u.id
    LEFT JOIN live_locations ll ON ll.user_id = u.id
    WHERE 1=1
";

$params = [];

if ($unitId !== null) {
    $sql .= ' AND u.unit_id = :unit_id';
    $params['unit_id'] = $unitId;
}

if ($sessionId !== null) {
    $sql .= ' AND ts.training_session_id = :session_id';
    $params['session_id'] = $sessionId;
    $sql .= " AND (tr.status != 'ACTIVE' OR ((ts.tracking_status = 'ACTIVE' OR ll.logout_at IS NOT NULL) AND COALESCE(tsm.participation_status, 'ASSIGNED') NOT IN ('COMPLETED', 'EXCUSED')))";
} else {
    // Default live map: ONLY show personnel in currently ACTIVE training phases who have not finished their phase
    $sql .= " AND tr.status = 'ACTIVE' AND (ts.tracking_status = 'ACTIVE' OR ll.logout_at IS NOT NULL)";
    $sql .= " AND COALESCE(tsm.participation_status, 'ASSIGNED') NOT IN ('COMPLETED', 'EXCUSED')";
}

if ($phaseFilter !== '') {
    $sql .= ' AND tsm.phase_label = :phase_filter';
    $params['phase_filter'] = $phaseFilter;
} else {
    // If the session specifies an active_phase_label (e.g. 'ห้วงที่ 2'), filter to that phase automatically
    $sql .= " AND (tr.active_phase_label IS NULL OR tr.active_phase_label = '' OR tsm.phase_label = tr.active_phase_label OR tsm.phase_label IS NULL)";
}

if (!empty($since)) {
    $sql .= ' AND (ll.received_at > :since OR ll.received_at IS NULL)';
    $params['since'] = $since;
}

$sql .= ' ORDER BY u.unit_id ASC, u.id ASC';

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    // Fetch latest unresolved alert/incident per user for realtime highlighting
    $activeAlertsByUser = [];
    $alertSql = "
        SELECT e.id, e.user_id, e.event_type, e.severity, e.message, e.latitude, e.longitude, e.status, e.triggered_at
        FROM alert_events e
        WHERE e.status IN ('TRIGGERED', 'ACKNOWLEDGED')
        ORDER BY e.triggered_at DESC, e.id DESC
    ";
    $alertRows = $pdo->query($alertSql)->fetchAll(\PDO::FETCH_ASSOC);
    foreach ($alertRows as $ar) {
        $auid = (int)$ar['user_id'];
        if (!isset($activeAlertsByUser[$auid])) {
            $ar['id'] = (int)$ar['id'];
            $ar['user_id'] = $auid;
            $ar['latitude'] = $ar['latitude'] !== null ? (float)$ar['latitude'] : null;
            $ar['longitude'] = $ar['longitude'] !== null ? (float)$ar['longitude'] : null;
            $ar['triggered_at'] = $formatTimestamp($ar['triggered_at'] ?? null);
            $activeAlertsByUser[$auid] = $ar;
        }
    }

    foreach ($records as &$rec) {
        if ($hasFullDetails) {
            foreach (['recorded_at', 'received_at', 'heartbeat_at', 'logout_at'] as $timestampField) {
                $rec[$timestampField] = $formatTimestamp($rec[$timestampField] ?? null);
            }
        }

        $rec['latitude']  = $rec['latitude']  !== null ? (float)$rec['latitude']  : null;
        $rec['longitude'] = $rec['longitude'] !== null ? (float)$rec['longitude'] : null;
        $rec['has_gps']   = $rec['latitude'] !== null;
        $rec['active_alert'] = $activeAlertsByUser[(int)$rec['user_id']] ?? null;
        $rec['profile_photo_url'] = ProfilePhotoService::getPhotoUrl(
            (int)$rec['user_id'],
            $rec['profile_photo_path'] !== null ? (string)$rec['profile_photo_path'] : null
        );
        unset($rec['profile_photo_path']);

        if ($hasFullDetails) {
            if ($rec['logout_at'] !== null) {
                $rec['computed_status'] = 'LOGOUT';
            } elseif ($rec['heartbeat_at'] !== null) {
                $secSinceHeartbeat = (int)($rec['seconds_since_heartbeat'] ?? 9999);
                $rec['computed_status'] = $secSinceHeartbeat <= $onlineTimeout ? 'ONLINE' : 'OFFLINE';
            } elseif ($rec['received_at'] !== null) {
                $secSinceGps = (int)($rec['seconds_since_gps'] ?? 9999);
                $rec['computed_status'] = $secSinceGps <= $onlineTimeout ? 'ONLINE' : 'OFFLINE';
            } else {
                $rec['computed_status'] = 'OFFLINE';
            }

            $rec['accuracy'] = $rec['accuracy'] !== null ? (float)$rec['accuracy'] : null;
            $rec['speed'] = $rec['speed'] !== null ? (float)$rec['speed'] : null;
            $rec['heading'] = $rec['heading'] !== null ? (float)$rec['heading'] : null;
        }
    }
    unset($rec);

    $viewerLocation = null;
    if ($includeViewerLocation) {
        $viewerLocationStmt = $pdo->prepare("
        SELECT
            p.rank,
            p.position,
            p.address,
            p.emergency_contact_phone AS phone,
            p.profile_photo_path,
            ll.latitude,
            ll.longitude,
            ll.accuracy,
            ll.recorded_at,
            ll.received_at,
            ll.heartbeat_at,
            ll.logout_at,
            {$secHbSql} AS seconds_since_heartbeat,
            {$secGpsSql} AS seconds_since_gps,
            ts.training_session_id,
            COALESCE(tr.session_name, 'ไม่ระบุรอบการฝึก') AS session_name
        FROM users u
        LEFT JOIN personnel_profiles p ON p.user_id = u.id
        LEFT JOIN live_locations ll ON ll.user_id = u.id
        LEFT JOIN tracking_sessions ts ON ts.id = (
            SELECT ts2.id
            FROM tracking_sessions ts2
            WHERE ts2.user_id = u.id
            ORDER BY ts2.started_at DESC
            LIMIT 1
        )
        LEFT JOIN training_sessions tr ON ts.training_session_id = tr.id
        WHERE u.id = :viewer_id
    ");
        $viewerLocationStmt->execute(['viewer_id' => (int)$viewer['id']]);
        $viewerLocationRow = $viewerLocationStmt->fetch(\PDO::FETCH_ASSOC);
        if (!$viewerLocationRow) {
            throw new \RuntimeException('Authenticated user profile is unavailable.');
        }

        $viewerHeartbeatAge = (int)($viewerLocationRow['seconds_since_heartbeat'] ?? PHP_INT_MAX);
        $viewerGpsAge = (int)($viewerLocationRow['seconds_since_gps'] ?? PHP_INT_MAX);
        if ($viewerLocationRow['logout_at'] !== null) {
            $viewerStatus = 'LOGOUT';
        } elseif ($viewerLocationRow['heartbeat_at'] !== null) {
            $viewerStatus = $viewerHeartbeatAge <= $onlineTimeout ? 'ONLINE' : 'OFFLINE';
        } elseif ($viewerLocationRow['received_at'] !== null) {
            $viewerStatus = $viewerGpsAge <= $onlineTimeout ? 'ONLINE' : 'OFFLINE';
        } else {
            $viewerStatus = 'OFFLINE';
        }

        $viewerLocation = [
            'user_id' => (int)$viewer['id'],
            'full_name' => (string)($viewer['full_name'] ?? ''),
            'personnel_id' => (string)($viewer['personnel_id'] ?? ''),
            'unit_name' => (string)($viewer['unit_name'] ?? ''),
            'unit_code' => (string)($viewer['unit_code'] ?? ''),
            'role_name' => $roleName,
            'rank' => $viewerLocationRow['rank'],
            'position' => $viewerLocationRow['position'],
            'address' => $viewerLocationRow['address'],
            'phone' => $viewerLocationRow['phone'],
            'training_session_id' => $viewerLocationRow['training_session_id'] !== null
                ? (int)$viewerLocationRow['training_session_id']
                : null,
            'session_name' => $viewerLocationRow['session_name'],
            'latitude' => $viewerLocationRow['latitude'] !== null ? (float)$viewerLocationRow['latitude'] : null,
            'longitude' => $viewerLocationRow['longitude'] !== null ? (float)$viewerLocationRow['longitude'] : null,
            'accuracy' => $viewerLocationRow['accuracy'] !== null ? (float)$viewerLocationRow['accuracy'] : null,
            'recorded_at' => $formatTimestamp($viewerLocationRow['recorded_at']),
            'received_at' => $formatTimestamp($viewerLocationRow['received_at']),
            'heartbeat_at' => $formatTimestamp($viewerLocationRow['heartbeat_at']),
            'computed_status' => $viewerStatus,
            'profile_photo_url' => ProfilePhotoService::getPhotoUrl(
                (int)$viewer['id'],
                $viewerLocationRow['profile_photo_path'] !== null
                    ? (string)$viewerLocationRow['profile_photo_path']
                    : null
            ),
        ];
    }

    // Summary counts
    $summary = $hasFullDetails ? [
        'total' => count($records),
        'online' => count(array_filter($records, fn($r) => $r['computed_status'] === 'ONLINE')),
        'offline' => count(array_filter($records, fn($r) => $r['computed_status'] === 'OFFLINE')),
        'logout' => count(array_filter($records, fn($r) => $r['computed_status'] === 'LOGOUT')),
    ] : null;

    $responseData = [
        'personnel' => $records,
        'viewer_location' => $viewerLocation,
        'view_mode' => $hasFullDetails ? 'full' : 'limited',
        'summary'   => $summary,
        'server_time' => date('c'),
    ];
    if ($hasFullDetails) {
        $responseData['timeout_config'] = [
            'online_timeout_seconds'  => $onlineTimeout,
            'offline_timeout_seconds' => $offlineTimeout,
        ];
    }

    Response::json($responseData, 200, 'Live locations retrieved');

} catch (\Throwable $e) {
    error_log('[LIVE_LOC_ERR] ' . $e->getMessage());
    Response::error('Failed to retrieve live locations: ' . $e->getMessage(), 500);
}
