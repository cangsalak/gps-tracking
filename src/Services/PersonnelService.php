<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

/**
 * Personnel & Organization Management Service (SQLite Edition).
 */
class PersonnelService
{
    public static function listPersonnel(?int $unitId = null, ?int $roleId = null, ?string $search = null): array
    {
        $pdo = Database::getConnection();
        $sql = '
            SELECT u.id, u.username, u.personnel_id, u.full_name, p.rank,
                   u.unit_id, un.unit_name, un.unit_code,
                   u.role_id, r.role_name, u.status, u.created_at, u.last_login_at
            FROM users u
            JOIN roles r ON u.role_id = r.id
            JOIN units un ON u.unit_id = un.id
            LEFT JOIN personnel_profiles p ON p.user_id = u.id
            WHERE 1=1
        ';
        $params = [];

        if ($unitId !== null) {
            $sql .= ' AND u.unit_id = :unit_id';
            $params['unit_id'] = $unitId;
        }

        if ($roleId !== null) {
            $sql .= ' AND u.role_id = :role_id';
            $params['role_id'] = $roleId;
        }

        if ($search !== null && trim($search) !== '') {
            $sql .= ' AND (u.full_name LIKE :search OR p.rank LIKE :search OR u.personnel_id LIKE :search OR u.username LIKE :search)';
            $params['search'] = '%' . trim($search) . '%';
        }

        $sql .= ' ORDER BY u.unit_id ASC, u.id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function createPersonnel(array $data, int $creatorId): int
    {
        $pdo = Database::getConnection();

        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE username = :u OR personnel_id = :pid LIMIT 1');
        $checkStmt->execute(['u' => $data['username'], 'pid' => $data['personnel_id']]);
        if ($checkStmt->fetch()) {
            throw new \InvalidArgumentException('ชื่อผู้ใช้หรือรหัสประจำตัวกำลังพลนี้มีอยู่ในระบบแล้ว');
        }

        $passwordHash = password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $pdo->prepare('
            INSERT INTO users (
                username, password_hash, personnel_id, full_name, unit_id, role_id, status, created_at
            ) VALUES (
                :username, :password_hash, :personnel_id, :full_name, :unit_id, :role_id, :status, CURRENT_TIMESTAMP
            )
        ');

        $stmt->execute([
            'username' => $data['username'],
            'password_hash' => $passwordHash,
            'personnel_id' => $data['personnel_id'],
            'full_name' => $data['full_name'],
            'unit_id' => $data['unit_id'],
            'role_id' => $data['role_id'],
            'status' => $data['status'] ?? 'ACTIVE',
        ]);

        $newId = (int)$pdo->lastInsertId();
        AuditService::log('PERSONNEL_CREATE', $creatorId, 'USER', (string)$newId);
        return $newId;
    }

    public static function updatePersonnel(int $id, array $data, int $updaterId): void
    {
        $pdo = Database::getConnection();

        $fields = [
            'full_name = :full_name',
            'unit_id = :unit_id',
            'role_id = :role_id',
            'status = :status',
        ];
        $params = [
            'id' => $id,
            'full_name' => $data['full_name'],
            'unit_id' => $data['unit_id'],
            'role_id' => $data['role_id'],
            'status' => $data['status'],
        ];

        if (!empty($data['password'])) {
            $fields[] = 'password_hash = :password_hash';
            $params['password_hash'] = password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        }

        $sql = 'UPDATE users SET ' . implode(', ', $fields) . ', updated_at = CURRENT_TIMESTAMP WHERE id = :id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        AuditService::log('PERSONNEL_UPDATE', $updaterId, 'USER', (string)$id);
    }

    public static function listUnits(?int $unitId = null): array
    {
        $pdo = Database::getConnection();
        $sql = "
            SELECT u.id, u.unit_code, u.unit_name, u.description, u.status, u.parent_unit_id, u.commander_id,
                   p.unit_name as parent_unit_name, cmd.full_name as commander_name,
                   (SELECT COUNT(*) FROM users members WHERE members.unit_id = u.id) AS personnel_count
            FROM units u
            LEFT JOIN units p ON u.parent_unit_id = p.id
            LEFT JOIN users cmd ON u.commander_id = cmd.id
        ";
        $params = [];
        if ($unitId !== null) {
            $sql .= ' WHERE u.id = :unit_id';
            $params['unit_id'] = $unitId;
        }
        $sql .= ' ORDER BY u.id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function createUnit(array $data, int $actorId): int
    {
        $pdo = Database::getConnection();
        $code = trim($data['unit_code'] ?? '');
        $name = trim($data['unit_name'] ?? '');
        $desc = trim($data['description'] ?? '');
        $parent = !empty($data['parent_unit_id']) ? (int)$data['parent_unit_id'] : null;
        $cmd = !empty($data['commander_id']) ? (int)$data['commander_id'] : null;

        $stmt = $pdo->prepare("
            INSERT INTO units (unit_code, unit_name, description, parent_unit_id, commander_id, status)
            VALUES (:c, :n, :d, :p, :cmd, 'ACTIVE')
        ");
        $stmt->execute(['c' => $code, 'n' => $name, 'd' => $desc, 'p' => $parent, 'cmd' => $cmd]);
        $id = (int)$pdo->lastInsertId();

        AuditService::log('UNIT_CREATE', 'units', $id, null, $data, $actorId);
        return $id;
    }

    public static function updateUnit(int $id, array $data, int $actorId): bool
    {
        $pdo = Database::getConnection();
        $fields = [
            'unit_code' => trim($data['unit_code'] ?? ''),
            'unit_name' => trim($data['unit_name'] ?? ''),
        ];

        if (array_key_exists('description', $data)) {
            $fields['description'] = trim((string)$data['description']);
        }
        if (array_key_exists('parent_unit_id', $data)) {
            $fields['parent_unit_id'] = !empty($data['parent_unit_id']) ? (int)$data['parent_unit_id'] : null;
        }
        if (array_key_exists('commander_id', $data)) {
            $fields['commander_id'] = !empty($data['commander_id']) ? (int)$data['commander_id'] : null;
        }

        $assignments = [];
        $params = ['id' => $id];
        foreach ($fields as $field => $value) {
            $assignments[] = "{$field} = :{$field}";
            $params[$field] = $value;
        }
        $assignments[] = 'updated_at = clock_timestamp()';

        $stmt = $pdo->prepare('UPDATE units SET ' . implode(', ', $assignments) . ' WHERE id = :id');
        $stmt->execute($params);
        if ($stmt->rowCount() === 0) {
            return false;
        }

        AuditService::log('UNIT_UPDATE', 'units', $id, null, $data, $actorId);
        return true;
    }

    public static function deleteUnit(int $id, int $actorId): bool
    {
        $pdo = Database::getConnection();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $lockStmt = $pdo->prepare('SELECT id FROM units WHERE id = :id FOR UPDATE');
            $lockStmt->execute(['id' => $id]);
            if ($lockStmt->fetchColumn() === false) {
                if ($ownsTransaction) {
                    $pdo->rollBack();
                }
                return false;
            }

            $referencesStmt = $pdo->prepare("
                SELECT
                    (SELECT COUNT(*) FROM users WHERE unit_id = :user_unit_id) AS personnel_count,
                    (SELECT COUNT(*) FROM units WHERE parent_unit_id = :parent_unit_id) AS child_unit_count,
                    (SELECT COUNT(*) FROM unit_transfers
                     WHERE from_unit_id = :transfer_from_id OR to_unit_id = :transfer_to_id) AS transfer_count
            ");
            $referencesStmt->execute([
                'user_unit_id' => $id,
                'parent_unit_id' => $id,
                'transfer_from_id' => $id,
                'transfer_to_id' => $id,
            ]);
            $references = $referencesStmt->fetch(PDO::FETCH_ASSOC);

            $personnelCount = (int)$references['personnel_count'];
            if ($personnelCount > 0) {
                throw new \InvalidArgumentException(
                    "ไม่สามารถลบหน่วยได้ เนื่องจากมีกำลังพลสังกัดอยู่ {$personnelCount} คน กรุณาย้ายกำลังพลไปหน่วยอื่นก่อน"
                );
            }

            $childUnitCount = (int)$references['child_unit_count'];
            if ($childUnitCount > 0) {
                throw new \InvalidArgumentException(
                    "ไม่สามารถลบหน่วยได้ เนื่องจากยังเป็นหน่วยแม่ของ {$childUnitCount} หน่วย กรุณาปรับโครงสร้างหน่วยก่อน"
                );
            }

            $transferCount = (int)$references['transfer_count'];
            if ($transferCount > 0) {
                throw new \InvalidArgumentException(
                    "ไม่สามารถลบหน่วยได้ เนื่องจากมีประวัติการโอนกำลังพล {$transferCount} รายการ"
                );
            }

            $deleteStmt = $pdo->prepare('DELETE FROM units WHERE id = :id');
            $deleteStmt->execute(['id' => $id]);
            if ($deleteStmt->rowCount() === 0) {
                if ($ownsTransaction) {
                    $pdo->rollBack();
                }
                return false;
            }

            AuditService::log('UNIT_DELETE', 'units', $id, null, null, $actorId);
            if ($ownsTransaction) {
                $pdo->commit();
            }
            return true;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function importFromCsv(string $csvContent, int $actorId): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($csvContent));
        if (empty($lines)) {
            return ['imported' => 0, 'errors' => ['ไฟล์ CSV ว่างเปล่า']];
        }

        $imported = 0;
        $errors = [];
        $header = str_getcsv(array_shift($lines));

        foreach ($lines as $lineNum => $line) {
            if (trim($line) === '') continue;
            $row = str_getcsv($line);
            if (count($row) < 4) {
                $errors[] = "บรรทัด " . ($lineNum + 2) . ": รูปแบบข้อมูลไม่ถูกต้อง";
                continue;
            }

            try {
                // Expected format: username, full_name, personnel_id, unit_id, rank, service_number, blood_type, phone, address (optional)
                AdminService::createUser([
                    'username' => trim($row[0]),
                    'password' => 'Admin@GPSTracker2026!',
                    'full_name' => trim($row[1]),
                    'personnel_id' => trim($row[2]),
                    'unit_id' => (int)($row[3] ?? 1),
                    'role_id' => 6, // Personnel
                    'rank' => trim($row[4] ?? 'พลทหาร'),
                    'service_number' => trim($row[5] ?? 'SN-' . rand(1000, 9999)),
                    'blood_type' => trim($row[6] ?? 'O'),
                    'emergency_contact_phone' => trim($row[7] ?? ''),
                    'address' => trim($row[8] ?? '')
                ], $actorId);
                $imported++;
            } catch (\Throwable $e) {
                $errors[] = "บรรทัด " . ($lineNum + 2) . ": " . $e->getMessage();
            }
        }

        return ['imported' => $imported, 'errors' => $errors];
    }

    public static function exportToCsv(?int $unitId = null): string
    {
        $pdo = Database::getConnection();
        $sql = "
            SELECT 
                u.id, u.username, u.personnel_id, u.full_name, un.unit_name, un.unit_code,
                r.role_name, p.rank, p.service_number, p.position, p.blood_type,
                p.emergency_contact_name, p.emergency_contact_phone, u.status
            FROM users u
            JOIN roles r ON u.role_id = r.id
            JOIN units un ON u.unit_id = un.id
            LEFT JOIN personnel_profiles p ON u.id = p.user_id
        ";
        if ($unitId !== null && $unitId > 0) {
            $sql .= " WHERE u.unit_id = " . (int)$unitId;
        }
        $sql .= " ORDER BY u.unit_id ASC, u.id ASC";

        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, ['ID', 'Username', 'Personnel_ID', 'Full_Name', 'Unit_Name', 'Unit_Code', 'Role', 'Rank', 'Service_Number', 'Position', 'Blood_Type', 'Emergency_Contact', 'Emergency_Phone', 'Status']);

        foreach ($rows as $r) {
            fputcsv($fp, $r);
        }
        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);
        return $csv;
    }

    public static function listRoles(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query('SELECT id, role_name, description FROM roles ORDER BY id ASC')->fetchAll();
    }
}
