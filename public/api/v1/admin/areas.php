<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\AreaService;

try {
    $method = Request::getMethod();

    if ($method === 'GET') {
        $user = AuthMiddleware::requirePermission('AREA_VIEW');
        if (Request::query('format') === 'geojson') {
            $geojson = AreaService::exportGeoJson();
            header('Content-Type: application/geo+json; charset=UTF-8');
            header('Content-Disposition: attachment; filename="tactical_areas_' . date('Ymd_His') . '.geojson"');
            echo json_encode($geojson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            exit;
        }
        $status = Request::query('status');
        $sessionId = Request::query('session_id') ? (int)Request::query('session_id') : null;
        $areas = AreaService::listAreas($status, $sessionId);
        Response::success($areas);
    } elseif ($method === 'POST') {
        $user = AuthMiddleware::requirePermission('AREA_MANAGE');
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        if (stripos($contentType, 'multipart/form-data') !== false || isset($_FILES['file'])) {
            $action = $_POST['action'] ?? 'import_kml';
            if ($action !== 'import_kml' || !isset($_FILES['file'])) {
                Response::error('กรุณาแนบไฟล์ .kml หรือ .kmz', 422);
            }
            $kmlXml = AreaService::extractKmlFromUpload($_FILES['file']);
            $features = AreaService::parseKmlFeatures($kmlXml);

            $baseName = trim((string)($_POST['area_name'] ?? ''));
            $baseCode = trim((string)($_POST['area_code'] ?? ''));
            $areaType = trim((string)($_POST['area_type'] ?? 'TRAINING_GROUND'));
            $minEl = ($_POST['min_elevation'] ?? '') !== '' ? (float)$_POST['min_elevation'] : null;
            $maxEl = ($_POST['max_elevation'] ?? '') !== '' ? (float)$_POST['max_elevation'] : null;
            $descOverride = trim((string)($_POST['description'] ?? ''));
            $sessionId = !empty($_POST['training_session_id']) ? (int)$_POST['training_session_id'] : null;

            $ids = [];
            $total = count($features);
            foreach ($features as $idx => $feat) {
                $suffix = $total > 1 ? '-' . ($idx + 1) : '';
                $name = $baseName !== '' ? ($baseName . ($total > 1 ? ' #' . ($idx + 1) : '')) : $feat['name'];
                $code = ($baseCode !== '' ? $baseCode : 'KML-' . date('His') . '-' . random_int(100, 999)) . $suffix;
                $id = AreaService::createArea([
                    'training_session_id' => $sessionId,
                    'area_name' => $name,
                    'area_code' => $code,
                    'area_type' => $areaType,
                    'min_elevation' => $minEl ?? $feat['min_elevation'],
                    'max_elevation' => $maxEl ?? $feat['max_elevation'],
                    'description' => $descOverride !== '' ? $descOverride : $feat['description'],
                    'geojson' => $feat['geometry'],
                ], (int)$user['id']);
                $ids[] = $id;
            }
            Response::success(['imported' => count($ids), 'ids' => $ids], 'นำเข้าไฟล์ KML/KMZ สำเร็จ ' . count($ids) . ' พื้นที่', 201);
        }

        $body = Request::json();
        $action = $body['action'] ?? 'create';

        if ($action === 'create') {
            $id = AreaService::createArea($body, (int)$user['id']);
            Response::success(['id' => $id], 'สร้างพื้นที่ฝึกทางยุทธวิธีสำเร็จ', 201);
        } elseif ($action === 'delete') {
            $id = (int)($body['id'] ?? 0);
            AreaService::deleteArea($id, (int)$user['id']);
            Response::success(null, 'ลบพื้นที่ฝึกสำเร็จ');
        } else {
            Response::error('คำสั่งไม่ถูกต้อง', 400);
        }
    } else {
        Response::error('Method not allowed', 405);
    }
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
