<?php
declare(strict_types=1);

/**
 * ESP32 Hardware Device Ingestion Endpoint
 *
 * Authenticates via X-Device-Token (configured in Admin -> System Settings as `esp32_device_token`
 * or via `ESP32_DEVICE_TOKEN` environment variable) instead of browser Session/CSRF.
 */

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\ActivityLogService;
use App\Services\AdminService;
use App\Services\IngestionService;
use App\Services\TrackingService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$expectedToken = trim((string)AdminService::getSystemSetting('esp32_device_token', ''));
if ($expectedToken === '') {
    $expectedToken = trim((string)(getenv('ESP32_DEVICE_TOKEN') ?: ''));
}
$providedToken = trim((string)(Request::getHeader('X-Device-Token') ?? ''));

if ($expectedToken === '' || !hash_equals($expectedToken, $providedToken)) {
    Response::error('Unauthorized device token.', 401);
}

$body = Request::json();
$action = strtolower(trim((string)($body['action'] ?? 'sync')));
$personnelId = trim((string)($body['personnel_id'] ?? ''));

if ($personnelId === '') {
    Response::error('Missing personnel_id.', 422);
}

$pdo = Database::getConnection();
$userStmt = $pdo->prepare("
    SELECT id, personnel_id, full_name, status
    FROM users
    WHERE LOWER(personnel_id) = LOWER(:pid)
    LIMIT 1
");
$userStmt->execute(['pid' => $personnelId]);
$user = $userStmt->fetch(\PDO::FETCH_ASSOC);

if (!$user || $user['status'] !== 'ACTIVE') {
    Response::error('Personnel not found or inactive.', 404);
}

$userId = (int)$user['id'];

try {
    if ($action === 'heartbeat') {
        $stmt = $pdo->prepare("
            UPDATE live_locations
            SET heartbeat_at = clock_timestamp(),
                connection_status = 'LIVE',
                logout_at = NULL,
                logout_reason = NULL
            WHERE user_id = :uid
        ");
        $stmt->execute(['uid' => $userId]);
        Response::success(['user_id' => $userId], 'ESP32 heartbeat recorded');
    }

    if ($action === 'sos') {
        $lat = isset($body['latitude']) && is_numeric($body['latitude']) ? (float)$body['latitude'] : null;
        $lng = isset($body['longitude']) && is_numeric($body['longitude']) ? (float)$body['longitude'] : null;
        $title = trim((string)($body['title'] ?? 'แจ้งเหตุฉุกเฉิน SOS จากอุปกรณ์ ESP32'));
        $desc = trim((string)($body['description'] ?? ''));
        $msg = $desc !== '' ? "{$title} — {$desc}" : $title;
        $nowStr = date('Y-m-d H:i:s');

        $stmt = $pdo->prepare("
            INSERT INTO alert_events (
                rule_id, user_id, training_session_id, event_type, severity, message, latitude, longitude, status, triggered_at
            ) VALUES (
                NULL, :uid, NULL, 'SOS_EMERGENCY', 'CRITICAL', :msg, :lat, :lng, 'TRIGGERED', :triggered_at
            )
        ");
        $stmt->execute([
            'uid' => $userId,
            'msg' => $msg,
            'lat' => $lat,
            'lng' => $lng,
            'triggered_at' => $nowStr,
        ]);

        ActivityLogService::log($userId, 'INCIDENT_REPORTED', null, $lat, $lng, ['source' => 'ESP32', 'message' => $msg]);
        Response::success(['event_id' => (int)$pdo->lastInsertId()], 'ESP32 SOS alert recorded', 201);
    }

    // Default: GPS sync batch
    $records = is_array($body['records'] ?? null) ? $body['records'] : [];
    if (empty($records)) {
        Response::error('No GPS records provided.', 422);
    }

    $tracking = TrackingService::startTracking($userId, 'ESP32-OLED-TFT-TRACKER');
    $trackingSessionId = (int)$tracking['tracking_session_id'];

    $normalized = [];
    $nowIso = date(\DateTimeInterface::ATOM);
    foreach ($records as $idx => $rec) {
        if (!isset($rec['latitude'], $rec['longitude'])) continue;
        $seq = (int)($rec['sequence_no'] ?? ($idx + 1));
        $normalized[] = [
            'idempotency_key' => (string)($rec['idempotency_key'] ?? ('esp32-' . $userId . '-' . time() . '-' . $seq)),
            'sequence_no' => $seq,
            'latitude' => (float)$rec['latitude'],
            'longitude' => (float)$rec['longitude'],
            'accuracy' => (float)($rec['accuracy'] ?? 15.0),
            'speed' => isset($rec['speed']) ? (float)$rec['speed'] : null,
            'heading' => isset($rec['heading']) ? (float)$rec['heading'] : null,
            'recorded_at' => (string)($rec['recorded_at'] ?? $nowIso),
        ];
    }

    $result = IngestionService::processSyncBatch(
        $userId,
        $trackingSessionId,
        'esp32-batch-' . $userId . '-' . time(),
        $normalized,
        'INTERNET',
        Request::getClientIp()
    );

    Response::success($result, 'ESP32 GPS synced');
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 500);
}
