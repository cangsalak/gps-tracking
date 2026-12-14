<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Services\ProfilePhotoService;

if (Request::getMethod() !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

CsrfMiddleware::handle();
$user = AuthMiddleware::authenticate();

if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
    Response::error('กรุณาเลือกรูปโปรไฟล์', 422);
}

try {
    $fileName = ProfilePhotoService::uploadForUser((int)$user['id'], $_FILES['photo']);
    Response::json([
        'profile_photo_url' => ProfilePhotoService::getPhotoUrl((int)$user['id'], $fileName),
    ], 200, 'บันทึกรูปโปรไฟล์เรียบร้อยแล้ว');
} catch (\InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422);
} catch (\Throwable $e) {
    error_log('[PROFILE_PHOTO_UPLOAD_ERR] ' . $e->getMessage());
    Response::error('ไม่สามารถบันทึกรูปโปรไฟล์ได้ กรุณาลองใหม่', 500);
}
