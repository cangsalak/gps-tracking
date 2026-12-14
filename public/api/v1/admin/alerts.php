<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\AlertService;

try {
    $method = Request::getMethod();

    if ($method === 'GET') {
        $user = AuthMiddleware::requirePermission('ALERT_VIEW');
        $type = Request::query('type', 'events');

        if ($type === 'rules') {
            $sid = Request::query('session_id') ? (int)Request::query('session_id') : null;
            $rules = AlertService::listRules($sid);
            Response::success($rules);
        } else {
            $page = max(1, (int)Request::query('page', 1));
            $limit = min(100, max(1, (int)Request::query('limit', 25)));
            $status = Request::query('status');
            $severity = Request::query('severity');
            $sid = Request::query('session_id') ? (int)Request::query('session_id') : null;

            $events = AlertService::listEvents($page, $limit, $status, $severity, $sid);
            Response::success($events);
        }
    } elseif ($method === 'POST') {
        $body = Request::json();
        $action = $body['action'] ?? '';

        if ($action === 'create_rule') {
            $user = AuthMiddleware::requirePermission('ALERT_RULE_MANAGE');
            $id = AlertService::createRule($body, (int)$user['id']);
            Response::success(['id' => $id], 'สร้างกฎการแจ้งเตือนสำเร็จ', 201);
        } elseif ($action === 'update_rule') {
            $user = AuthMiddleware::requirePermission('ALERT_RULE_MANAGE');
            $id = (int)($body['id'] ?? 0);
            AlertService::updateRule($id, $body, (int)$user['id']);
            Response::success(null, 'แก้ไขกฎการแจ้งเตือนสำเร็จ');
        } elseif ($action === 'delete_rule') {
            $user = AuthMiddleware::requirePermission('ALERT_RULE_MANAGE');
            $id = (int)($body['id'] ?? 0);
            AlertService::deleteRule($id, (int)$user['id']);
            Response::success(null, 'ลบกฎการแจ้งเตือนสำเร็จ');
        } elseif ($action === 'acknowledge') {
            $user = AuthMiddleware::requirePermission('ALERT_ACKNOWLEDGE');
            $id = (int)($body['id'] ?? 0);
            $notes = trim($body['notes'] ?? 'รับทราบเหตุการณ์');
            AlertService::acknowledgeEvent($id, $notes, (int)$user['id']);
            Response::success(null, 'ลงนามรับทราบเหตุแจ้งเตือนสำเร็จ');
        } elseif ($action === 'resolve') {
            $user = AuthMiddleware::requirePermission('ALERT_ACKNOWLEDGE');
            $id = (int)($body['id'] ?? 0);
            $notes = trim($body['notes'] ?? 'แก้ไขและคลี่คลายเหตุการณ์เรียบร้อย');
            AlertService::resolveEvent($id, $notes, (int)$user['id']);
            Response::success(null, 'ปิดการแจ้งเตือนสำเร็จ');
        } else {
            Response::error('คำสั่งไม่ถูกต้อง', 400);
        }
    } else {
        Response::error('Method not allowed', 405);
    }
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
