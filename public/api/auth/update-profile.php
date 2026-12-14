<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\ActivityLogService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$token = Request::getHeader('X-CSRF-Token') ?? Request::input('csrf_token');
if (!Session::validateCsrfToken($token)) {
    Response::error('Invalid or expired CSRF token.', 403);
}

$user = AuthMiddleware::authenticate();
$userId = (int)$user['id'];
$body = Request::json();

$username       = trim((string)($body['username'] ?? ''));
$fullName       = trim((string)($body['full_name'] ?? $user['full_name'] ?? ''));
$rank           = trim((string)($body['rank'] ?? ''));
$unitIdInput    = (int)($body['unit_id'] ?? 0);
$unitName       = trim((string)($body['unit_name'] ?? ''));
$position       = trim((string)($body['position'] ?? ''));
$serviceNumber  = trim((string)($body['service_number'] ?? ''));
$bloodType      = trim((string)($body['blood_type'] ?? ''));
$allergies      = trim((string)($body['allergies'] ?? ''));
$emergencyName  = trim((string)($body['emergency_contact_name'] ?? ''));
$phone          = trim((string)($body['emergency_contact_phone'] ?? $body['phone'] ?? ''));
$medicalNotes   = trim((string)($body['medical_notes'] ?? ''));
$address        = trim((string)($body['address'] ?? ''));

$effectiveUsername = $username !== '' ? $username : (string)($user['username'] ?? '');
if ($username !== '' && !preg_match('/^[a-zA-Z0-9_.-]{3,100}$/', $username)) {
    Response::error('ชื่อผู้ใช้ต้องเป็นตัวอักษรภาษาอังกฤษ ตัวเลข หรือ _ . - ความยาว 3-100 ตัวอักษร', 422);
}
if ($fullName === '' || ($unitIdInput <= 0 && $unitName === '')) {
    Response::error('กรุณาระบุชื่อ-นามสกุล และสังกัด/หน่วย', 422);
}
if (strlen($address) > 2000) {
    Response::error('ที่อยู่ต้องมีความยาวไม่เกิน 500 ตัวอักษร', 422);
}

$pdo = Database::getConnection();

try {
    $pdo->beginTransaction();

    if ($unitIdInput > 0) {
        $unitStmt = $pdo->prepare("SELECT id, unit_code, unit_name FROM units WHERE id = :id LIMIT 1");
        $unitStmt->execute(['id' => $unitIdInput]);
        $unitRow = $unitStmt->fetch(PDO::FETCH_ASSOC);
        if (!$unitRow) {
            $pdo->rollBack();
            Response::error('ไม่พบสังกัด/หน่วยที่เลือกในระบบ', 422);
        }
    } else {
        // Fallback by unit_name for backward compatibility
        $unitStmt = $pdo->prepare("SELECT id, unit_code, unit_name FROM units WHERE LOWER(unit_name) = LOWER(:uname) LIMIT 1");
        $unitStmt->execute(['uname' => $unitName]);
        $unitRow = $unitStmt->fetch(PDO::FETCH_ASSOC);

        if (!$unitRow) {
            $unitCode = 'U-' . strtoupper(substr(md5($unitName), 0, 6));
            $insUnit = $pdo->prepare("
                INSERT INTO units (unit_code, unit_name, created_at)
                VALUES (:ucode, :uname, CURRENT_TIMESTAMP)
            ");
            $insUnit->execute(['ucode' => $unitCode, 'uname' => $unitName]);
            $unitRow = [
                'id' => (int)$pdo->lastInsertId(),
                'unit_code' => $unitCode,
                'unit_name' => $unitName,
            ];
        }
    }

    $unitId = (int)$unitRow['id'];

    if ($username !== '' && strcasecmp($username, (string)($user['username'] ?? '')) !== 0) {
        $dupStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(username) = LOWER(:uname) AND id <> :id LIMIT 1");
        $dupStmt->execute(['uname' => $username, 'id' => $userId]);
        if ($dupStmt->fetch()) {
            $pdo->rollBack();
            Response::error('ชื่อผู้ใช้นี้ถูกใช้งานแล้ว กรุณาใช้ชื่ออื่น', 409);
        }
    }

    $pdo->prepare("UPDATE users SET username = :uname, full_name = :fn, unit_id = :uid, updated_at = clock_timestamp() WHERE id = :id")
        ->execute(['uname' => $effectiveUsername, 'fn' => $fullName, 'uid' => $unitId, 'id' => $userId]);

    $pdo->prepare("
        INSERT INTO personnel_profiles (
            user_id, rank, position, service_number, blood_type, allergies,
            emergency_contact_name, emergency_contact_phone, medical_notes, address
        ) VALUES (
            :uid, :rank, :pos, :svc, :blood, :allergies,
            :em_name, :phone, :med, :address
        )
        ON CONFLICT (user_id) DO UPDATE SET
            rank = COALESCE(NULLIF(excluded.rank, ''), personnel_profiles.rank),
            position = excluded.position,
            service_number = excluded.service_number,
            blood_type = COALESCE(NULLIF(excluded.blood_type, ''), personnel_profiles.blood_type),
            allergies = excluded.allergies,
            emergency_contact_name = excluded.emergency_contact_name,
            emergency_contact_phone = excluded.emergency_contact_phone,
            medical_notes = excluded.medical_notes,
            address = excluded.address
    ")->execute([
        'uid'       => $userId,
        'rank'      => $rank,
        'pos'       => $position,
        'svc'       => $serviceNumber !== '' ? $serviceNumber : null,
        'blood'     => $bloodType !== '' ? $bloodType : 'O',
        'allergies' => $allergies !== '' ? $allergies : 'ไม่มี',
        'em_name'   => $emergencyName !== '' ? $emergencyName : null,
        'phone'     => $phone,
        'med'       => $medicalNotes !== '' ? $medicalNotes : null,
        'address'   => $address !== '' ? $address : null,
    ]);

    // Update session data so UI reflects immediately
    $sessionUser = Session::get('user');
    if (is_array($sessionUser)) {
        $sessionUser['username']  = $effectiveUsername;
        $sessionUser['full_name'] = $fullName;
        $sessionUser['unit_id']   = $unitId;
        $sessionUser['unit_name'] = $unitRow['unit_name'];
        $sessionUser['unit_code'] = $unitRow['unit_code'];
        $sessionUser['address']   = $address;
        Session::set('user', $sessionUser);
    }

    $pdo->commit();

    ActivityLogService::record($userId, 'PROFILE_UPDATE', [
        'username'  => $effectiveUsername,
        'unit_name' => $unitRow['unit_name'],
        'position'  => $position,
        'phone'     => $phone,
    ]);

    Response::json([
        'username'  => $effectiveUsername,
        'full_name' => $fullName,
        'unit_name' => $unitRow['unit_name'],
        'unit_code' => $unitRow['unit_code'],
        'position'  => $position,
        'phone'     => $phone,
        'address'   => $address,
        'rank'      => $rank,
    ], 200, 'บันทึกข้อมูลส่วนตัวและสังกัดเรียบร้อยแล้ว');
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[PROFILE_UPDATE_ERR] ' . $e->getMessage());
    Response::error('ไม่สามารถอัปเดตข้อมูลได้: ' . $e->getMessage(), 500);
}
