<?php
/**
 * Shared Bootstrap 5 / SB Admin Layout Header
 *
 * Expected variables before including:
 *   $pageTitle (string)
 *   $activeNav (string): 'dashboard' | 'history' | 'geofence' | 'admin' | 'tracker'
 *   $user      (array):  authenticated user array
 *   $csrfToken (string)
 *   $extraHead (string, optional): extra <link> or <style> tags
 *   $fullHeightLayout (bool, optional): true for full-viewport map pages (dashboard/history/geofence)
 */
$pageTitle        = $pageTitle ?? 'Personnel Live GPS Tracking System';
$activeNav        = $activeNav ?? 'dashboard';
$extraHead        = $extraHead ?? '';
$fullHeightLayout = $fullHeightLayout ?? false;
$roleName         = strtoupper((string)($user['role_name'] ?? ''));
$isAdminRole      = in_array($roleName, ['SUPER_ADMIN', 'ADMINISTRATOR', 'COMMANDER', 'TRAINING_COMMANDER', 'AUDITOR'], true);
$isPersonnelRole  = in_array($roleName, ['PERSONNEL', 'TRAINEE'], true);
$basePrefix       = $basePrefix ?? '';

// Read default_map_provider from system_settings so all map pages respect Admin Settings
$defaultMapProvider = 'google_terrain';
try {
    $pdoCfg = \App\Core\Database::getConnection();
    $cfgVal = $pdoCfg->query("SELECT value FROM system_settings WHERE key = 'default_map_provider'")->fetchColumn();
    if ($cfgVal) {
        $decoded = json_decode((string)$cfgVal, true);
        if (is_string($decoded) && $decoded !== '') {
            $defaultMapProvider = $decoded;
        }
    }
} catch (\Throwable $e) { /* fallback to google_terrain */ }
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="theme-color" content="#343a40">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>

    <!-- SB Admin v7.0.7 includes its Bootstrap 5.2.3 stylesheet -->
    <link rel="stylesheet" href="<?= $basePrefix ?>assets/vendor/sb-admin/styles.css">
    <link rel="stylesheet" href="<?= $basePrefix ?>assets/vendor/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= $basePrefix ?>assets/css/gps-sb-admin.css?v=<?= time() ?>">
    <script>
        window.GPS_DEFAULT_MAP_PROVIDER = <?= json_encode($defaultMapProvider) ?>;
        window.GPS_USER_ROLE = <?= json_encode($roleName) ?>;
        window.GPS_APP_BASE = new URL(<?= json_encode($basePrefix !== '' ? $basePrefix : './') ?>, window.location.href).href;
        window.gpsUrl = function (path) {
            return new URL(String(path || '').replace(/^\/+/, ''), window.GPS_APP_BASE).href;
        };
    </script>
    <?= $extraHead ?>
</head>
<body class="sb-nav-fixed">

