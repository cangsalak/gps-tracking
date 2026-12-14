<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\ActivityLogService;
use App\Services\AuditService;

try {
    $user = AuthMiddleware::authenticate();
    $method = Request::getMethod();
    $pdo = Database::getConnection();

    if ($method === 'GET') {
        $scope = (string)Request::query('scope', 'self');
        $tz = new \DateTimeZone('Asia/Bangkok');

        if ($scope === 'active') {
            $roleName = strtoupper((string)($user['role_name'] ?? ''));
            $isSelfOnly = in_array($roleName, ['PERSONNEL', 'TRAINEE'], true);
            $sql = "
                SELECT e.id, e.user_id, e.event_type, e.severity, e.message, e.latitude, e.longitude, e.status, e.triggered_at,
                       u.full_name, u.personnel_id, p.rank, un.unit_name, un.unit_code
                FROM alert_events e
                JOIN users u ON e.user_id = u.id
                LEFT JOIN personnel_profiles p ON p.user_id = u.id
                LEFT JOIN units un ON u.unit_id = un.id
                WHERE e.status IN ('TRIGGERED', 'ACKNOWLEDGED')
            ";
            $params = [];
            if ($isSelfOnly) {
                $sql .= ' AND e.user_id = :uid';
                $params['uid'] = (int)$user['id'];
            }
            $sql .= "
                ORDER BY
                    CASE e.severity
                        WHEN 'CRITICAL' THEN 1
                        WHEN 'HIGH' THEN 2
                        WHEN 'MEDIUM' THEN 3
                        ELSE 4
                    END ASC,
                    CASE e.status WHEN 'TRIGGERED' THEN 1 ELSE 2 END ASC,
                    e.triggered_at DESC, e.id DESC
                LIMIT 30
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } else {
            $stmt = $pdo->prepare('
                SELECT id, event_type, severity, message, latitude, longitude, status, triggered_at, resolved_at, resolution_notes
                FROM alert_events
                WHERE user_id = :uid
                ORDER BY triggered_at DESC, id DESC
                LIMIT 10
            ');
            $stmt->execute(['uid' => (int)$user['id']]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        }

        foreach ($rows as &$r) {
            foreach (['triggered_at', 'resolved_at'] as $tf) {
                if (!empty($r[$tf])) {
                    try {
                        $dt = new \DateTimeImmutable((string)$r[$tf], $tz);
                        $r[$tf] = $dt->format(\DateTimeInterface::ATOM);
                    } catch (\Throwable $e) {
                        // Keep raw string
                    }
                }
            }
        }
        unset($r);

        Response::success($rows);
    }

    if ($method !== 'POST') {
        Response::error('Method not allowed', 405);
    }

    CsrfMiddleware::handle();
    $body = Request::json();
    $action = (string)($body['action'] ?? 'report');

    if ($action === 'acknowledge' || $action === 'resolve') {
        $roleName = strtoupper((string)($user['role_name'] ?? ''));
        $allowedRoles = ['SUPER_ADMIN', 'ADMINISTRATOR', 'COMMANDER', 'UNIT_COMMANDER', 'OFFICER', 'TRAINING_COMMANDER', 'MONITORING_OFFICER'];
        if (!in_array($roleName, $allowedRoles, true)) {
            Response::error('ไม่มีสิทธิ์ดำเนินการรับทราบหรือปิดเคสแจ้งเตือน', 403);
        }

        $eventId = (int)($body['id'] ?? 0);
        if ($eventId <= 0) {
            Response::error('ไม่พบรหัสเหตุการณ์', 422);
        }

        $nowStr = date('Y-m-d H:i:s');
        if ($action === 'acknowledge') {
            $notes = trim((string)($body['notes'] ?? 'รับทราบเหตุการณ์จากหน้าแผนที่สด'));
            $stmt = $pdo->prepare("UPDATE alert_events SET status = 'ACKNOWLEDGED' WHERE id = :id AND status = 'TRIGGERED'");
            $stmt->execute(['id' => $eventId]);

            $ackStmt = $pdo->prepare('INSERT INTO alert_acknowledgements (alert_event_id, acknowledged_by, notes, acknowledged_at) VALUES (:eid, :by, :notes, :ack_at)');
            $ackStmt->execute(['eid' => $eventId, 'by' => (int)$user['id'], 'notes' => $notes, 'ack_at' => $nowStr]);

            AuditService::log('ALERT_ACKNOWLEDGE', 'alert_events', $eventId, null, ['notes' => $notes], (int)$user['id']);
            Response::success(['id' => $eventId, 'status' => 'ACKNOWLEDGED'], 'รับทราบเหตุแจ้งเตือนแล้ว');
        } else {
            $notes = trim((string)($body['notes'] ?? 'คลี่คลายเหตุการณ์เรียบร้อย'));
            $stmt = $pdo->prepare("UPDATE alert_events SET status = 'RESOLVED', resolved_at = :resolved_at, resolved_by = :by, resolution_notes = :notes WHERE id = :id");
            $stmt->execute(['resolved_at' => $nowStr, 'by' => (int)$user['id'], 'notes' => $notes, 'id' => $eventId]);

            AuditService::log('ALERT_RESOLVE', 'alert_events', $eventId, null, ['resolution_notes' => $notes], (int)$user['id']);
            Response::success(['id' => $eventId, 'status' => 'RESOLVED'], 'ปิดเคสเหตุแจ้งเตือนเรียบร้อย');
        }
    }

    // Report new personnel incident
    $allowedTypes = [
        'SOS_EMERGENCY' => 'CRITICAL',
        'INCIDENT_ACCIDENT' => 'HIGH',
        'INCIDENT_ABNORMAL' => 'MEDIUM',
        'INCIDENT_GENERAL' => 'LOW',
    ];
    $eventType = strtoupper(trim((string)($body['event_type'] ?? 'INCIDENT_GENERAL')));
    if (!isset($allowedTypes[$eventType])) {
        $eventType = 'INCIDENT_GENERAL';
    }

    $severity = strtoupper(trim((string)($body['severity'] ?? $allowedTypes[$eventType])));
    if (!in_array($severity, ['CRITICAL', 'HIGH', 'MEDIUM', 'LOW'], true)) {
        $severity = $allowedTypes[$eventType];
    }

    $title = trim((string)($body['title'] ?? ''));
    $description = trim((string)($body['description'] ?? ''));
    if ($title === '' && $description === '') {
        Response::error('กรุณาระบุหัวข้อหรือรายละเอียดเหตุการณ์', 422);
    }

    $message = $title !== '' && $description !== ''
        ? "{$title} — {$description}"
        : ($title !== '' ? $title : $description);

    $lat = isset($body['latitude']) && is_numeric($body['latitude']) ? (float)$body['latitude'] : null;
    $lng = isset($body['longitude']) && is_numeric($body['longitude']) ? (float)$body['longitude'] : null;
    $sessionId = !empty($body['training_session_id']) ? (int)$body['training_session_id'] : null;

    if ($sessionId === null) {
        $tsStmt = $pdo->prepare("
            SELECT training_session_id FROM tracking_sessions
            WHERE user_id = :uid AND tracking_status = 'ACTIVE'
            ORDER BY started_at DESC LIMIT 1
        ");
        $tsStmt->execute(['uid' => (int)$user['id']]);
        $foundSid = $tsStmt->fetchColumn();
        if ($foundSid) {
            $sessionId = (int)$foundSid;
        }
    }

    $nowStr = date('Y-m-d H:i:s');
    $stmt = $pdo->prepare("
        INSERT INTO alert_events (
            rule_id, user_id, training_session_id, event_type, severity, message, latitude, longitude, status, triggered_at
        ) VALUES (
            NULL, :uid, :sid, :etype, :severity, :msg, :lat, :lng, 'TRIGGERED', :triggered_at
        )
    ");
    $stmt->execute([
        'uid' => (int)$user['id'],
        'sid' => $sessionId,
        'etype' => $eventType,
        'severity' => $severity,
        'msg' => $message,
        'lat' => $lat,
        'lng' => $lng,
        'triggered_at' => $nowStr,
    ]);
    $eventId = (int)$pdo->lastInsertId();

    ActivityLogService::log(
        (int)$user['id'],
        'INCIDENT_REPORTED',
        $sessionId,
        $lat,
        $lng,
        ['event_id' => $eventId, 'event_type' => $eventType, 'severity' => $severity, 'message' => $message]
    );

    Response::success([
        'id' => $eventId,
        'event_type' => $eventType,
        'severity' => $severity,
        'message' => $message,
        'status' => 'TRIGGERED',
        'triggered_at' => date(\DateTimeInterface::ATOM),
    ], 'ส่งแจ้งเตือนเหตุการณ์ไปยังศูนย์ควบคุมแล้ว', 201);
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 500);
}
