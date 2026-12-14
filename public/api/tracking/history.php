<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\TrackingService;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

$user = AuthMiddleware::authenticate();

// Check if requester is inspecting someone else (Officers only)
$targetUserId = Request::input('user_id') ? (int)Request::input('user_id') : (int)$user['id'];
if ($targetUserId !== (int)$user['id']) {
    AuthMiddleware::requireRoles(['SUPER_ADMIN', 'COMMANDER', 'OFFICER']);
}

$tsid = Request::input('tracking_session_id') ? (int)Request::input('tracking_session_id') : null;
$startDate = Request::input('start_date') ? (string)Request::input('start_date') : null;
$endDate = Request::input('end_date') ? (string)Request::input('end_date') : null;

// Support CSV Export
$format = Request::input('format', 'json');

try {
    $history = TrackingService::getRouteHistory($targetUserId, $tsid, $startDate, $endDate);

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="route_history_' . $targetUserId . '_' . date('Ymd_His') . '.csv"');
        $output = fopen('php://output', 'w');
        // Add UTF-8 BOM for Excel compatibility
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($output, ['ID', 'User ID', 'Session ID', 'Latitude', 'Longitude', 'Accuracy (m)', 'Altitude (m)', 'Speed (m/s)', 'Heading', 'Recorded At (UTC)']);
        foreach ($history as $row) {
            fputcsv($output, [
                $row['id'],
                $row['user_id'],
                $row['tracking_session_id'],
                $row['latitude'],
                $row['longitude'],
                $row['accuracy'],
                $row['altitude'] ?? '',
                $row['speed'] ?? '',
                $row['heading'] ?? '',
                $row['recorded_at'],
            ]);
        }
        fclose($output);
        exit;
    }

    Response::json($history, 200, 'Route history retrieved successfully');
} catch (\Throwable $e) {
    error_log('[HISTORY_ERR] ' . $e->getMessage());
    Response::error('Failed to retrieve route history.', 500);
}
