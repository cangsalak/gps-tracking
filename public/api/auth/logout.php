<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$token = Request::getHeader('X-CSRF-Token') ?? Request::input('csrf_token');
if (!Session::validateCsrfToken($token)) {
    Response::error('Invalid or expired CSRF token.', 403);
}

try {
    // Mark logout_at in live_locations for this user BEFORE destroying session
    $sessionUser = Session::get('user');
    $userId = $sessionUser ? (int)($sessionUser['id'] ?? 0) : 0;
    if ($userId > 0) {
        $pdo = Database::getConnection();
        $body = Request::json();
        $logoutReason = $body['reason'] ?? 'USER_LOGOUT';

        // Record explicit logout so dashboard shows LOGOUT (red) status
        $stmt = $pdo->prepare("
            UPDATE live_locations
            SET logout_at = clock_timestamp(),
                logout_reason = :reason,
                heartbeat_at = NULL
            WHERE user_id = :uid
        ");
        $stmt->execute([':reason' => $logoutReason, ':uid' => $userId]);

        // Mark tracking session as STOPPED
        $pdo->prepare("
            UPDATE tracking_sessions
            SET tracking_status = 'STOPPED', ended_at = clock_timestamp()
            WHERE user_id = :uid AND tracking_status = 'ACTIVE'
        ")->execute([':uid' => $userId]);
    }

    AuthService::logout();
    Response::json(['logged_out' => true], 200, 'ออกจากระบบสำเร็จ');
} catch (\Throwable $e) {
    error_log('[LOGOUT_ERR] ' . $e->getMessage());
    Response::error('เกิดข้อผิดพลาดในการออกจากระบบ', 500);
}
