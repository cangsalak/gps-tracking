<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

AuthMiddleware::authenticate();
$body = Request::json();
$points = $body['points'] ?? [];
$profile = in_array($body['profile'] ?? 'driving', ['driving', 'foot', 'walking'], true)
    ? ($body['profile'] === 'walking' ? 'foot' : $body['profile'])
    : 'driving';

if (!is_array($points) || count($points) < 2 || count($points) > 25) {
    Response::error('กรุณาระบุจุดพิกัด 2 ถึง 25 จุด', 422);
}

$coordPairs = [];
$cleanPoints = [];
foreach ($points as $pt) {
    if (!is_array($pt) || count($pt) < 2 || !is_numeric($pt[0]) || !is_numeric($pt[1])) {
        Response::error('รูปแบบพิกัดไม่ถูกต้อง', 422);
    }
    $lat = (float)$pt[0];
    $lng = (float)$pt[1];
    $cleanPoints[] = [$lat, $lng];
    $coordPairs[] = $lng . ',' . $lat;
}

$osrmProfile = $profile === 'foot' ? 'foot' : 'driving';
$url = 'https://router.project-osrm.org/route/v1/' . $osrmProfile . '/'
    . implode(';', $coordPairs)
    . '?overview=full&geometries=geojson&steps=false';

$ctx = stream_context_create([
    'http' => [
        'method' => 'GET',
        'timeout' => 5.0,
        'header' => "User-Agent: PersonnelGPSTracker/1.0\r\nAccept: application/json\r\n",
    ],
]);

$raw = @file_get_contents($url, false, $ctx);
$json = is_string($raw) ? json_decode($raw, true) : null;

if (is_array($json) && ($json['code'] ?? '') === 'Ok' && !empty($json['routes'][0])) {
    $route = $json['routes'][0];
    $legs = [];
    foreach (($route['legs'] ?? []) as $leg) {
        $legs[] = [
            'distance' => (float)($leg['distance'] ?? 0),
            'duration' => (float)($leg['duration'] ?? 0),
            'summary'  => (string)($leg['summary'] ?? ''),
        ];
    }

    Response::success([
        'distance_meters'  => (float)($route['distance'] ?? 0),
        'duration_seconds' => (float)($route['duration'] ?? 0),
        'geometry'         => $route['geometry'] ?? null,
        'legs'             => $legs,
        'fallback'         => false,
    ]);
}

// Straight-line fallback if OSRM unreachable or off-road
$haversine = static function (array $a, array $b): float {
    $R = 6371000.0;
    $dLat = deg2rad($b[0] - $a[0]);
    $dLon = deg2rad($b[1] - $a[1]);
    $lat1 = deg2rad($a[0]);
    $lat2 = deg2rad($b[0]);
    $h = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLon / 2) ** 2;
    return 2 * $R * asin(min(1.0, sqrt($h)));
};

$totalM = 0.0;
$legs = [];
for ($i = 1; $i < count($cleanPoints); $i++) {
    $d = $haversine($cleanPoints[$i - 1], $cleanPoints[$i]);
    $totalM += $d;
    $legs[] = ['distance' => $d, 'duration' => $d / 11.11, 'summary' => 'เส้นตรง (ไม่มีข้อมูลถนน)'];
}

Response::success([
    'distance_meters'  => $totalM,
    'duration_seconds' => $totalM / 11.11,
    'geometry'         => [
        'type' => 'LineString',
        'coordinates' => array_map(static fn($p) => [$p[1], $p[0]], $cleanPoints),
    ],
    'legs'     => $legs,
    'fallback' => true,
]);
