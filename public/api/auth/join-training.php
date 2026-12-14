<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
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

$user = AuthMiddleware::authenticate();
$userId = (int)$user['id'];
$body = Request::json();
$secretCode = trim((string)($body['secret_code'] ?? ''));

if ($secretCode === '') {
    Response::error('กรุณาระบุรหัสลับของการฝึก', 422);
}

$session = TrainingService::findBySecretCode($secretCode);
if (!$session) {
    Response::error('รหัสลับไม่ถูกต้อง หรือรอบการฝึกนี้ไม่ได้เปิดใช้งานอยู่', 404);
}

$pdo = Database::getConnection();
try {
    $pdo->prepare("
        INSERT INTO training_session_members (training_session_id, user_id, participation_status, assigned_at)
        VALUES (:sid, :uid, 'ASSIGNED', clock_timestamp())
        ON CONFLICT (training_session_id, user_id) DO NOTHING
    ")->execute([
        'sid' => (int)$session['id'],
        'uid' => $userId,
    ]);

    AuditService::log('USER_JOIN_TRAINING', 'training_session_members', (int)$session['id'], null, [
        'training_session_id' => (int)$session['id'],
        'session_name' => $session['session_name'],
    ], $userId);

    ActivityLogService::record($userId, 'JOIN_TRAINING', [
        'training_session_id' => (int)$session['id'],
        'session_name' => $session['session_name'],
    ]);

    Response::json([
        'session_id'   => (int)$session['id'],
        'session_name' => $session['session_name'],
        'status'       => $session['status'],
    ], 200, 'เข้าร่วมรอบการฝึกเรียบร้อยแล้ว');
} catch (\Throwable $e) {
    error_log('[JOIN_TRAINING_ERR] ' . $e->getMessage());
    Response::error('ไม่สามารถเข้าร่วมรอบการฝึกได้: ' . $e->getMessage(), 500);
}