<!-- Top Navigation Bar (SB Admin Topnav) -->
<nav class="sb-topnav navbar navbar-expand navbar-dark bg-dark">
    <button class="btn btn-ghost btn-sm me-2" id="sidebarToggle" type="button" title="สลับแถบเมนู" aria-controls="layoutSidenav_nav" aria-expanded="true">
        <i class="bi bi-list fs-5"></i>
    </button>

    <a class="navbar-brand" href="<?= $basePrefix ?>dashboard.php">
        <i class="bi bi-radar text-info"></i>
        <span class="d-none d-sm-inline">ระบบติดตามกำลังพล GPS</span>
        <span class="d-inline d-sm-none">GPS Tracker</span>
    </a>

    <!-- Global Personnel Search on Navbar -->
    <?php if ($roleName !== 'PERSONNEL'): ?>
    <div class="position-relative d-none d-md-block ms-3" style="width: 280px;" id="globalNavSearchWrap">
        <div class="input-group input-group-sm">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" id="globalNavSearchInput" class="form-control" placeholder="ค้นหาบุคคล (ชื่อ / รหัส / หน่วย)..." autocomplete="off">
        </div>
        <div id="globalNavSearchResults" class="list-group position-absolute w-100 mt-1 shadow-lg d-none" style="z-index: 1060; max-height: 320px; overflow-y: auto;"></div>
    </div>
    <?php endif; ?>

    <div class="ms-auto d-flex align-items-center gap-2">
        <!-- Global SOS / Incident Alert Button -->
        <button type="button" id="globalSosNavbarBtn" class="btn btn-sm fw-bold d-none align-items-center gap-1" style="border-radius:999px; padding:4px 12px;" title="ดูรายการผู้แจ้งเตือนเหตุการณ์">
            <span id="globalSosNavbarIcon">🚨</span>
            <span id="globalSosNavbarLabel" class="d-none d-sm-inline">แจ้งเตือน</span>
            <span id="globalSosNavbarCount" class="badge bg-dark bg-opacity-50 text-white">0</span>
        </button>

        <!-- User Dropdown -->
        <div class="dropdown">
            <button class="btn btn-ghost btn-sm dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="nav-profile-avatar" aria-hidden="true">
                    <img data-profile-photo-avatar alt="" hidden>
                    <i class="bi bi-person-circle text-info" data-profile-photo-fallback></i>
                </span>
                <?php $navDisplayName = trim((string)($user['rank'] ?? '') . ' ' . (string)($user['full_name'] ?? 'User')); ?>
                <span class="d-none d-md-inline"><?= htmlspecialchars($navDisplayName, ENT_QUOTES, 'UTF-8') ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow">
                <li>
                    <div class="dropdown-header">
                        <div class="fw-bold text-dark"><?= htmlspecialchars($navDisplayName, ENT_QUOTES, 'UTF-8') ?></div>
                        <small class="text-muted"><?= htmlspecialchars(($user['personnel_id'] ?? '') . ' • ' . ($user['role_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                    </div>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <button class="dropdown-item" id="btnOpenProfilePhoto" type="button">
                        <i class="bi bi-person-vcard me-2"></i>ข้อมูลส่วนตัว / รูปโปรไฟล์
                    </button>
                </li>
                <?php if ($isPersonnelRole): ?>
                <li><a class="dropdown-item" href="<?= $basePrefix ?>tracker.php"><i class="bi bi-phone me-2"></i>หน้าส่งพิกัด (PWA)</a></li>
                <?php endif; ?>
                <?php if ($isAdminRole): ?>
                <li><a class="dropdown-item" href="<?= $basePrefix ?>admin/index.php"><i class="bi bi-sliders me-2"></i>Admin Center</a></li>
                <?php endif; ?>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <button class="dropdown-item text-danger" id="btnGlobalLogout" type="button">
                        <i class="bi bi-box-arrow-right me-2"></i>ออกจากระบบ
                    </button>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div id="layoutSidenav">
    <!-- Left Sidebar Navigation (SB Admin Sidenav) -->
    <div id="layoutSidenav_nav">
        <nav class="sb-sidenav sb-sidenav-dark" aria-label="เมนูหลัก">
            <div class="sb-sidenav-menu">
                <div class="sidenav-brand">
                    <div class="rounded-3 bg-primary bg-opacity-25 p-2 text-primary">
                        <i class="bi bi-shield-check fs-4"></i>
                    </div>
                    <div>
                        <div class="brand-title">ศูนย์ควบคุม GPS</div>
                        <div class="brand-sub">Hybrid Offline-First</div>
                    </div>
                </div>
                <div class="nav">
                    <div class="sb-sidenav-menu-heading">การติดตามภาคสนาม</div>
                    <a class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="<?= $basePrefix ?>dashboard.php" <?= $activeNav === 'dashboard' ? 'aria-current="page"' : '' ?>>
                        <span class="sb-nav-link-icon"><i class="bi bi-map"></i></span>แผนที่สด (Live Map)
                    </a>
                    <a class="nav-link <?= $activeNav === 'history' ? 'active' : '' ?>" href="<?= $basePrefix ?>history.php" <?= $activeNav === 'history' ? 'aria-current="page"' : '' ?>>
                        <span class="sb-nav-link-icon"><i class="bi bi-signpost-split"></i></span>เส้นทางย้อนหลัง
                    </a>
                    <?php if (!$isPersonnelRole): ?>
                    <a class="nav-link <?= $activeNav === 'geofence' ? 'active' : '' ?>" href="<?= $basePrefix ?>geofence.php" <?= $activeNav === 'geofence' ? 'aria-current="page"' : '' ?>>
                        <span class="sb-nav-link-icon"><i class="bi bi-rulers"></i></span>วัดระยะ / หาพื้นที่
                    </a>
                    <?php endif; ?>
                    <a class="nav-link <?= $activeNav === 'tracker' ? 'active' : '' ?>" href="<?= $basePrefix ?>tracker.php" <?= $activeNav === 'tracker' ? 'aria-current="page"' : '' ?>>
                        <span class="sb-nav-link-icon"><i class="bi bi-broadcast"></i></span>อุปกรณ์ส่งพิกัด (PWA)
                    </a>
                    <?php if ($isPersonnelRole): ?>
                    <a class="nav-link <?= $activeNav === 'profile' ? 'active' : '' ?>" href="<?= $basePrefix ?>profile.php" <?= $activeNav === 'profile' ? 'aria-current="page"' : '' ?>>
                        <span class="sb-nav-link-icon"><i class="bi bi-person-vcard"></i></span>ข้อมูลส่วนตัว
                    </a>
                    <?php endif; ?>

                    <?php if ($isAdminRole): ?>
                    <div class="sb-sidenav-menu-heading">ผู้ดูแลระบบ (Admin)</div>
                    <a class="nav-link <?= $activeNav === 'admin' ? 'active' : '' ?>" href="<?= $basePrefix ?>admin/index.php" <?= $activeNav === 'admin' ? 'aria-current="page"' : '' ?>>
                        <span class="sb-nav-link-icon"><i class="bi bi-speedometer2"></i></span>Admin Management Center
                    </a>
                    <?php if ($activeNav === 'admin' && isset($routes) && is_array($routes)): ?>
                    <div class="sb-sidenav-menu-nested nav" aria-label="หน้าศูนย์บริหารจัดการ">
                        <?php foreach ($routes as $routeKey => $routeItem): ?>
                        <a
                            class="nav-link <?= ($page ?? '') === $routeKey ? 'active' : '' ?>"
                            href="<?= $basePrefix ?>admin/index.php?page=<?= rawurlencode((string)$routeKey) ?>"
                            <?= ($page ?? '') === $routeKey ? 'aria-current="page"' : '' ?>
                        >
                            <span class="sb-nav-link-icon"><i class="bi <?= htmlspecialchars($routeItem['icon'], ENT_QUOTES, 'UTF-8') ?>"></i></span>
                            <?= htmlspecialchars($routeItem['label'], ENT_QUOTES, 'UTF-8') ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="sb-sidenav-footer small">
                <div class="small">ผู้ใช้งาน: <?= htmlspecialchars($user['personnel_id'] ?? '-', ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-truncate"><?= htmlspecialchars($user['unit_name'] ?? '-', ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </nav>
    </div>

    <!-- Main Content Wrapper -->
    <div id="layoutSidenav_content">
        <input type="hidden" id="csrfToken" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
