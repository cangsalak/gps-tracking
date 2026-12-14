<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\ActivityLogService;
use App\Services\AuditService;
use App\Services\TrainingService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$token = Request::getHeader('X-CSRF-Token') ?? Request::input('csrf_token');
if (!Session::validateCsrfToken($token)) {
    Response::error('Invalid or expired CSRF token.', 403);
}

$body = Request::json();
$secretCode    = trim((string)($body['secret_code'] ?? ''));
$militaryId10  = trim((string)($body['military_id'] ?? ''));
$fullName      = trim((string)($body['full_name'] ?? ''));
$rank          = trim((string)($body['rank'] ?? ''));
$unitIdInput   = (int)($body['unit_id'] ?? 0);
$unitName      = trim((string)($body['unit_name'] ?? ''));
$position      = trim((string)($body['position'] ?? ''));
$phone         = trim((string)($body['phone'] ?? ''));
$bloodType     = trim((string)($body['blood_type'] ?? 'O'));
$emergencyName = trim((string)($body['emergency_contact_name'] ?? ''));
$allergies     = trim((string)($body['allergies'] ?? 'ไม่มี'));
$medicalNotes  = trim((string)($body['medical_notes'] ?? ''));
$address       = trim((string)($body['address'] ?? ''));
$username      = trim((string)($body['username'] ?? ''));
$password      = (string)($body['password'] ?? '');

// 1. Validate secret code
if ($secretCode === '') {
    Response::error('กรุณาระบุรหัสลับของการฝึก', 422);
}
$trainingSession = TrainingService::findBySecretCode($secretCode);
if (!$trainingSession) {
    Response::error('รหัสลับการฝึกไม่ถูกต้อง หรือรอบการฝึกปิดไปแล้ว', 404);
}

// 2. Validate 10-digit military ID
if (!preg_match('/^\d{10}$/', $militaryId10)) {
    Response::error('รหัสทหารต้องเป็นตัวเลข 10 หลักเท่านั้น (เช่น 1234567890)', 422);
}

// 3. Validate required fields
if ($fullName === '' || ($unitIdInput <= 0 && $unitName === '') || $position === '' || $phone === '' || strlen($password) < 8) {
    Response::error('กรุณากรอกข้อมูลให้ครบถ้วน (ชื่อ-สกุล, สังกัด/หน่วย, ตำแหน่ง, เบอร์ติดต่อ และรหัสผ่านอย่างน้อย 8 ตัวอักษร)', 422);
}
if (strlen($address) > 2000) {
    Response::error('ที่อยู่ต้องมีความยาวไม่เกิน 500 ตัวอักษร', 422);
}

$prefix = trim((string)($trainingSession['prefix_code'] ?? ''));
if ($prefix !== '' && !str_ends_with($prefix, '-')) {
    $prefix .= '-';
}
$personnelId = $prefix . $militaryId10;
if ($username === '') {
    $username = strtolower($personnelId);
}

$pdo = Database::getConnection();

