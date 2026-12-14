<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/init.php';

use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\PersonnelService;
use App\Services\TrainingService;

// Ensure only officers/commanders/admin can access
$user = AuthMiddleware::requireRoles([
    'SUPER_ADMIN', 'ADMINISTRATOR', 'COMMANDER', 'OFFICER',
    'TRAINING_COMMANDER', 'UNIT_COMMANDER', 'MONITORING_OFFICER', 'PERSONNEL'
]);
$csrfToken = Session::getCsrfToken();

$roleName = strtoupper((string)($user['role_name'] ?? ''));
$isSuperAdmin = $roleName === 'SUPER_ADMIN';
$isLimitedView = !$isSuperAdmin && $roleName !== 'UNIT_COMMANDER';
$viewerUnitId = (int)($user['unit_id'] ?? 0);
$units = PersonnelService::listUnits($isSuperAdmin ? null : $viewerUnitId);
$sessions = TrainingService::listSessions(null, $isSuperAdmin ? null : $viewerUnitId);

$pageTitle = 'Live GPS Tracking Dashboard - ศูนย์ควบคุมการติดตามกำลังพล';
$activeNav = 'dashboard';
$fullHeightLayout = true;
$dashboardViewer = [
    'user_id' => (int)$user['id'],
    'full_name' => (string)($user['full_name'] ?? ''),
    'personnel_id' => (string)($user['personnel_id'] ?? ''),
    'unit_id' => (int)($user['unit_id'] ?? 0),
    'unit_name' => (string)($user['unit_name'] ?? ''),
    'unit_code' => (string)($user['unit_code'] ?? ''),
    'role_name' => $roleName,
];
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin=""/>'
    . '<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" crossorigin=""/>'
    . '<script>window.GPS_VIEWER = ' . json_encode(
        $dashboardViewer,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) . ';</script>';

require_once __DIR__ . '/../src/Views/sb_layout_head.php';
?>

