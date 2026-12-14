<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\AdminService;

try {
    $method = Request::getMethod();

    if ($method === 'GET') {
        $user = AuthMiddleware::requirePermission('USER_VIEW');
        $page = max(1, (int)Request::query('page', 1));
        $limit = min(100, max(1, (int)Request::query('limit', 20)));
        $search = trim(Request::query('search', ''));
        $unitId = Request::query('unit_id') ? (int)Request::query('unit_id') : null;
        $roleId = Request::query('role_id') ? (int)Request::query('role_id') : null;

        $result = AdminService::listUsers($page, $limit, $search, $unitId, $roleId);
        Response::success($result);
    } elseif ($method === 'POST') {
        $user = AuthMiddleware::requirePermission('USER_MANAGE');
        $body = Request::json();
        $action = $body['action'] ?? 'create';

        if ($action === 'create') {
            $newId = AdminService::createUser($body, (int)$user['id']);
            Response::success(['id' => $newId], 'สร้างบัญชีผู้ใช้งานสำเร็จ', 201);
        } elseif ($action === 'update') {
            $id = (int)($body['id'] ?? 0);
            AdminService::updateUser($id, $body, (int)$user['id']);
            Response::success(null, 'แก้ไขข้อมูลผู้ใช้งานสำเร็จ');
        } elseif ($action === 'reset_password') {
            $id = (int)($body['id'] ?? 0);
            $newPass = $body['new_password'] ?? '';
            AdminService::resetPassword($id, $newPass, (int)$user['id']);
            Response::success(null, 'รีเซ็ตรหัสผ่านและเพิกถอนเซสชันสำเร็จ');
        } elseif ($action === 'revoke_sessions') {
            $id = (int)($body['id'] ?? 0);
            $count = AdminService::revokeUserSessions($id, (int)$user['id']);
            Response::success(['revoked' => $count], 'เพิกถอนเซสชันทั้งหมดสำเร็จ');
        } elseif ($action === 'delete') {
            $id = (int)($body['id'] ?? 0);
            AdminService::deleteUser($id, (int)$user['id']);
            Response::success(null, 'ลบข้อมูลกำลังพลสำเร็จ');
        } else {
            Response::error('คำสั่งไม่ถูกต้อง', 400);
        }
    } else {
        Response::error('Method not allowed', 405);
    }
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
