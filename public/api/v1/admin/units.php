<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\PersonnelService;

try {
    $method = Request::getMethod();

    if ($method === 'GET') {
        $user = AuthMiddleware::requirePermission('UNIT_VIEW');
        $units = PersonnelService::listUnits();
        Response::success($units);
    } elseif ($method === 'POST') {
        $user = AuthMiddleware::requirePermission('UNIT_MANAGE');
        $body = Request::json();
        $action = $body['action'] ?? 'create';

        if ($action === 'create') {
            $id = PersonnelService::createUnit($body, (int)$user['id']);
            Response::success(['id' => $id], 'เพิ่มหน่วยสำเร็จ', 201);
        } elseif ($action === 'update') {
            $id = (int)($body['id'] ?? 0);
            if (!PersonnelService::updateUnit($id, $body, (int)$user['id'])) {
                Response::error('ไม่พบหน่วยที่ต้องการแก้ไข', 404);
            }
            Response::success(null, 'แก้ไขหน่วยสำเร็จ');
        } elseif ($action === 'delete') {
            $id = (int)($body['id'] ?? 0);
            if (!PersonnelService::deleteUnit($id, (int)$user['id'])) {
                Response::error('ไม่พบหน่วยที่ต้องการลบ', 404);
            }
            Response::success(null, 'ลบหน่วยถาวรสำเร็จ');
        } else {
            Response::error('คำสั่งไม่ถูกต้อง', 400);
        }
    } else {
        Response::error('Method not allowed', 405);
    }
} catch (\InvalidArgumentException $e) {
    Response::error($e->getMessage(), 409);
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
