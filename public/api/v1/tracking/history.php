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

$user = AuthMiddleware::authenticate();
$targetUserId = Request::input('user_id') ? (int)Request::input('user_id') : (int)$user['id'];
if ($targetUserId !== (int)$user['id']) {
    AuthMiddleware::requireRoles(['SUPER_ADMIN', 'COMMANDER', 'OFFICER']);
}

$tsid = Request::input('tracking_session_id') ? (int)Request::input('tracking_session_id') : null;
$startDate = Request::input('start_date');
$endDate = Request::input('end_date');
$format = strtolower((string)Request::input('format', 'json'));

$pdo = Database::getConnection();

$sql = '
    SELECT id, user_id, tracking_session_id, sequence_no, latitude, longitude,
           accuracy, altitude, speed, heading, recorded_at, received_at
    FROM locations
    WHERE user_id = :uid
';
$params = ['uid' => $targetUserId];

if ($tsid !== null) {
    $sql .= ' AND tracking_session_id = :tsid';
    $params['tsid'] = $tsid;
}
if (!empty($startDate)) {
    $sql .= ' AND recorded_at >= :start_date';
    $params['start_date'] = $startDate;
}
if (!empty($endDate)) {
    $sql .= ' AND recorded_at <= :end_date';
    $params['end_date'] = $endDate;
}

// Strict Ordering by recorded_at and sequence_no
$sql .= ' ORDER BY recorded_at ASC, sequence_no ASC';

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="route_' . $targetUserId . '_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
        fputcsv($out, ['ID', 'User ID', 'Session ID', 'Seq No', 'Latitude', 'Longitude', 'Accuracy (m)', 'Altitude (m)', 'Speed (m/s)', 'Heading', 'Recorded At', 'Received At']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['id'], $r['user_id'], $r['tracking_session_id'], $r['sequence_no'] ?? 0,
                $r['latitude'], $r['longitude'], $r['accuracy'], $r['altitude'] ?? '',
                $r['speed'] ?? '', $r['heading'] ?? '', $r['recorded_at'], $r['received_at']
            ]);
        }
        fclose($out);
        exit;
    }

    if ($format === 'geojson') {
        header('Content-Type: application/geo+json; charset=UTF-8');
        $features = [];
        $coordinates = [];

        foreach ($rows as $r) {
            $coords = [(float)$r['longitude'], (float)$r['latitude']];
            $coordinates[] = $coords;
            $features[] = [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => $coords,
                ],
                'properties' => [
                    'id' => $r['id'],
                    'sequence_no' => $r['sequence_no'] ?? 0,
                    'recorded_at' => $r['recorded_at'],
                    'accuracy' => $r['accuracy'],
                    'speed' => $r['speed'],
                ]
            ];
        }

        // Add LineString feature
        if (count($coordinates) > 1) {
            array_unshift($features, [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'LineString',
                    'coordinates' => $coordinates,
                ],
                'properties' => [
                    'description' => 'Route Trajectory',
                    'total_points' => count($coordinates),
                ]
            ]);
        }

        echo json_encode([
            'type' => 'FeatureCollection',
            'features' => $features,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    Response::json($rows, 200, 'Route history retrieved');
} catch (\Throwable $e) {
    error_log('[HISTORY_ERR] ' . $e->getMessage());
    Response::error('Failed to retrieve history: ' . $e->getMessage(), 500);
}
