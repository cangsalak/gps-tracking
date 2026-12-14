<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

AuthMiddleware::authenticate();
$q = trim((string)Request::query('q', ''));
if (mb_strlen($q) < 2) {
    Response::success([]);
}

$url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&countrycodes=th&accept-language=th&limit=6&q='
    . rawurlencode($q);

$ctx = stream_context_create([
    'http' => [
        'method' => 'GET',
        'timeout' => 4.0,
        'header' => "User-Agent: PersonnelGPSTracker/1.0\r\nAccept: application/json\r\n",
    ],
]);

$raw = @file_get_contents($url, false, $ctx);
$items = is_string($raw) ? json_decode($raw, true) : [];
if (!is_array($items)) {
    Response::success([]);
}

$results = [];
foreach ($items as $item) {
    if (!isset($item['lat'], $item['lon'])) {
        continue;
    }
    $results[] = [
        'name' => (string)($item['display_name'] ?? ''),
        'lat'  => (float)$item['lat'],
        'lng'  => (float)$item['lon'],
        'type' => (string)($item['type'] ?? ''),
    ];
}

Response::success($results);
