<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\PersonnelService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

// Enforce CSRF & Role Check (Only Super Admin and Commander can register personnel)
CsrfMiddleware::handle();
$user = AuthMiddleware::requireRoles(['SUPER_ADMIN', 'COMMANDER']);

$username = trim((string)Request::input('username', ''));
$password = (string)Request::input('password', '');
$personnelId = trim((string)Request::input('personnel_id', ''));
$fullName = trim((string)Request::input('full_name', ''));
$unitId = (int)Request::input('unit_id', 0);
$roleId = (int)Request::input('role_id', 0);
$status = (string)Request::input('status', 'ACTIVE');

if (empty($username) || empty($password) || empty($personnelId) || empty($fullName) || $unitId <= 0 || $roleId <= 0) {
    Response::error('กรุณากรอกข้อมูลให้ครบถ้วนทุกช่อง', 422);
}

try {
    $newId = PersonnelService::createPersonnel([
        'username' => $username,
        'password' => $password,
        'personnel_id' => $personnelId,
        'full_name' => $fullName,
        'unit_id' => $unitId,
        'role_id' => $roleId,
        'status' => $status,
    ], (int)$user['id']);

    Response::json(['id' => $newId], 201, 'สร้างบัญชีกำลังพลสำเร็จ');
} catch (\InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422);
} catch (\Throwable $e) {
    error_log('[PERSONNEL_CREATE_ERR] ' . $e->getMessage());
    Response::error('เกิดข้อผิดพลาดในการสร้างบัญชีกำลังพล', 500);
}
