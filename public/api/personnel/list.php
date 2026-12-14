<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\PersonnelService;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

// Only Officer, Commander, and Super Admin can view personnel directory
AuthMiddleware::requireRoles(['SUPER_ADMIN', 'COMMANDER', 'OFFICER']);

$unitId = Request::input('unit_id') ? (int)Request::input('unit_id') : null;
$roleId = Request::input('role_id') ? (int)Request::input('role_id') : null;
$search = Request::input('search') ? (string)Request::input('search') : null;

try {
    $list = PersonnelService::listPersonnel($unitId, $roleId, $search);
    Response::json($list, 200, 'Personnel list retrieved successfully');
} catch (\Throwable $e) {
    error_log('[PERSONNEL_LIST_ERR] ' . $e->getMessage());
    Response::error('Failed to retrieve personnel list.', 500);
}
