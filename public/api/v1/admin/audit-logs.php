<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\AdminService;

try {
    $user = AuthMiddleware::requirePermission('AUDIT_VIEW');
    $page = max(1, (int)Request::query('page', 1));
    $limit = min(100, max(1, (int)Request::query('limit', 30)));
    $search = trim(Request::query('search', ''));
    $action = Request::query('action');

    $result = AdminService::listAuditLogs($page, $limit, $search, $action);
    Response::success($result);
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
