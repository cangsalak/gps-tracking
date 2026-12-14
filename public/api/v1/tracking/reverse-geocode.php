<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

AuthMiddleware::authenticate();

$lat = filter_var(Request::query('lat'), FILTER_VALIDATE_FLOAT);
$lng = filter_var(Request::query('lng'), FILTER_VALIDATE_FLOAT);
if ($lat === false || $lng === false || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
    Response::error('Invalid lat/lng coordinates.', 422);
}

$gridKey = number_format((float)$lat, 3, '.', '') . ',' . number_format((float)$lng, 3, '.', '');
$pdo = Database::getConnection();

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS geocode_cache (
            grid_key VARCHAR(40) PRIMARY KEY,
            district VARCHAR(120),
            province VARCHAR(120),
            display_label VARCHAR(255) NOT NULL,
            updated_at TEXT NOT NULL
        )
    ");

    $cacheStmt = $pdo->prepare("SELECT district, province, display_label FROM geocode_cache WHERE grid_key = :gk LIMIT 1");
    $cacheStmt->execute(['gk' => $gridKey]);
    $cached = $cacheStmt->fetch(PDO::FETCH_ASSOC);
    if ($cached) {
        Response::success([
            'district' => (string)($cached['district'] ?? ''),
            'province' => (string)($cached['province'] ?? ''),
            'label'    => (string)$cached['display_label'],
            'cached'   => true,
        ]);
    }

    $url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat='
        . rawurlencode((string)$lat) . '&lon=' . rawurlencode((string)$lng) . '&accept-language=th';
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 3.5,
            'header' => "User-Agent: PersonnelGPSTracker/1.0\r\nAccept: application/json\r\n",
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    $json = is_string($raw) ? json_decode($raw, true) : null;
    $addr = is_array($json['address'] ?? null) ? $json['address'] : [];

    $district = trim((string)($addr['county'] ?? $addr['city_district'] ?? $addr['district'] ?? $addr['town'] ?? $addr['municipality'] ?? $addr['suburb'] ?? ''));
    $province = trim((string)($addr['province'] ?? $addr['state'] ?? $addr['city'] ?? ''));
    $parts = array_values(array_filter([$district, $province], static fn($v) => $v !== ''));
    $label = !empty($parts) ? implode(' ', $parts) : 'ไม่ระบุอำเภอ/จังหวัด';

    if (!empty($parts)) {
        $ins = $pdo->prepare("
            INSERT INTO geocode_cache (grid_key, district, province, display_label, updated_at)
            VALUES (:gk, :d, :p, :lbl, :ts)
            ON CONFLICT (grid_key) DO UPDATE SET
                district = EXCLUDED.district,
                province = EXCLUDED.province,
                display_label = EXCLUDED.display_label,
                updated_at = EXCLUDED.updated_at
        ");
        $ins->execute([
            'gk'  => $gridKey,
            'd'   => $district,
            'p'   => $province,
            'lbl' => $label,
            'ts'  => date('c'),
        ]);
    }

    Response::success([
        'district' => $district,
        'province' => $province,
        'label'    => $label,
        'cached'   => false,
    ]);
} catch (\Throwable $e) {
    Response::success([
        'district' => '',
        'province' => '',
        'label'    => 'ไม่สามารถระบุอำเภอ/จังหวัดได้',
        'cached'   => false,
    ]);
}
