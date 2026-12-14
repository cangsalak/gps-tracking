<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\IngestionService;
use App\Services\TrackingService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

// Ensure caller is authenticated
$user = AuthMiddleware::authenticate();
$userId = (int)$user['id'];

// Get client inputs
$batchIdempotencyKey = (string)Request::input('batch_idempotency_key', '');
$records = Request::input('records', []);
$syncSource = (string)Request::input('sync_source', 'INTERNET');

if (empty($batchIdempotencyKey) || !is_array($records)) {
    Response::error('Invalid sync payload: missing batch_idempotency_key or records array.', 422);
}
foreach ($records as $record) {
    if (!is_array($record)) {
        Response::error('Each sync record must be an object.', 422);
    }
}

// Get or verify active tracking session
$activeTracking = TrackingService::getActiveTrackingSession($userId);
if (!$activeTracking) {
    Response::error('No active tracking session found for this user. Please start tracking first.', 400);
}

$trackingSessionId = (int)$activeTracking['id'];
$clientIp = Request::getClientIp();

try {
    $result = IngestionService::processSyncBatch(
        $userId,
        $trackingSessionId,
        $batchIdempotencyKey,
        $records,
        $syncSource,
        $clientIp
    );

    Response::json($result, 200, 'Batch processed successfully');
} catch (\Throwable $e) {
    error_log('[SYNC_ERR] Batch processing failed: ' . $e->getMessage());
    Response::error('Internal server error during sync processing: ' . $e->getMessage(), 500);
}
