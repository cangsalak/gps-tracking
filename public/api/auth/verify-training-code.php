<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\TrainingService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$body = Request::json();
$secretCode = trim((string)($body['secret_code'] ?? ''));

if ($secretCode === '') {
    Response::error('กรุณาระบุรหัสลับของการฝึก', 422);
}

$clientIp = Request::getClientIp();
$pdo = Database::getConnection();

try {
    $isPgsql = Database::isPostgreSQL();
    // Brute-force protection: max 10 failed attempts per IP in 5 minutes
    if ($isPgsql) {
        $rateStmt = $pdo->prepare("
            SELECT COUNT(*) FROM login_attempts
            WHERE ip_address = :ip::inet
              AND username = '__SECRET_CODE__'
              AND success = false
              AND attempted_at > (clock_timestamp() - interval '5 minutes')
        ");
    } else {
        $rateStmt = $pdo->prepare("
            SELECT COUNT(*) FROM login_attempts
            WHERE ip_address = :ip
              AND username = '__SECRET_CODE__'
              AND success = 0
              AND attempted_at > datetime('now', '-5 minutes')
        ");
    }
    $rateStmt->execute(['ip' => $clientIp]);
    if ((int)$rateStmt->fetchColumn() >= 10) {
        Response::error('คุณตรวจสอบรหัสลับผิดเกินกำหนด กรุณารอ 5 นาทีแล้วลองใหม่', 429);
    }

    $session = TrainingService::findBySecretCode($secretCode);
    if (!$session) {
        if ($isPgsql) {
            $pdo->prepare("
                INSERT INTO login_attempts (username, ip_address, success, attempted_at)
                VALUES ('__SECRET_CODE__', :ip::inet, false, clock_timestamp())
            ")->execute(['ip' => $clientIp]);
        } else {
            $pdo->prepare("
                INSERT INTO login_attempts (username, ip_address, success, attempted_at)
                VALUES ('__SECRET_CODE__', :ip, 0, CURRENT_TIMESTAMP)
            ")->execute(['ip' => $clientIp]);
        }
        Response::error('รหัสลับไม่ถูกต้อง หรือรอบการฝึกนี้ไม่ได้เปิดใช้งานอยู่', 404);
    }

    Response::json([
        'session_id'   => (int)$session['id'],
        'session_name' => $session['session_name'],
        'prefix_code'  => $session['prefix_code'] ?? '',
    ], 200, 'ตรวจสอบรหัสลับสำเร็จ');
} catch (\Throwable $e) {
    error_log('[VERIFY_CODE_ERR] ' . $e->getMessage());
    Response::error('เกิดข้อผิดพลาดในการตรวจสอบรหัสลับ', 500);
}
