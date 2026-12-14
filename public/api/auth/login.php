<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

// Validate CSRF
$token = Request::getHeader('X-CSRF-Token') ?? Request::input('csrf_token');
if (!Session::validateCsrfToken($token)) {
    Response::error('Invalid or expired CSRF token.', 403);
}

$username = trim((string)Request::input('username', ''));
$password = (string)Request::input('password', '');

if (empty($username) || empty($password)) {
    Response::error('กรุณาระบุชื่อผู้ใช้และรหัสผ่านให้ครบถ้วน', 422);
}

try {
    $user = AuthService::login($username, $password);
    Response::json([
        'user' => $user,
        'csrf_token' => Session::getCsrfToken(),
    ], 200, 'เข้าสู่ระบบสำเร็จ');
} catch (\InvalidArgumentException $e) {
    Response::error($e->getMessage(), 401);
} catch (\DomainException $e) {
    Response::error($e->getMessage(), 403);
} catch (\Throwable $e) {
    error_log('[LOGIN_ERR] ' . $e->getMessage());
    Response::error('เกิดข้อผิดพลาดในการเข้าสู่ระบบ กรุณาลองใหม่อีกครั้ง', 500);
}
