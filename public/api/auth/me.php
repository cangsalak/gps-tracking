<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\ProfilePhotoService;

if (Request::getMethod() !== 'GET') {
    Response::error('Method not allowed. Use GET.', 405);
}

$user = AuthMiddleware::authenticate();
$userId = (int)$user['id'];

$pdo = Database::getConnection();
$stmt = $pdo->prepare("
    SELECT
        u.id,
        u.username,
        u.full_name,
        u.personnel_id,
        u.unit_id,
        un.unit_name,
        un.unit_code,
        r.role_name,
        p.rank,
        p.position,
        p.service_number,
        p.blood_type,
        p.allergies,
        p.emergency_contact_name,
        p.emergency_contact_phone,
        p.medical_notes,
        p.address
    FROM users u
    LEFT JOIN units un ON u.unit_id = un.id
    LEFT JOIN roles r ON u.role_id = r.id
    LEFT JOIN personnel_profiles p ON p.user_id = u.id
    WHERE u.id = :uid
    LIMIT 1
");
$stmt->execute(['uid' => $userId]);
$fullProfile = $stmt->fetch(PDO::FETCH_ASSOC) ?: $user;

$fullProfile['profile_photo_url'] = ProfilePhotoService::getPhotoUrl(
    $userId,
    ProfilePhotoService::getStoredFileName($userId)
);

$units = $pdo->query("SELECT id, unit_code, unit_name FROM units WHERE status = 'ACTIVE' ORDER BY id ASC")
    ->fetchAll(PDO::FETCH_ASSOC);

Response::json([
    'user' => $fullProfile,
    'units' => $units,
    'csrf_token' => Session::getCsrfToken(),
], 200, 'User profile fetched successfully');
