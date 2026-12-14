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
        $user = AuthMiddleware::requirePermission('ROLE_VIEW');
        $roleId = Request::query('role_id') ? (int)Request::query('role_id') : null;

        $roles = AdminService::listRoles();
        $permissions = AdminService::listPermissions();
        $assigned = $roleId ? AdminService::getRolePermissions($roleId) : [];

        Response::success([
            'roles' => $roles,
            'permissions' => $permissions,
            'assigned_permission_ids' => $assigned
        ]);
    } elseif ($method === 'POST') {
        $user = AuthMiddleware::requirePermission('ROLE_MANAGE');
        $body = Request::json();
        $roleId = (int)($body['role_id'] ?? 0);
        $permissionIds = $body['permission_ids'] ?? [];

        AdminService::updateRolePermissions($roleId, $permissionIds, (int)$user['id']);
        Response::success(null, 'ปรับปรุงสิทธิ์ของบทบาทสำเร็จ');
    } else {
        Response::error('Method not allowed', 405);
    }
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