try {
    $pdo->beginTransaction();

    // 4. Force role = PERSONNEL (never trust client role)
    $roleStmt = $pdo->prepare("SELECT id FROM roles WHERE role_name = 'PERSONNEL' LIMIT 1");
    $roleStmt->execute();
    $roleId = (int)$roleStmt->fetchColumn();
    if ($roleId <= 0) {
        throw new \RuntimeException('System role PERSONNEL not found');
    }

    // 5. Resolve unit from DB (or fallback by unit_name if unit_id not provided)
    if ($unitIdInput > 0) {
        $unitStmt = $pdo->prepare("SELECT id, unit_name FROM units WHERE id = :id AND status = 'ACTIVE' LIMIT 1");
        $unitStmt->execute(['id' => $unitIdInput]);
        $unitRow = $unitStmt->fetch(PDO::FETCH_ASSOC);
        if (!$unitRow) {
            $pdo->rollBack();
            Response::error('ไม่พบสังกัด/หน่วยที่เลือกในระบบ', 422);
        }
        $unitId = (int)$unitRow['id'];
        $unitName = (string)$unitRow['unit_name'];
    } else {
        $unitStmt = $pdo->prepare("SELECT id FROM units WHERE LOWER(unit_name) = LOWER(:uname) LIMIT 1");
        $unitStmt->execute(['uname' => $unitName]);
        $unitId = (int)$unitStmt->fetchColumn();

        if ($unitId <= 0) {
            $unitCode = 'U-' . strtoupper(substr(md5($unitName), 0, 6));
            $insUnit = $pdo->prepare("
                INSERT INTO units (unit_code, unit_name, created_at)
                VALUES (:ucode, :uname, CURRENT_TIMESTAMP)
            ");
            $insUnit->execute(['ucode' => $unitCode, 'uname' => $unitName]);
            $unitId = (int)$pdo->lastInsertId();
        }
    }

    // 6. Check existing account (supports returning personnel enrolling in a new training session!)
    $existingStmt = $pdo->prepare("
        SELECT u.id, u.username, u.password_hash, u.personnel_id
        FROM users u
        LEFT JOIN personnel_profiles p ON p.user_id = u.id
        WHERE LOWER(u.username) = LOWER(:u)
           OR u.personnel_id = :pid
           OR p.service_number = :svc
        LIMIT 1
    ");
    $existingStmt->execute(['u' => $username, 'pid' => $personnelId, 'svc' => $militaryId10]);
    $existingUser = $existingStmt->fetch(PDO::FETCH_ASSOC);

    if ($existingUser) {
        if (!password_verify($password, (string)$existingUser['password_hash'])) {
            $pdo->rollBack();
            Response::error('พบบัญชีเดิมของรหัสทหาร/ชื่อผู้ใช้นี้ในระบบแล้ว กรุณากรอกรหัสผ่านเดิมเพื่อเข้าร่วมรอบการฝึกใหม่ หรือเข้าสู่ระบบด้วยบัญชีเดิม', 409);
        }

        $newUserId = (int)$existingUser['id'];
        $username = (string)$existingUser['username'];
        $personnelId = (string)$existingUser['personnel_id'];

        $pdo->prepare("
            UPDATE users SET full_name = :fn, unit_id = :uid, status = 'ACTIVE', updated_at = clock_timestamp()
            WHERE id = :id
        ")->execute(['fn' => $fullName, 'uid' => $unitId, 'id' => $newUserId]);

        $pdo->prepare("
            INSERT INTO personnel_profiles (user_id, rank, position, service_number, blood_type, allergies, emergency_contact_name, emergency_contact_phone, medical_notes, address)
            VALUES (:uid, :rank, :pos, :svc, :blood, :allergies, :em_name, :phone, :med, :address)
            ON CONFLICT (user_id) DO UPDATE SET
                rank = EXCLUDED.rank,
                position = EXCLUDED.position,
                service_number = EXCLUDED.service_number,
                blood_type = EXCLUDED.blood_type,
                allergies = EXCLUDED.allergies,
                emergency_contact_name = EXCLUDED.emergency_contact_name,
                emergency_contact_phone = EXCLUDED.emergency_contact_phone,
                medical_notes = EXCLUDED.medical_notes,
                address = EXCLUDED.address
        ")->execute([
            'uid'       => $newUserId,
            'rank'      => $rank ?: 'กำลังพล',
            'pos'       => $position,
            'svc'       => $militaryId10,
            'blood'     => $bloodType !== '' ? $bloodType : 'O',
            'allergies' => $allergies !== '' ? $allergies : 'ไม่มี',
            'em_name'   => $emergencyName !== '' ? $emergencyName : null,
            'phone'     => $phone,
            'med'       => $medicalNotes !== '' ? $medicalNotes : null,
            'address'   => $address !== '' ? $address : null,
        ]);

        $pdo->prepare("
            INSERT INTO training_session_members (training_session_id, user_id, participation_status, assigned_at)
            VALUES (:sid, :uid, 'ASSIGNED', clock_timestamp())
            ON CONFLICT (training_session_id, user_id) DO NOTHING
        ")->execute([
            'sid' => (int)$trainingSession['id'],
            'uid' => $newUserId,
        ]);

        AuditService::log('USER_REENROLL_TRAINING', 'users', $newUserId, null, [
            'personnel_id'        => $personnelId,
            'training_session_id' => (int)$trainingSession['id'],
            'unit_name'           => $unitName,
        ], $newUserId);

        $pdo->commit();

        ActivityLogService::record($newUserId, 'REENROLL_TRAINING', [
            'personnel_id' => $personnelId,
            'session_name' => $trainingSession['session_name'],
            'unit_name'    => $unitName,
        ]);

        Response::json([
            'user_id'          => $newUserId,
            'username'         => $username,
            'personnel_id'     => $personnelId,
            'role_name'        => 'PERSONNEL',
            'session_id'       => (int)$trainingSession['id'],
            'session_name'     => $trainingSession['session_name'],
            'existing_account' => true,
        ], 200, 'พบบัญชีเดิมในระบบและลงทะเบียนเข้าร่วมรอบการฝึกใหม่เรียบร้อยแล้ว');
    }

    // 7. Create user
    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $insUser = $pdo->prepare("
        INSERT INTO users (username, password_hash, full_name, personnel_id, unit_id, role_id, status, created_at)
        VALUES (:u, :h, :fn, :pid, :uid, :rid, 'ACTIVE', CURRENT_TIMESTAMP)
    ");
    $insUser->execute([
        'u'   => $username,
        'h'   => $hash,
        'fn'  => $fullName,
        'pid' => $personnelId,
        'uid' => $unitId,
        'rid' => $roleId,
    ]);
    $newUserId = (int)$pdo->lastInsertId();

    // 8. Create personnel profile
    $insProf = $pdo->prepare("
        INSERT INTO personnel_profiles (user_id, rank, position, service_number, blood_type, allergies, emergency_contact_name, emergency_contact_phone, medical_notes, address)
        VALUES (:uid, :rank, :pos, :svc, :blood, :allergies, :em_name, :phone, :med, :address)
        ON CONFLICT (user_id) DO UPDATE SET
            rank = EXCLUDED.rank,
            position = EXCLUDED.position,
            service_number = EXCLUDED.service_number,
            blood_type = EXCLUDED.blood_type,
            allergies = EXCLUDED.allergies,
            emergency_contact_name = EXCLUDED.emergency_contact_name,
            emergency_contact_phone = EXCLUDED.emergency_contact_phone,
            medical_notes = EXCLUDED.medical_notes,
            address = EXCLUDED.address
    ");
    $insProf->execute([
        'uid'       => $newUserId,
        'rank'      => $rank ?: 'กำลังพล',
        'pos'       => $position,
        'svc'       => $militaryId10,
        'blood'     => $bloodType !== '' ? $bloodType : 'O',
        'allergies' => $allergies !== '' ? $allergies : 'ไม่มี',
        'em_name'   => $emergencyName !== '' ? $emergencyName : null,
        'phone'     => $phone,
        'med'       => $medicalNotes !== '' ? $medicalNotes : null,
        'address'   => $address !== '' ? $address : null,
    ]);

    // 9. Auto-enroll into the training session
    $insMem = $pdo->prepare("
        INSERT INTO training_session_members (training_session_id, user_id, participation_status, assigned_at)
        VALUES (:sid, :uid, 'ASSIGNED', clock_timestamp())
        ON CONFLICT (training_session_id, user_id) DO NOTHING
    ");
    $insMem->execute([
        'sid' => (int)$trainingSession['id'],
        'uid' => $newUserId,
    ]);

    AuditService::log('USER_SELF_REGISTER', 'users', $newUserId, null, [
        'personnel_id'        => $personnelId,
        'training_session_id' => (int)$trainingSession['id'],
        'unit_name'           => $unitName,
        'role'                => 'PERSONNEL',
    ], $newUserId);

    $pdo->commit();

    ActivityLogService::record($newUserId, 'REGISTER', [
        'personnel_id' => $personnelId,
        'session_name' => $trainingSession['session_name'],
        'unit_name'    => $unitName,
    ]);

    Response::json([
        'user_id'      => $newUserId,
        'username'     => $username,
        'personnel_id' => $personnelId,
        'role_name'    => 'PERSONNEL',
        'session_id'   => (int)$trainingSession['id'],
        'session_name' => $trainingSession['session_name'],
    ], 201, 'สมัครสมาชิกและเข้าร่วมแผนการฝึกเรียบร้อยแล้ว');
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[REGISTER_ERR] ' . $e->getMessage());
    Response::error('เกิดข้อผิดพลาดในการสมัครสมาชิก: ' . $e->getMessage(), 500);
}
