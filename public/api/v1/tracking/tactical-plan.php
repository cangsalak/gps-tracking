<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\AreaService;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

AuthMiddleware::authenticate();
$sessionId = Request::query('session_id') ? (int)Request::query('session_id') : null;

try {
    $areas = AreaService::listAreas('ACTIVE', $sessionId, true);
    Response::success($areas);
} catch (\Throwable $e) {
    error_log('[TACTICAL_PLAN_ERR] ' . $e->getMessage());
    Response::error('ไม่สามารถโหลดแผนการฝึกได้', 500);
}
