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

AuthMiddleware::authenticate();

Response::json([
    'units' => PersonnelService::listUnits(),
    'roles' => PersonnelService::listRoles(),
], 200, 'Metadata retrieved successfully');