<div class="map-full-layout" id="mapLayout">
    <!-- Left Personnel List Panel (Map Sidebar) -->
    <aside class="map-sidebar" id="sidebarPanel">
        <div class="p-3 border-bottom border-secondary border-opacity-25">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div>
                    <h6 class="mb-0 fw-bold text-white"><i class="bi bi-people-fill text-info me-1"></i>รายชื่อกำลังพล</h6>
                    <small class="text-muted" style="font-size: 0.72rem;">อัปเดตอัตโนมัติทุก 3 วินาที</small>
                </div>
                <div class="d-flex gap-1">
                    <button id="btnToggleMapPanel" class="btn btn-sm btn-ghost map-panel-toggle" type="button" aria-controls="sidebarPanel" aria-expanded="true" aria-label="ซ่อนรายการ" title="ซ่อนรายการ">
                        <i class="bi bi-layout-sidebar-inset" aria-hidden="true"></i>
                    </button>
                    <button id="btnFocusSelf" class="btn btn-sm btn-ghost" type="button" aria-label="โฟกัสตำแหน่งของฉัน" title="โฟกัสตำแหน่งของฉัน">
                        <i class="bi bi-crosshair"></i>
                    </button>
                    <button id="btnFitAll" class="btn btn-sm btn-ghost" type="button" title="ซูมให้เห็นกำลังพลทั้งหมด">
                        <i class="bi bi-fullscreen me-1"></i>ซูมทั้งหมด
                    </button>
                </div>
            </div>

            <!-- 3-State Status Counters (Blue=ONLINE, Yellow=OFFLINE, Red=LOGOUT) -->
            <div class="row g-1 text-center mt-1" <?= $isLimitedView ? 'hidden' : '' ?>>
                <div class="col-3">
                    <div class="p-1 rounded bg-secondary bg-opacity-10 border border-secondary border-opacity-25">
                        <div class="text-muted" style="font-size: 0.65rem;">ทั้งหมด</div>
                        <strong id="cntTotal" class="text-white small">0</strong>
                    </div>
                </div>
                <div class="col-3">
                    <div class="p-1 rounded" style="background: #cfe2ff; border: 1px solid #b6d4fe;">
                        <div style="color: #084298; font-size: 0.65rem;">ONLINE</div>
                        <strong id="cntOnline" style="color: #084298;" class="small">0</strong>
                    </div>
                </div>
                <div class="col-3">
                    <div class="p-1 rounded" style="background: #fff3cd; border: 1px solid #ffecb5;">
                        <div style="color: #664d03; font-size: 0.65rem;">OFFLINE</div>
                        <strong id="cntOffline" style="color: #664d03;" class="small">0</strong>
                    </div>
                </div>
                <div class="col-3">
                    <div class="p-1 rounded" style="background: #f8d7da; border: 1px solid #f5c2c7;">
                        <div style="color: #842029; font-size: 0.65rem;">LOGOUT</div>
                        <strong id="cntLogout" style="color: #842029;" class="small">0</strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="p-2 border-bottom border-secondary border-opacity-25 d-flex flex-column gap-2">
            <div class="input-group input-group-sm">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="text" id="searchInput" class="form-control" aria-label="ค้นหากำลังพล" placeholder="<?= $isLimitedView ? 'ค้นหาชื่อ / ที่อยู่ / เบอร์โทร...' : 'ค้นหาชื่อ / รหัสประจำตัว...' ?>">
            </div>

            <div class="row g-1">
            <?php if ($isSuperAdmin): ?>
                <div class="col-6">
                    <select id="filterUnit" class="form-select form-select-sm" aria-label="กรองตามหน่วย">
                        <option value="">ทุกสังกัด / หน่วย</option>
                        <?php foreach ($units as $u): ?>
                            <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['unit_name'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="<?= $isSuperAdmin ? 'col-6' : 'col-12' ?>">
                    <?php
                    $activeSessions = array_values(array_filter($sessions, static fn($s) => ($s['status'] ?? '') === 'ACTIVE'));
                    $pastSessions = array_values(array_filter($sessions, static fn($s) => ($s['status'] ?? '') !== 'ACTIVE'));
                    $defaultSelectedSid = count($activeSessions) === 1 ? (int)$activeSessions[0]['id'] : 0;
                    ?>
                    <select id="filterSession" class="form-select form-select-sm" aria-label="กรองตามรอบการฝึก">
                        <option value="" <?= $defaultSelectedSid === 0 ? 'selected' : '' ?>>ทุกรอบการฝึกที่กำลังเปิด (Active)</option>
                        <?php if (!empty($activeSessions)): ?>
                        <optgroup label="กำลังฝึก (Active)">
                            <?php foreach ($activeSessions as $s): ?>
                                <option value="<?= $s['id'] ?>" <?= (int)$s['id'] === $defaultSelectedSid ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['session_name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endif; ?>
                        <?php if (!empty($pastSessions)): ?>
                        <optgroup label="จบการฝึกแล้ว / รอบอื่น">
                            <?php foreach ($pastSessions as $s): ?>
                                <option value="<?= $s['id'] ?>">
                                    <?= htmlspecialchars($s['session_name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($s['status'], ENT_QUOTES, 'UTF-8') ?>)
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-12 mt-1">
                    <select id="filterPhase" class="form-select form-select-sm" aria-label="กรองตามห้วงการฝึก">
                        <option value="">ทุกห้วงที่กำลังเปิด (Active Phase)</option>
                        <option value="ห้วงที่ 1">ห้วงที่ 1</option>
                        <option value="ห้วงที่ 2">ห้วงที่ 2</option>
                        <option value="ห้วงที่ 3">ห้วงที่ 3</option>
                        <option value="ห้วงที่ 4">ห้วงที่ 4</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Personnel List Items -->
        <div class="personnel-list-scroll" id="personnelContainer">
            <div class="text-center text-muted py-4 small">
                <div class="spinner-border spinner-border-sm text-info me-2"></div>กำลังเชื่อมต่อและโหลดข้อมูล...
            </div>
        </div>
    </aside>

    <!-- Map Viewport -->
    <main class="map-container" data-view-mode="<?= $isLimitedView ? 'limited' : 'full' ?>">
        <div id="map"></div>
        <button id="btnToggle3D" class="btn btn-outline-warning btn-sm fw-semibold shadow" type="button" title="สลับแผนที่ 2D / 3D ภูมิประเทศ" style="position:absolute;bottom:4.5rem;left:1rem;z-index:1001;">3D</button>
        <button id="btnShowMapPanel" class="btn btn-light map-panel-reopen" type="button" aria-controls="sidebarPanel" aria-label="แสดงรายชื่อและตัวกรอง" hidden>
            <i class="bi bi-layout-sidebar-inset me-1" aria-hidden="true"></i>รายชื่อและตัวกรอง
        </button>
        <div class="map-self-badge" id="selfLocationStatus" role="status" aria-live="polite">
            กำลังค้นหาตำแหน่งของคุณ
        </div>
        <div class="map-overlay-badge" id="mapProviderBadge">
            <span class="pulse-dot" id="mapDot" style="background: #10b981;"></span>
            <span id="mapProviderText">กำลังเตรียมแผนที่ภูมิศาสตร์...</span>
        </div>
    </main>
</div>

<?php if (!$isLimitedView): ?>
<!-- Bootstrap 5 Activity Log Modal -->
<div class="modal fade modal-dark" id="activityLogModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="actLogModalTitle"><i class="bi bi-journal-text text-info me-2"></i>ประวัติกิจกรรมกำลังพล</h5>
                    <small class="text-muted" id="actLogModalSub"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <!-- Filter Bar -->
                <div class="row g-2 mb-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small text-muted mb-1">ประเภทเหตุการณ์</label>
                        <select id="actFilterType" class="form-select form-select-sm">
                            <option value="">ทั้งหมด</option>
                            <option value="LOGIN">LOGIN (เข้าสู่ระบบ)</option>
                            <option value="LOGOUT">LOGOUT (ออกจากระบบ)</option>
                            <option value="GPS_STARTED">GPS_STARTED (เริ่มติดตาม)</option>
                            <option value="GPS_STOPPED">GPS_STOPPED (หยุดติดตาม)</option>
                            <option value="GPS_ERROR">GPS_ERROR (GPS ขัดข้อง)</option>
                            <option value="NETWORK_ONLINE">NETWORK_ONLINE</option>
                            <option value="NETWORK_OFFLINE">NETWORK_OFFLINE</option>
                            <option value="HEARTBEAT_LOST">HEARTBEAT_LOST</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">ตั้งแต่</label>
                        <input type="datetime-local" id="actFilterFrom" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">ถึง</label>
                        <input type="datetime-local" id="actFilterTo" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small text-muted mb-1">คำค้นหา</label>
                        <input type="text" id="actFilterSearch" class="form-control form-control-sm" placeholder="ค้นหารายละเอียด / IP...">
                    </div>
                    <div class="col-md-2 d-flex gap-1">
                        <button class="btn btn-sm btn-primary flex-grow-1" id="btnActSearch" type="button">
                            <i class="bi bi-search me-1"></i>ค้นหา
                        </button>
                        <button class="btn btn-sm btn-outline-info" id="btnActExportCsv" type="button" title="Export CSV">
                            <i class="bi bi-download"></i>
                        </button>
                    </div>
                </div>

                <!-- Table -->
                <div class="table-responsive">
                    <table class="table table-dark-gps table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>วัน-เวลา</th>
                                <th>เหตุการณ์</th>
                                <th>รายละเอียด</th>
                                <th>IP Address</th>
                                <th>อุปกรณ์</th>
                            </tr>
                        </thead>
                        <tbody id="actLogTableBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <small class="text-muted" id="actLogPageInfo">หน้า 1 / 1</small>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-ghost" id="btnActPrev">ก่อนหน้า</button>
                    <button type="button" class="btn btn-sm btn-ghost" id="btnActNext">ถัดไป</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">ปิด</button>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$extraScripts = '
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js" crossorigin=""></script>
<script src="assets/js/map_3d_helper.js?v=' . time() . '"></script>
<script src="assets/js/mgrs_utils.js?v=' . time() . '"></script>
<script src="assets/js/live_map.js?v=' . time() . '"></script>
';
if (!$isLimitedView) {
    $extraScripts .= '<script src="assets/js/activity_log_modal.js?v=' . time() . '"></script>';
}
require_once __DIR__ . '/../src/Views/sb_layout_foot.php';
?>
