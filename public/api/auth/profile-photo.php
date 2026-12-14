<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\ProfilePhotoService;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

$viewer = AuthMiddleware::authenticate();
$viewerId = (int)$viewer['id'];
$targetUserId = $viewerId;
$requestedUserId = Request::query('user_id');
if ($requestedUserId !== null && $requestedUserId !== '') {
    $validatedUserId = filter_var($requestedUserId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($validatedUserId === false) {
        Response::error('Invalid user ID.', 422);
    }
    $targetUserId = (int)$validatedUserId;
}

if ($targetUserId !== $viewerId) {
    $roleName = strtoupper((string)($viewer['role_name'] ?? ''));
    $mapRoles = [
        'SUPER_ADMIN', 'ADMINISTRATOR', 'COMMANDER', 'OFFICER',
        'TRAINING_COMMANDER', 'UNIT_COMMANDER', 'MONITORING_OFFICER', 'PERSONNEL',
    ];
    if (!in_array($roleName, $mapRoles, true)) {
        Response::error('You are not allowed to view this profile photo.', 403);
    }

    $unitStmt = Database::getConnection()->prepare('SELECT unit_id FROM users WHERE id = :user_id');
    $unitStmt->execute(['user_id' => $targetUserId]);
    $targetUnitId = $unitStmt->fetchColumn();
    if ($targetUnitId === false) {
        Response::error('Profile photo not found.', 404);
    }
    if ($roleName !== 'SUPER_ADMIN' && (int)$targetUnitId !== (int)($viewer['unit_id'] ?? 0)) {
        Response::error('You are not allowed to view this profile photo.', 403);
    }
}

$requestedFileName = Request::query('photo');
if (!is_string($requestedFileName) || $requestedFileName === '') {
    Response::error('Profile photo not found.', 404);
}

try {
    $photo = ProfilePhotoService::resolvePhotoFile($targetUserId, $requestedFileName);
    if ($photo === null) {
        Response::error('Profile photo not found.', 404);
    }

    header('Content-Type: ' . $photo['mime_type']);
    header('Content-Length: ' . (string)filesize($photo['path']));
    header('Cache-Control: private, max-age=31536000, immutable');
    header('Content-Disposition: inline; filename="profile.' . pathinfo($requestedFileName, PATHINFO_EXTENSION) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($photo['path']);
    exit;
} catch (\Throwable $e) {
    error_log('[PROFILE_PHOTO_READ_ERR] ' . $e->getMessage());
    Response::error('Unable to load profile photo.', 500);
}
