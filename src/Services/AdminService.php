<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Services\AuditService;
use PDO;

class AdminService
{
    /**
     * Dashboard Summary KPIs and Health Metrics
     */
    public static function getDashboardSummary(): array
    {
        $pdo = Database::getConnection();

        // 1. Personnel KPIs
        $personnelStmt = $pdo->query("
            SELECT 
                COUNT(*) as total_personnel,
                SUM(CASE WHEN status = 'ACTIVE' THEN 1 ELSE 0 END) as active_personnel,
                SUM(CASE WHEN status = 'SUSPENDED' THEN 1 ELSE 0 END) as suspended_personnel
            FROM users WHERE role_id != 1
        ");
        $personnelKpi = $personnelStmt->fetch(PDO::FETCH_ASSOC);

        // 2. Unit & Session KPIs
        $unitsCount = (int)$pdo->query("SELECT COUNT(*) FROM units WHERE status = 'ACTIVE'")->fetchColumn();
        $sessionsCount = $pdo->query("
            SELECT 
                COUNT(*) as total_sessions,
                SUM(CASE WHEN status = 'ACTIVE' THEN 1 ELSE 0 END) as active_sessions,
                SUM(CASE WHEN status = 'SCHEDULED' THEN 1 ELSE 0 END) as scheduled_sessions
            FROM training_sessions
        ")->fetch(PDO::FETCH_ASSOC);

        // 3. Geofence & Areas KPIs
        $geofencesCount = (int)$pdo->query("SELECT COUNT(*) FROM geofences WHERE status = 'ACTIVE'")->fetchColumn();
        $areasCount = (int)$pdo->query("SELECT COUNT(*) FROM training_areas WHERE status = 'ACTIVE'")->fetchColumn();

        // 4. Alert KPIs
        $alertKpi = $pdo->query("
            SELECT 
                COUNT(*) as total_alerts,
                SUM(CASE WHEN status = 'TRIGGERED' THEN 1 ELSE 0 END) as unresolved_alerts,
                SUM(CASE WHEN severity = 'CRITICAL' AND status = 'TRIGGERED' THEN 1 ELSE 0 END) as critical_unresolved
            FROM alert_events
        ")->fetch(PDO::FETCH_ASSOC);

        // 5. GPS Throughput Metrics
        $gpsCount = (int)$pdo->query("SELECT COUNT(*) FROM locations")->fetchColumn();
        $liveCount = (int)$pdo->query("SELECT COUNT(*) FROM live_locations")->fetchColumn();

        // 6. System Settings Map Provider
        $mapProvider = self::getSystemSetting('default_map_provider', 'google_terrain');

        return [
            'personnel' => [
                'total' => (int)($personnelKpi['total_personnel'] ?? 0),
                'active' => (int)($personnelKpi['active_personnel'] ?? 0),
                'suspended' => (int)($personnelKpi['suspended_personnel'] ?? 0),
            ],
            'units' => [
                'total' => $unitsCount
            ],
            'sessions' => [
                'total' => (int)($sessionsCount['total_sessions'] ?? 0),
                'active' => (int)($sessionsCount['active_sessions'] ?? 0),
                'scheduled' => (int)($sessionsCount['scheduled_sessions'] ?? 0),
            ],
            'spatial' => [
                'geofences_active' => $geofencesCount,
                'areas_active' => $areasCount,
                'default_map_provider' => $mapProvider
            ],
            'alerts' => [
                'total' => (int)($alertKpi['total_alerts'] ?? 0),
                'unresolved' => (int)($alertKpi['unresolved_alerts'] ?? 0),
                'critical_unresolved' => (int)($alertKpi['critical_unresolved'] ?? 0)
            ],
            'gps_storage' => [
                'total_recorded_points' => $gpsCount,
                'current_live_tracks' => $liveCount
            ],
            'server_time' => date('c')
        ];
    }

    /**
     * User Accounts Lifecycle Management
     */
    public static function listUsers(int $page = 1, int $limit = 20, string $search = '', ?int $unitId = null, ?int $roleId = null): array
    {
        $pdo = Database::getConnection();
        $offset = max(0, ($page - 1) * $limit);

        $conditions = ["1=1"];
        $params = [];

        if ($search !== '') {
            $likeOp = Database::isPostgreSQL() ? 'ILIKE' : 'LIKE';
            $conditions[] = "(u.username {$likeOp} :search OR u.full_name {$likeOp} :search OR u.personnel_id {$likeOp} :search)";
            $params['search'] = "%{$search}%";
        }
        if ($unitId !== null && $unitId > 0) {
            $conditions[] = "u.unit_id = :unit_id";
            $params['unit_id'] = $unitId;
        }
        if ($roleId !== null && $roleId > 0) {
            $conditions[] = "u.role_id = :role_id";
            $params['role_id'] = $roleId;
        }

        $whereClause = implode(' AND ', $conditions);

        // Count Total
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE {$whereClause}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        // Data Query
        $sql = "
            SELECT 
                u.id, u.username, u.personnel_id, u.full_name, u.unit_id, u.role_id, u.status,
                u.created_at, u.last_login_at,
                r.role_name, r.description AS role_description, un.unit_name, un.unit_code,
                p.rank, p.service_number, p.position, p.blood_type, p.address, p.emergency_contact_phone, p.emergency_contact_name, p.allergies, p.medical_notes,
                (
                    SELECT tsm.training_session_id
                    FROM training_session_members tsm
                    JOIN training_sessions ts ON ts.id = tsm.training_session_id
                    WHERE tsm.user_id = u.id
                    ORDER BY CASE WHEN ts.status = 'ACTIVE' THEN 0 ELSE 1 END, tsm.id DESC
                    LIMIT 1
                ) AS training_session_id
            FROM users u
            JOIN roles r ON u.role_id = r.id
            JOIN units un ON u.unit_id = un.id
            LEFT JOIN personnel_profiles p ON u.id = p.user_id
            WHERE {$whereClause}
            ORDER BY u.id ASC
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

    public static function createUser(array $data, int $actorId): int
    {
        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $username = trim($data['username'] ?? '');
            $password = $data['password'] ?? '';
            $fullName = trim($data['full_name'] ?? '');
            $personnelId = trim($data['personnel_id'] ?? '');
            $unitId = (int)($data['unit_id'] ?? 1);
            $roleId = (int)($data['role_id'] ?? 6);
            $status = $data['status'] ?? 'ACTIVE';

            if (empty($username) || empty($password) || empty($fullName) || empty($personnelId)) {
                throw new \InvalidArgumentException("โปรดระบุข้อมูลจำเป็นให้ครบถ้วน");
            }

            // Check duplicate
            $dupStmt = $pdo->prepare("SELECT id FROM users WHERE username = :u OR personnel_id = :p");
            $dupStmt->execute(['u' => $username, 'p' => $personnelId]);
            if ($dupStmt->fetch()) {
                throw new \InvalidArgumentException("ชื่อผู้ใช้ (Username) หรือรหัสกำลังพลซ้ำกับในระบบ");
            }

            $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

            $stmt = $pdo->prepare("
                INSERT INTO users (username, password_hash, personnel_id, full_name, unit_id, role_id, status)
                VALUES (:u, :h, :p, :fn, :uid, :rid, :st)
            ");
            $stmt->execute([
                'u' => $username,
                'h' => $passwordHash,
                'p' => $personnelId,
                'fn' => $fullName,
                'uid' => $unitId,
                'rid' => $roleId,
                'st' => $status
            ]);
            $newUserId = (int)$pdo->lastInsertId();

            // Insert Profile
            $profStmt = $pdo->prepare("
                INSERT INTO personnel_profiles (user_id, rank, service_number, position, blood_type, emergency_contact_name, emergency_contact_phone, medical_notes, address)
                VALUES (:uid, :rank, :sn, :pos, :bt, :ecn, :ecp, :mn, :address)
            ");
            $profStmt->execute([
                'uid' => $newUserId,
                'rank' => $data['rank'] ?? 'พลทหาร',
                'sn' => $data['service_number'] ?? "SN-{$newUserId}",
                'pos' => $data['position'] ?? 'พลลาดตระเวน',
                'bt' => $data['blood_type'] ?? 'O',
                'ecn' => $data['emergency_contact_name'] ?? '',
                'ecp' => $data['emergency_contact_phone'] ?? '',
                'mn' => $data['medical_notes'] ?? '',
                'address' => trim((string)($data['address'] ?? '')) ?: null
            ]);

            if (!empty($data['training_session_id'])) {
                $pdo->prepare("
                    INSERT INTO training_session_members (training_session_id, user_id, participation_status, assigned_at)
                    VALUES (:sid, :uid, 'ASSIGNED', clock_timestamp())
                    ON CONFLICT (training_session_id, user_id) DO NOTHING
                ")->execute([
                    'sid' => (int)$data['training_session_id'],
                    'uid' => $newUserId,
                ]);
            }

            AuditService::log('USER_CREATE', 'users', $newUserId, null, [
                'username' => $username,
                'full_name' => $fullName,
                'role_id' => $roleId,
                'unit_id' => $unitId
            ], $actorId);

            $pdo->commit();
            return $newUserId;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function updateUser(int $userId, array $data, int $actorId): bool
    {
        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $userStmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
            $userStmt->execute(['id' => $userId]);
            $oldUser = $userStmt->fetch(PDO::FETCH_ASSOC);
            if (!$oldUser) {
                throw new \InvalidArgumentException("ไม่พบบัญชีผู้ใช้งาน ID: {$userId}");
            }

            $fullName = trim($data['full_name'] ?? $oldUser['full_name']);
            $unitId = (int)($data['unit_id'] ?? $oldUser['unit_id']);
            $roleId = (int)($data['role_id'] ?? $oldUser['role_id']);
            $status = $data['status'] ?? $oldUser['status'];

            $stmt = $pdo->prepare("
                UPDATE users 
                SET full_name = :fn, unit_id = :uid, role_id = :rid, status = :st, updated_at = clock_timestamp()
                WHERE id = :id
            ");
            $stmt->execute([
                'fn' => $fullName,
                'uid' => $unitId,
                'rid' => $roleId,
                'st' => $status,
                'id' => $userId
            ]);

            // Update profile
            $profStmt = $pdo->prepare("
                INSERT INTO personnel_profiles (user_id, rank, service_number, position, blood_type, emergency_contact_name, emergency_contact_phone, medical_notes, address, updated_at)
                VALUES (:uid, :rank, :sn, :pos, :bt, :ecn, :ecp, :mn, :address, clock_timestamp())
                ON CONFLICT (user_id) DO UPDATE SET
                    rank = EXCLUDED.rank,
                    service_number = EXCLUDED.service_number,
                    position = EXCLUDED.position,
                    blood_type = EXCLUDED.blood_type,
                    emergency_contact_name = EXCLUDED.emergency_contact_name,
                    emergency_contact_phone = EXCLUDED.emergency_contact_phone,
                    medical_notes = EXCLUDED.medical_notes,
                    address = EXCLUDED.address,
                    updated_at = clock_timestamp()
            ");
            $profStmt->execute([
                'uid' => $userId,
                'rank' => $data['rank'] ?? 'พลทหาร',
                'sn' => $data['service_number'] ?? "SN-{$userId}",
                'pos' => $data['position'] ?? 'พลลาดตระเวน',
                'bt' => $data['blood_type'] ?? 'O',
                'ecn' => $data['emergency_contact_name'] ?? '',
                'ecp' => $data['emergency_contact_phone'] ?? '',
                'mn' => $data['medical_notes'] ?? '',
                'address' => trim((string)($data['address'] ?? '')) ?: null
            ]);

            if (!empty($data['training_session_id'])) {
                $pdo->prepare("
                    INSERT INTO training_session_members (training_session_id, user_id, participation_status, assigned_at)
                    VALUES (:sid, :uid, 'ASSIGNED', clock_timestamp())
                    ON CONFLICT (training_session_id, user_id) DO NOTHING
                ")->execute([
                    'sid' => (int)$data['training_session_id'],
                    'uid' => $userId,
                ]);
            }

            // Track unit transfer if changed
            if ($oldUser['unit_id'] != $unitId) {
                $transferStmt = $pdo->prepare("
                    INSERT INTO unit_transfers (user_id, from_unit_id, to_unit_id, transferred_by, reason)
                    VALUES (:uid, :from, :to, :by, :reason)
                ");
                $transferStmt->execute([
                    'uid' => $userId,
                    'from' => $oldUser['unit_id'],
                    'to' => $unitId,
                    'by' => $actorId,
                    'reason' => $data['transfer_reason'] ?? 'การปรับปรุงข้อมูลผู้ดูแลระบบ'
                ]);
            }

            AuditService::log('USER_UPDATE', 'users', $userId, $oldUser, [
                'full_name' => $fullName,
                'unit_id' => $unitId,
                'role_id' => $roleId,
                'status' => $status
            ], $actorId);

            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function resetPassword(int $userId, string $newPassword, int $actorId): bool
    {
        if (strlen($newPassword) < 8) {
            throw new \InvalidArgumentException("รหัสผ่านใหม่ต้องมีความยาวอย่างน้อย 8 ตัวอักษร");
        }

        $pdo = Database::getConnection();
        $hash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $pdo->prepare("UPDATE users SET password_hash = :h, updated_at = clock_timestamp() WHERE id = :id");
        $stmt->execute(['h' => $hash, 'id' => $userId]);

        // Revoke active sessions
        self::revokeUserSessions($userId, $actorId);

        AuditService::log('USER_PASSWORD_RESET', 'users', $userId, null, ['reset_by' => $actorId], $actorId);
        return true;
    }

    public static function revokeUserSessions(int $userId, int $actorId): int
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("DELETE FROM user_sessions WHERE user_id = :uid");
        $stmt->execute(['uid' => $userId]);
        $count = $stmt->rowCount();

        AuditService::log('USER_SESSIONS_REVOKED', 'user_sessions', $userId, null, ['revoked_sessions_count' => $count], $actorId);
        return $count;
    }

    public static function deleteUser(int $userId, int $actorId): bool
    {
        if ($userId <= 0) {
            throw new \InvalidArgumentException("รหัสผู้ใช้งานไม่ถูกต้อง");
        }
        if ($userId === $actorId) {
            throw new \InvalidArgumentException("ไม่สามารถลบบัญชีผู้ใช้งานของตนเองได้");
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, username, personnel_id, full_name FROM users WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        $oldUser = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$oldUser) {
            throw new \InvalidArgumentException("ไม่พบผู้ใช้งานที่ต้องการลบ");
        }

        $pdo->beginTransaction();
        try {
            // Reassign created_by ownership of shared entities to the acting admin
            $pdo->prepare("UPDATE geofences SET created_by = :actor WHERE created_by = :id")->execute(['actor' => $actorId, 'id' => $userId]);
            $pdo->prepare("UPDATE training_sessions SET created_by = :actor WHERE created_by = :id")->execute(['actor' => $actorId, 'id' => $userId]);

            // Clean up dependent records in FK order
            $pdo->prepare("DELETE FROM alert_acknowledgements WHERE acknowledged_by = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM sync_audit_logs WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM geofence_events WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM geofence_states WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM geofence_members WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM locations WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM location_ingestion_batches WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM live_locations WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM tracking_sessions WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM training_session_members WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM activity_logs_detail WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM user_sessions WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM personnel_profiles WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM unit_transfers WHERE user_id = :id")->execute(['id' => $userId]);
            $pdo->prepare("DELETE FROM users WHERE id = :id")->execute(['id' => $userId]);

            AuditService::log('USER_DELETE', 'users', $userId, $oldUser, null, $actorId);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Role & Permissions Management
     */
    public static function listRoles(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query("SELECT * FROM roles ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function listPermissions(): array
    {
        $pdo = Database::getConnection();
        if (Database::isPostgreSQL()) {
            return $pdo->query("SELECT * FROM permissions ORDER BY permission_code ASC")->fetchAll(PDO::FETCH_ASSOC);
        }
        return $pdo->query("
            SELECT id, code AS permission_code, COALESCE(NULLIF(description, ''), name) AS description, module, name
            FROM permissions
            ORDER BY code ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getRolePermissions(int $roleId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT permission_id FROM role_permissions WHERE role_id = :role_id");
        $stmt->execute(['role_id' => $roleId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function updateRolePermissions(int $roleId, array $permissionIds, int $actorId): bool
    {
        if ($roleId === 1) {
            throw new \InvalidArgumentException("ไม่สามารถจำกัดสิทธิ์ของ Super Administrator ได้");
        }

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $delStmt = $pdo->prepare("DELETE FROM role_permissions WHERE role_id = :rid");
            $delStmt->execute(['rid' => $roleId]);

            $insStmt = $pdo->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (:rid, :pid)");
            foreach ($permissionIds as $pid) {
                $insStmt->execute(['rid' => $roleId, 'pid' => (int)$pid]);
            }

            AuditService::log('ROLE_PERMISSIONS_UPDATE', 'roles', $roleId, null, [
                'new_permission_count' => count($permissionIds)
            ], $actorId);

            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * System Settings Engine
     */
    public static function getSystemSettings(): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->query("SELECT key, value, description, updated_at FROM system_settings ORDER BY key ASC");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $result = [];
        foreach ($rows as $row) {
            $val = json_decode($row['value'], true);
            $result[$row['key']] = [
                'value' => $val !== null ? $val : $row['value'],
                'description' => $row['description'],
                'updated_at' => $row['updated_at']
            ];
        }
        return $result;
    }

    public static function getSystemSetting(string $key, $default = null)
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT value FROM system_settings WHERE key = :key");
        $stmt->execute(['key' => $key]);
        $val = $stmt->fetchColumn();
        if ($val === false) return $default;
        $decoded = json_decode($val, true);
        return $decoded !== null ? $decoded : $val;
    }

    public static function updateSystemSetting(string $key, $value, int $actorId): bool
    {
        $pdo = Database::getConnection();
        $jsonVal = json_encode($value, JSON_UNESCAPED_UNICODE);

        $valExpr = Database::isPostgreSQL() ? ':val::jsonb' : ':val';
        $stmt = $pdo->prepare("
            INSERT INTO system_settings (key, value, updated_at)
            VALUES (:key, {$valExpr}, clock_timestamp())
            ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value, updated_at = clock_timestamp()
        ");
        $stmt->execute(['key' => $key, 'val' => $jsonVal]);

        AuditService::log('SETTING_UPDATE', 'system_settings', 0, null, ['key' => $key, 'value' => $value], $actorId);
        return true;
    }

    /**
     * Audit Logs Search & Viewer
     */
    public static function listAuditLogs(int $page = 1, int $limit = 30, string $search = '', ?string $action = null): array
    {
        $pdo = Database::getConnection();
        $offset = max(0, ($page - 1) * $limit);

        $conditions = ["1=1"];
        $params = [];

        if ($search !== '') {
            $likeOp = Database::isPostgreSQL() ? 'ILIKE' : 'LIKE';
            $conditions[] = "(
                a.action {$likeOp} :search_action
                OR a.entity_type {$likeOp} :search_entity_type
                OR a.entity_id {$likeOp} :search_entity_id
                OR u.username {$likeOp} :search_username
                OR u.full_name {$likeOp} :search_full_name
                OR CAST(a.ip_address AS TEXT) {$likeOp} :search_ip_address
                OR CAST(a.context AS TEXT) {$likeOp} :search_context
            )";
            $searchPattern = "%{$search}%";
            $params = [
                'search_action' => $searchPattern,
                'search_entity_type' => $searchPattern,
                'search_entity_id' => $searchPattern,
                'search_username' => $searchPattern,
                'search_full_name' => $searchPattern,
                'search_ip_address' => $searchPattern,
                'search_context' => $searchPattern,
            ];
        }
        if ($action !== null && $action !== '') {
            $conditions[] = "a.action = :action";
            $params['action'] = $action;
        }

        $whereClause = implode(' AND ', $conditions);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a LEFT JOIN users u ON a.user_id = u.id WHERE {$whereClause}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT a.*, u.username, u.full_name
            FROM audit_logs a
            LEFT JOIN users u ON a.user_id = u.id
            WHERE {$whereClause}
            ORDER BY a.created_at DESC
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
}
