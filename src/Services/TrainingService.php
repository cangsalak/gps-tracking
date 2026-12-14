<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use PDO;

/**
 * Training Session Management Service (SQLite Edition).
 */
class TrainingService
{
    private static bool $phaseSchemaReady = false;

    public static function ensurePhaseSchema(): void
    {
        if (self::$phaseSchemaReady) {
            return;
        }
        $pdo = Database::getConnection();
        try {
            if (Database::isPostgreSQL()) {
                $pdo->exec('ALTER TABLE training_sessions ADD COLUMN IF NOT EXISTS active_phase_label VARCHAR(100) NULL');
                $pdo->exec('ALTER TABLE training_session_members ADD COLUMN IF NOT EXISTS phase_label VARCHAR(100) NULL');
            } else {
                $tsCols = array_column($pdo->query('PRAGMA table_info(training_sessions)')->fetchAll(PDO::FETCH_ASSOC), 'name');
                if (!in_array('active_phase_label', $tsCols, true)) {
                    $pdo->exec('ALTER TABLE training_sessions ADD COLUMN active_phase_label VARCHAR(100) NULL');
                }
                $tsmCols = array_column($pdo->query('PRAGMA table_info(training_session_members)')->fetchAll(PDO::FETCH_ASSOC), 'name');
                if (!in_array('phase_label', $tsmCols, true)) {
                    $pdo->exec('ALTER TABLE training_session_members ADD COLUMN phase_label VARCHAR(100) NULL');
                }
            }
        } catch (\Throwable $e) {
            // Ignore if columns already exist or permission is read-only
        }
        self::$phaseSchemaReady = true;
    }

