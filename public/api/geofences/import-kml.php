<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\AreaService;
use App\Services\GeofenceService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$token = Request::getHeader('X-CSRF-Token') ?? ($_POST['csrf_token'] ?? null);
if (!Session::validateCsrfToken($token)) {
    Response::error('Invalid or expired CSRF token.', 403);
}

$user = AuthMiddleware::authenticate();
$roleName = strtoupper((string)($user['role_name'] ?? ''));
if (!in_array($roleName, ['SUPER_ADMIN', 'ADMINISTRATOR', 'TRAINING_COMMANDER'], true)
    && !AuthMiddleware::hasPermission((int)($user['role_id'] ?? 0), 'AREA_MANAGE')
    && !AuthMiddleware::hasPermission((int)($user['role_id'] ?? 0), 'SESSION_MANAGE')) {
    Response::error('Forbidden. Insufficient permissions.', 403);
}

$sessionId = (int)($_POST['training_session_id'] ?? 0);
if ($sessionId <= 0) {
    Response::error('กรุณาเลือกรอบการฝึก (training_session_id)', 422);
}
if (!isset($_FILES['file'])) {
    Response::error('กรุณาแนบไฟล์ .kml หรือ .kmz', 422);
}

$nameOverride = trim((string)($_POST['name'] ?? ''));
$defaultRadius = max(50.0, min(50000.0, (float)($_POST['radius'] ?? 500)));

try {
    $kmlXml = AreaService::extractKmlFromUpload($_FILES['file']);
    $features = AreaService::parseKmlFeatures($kmlXml);
    $total = count($features);
    $ids = [];

    foreach ($features as $idx => $feat) {
        $geom = $feat['geometry'];
        $gType = $geom['type'] ?? '';
        $fenceName = $nameOverride !== ''
            ? ($nameOverride . ($total > 1 ? ' #' . ($idx + 1) : ''))
            : $feat['name'];

        if ($gType === 'Polygon' && !empty($geom['coordinates'][0])) {
            $ring = array_map(static fn($pt) => [(float)$pt[1], (float)$pt[0]], $geom['coordinates'][0]);
            if (count($ring) >= 4 && $ring[0] === $ring[count($ring) - 1]) {
                array_pop($ring);
            }
            if (count($ring) < 3) {
                continue;
            }
            $ids[] = GeofenceService::createGeofence([
                'training_session_id' => $sessionId,
                'name' => $fenceName,
                'geometry_type' => 'POLYGON',
                'geometry_data' => $ring,
                'radius' => null,
            ], (int)$user['id']);
        } elseif ($gType === 'Point' && count($geom['coordinates'] ?? []) >= 2) {
            $ids[] = GeofenceService::createGeofence([
                'training_session_id' => $sessionId,
                'name' => $fenceName,
                'geometry_type' => 'CIRCLE',
                'geometry_data' => [(float)$geom['coordinates'][1], (float)$geom['coordinates'][0]],
                'radius' => $defaultRadius,
            ], (int)$user['id']);
        } elseif ($gType === 'LineString' && count($geom['coordinates'] ?? []) >= 3) {
            $ring = array_map(static fn($pt) => [(float)$pt[1], (float)$pt[0]], $geom['coordinates']);
            $ids[] = GeofenceService::createGeofence([
                'training_session_id' => $sessionId,
                'name' => $fenceName,
                'geometry_type' => 'POLYGON',
                'geometry_data' => $ring,
                'radius' => null,
            ], (int)$user['id']);
        }
    }

    if (empty($ids)) {
        Response::error('ไม่พบขอบเขตพื้นที่ที่สามารถนำเข้าได้ในไฟล์นี้', 422);
    }

    Response::json(['imported' => count($ids), 'ids' => $ids], 201, 'นำเข้าไฟล์ KML/KMZ สำเร็จ ' . count($ids) . ' เขตพื้นที่');
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
