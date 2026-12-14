<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\AdminService;

try {
    $user = AuthMiddleware::requirePermission('DASHBOARD_VIEW');
    $summary = AdminService::getDashboardSummary();
    Response::success($summary, 'Dashboard stats retrieved successfully');
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