    public static function listSessions(?string $status = null, ?int $unitId = null): array
    {
        self::ensurePhaseSchema();
        self::syncExpiredSessions();
        $pdo = Database::getConnection();
        $sql = '
            SELECT ts.id, ts.session_name, ts.prefix_code, ts.secret_code, ts.start_datetime, ts.end_datetime, ts.status,
                   ts.active_phase_label, ts.created_by, u.full_name as created_by_name, ts.created_at,
                   (SELECT COUNT(*) FROM training_session_members WHERE training_session_id = ts.id) as total_trainees,
                   (SELECT COUNT(*) FROM training_session_members WHERE training_session_id = ts.id AND participation_status NOT IN (\'COMPLETED\', \'EXCUSED\')) as active_trainees
            FROM training_sessions ts
            JOIN users u ON ts.created_by = u.id
            WHERE 1=1
        ';
        $params = [];

        if ($status !== null) {
            $sql .= ' AND ts.status = :status';
            $params['status'] = $status;
        }

        if ($unitId !== null) {
            $sql .= '
                AND EXISTS (
                    SELECT 1
                    FROM training_session_members tsm
                    JOIN users member ON member.id = tsm.user_id
                    WHERE tsm.training_session_id = ts.id
                      AND member.unit_id = :unit_id
                )
            ';
            $params['unit_id'] = $unitId;
        }

        $sql .= ' ORDER BY ts.start_datetime DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function getActiveSessionForUser(int $userId): ?array
    {
        self::ensurePhaseSchema();
        self::syncExpiredSessions();
        $pdo = Database::getConnection();
        $endClause = Database::isPostgreSQL()
            ? 'CURRENT_TIMESTAMP <= ts.end_datetime'
            : 'datetime(CURRENT_TIMESTAMP) <= datetime(ts.end_datetime)';
        $stmt = $pdo->prepare("
            SELECT ts.id, ts.session_name, ts.start_datetime, ts.end_datetime, ts.status
            FROM training_sessions ts
            JOIN training_session_members tsm ON ts.id = tsm.training_session_id
            WHERE tsm.user_id = :user_id
              AND ts.status = 'ACTIVE'
              AND tsm.participation_status NOT IN ('COMPLETED', 'EXCUSED')
              AND {$endClause}
            ORDER BY ts.id DESC
            LIMIT 1
        ");
        $stmt->execute(['user_id' => $userId]);
        $session = $stmt->fetch();
        if ($session) {
            return $session;
        }

        // Non-trainee staff (SUPER_ADMIN, ADMINISTRATOR, COMMANDER, OFFICER, AUDITOR)
        // can use tracker.php with any currently ACTIVE training session without explicit enrollment.
        $roleStmt = $pdo->prepare("
            SELECT UPPER(r.role_name)
            FROM users u
            JOIN roles r ON u.role_id = r.id
            WHERE u.id = :uid
            LIMIT 1
        ");
        $roleStmt->execute(['uid' => $userId]);
        $roleName = (string)($roleStmt->fetchColumn() ?: '');
        if ($roleName !== '' && !in_array($roleName, ['PERSONNEL', 'TRAINEE'], true)) {
            $anyStmt = $pdo->query("
                SELECT ts.id, ts.session_name, ts.start_datetime, ts.end_datetime, ts.status
                FROM training_sessions ts
                WHERE ts.status IN ('ACTIVE', 'SCHEDULED')
                  AND {$endClause}
                ORDER BY CASE WHEN ts.status = 'ACTIVE' THEN 0 ELSE 1 END, ts.id DESC
                LIMIT 1
            ");
            $anySession = $anyStmt ? $anyStmt->fetch() : false;
            if ($anySession) {
                return $anySession;
            }
        }

        return null;
    }

    public static function createSession(array $data, int $creatorId): int
    {
        $pdo = Database::getConnection();
        $sessionName = $data['session_name'] ?? null;
        if (!is_string($sessionName) || trim($sessionName) === '') {
            throw new \InvalidArgumentException('กรุณาระบุชื่อรอบการฝึก');
        }
        $startDate = self::parseSessionDateTime($data['start_datetime'] ?? null, 'วันเวลาเริ่ม');
        $endDate = self::parseSessionDateTime($data['end_datetime'] ?? null, 'วันเวลาสิ้นสุด');
        if ($endDate <= $startDate) {
            throw new \InvalidArgumentException('วันเวลาสิ้นสุดต้องอยู่หลังวันเวลาเริ่ม');
        }

        $prefix = trim((string)($data['prefix_code'] ?? ''));
        if ($prefix !== '' && !str_ends_with($prefix, '-')) {
            $prefix .= '-';
        }
        $secret = trim((string)($data['secret_code'] ?? ''));
        if ($secret === '') {
            $secret = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        }

        $stmt = $pdo->prepare("
            INSERT INTO training_sessions (
                session_name, prefix_code, secret_code, start_datetime, end_datetime, status, created_by, created_at
            ) VALUES (
                :session_name, :prefix_code, :secret_code, :start_datetime, :end_datetime, :status, :created_by, CURRENT_TIMESTAMP
            )
        ");

        $now = new DateTimeImmutable('now');
        $computedStatus = $data['status'] ?? null;
        if ($computedStatus === null || in_array($computedStatus, ['ACTIVE', 'SCHEDULED', 'COMPLETED'], true)) {
            if ($now < $startDate) {
                $computedStatus = 'SCHEDULED';
            } elseif ($now > $endDate) {
                $computedStatus = 'COMPLETED';
            } else {
                $computedStatus = 'ACTIVE';
            }
        }

        $stmt->execute([
            'session_name'   => trim($sessionName),
            'prefix_code'    => $prefix,
            'secret_code'    => $secret,
            'start_datetime' => $startDate->format('Y-m-d H:i:sP'),
            'end_datetime'   => $endDate->format('Y-m-d H:i:sP'),
            'status'         => $computedStatus,
            'created_by'     => $creatorId,
        ]);

        $newId = (int)$pdo->lastInsertId();
        AuditService::log('TRAINING_SESSION_CREATE', $creatorId, 'TRAINING_SESSION', (string)$newId);
        return $newId;
    }

    public static function findBySecretCode(string $secretCode): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT id, session_name, prefix_code, secret_code, start_datetime, end_datetime, status
            FROM training_sessions
            WHERE UPPER(TRIM(secret_code)) = UPPER(:code)
              AND status IN ('ACTIVE', 'SCHEDULED')
            LIMIT 1
        ");
        $stmt->execute(['code' => trim($secretCode)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function assignMember(int $sessionId, int $userId, int $adminId): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            INSERT INTO training_session_members (
                training_session_id, user_id, participation_status, assigned_at
            ) VALUES (
                :sid, :uid, 'ASSIGNED', CURRENT_TIMESTAMP
            ) ON CONFLICT(training_session_id, user_id) DO UPDATE SET participation_status = 'ASSIGNED'
        ");
        $stmt->execute(['sid' => $sessionId, 'uid' => $userId]);
        AuditService::log('TRAINING_MEMBER_ASSIGN', $adminId, 'TRAINING_MEMBER', "{$sessionId}_{$userId}");
    }

    public static function updateSession(int $id, array $data, int $actorId): bool
    {
        if ($id <= 0) {
            throw new \InvalidArgumentException('รหัสรอบการฝึกไม่ถูกต้อง');
        }

        $pdo = Database::getConnection();
        $existingStmt = $pdo->prepare(
            'SELECT start_datetime, end_datetime FROM training_sessions WHERE id = :id'
        );
        $existingStmt->execute(['id' => $id]);
        $existingSession = $existingStmt->fetch(PDO::FETCH_ASSOC);
        if (!$existingSession) {
            throw new \InvalidArgumentException('ไม่พบรอบการฝึกที่ต้องการแก้ไข');
        }

        $sessionName = null;
        if (array_key_exists('session_name', $data)) {
            if (!is_string($data['session_name']) || trim($data['session_name']) === '') {
                throw new \InvalidArgumentException('กรุณาระบุชื่อรอบการฝึก');
            }
            $sessionName = trim($data['session_name']);
        }

        $startDate = array_key_exists('start_datetime', $data)
            ? self::parseSessionDateTime($data['start_datetime'], 'วันเวลาเริ่ม')
            : new DateTimeImmutable((string)$existingSession['start_datetime']);
        $endDate = array_key_exists('end_datetime', $data)
            ? self::parseSessionDateTime($data['end_datetime'], 'วันเวลาสิ้นสุด')
            : new DateTimeImmutable((string)$existingSession['end_datetime']);
        if ($endDate <= $startDate) {
            throw new \InvalidArgumentException('วันเวลาสิ้นสุดต้องอยู่หลังวันเวลาเริ่ม');
        }

        $prefix = null;
        if (isset($data['prefix_code'])) {
            $prefix = trim((string)$data['prefix_code']);
            if ($prefix !== '' && !str_ends_with($prefix, '-')) {
                $prefix .= '-';
            }
        }
        $stmt = $pdo->prepare("
            UPDATE training_sessions SET
                session_name = COALESCE(:name, session_name),
                prefix_code = COALESCE(:prefix_code, prefix_code),
                secret_code = COALESCE(:secret_code, secret_code),
                start_datetime = :start,
                end_datetime = :end,
                status = COALESCE(:status, status),
                updated_at = clock_timestamp()
            WHERE id = :id
        ");
        $now = new DateTimeImmutable('now');
        $nextStatus = $data['status'] ?? null;
        if ($nextStatus === null) {
            if ($now < $startDate) {
                $nextStatus = 'SCHEDULED';
            } elseif ($now > $endDate) {
                $nextStatus = 'COMPLETED';
            } else {
                $nextStatus = 'ACTIVE';
            }
        }
        $stmt->execute([
            'name'        => $sessionName,
            'prefix_code' => $prefix,
            'secret_code' => isset($data['secret_code']) && trim((string)$data['secret_code']) !== '' ? trim((string)$data['secret_code']) : null,
            'start'       => $startDate->format('Y-m-d H:i:sP'),
            'end'         => $endDate->format('Y-m-d H:i:sP'),
            'status'      => $nextStatus,
            'id'          => $id
        ]);
        if ($nextStatus !== 'ACTIVE') {
            self::closeSessionTracking($id);
        }
        AuditService::log('TRAINING_SESSION_UPDATE', $actorId, 'TRAINING_SESSION', (string)$id);
        return true;
    }

    private static function parseSessionDateTime(mixed $value, string $label): DateTimeImmutable
    {
        if (!is_string($value) || trim($value) === '') {
            throw new \InvalidArgumentException("กรุณาระบุ{$label}");
        }

        $value = trim($value);
        if (!preg_match(
            '/\A(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2})(?:\.\d+)?)?(Z|[+-]\d{2}:\d{2})\z/',
            $value,
            $parts
        )) {
            throw new \InvalidArgumentException("รูปแบบ{$label}ไม่ถูกต้อง");
        }

        $year = (int)$parts[1];
        $month = (int)$parts[2];
        $day = (int)$parts[3];
        $hour = (int)$parts[4];
        $minute = (int)$parts[5];
        $second = isset($parts[6]) && $parts[6] !== '' ? (int)$parts[6] : 0;
        if (
            !checkdate($month, $day, $year) ||
            $hour > 23 ||
            $minute > 59 ||
            $second > 59
        ) {
            throw new \InvalidArgumentException("ค่า{$label}ไม่ถูกต้อง");
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Exception $error) {
            throw new \InvalidArgumentException("ค่า{$label}ไม่ถูกต้อง", 0, $error);
        }
    }

    public static function toggleStatus(int $id, string $status, int $actorId): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("UPDATE training_sessions SET status = :status, updated_at = clock_timestamp() WHERE id = :id");
        $stmt->execute(['status' => $status, 'id' => $id]);
        if ($status !== 'ACTIVE') {
            self::closeSessionTracking($id);
        }
        AuditService::log('TRAINING_SESSION_STATUS', $actorId, 'TRAINING_SESSION', "{$id}_{$status}");
        return true;
    }

    /**
     * Close all active tracking_sessions and mark assigned members as COMPLETED
     * when a training session finishes or is archived.
     */
    public static function closeSessionTracking(int $trainingSessionId): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            UPDATE tracking_sessions
            SET tracking_status = 'STOPPED', ended_at = CURRENT_TIMESTAMP
            WHERE training_session_id = :sid AND tracking_status = 'ACTIVE'
        ");
        $stmt->execute(['sid' => $trainingSessionId]);

        $memStmt = $pdo->prepare("
            UPDATE training_session_members
            SET participation_status = 'COMPLETED'
            WHERE training_session_id = :sid AND participation_status IN ('ASSIGNED', 'ACTIVE')
        ");
        $memStmt->execute(['sid' => $trainingSessionId]);
    }

    /**
     * Automatically complete expired training sessions and stop orphaned tracking sessions
     * so personnel from finished training phases no longer appear on the live map.
     */
    public static function syncExpiredSessions(): void
    {
        $pdo = Database::getConnection();
        $isPgsql = Database::isPostgreSQL();
        $activeWindowCond = $isPgsql
            ? 'start_datetime <= CURRENT_TIMESTAMP AND end_datetime >= CURRENT_TIMESTAMP'
            : 'datetime(start_datetime) <= datetime(CURRENT_TIMESTAMP) AND datetime(end_datetime) >= datetime(CURRENT_TIMESTAMP)';
        $expiredCond = $isPgsql
            ? 'end_datetime < CURRENT_TIMESTAMP'
            : 'datetime(end_datetime) < datetime(CURRENT_TIMESTAMP)';

        // Automatically activate SCHEDULED sessions whose start_datetime has arrived
        $pdo->exec("
            UPDATE training_sessions
            SET status = 'ACTIVE', updated_at = clock_timestamp()
            WHERE status = 'SCHEDULED' AND {$activeWindowCond}
        ");

        // Automatically complete ACTIVE or SCHEDULED sessions whose end_datetime has passed
        $pdo->exec("
            UPDATE training_sessions
            SET status = 'COMPLETED', updated_at = clock_timestamp()
            WHERE status IN ('ACTIVE', 'SCHEDULED') AND {$expiredCond}
        ");

        $pdo->exec("
            UPDATE tracking_sessions
            SET tracking_status = 'STOPPED', ended_at = CURRENT_TIMESTAMP
            WHERE tracking_status = 'ACTIVE'
              AND training_session_id IN (
                  SELECT id FROM training_sessions WHERE status IN ('COMPLETED', 'ARCHIVED', 'CANCELLED')
              )
        ");

        $pdo->exec("
            UPDATE training_session_members
            SET participation_status = 'COMPLETED'
            WHERE participation_status IN ('ASSIGNED', 'ACTIVE')
              AND training_session_id IN (
                  SELECT id FROM training_sessions WHERE status IN ('COMPLETED', 'ARCHIVED', 'CANCELLED')
              )
        ");
    }

    public static function bulkAssignMembers(int $sessionId, array $userIds, int $actorId, ?string $phaseLabel = null): int
    {
        self::ensurePhaseSchema();
        $pdo = Database::getConnection();
        $phase = $phaseLabel !== null && trim($phaseLabel) !== '' ? trim($phaseLabel) : null;
        $assigned = 0;
        $stmt = $pdo->prepare("
            INSERT INTO training_session_members (training_session_id, user_id, participation_status, phase_label, assigned_at)
            VALUES (:sid, :uid, 'ASSIGNED', :phase, clock_timestamp())
            ON CONFLICT (training_session_id, user_id) DO UPDATE SET
                phase_label = COALESCE(:phase_upd, training_session_members.phase_label),
                participation_status = 'ASSIGNED'
        ");
        foreach ($userIds as $uid) {
            $stmt->execute([
                'sid' => $sessionId,
                'uid' => (int)$uid,
                'phase' => $phase,
                'phase_upd' => $phase,
            ]);
            $assigned += $stmt->rowCount();
        }
        AuditService::log('TRAINING_BULK_ASSIGN', $actorId, 'TRAINING_SESSION', (string)$sessionId);
        return $assigned;
    }

    public static function getSessionMembers(int $sessionId): array
    {
        self::ensurePhaseSchema();
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT tsm.user_id, tsm.participation_status, tsm.phase_label, tsm.assigned_at,
                   u.username, u.full_name, u.personnel_id, un.unit_name, p.rank
            FROM training_session_members tsm
            JOIN users u ON tsm.user_id = u.id
            JOIN units un ON u.unit_id = un.id
            LEFT JOIN personnel_profiles p ON u.id = p.user_id
            WHERE tsm.training_session_id = :sid
            ORDER BY COALESCE(tsm.phase_label, ''), u.id ASC
        ");
        $stmt->execute(['sid' => $sessionId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function setActivePhase(int $sessionId, ?string $phaseLabel, int $actorId): bool
    {
        self::ensurePhaseSchema();
        $pdo = Database::getConnection();
        $phase = $phaseLabel !== null && trim($phaseLabel) !== '' ? trim($phaseLabel) : null;
        $stmt = $pdo->prepare("
            UPDATE training_sessions
            SET active_phase_label = :phase, updated_at = clock_timestamp()
            WHERE id = :id
        ");
        $stmt->execute(['phase' => $phase, 'id' => $sessionId]);
        AuditService::log('TRAINING_ACTIVE_PHASE', $actorId, 'TRAINING_SESSION', "{$sessionId}_" . ($phase ?? 'ALL'));
        return true;
    }

    public static function updateMemberPhaseStatus(int $sessionId, int $userId, ?string $phaseLabel, ?string $status, int $actorId): bool
    {
        self::ensurePhaseSchema();
        $pdo = Database::getConnection();
        $phase = $phaseLabel !== null ? (trim($phaseLabel) !== '' ? trim($phaseLabel) : null) : null;

        if ($phaseLabel !== null) {
            $stmt = $pdo->prepare("
                UPDATE training_session_members
                SET phase_label = :phase
                WHERE training_session_id = :sid AND user_id = :uid
            ");
            $stmt->execute(['phase' => $phase, 'sid' => $sessionId, 'uid' => $userId]);
        }

        if ($status !== null && in_array($status, ['ASSIGNED', 'CHECKED_IN', 'ACTIVE', 'EXCUSED', 'COMPLETED'], true)) {
            $stmt = $pdo->prepare("
                UPDATE training_session_members
                SET participation_status = :st
                WHERE training_session_id = :sid AND user_id = :uid
            ");
            $stmt->execute(['st' => $status, 'sid' => $sessionId, 'uid' => $userId]);

            if (in_array($status, ['COMPLETED', 'EXCUSED'], true)) {
                $pdo->prepare("
                    UPDATE tracking_sessions
                    SET tracking_status = 'STOPPED', ended_at = CURRENT_TIMESTAMP
                    WHERE training_session_id = :sid AND user_id = :uid AND tracking_status = 'ACTIVE'
                ")->execute(['sid' => $sessionId, 'uid' => $userId]);
            }
        }

        AuditService::log('TRAINING_MEMBER_PHASE_UPDATE', $actorId, 'TRAINING_SESSION', "{$sessionId}_user_{$userId}");
        return true;
    }

    public static function completePhase(int $sessionId, string $phaseLabel, int $actorId): int
    {
        self::ensurePhaseSchema();
        $pdo = Database::getConnection();
        $phase = trim($phaseLabel);
        if ($phase === '') {
            throw new \InvalidArgumentException('กรุณาระบุชื่อห้วงการฝึก');
        }

        $memStmt = $pdo->prepare("
            UPDATE training_session_members
            SET participation_status = 'COMPLETED'
            WHERE training_session_id = :sid AND phase_label = :phase
              AND participation_status NOT IN ('COMPLETED', 'EXCUSED')
        ");
        $memStmt->execute(['sid' => $sessionId, 'phase' => $phase]);
        $count = $memStmt->rowCount();

        $pdo->prepare("
            UPDATE tracking_sessions
            SET tracking_status = 'STOPPED', ended_at = CURRENT_TIMESTAMP
            WHERE training_session_id = :sid
              AND tracking_status = 'ACTIVE'
              AND user_id IN (
                  SELECT user_id FROM training_session_members
                  WHERE training_session_id = :sid2 AND phase_label = :phase2
              )
        ")->execute(['sid' => $sessionId, 'sid2' => $sessionId, 'phase2' => $phase]);

        AuditService::log('TRAINING_PHASE_COMPLETE', $actorId, 'TRAINING_SESSION', "{$sessionId}_{$phase}");
        return $count;
    }

    public static function removeMember(int $sessionId, int $userId, int $actorId): bool
    {
        if ($sessionId <= 0 || $userId <= 0) {
            throw new \InvalidArgumentException('ข้อมูลรอบการฝึกหรือกำลังพลไม่ถูกต้อง');
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            DELETE FROM training_session_members
            WHERE training_session_id = :sid AND user_id = :uid
        ");
        $stmt->execute(['sid' => $sessionId, 'uid' => $userId]);
        AuditService::log('TRAINING_MEMBER_REMOVE', $actorId, 'TRAINING_SESSION', "{$sessionId}_user_{$userId}");
        return $stmt->rowCount() > 0;
    }

    public static function deleteSession(int $sessionId, int $actorId): bool
    {
        $pdo = Database::getConnection();

        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM alert_events WHERE training_session_id = :id")->execute(['id' => $sessionId]);
            $pdo->prepare("DELETE FROM geofence_events WHERE geofence_id IN (SELECT id FROM geofences WHERE training_session_id = :id)")->execute(['id' => $sessionId]);
            $pdo->prepare("DELETE FROM geofences WHERE training_session_id = :id")->execute(['id' => $sessionId]);
            $pdo->prepare("DELETE FROM training_areas WHERE training_session_id = :id")->execute(['id' => $sessionId]);
            $pdo->prepare("DELETE FROM training_session_members WHERE training_session_id = :id")->execute(['id' => $sessionId]);
            $pdo->prepare("DELETE FROM locations WHERE tracking_session_id IN (SELECT id FROM tracking_sessions WHERE training_session_id = :id)")->execute(['id' => $sessionId]);
            $pdo->prepare("DELETE FROM tracking_sessions WHERE training_session_id = :id")->execute(['id' => $sessionId]);

            $stmt = $pdo->prepare("DELETE FROM training_sessions WHERE id = :id");
            $stmt->execute(['id' => $sessionId]);
            if ($stmt->rowCount() === 0) {
                throw new \InvalidArgumentException("ไม่พบรอบการฝึกที่ต้องการลบ");
            }
            AuditService::log('TRAINING_SESSION_DELETE', $actorId, 'TRAINING_SESSION', (string)$sessionId);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
