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
        $user = AuthMiddleware::requirePermission('SETTINGS_VIEW');
        $settings = AdminService::getSystemSettings();
        Response::success($settings);
    } elseif ($method === 'POST') {
        $user = AuthMiddleware::requirePermission('SETTINGS_MANAGE');
        $body = Request::json();
        $key = trim($body['key'] ?? '');
        $value = $body['value'] ?? null;

        if (empty($key)) {
            Response::error('ระบุ Key การตั้งค่าไม่ถูกต้อง', 400);
        }

        AdminService::updateSystemSetting($key, $value, (int)$user['id']);
        Response::success(null, "บันทึกการตั้งค่า {$key} เรียบร้อยแล้ว");
    } else {
        Response::error('Method not allowed', 405);
    }
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
