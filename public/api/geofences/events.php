<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\GeofenceService;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

AuthMiddleware::requireRoles(['SUPER_ADMIN', 'COMMANDER', 'OFFICER']);

$limit = min(100, max(1, (int)Request::input('limit', 50)));

try {
    $events = array_map(static function (array $event): array {
        $occurredAt = new \DateTimeImmutable(
            (string)$event['occurred_at'],
            new \DateTimeZone('UTC')
        );

        return [
            'id' => (int)$event['id'],
            'geofence_id' => (int)$event['geofence_id'],
            'geofence_name' => (string)$event['geofence_name'],
            'user_id' => (int)$event['user_id'],
            'tracking_session_id' => (int)$event['tracking_session_id'],
            'full_name' => (string)$event['full_name'],
            'personnel_id' => (string)$event['personnel_id'],
            'unit_name' => (string)$event['unit_name'],
            'event_type' => (string)$event['event_type'],
            'latitude' => (float)$event['latitude'],
            'longitude' => (float)$event['longitude'],
            'occurred_at' => $occurredAt->format(DATE_ATOM),
        ];
    }, GeofenceService::getRecentEvents($limit));

    Response::json($events, 200, 'Geofence events retrieved successfully');
} catch (\Throwable $e) {
    error_log('[GEOFENCE_EVENTS_ERR] ' . $e->getMessage());
    Response::error('Failed to retrieve geofence events.', 500);
}
