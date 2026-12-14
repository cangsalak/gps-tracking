<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/init.php';

use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\PersonnelService;

$user = AuthMiddleware::requireRoles(['SUPER_ADMIN', 'ADMINISTRATOR', 'TRAINING_COMMANDER', 'AUDITOR'], true);

$routes = [
    'dashboard' => [
        'label' => 'ภาพรวมระบบ (Overview)',
        'icon' => 'bi-speedometer2',
        'title' => 'ภาพรวมระบบ',
        'view' => 'dashboard.php',
    ],
    'personnel' => [
        'label' => 'จัดการกำลังพล (Personnel)',
        'icon' => 'bi-people',
        'title' => 'จัดการกำลังพล',
        'view' => 'personnel.php',
    ],
    'units' => [
        'label' => 'หน่วยและสังกัด (Units)',
        'icon' => 'bi-diagram-3',
        'title' => 'หน่วยและสังกัด',
        'view' => 'units.php',
    ],
    'sessions' => [
        'label' => 'รอบการฝึก (Sessions)',
        'icon' => 'bi-calendar3',
        'title' => 'รอบการฝึก',
        'view' => 'sessions.php',
    ],
    'tactical-areas' => [
        'label' => 'วางแผนการฝึก (Training Planner)',
        'icon' => 'bi-map',
        'title' => 'วางแผนการฝึกทางยุทธวิธี',
        'view' => 'geofences.php',
    ],
    'alerts' => [
        'label' => 'กฎและการแจ้งเตือน (Alerts)',
        'icon' => 'bi-bell',
        'title' => 'กฎและการแจ้งเตือน',
        'view' => 'alerts.php',
    ],
    'rbac' => [
        'label' => 'สิทธิ์และบทบาท (RBAC)',
        'icon' => 'bi-shield-lock',
        'title' => 'สิทธิ์และบทบาท',
        'view' => 'rbac.php',
    ],
    'settings' => [
        'label' => 'ตั้งค่าระบบและบำรุงรักษา',
        'icon' => 'bi-gear',
        'title' => 'ตั้งค่าระบบ',
        'view' => 'settings.php',
    ],
    'activity-log' => [
        'label' => 'บันทึกการกระทำ (Audit)',
        'icon' => 'bi-journal-text',
        'title' => 'บันทึกการกระทำ',
        'view' => 'activity-log.php',
    ],
];

$requestedPage = $_GET['page'] ?? 'dashboard';
if (is_string($requestedPage) && $requestedPage === 'live-map') {
    header('Location: ../dashboard.php');
    exit;
}
if (is_string($requestedPage) && $requestedPage === 'geofences') {
    header('Location: ../geofence.php');
    exit;
}

$pageNotFound = !is_string($requestedPage) || !isset($routes[$requestedPage]);
$page = $pageNotFound ? 'not-found' : $requestedPage;
$route = $pageNotFound
    ? ['label' => 'ไม่พบหน้า', 'title' => 'ไม่พบหน้า', 'view' => 'not-found.php']
    : $routes[$page];

if ($pageNotFound) {
    http_response_code(404);
}

$csrfToken = Session::getCsrfToken();
$units = $page === 'personnel' ? PersonnelService::listUnits() : [];
$trainingSessions = $page === 'personnel' ? \App\Services\TrainingService::listSessions() : [];
$canManageUnits = AuthMiddleware::hasPermission((int)($user['role_id'] ?? 0), 'UNIT_MANAGE');
$pageTitle = $route['title'] . ' | ศูนย์บริหารจัดการระบบติดตามกำลังพล';
$activeNav = 'admin';
$basePrefix = '../';
$extraHead = '<link rel="stylesheet" href="admin.css?v=' . time() . '">';

if ($page === 'tactical-areas') {
    $extraHead .= '
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet.draw/1.0.4/leaflet.draw.css">
    <link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" crossorigin="">';
}

require_once __DIR__ . '/../../src/Views/sb_layout_head.php';
?>

<div class="admin-layout" data-admin-page="<?= htmlspecialchars($page, ENT_QUOTES, 'UTF-8') ?>">
    <main class="admin-content">
        <?php require __DIR__ . '/views/pages/' . $route['view']; ?>
    </main>
</div>

<?php if ($page === 'personnel'): ?>
    <?php require __DIR__ . '/views/partials/personnel-modals.php'; ?>
<?php elseif ($page === 'alerts'): ?>
    <?php require __DIR__ . '/views/partials/alert-modals.php'; ?>
<?php endif; ?>

<?php
$extraScripts = '';
if ($page === 'tactical-areas') {
    $extraScripts .= '
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet.draw/1.0.4/leaflet.draw.js"></script>
    <script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js" crossorigin=""></script>
    <script src="../assets/js/map_3d_helper.js?v=' . time() . '"></script>';
}
$extraScripts .= '<script src="admin.js?v=' . time() . '"></script>';

require_once __DIR__ . '/../../src/Views/sb_layout_foot.php';
?>
