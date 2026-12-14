<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/init.php';

use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\TrainingService;

$user = AuthMiddleware::authenticate(true);
$csrfToken = Session::getCsrfToken();
$activeTrainingSession = TrainingService::getActiveSessionForUser((int)$user['id']);

$pageTitle = 'ระบบส่งพิกัดกำลังพล - Personnel GPS Tracker PWA';
$activeNav = 'tracker';
$extraHead = '
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="GPS Tracker">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/svg+xml" href="assets/images/logo.svg">
    <script>
        window.GPS_TRACKER_USER_ID = ' . json_encode((int)$user['id']) . ';
        window.GPS_HAS_ACTIVE_TRAINING_SESSION = ' . json_encode($activeTrainingSession !== null) . ';
        window.GPS_ACTIVE_TRAINING_SESSION_ID = ' . json_encode(
            $activeTrainingSession ? (int)$activeTrainingSession['id'] : null
        ) . ';
    </script>
';

require_once __DIR__ . '/../src/Views/sb_layout_head.php';
?>

<div class="container-fluid px-3 px-lg-4 py-3" style="max-width: 1180px;">
    <div class="row g-3 align-items-start">
        <!-- Left Column: Network, Session & Telemetry -->
        <div class="col-12 col-lg-7">
    <!-- Connectivity & Offline Queue Card -->
    <div class="gps-card mb-3">
        <div class="gps-card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small fw-semibold text-muted text-uppercase">สถานะการเชื่อมต่อเครือข่าย</span>
                <span class="badge-status badge-status-offline" id="badgeNetwork">
                    <span class="pulse-dot"></span> ตรวจสอบการเชื่อมต่อ...
                </span>
            </div>
            <div class="d-flex justify-content-between align-items-center pt-2 border-top border-secondary border-opacity-25 small">
                <span class="text-muted">คิวข้อมูล GPS ของบัญชีนี้:</span>
                <strong id="textPendingCount" class="text-warning">0 จุด</strong>
            </div>
            <p id="pendingOwnershipWarning" class="small text-warning mt-2 mb-0" role="status" hidden></p>
            <p id="rejectedGpsWarning" class="small text-danger mt-2 mb-0" role="status" hidden></p>
        </div>
    </div>

    <!-- Tracking Status Card -->
    <div class="gps-card mb-3 text-center">
        <div class="gps-card-body py-4">
            <div class="mb-3">
                <span class="badge-status badge-status-offline fs-6 px-3 py-2" id="badgeGps">
                    <i class="bi bi-geo-alt"></i> รอเปิดใช้งาน GPS
                </span>
            </div>

            <h5 class="fw-bold text-white mb-1" id="sessionTitle">
                <?= htmlspecialchars(
                    $activeTrainingSession['session_name'] ?? 'ยังไม่มีรอบฝึกที่เปิดใช้งาน',
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </h5>
            <p class="text-muted small mb-2" id="unitDesc">
                กำลังพล: <?= htmlspecialchars(trim((string)($user['rank'] ?? '') . ' ' . (string)($user['full_name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>
                (<?= htmlspecialchars((string)($user['personnel_id'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>)
                • หน่วย: <?= htmlspecialchars((string)($user['unit_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
            </p>
            <?php if ($activeTrainingSession): ?>
                <p class="small text-muted mb-2">กำลังส่งพิกัดในรอบฝึกที่มอบหมายให้บัญชีนี้</p>
            <?php else: ?>
                <p id="noTrainingSessionNotice" class="small text-warning mb-2" role="status">
                    ยังไม่พบรอบฝึกที่เปิดใช้งานและมอบหมายให้บัญชีนี้ กรุณากรอกรหัสลับรอบฝึก หรือติดต่อผู้ดูแลหน่วย
                </p>
                <div class="input-group input-group-sm mx-auto mb-3" style="max-width: 340px;">
                    <input type="text" id="joinSecretCodeInput" class="form-control" placeholder="กรอกรหัสลับรอบการฝึก เช่น HMC2026">
                    <button type="button" id="btnJoinBySecretCode" class="btn btn-info text-dark fw-semibold">เข้าร่วมรอบฝึก</button>
                </div>
            <?php endif; ?>
            <div class="small text-info d-flex align-items-center justify-content-center gap-1" id="deviceInfo" aria-live="polite" style="overflow-wrap:anywhere">
                <i class="bi bi-phone"></i>
                <span>กำลังตรวจสอบอุปกรณ์ที่ใช้</span>
            </div>
        </div>
    </div>

    <!-- Coordinates Telemetry Card -->
    <div class="gps-card mb-3">
        <div class="gps-card-header">
            <h6><i class="bi bi-crosshair text-info me-1"></i>ข้อมูลพิกัดปัจจุบัน (GPS Telemetry)</h6>
            <span id="badgeStorage" class="badge bg-secondary bg-opacity-10 text-muted border border-secondary border-opacity-25" role="status">
                กำลังเตรียมที่เก็บข้อมูล
            </span>
        </div>
        <div class="gps-card-body">
            <p id="gpsDataNotice" class="small text-muted mb-2" role="status">
                ยังไม่มีพิกัดจริงจาก GPS
            </p>
            <div class="row g-2">
                <div class="col-6">
                    <div class="gps-metric-card">
                        <div class="metric-label">ละติจูด (Latitude)</div>
                        <div class="metric-value" id="dispLat">-</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="gps-metric-card">
                        <div class="metric-label">ลองจิจูด (Longitude)</div>
                        <div class="metric-value" id="dispLon">-</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="gps-metric-card">
                        <div class="metric-label">ความแม่นยำ (Accuracy)</div>
                        <div class="metric-value" id="dispAcc">-</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="gps-metric-card">
                        <div class="metric-label">ความเร็ว (Speed)</div>
                        <div class="metric-value" id="dispSpeed">-</div>
                    </div>
                </div>
                <div class="col-12">
                    <div class="gps-metric-card d-flex justify-content-between align-items-center text-start">
                        <div>
                            <div class="metric-label">พิกัดทหาร (MGRS Grid 10-Digit)</div>
                            <div class="metric-value text-warning fs-5" id="dispMgrs">-</div>
                        </div>
                        <button type="button" id="btnCopyMgrs" class="btn btn-sm btn-outline-warning" title="คัดลอกพิกัด MGRS">
                            <i class="bi bi-clipboard"></i> คัดลอก
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

        </div><!-- /Left Column -->

        <!-- Right Column: Controls & Incident Reporting -->
        <div class="col-12 col-lg-5">
            <!-- Action Controls -->
            <div class="gps-card mb-3">
                <div class="gps-card-header">
                    <h6><i class="bi bi-toggles text-success me-1"></i>ควบคุมการส่งพิกัด</h6>
                </div>
                <div class="gps-card-body d-grid gap-2">
        <button id="btnStart" class="btn btn-success btn-lg py-3 fw-semibold" <?= $activeTrainingSession ? '' : 'disabled' ?>>
            <i class="bi bi-play-circle-fill me-2"></i><?= $activeTrainingSession ? 'เริ่มติดตามตำแหน่ง' : 'ยังไม่มีรอบฝึกสำหรับเริ่ม GPS' ?>
        </button>

        <button id="btnStop" class="btn btn-danger btn-lg py-3 fw-semibold" style="display: none;">
            <i class="bi bi-stop-circle-fill me-2"></i>หยุดส่งตำแหน่ง
        </button>

        <div class="row g-2">
            <div class="col-4">
                <button id="btnDim" class="btn btn-ghost w-100 py-2">
                    <i class="bi bi-moon-stars me-1"></i>ประหยัดแบต
                </button>
            </div>
            <div class="col-4">
                <button id="btnManualSync" class="btn btn-ghost w-100 py-2">
                    <i class="bi bi-arrow-repeat me-1"></i>Sync ทันที
                </button>
            </div>
            <div class="col-4">
                <a href="profile.php" class="btn btn-outline-info w-100 py-2">
                    <i class="bi bi-person-gear me-1"></i>ข้อมูลส่วนตัว
                </a>
            </div>
        </div>

        <button id="btnLogout" class="btn btn-outline-danger w-100 py-2 mt-1">
            <i class="bi bi-box-arrow-right me-1"></i>ออกจากระบบ (Logout)
        </button>
                </div>
            </div>

    <!-- Incident / Emergency Reporting Card -->
    <div class="gps-card mb-3">
        <div class="gps-card-header">
            <h6><i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>แจ้งเตือนเหตุการณ์ / ขอความช่วยเหลือ</h6>
            <span class="badge bg-danger bg-opacity-25 text-danger border border-danger border-opacity-25">ส่งถึงศูนย์ควบคุมทันที</span>
        </div>
        <div class="gps-card-body">
            <p class="small text-muted mb-2">กดเลือกประเภทเหตุการณ์เพื่อกรอกรายละเอียดและส่งพิกัดปัจจุบันไปยังแผนที่ Realtime</p>
            <div class="row g-2">
                <div class="col-6">
                    <button type="button" class="btn w-100 py-2 fw-semibold text-white btn-incident-report"
                        data-type="SOS_EMERGENCY" data-severity="CRITICAL" data-label="ฉุกเฉิน / SOS" data-color="#dc2626"
                        style="background:#dc2626; border-color:#b91c1c;">
                        <i class="bi bi-broadcast-pin me-1"></i>ฉุกเฉิน / SOS
                    </button>
                </div>
                <div class="col-6">
                    <button type="button" class="btn w-100 py-2 fw-semibold text-white btn-incident-report"
                        data-type="INCIDENT_ACCIDENT" data-severity="HIGH" data-label="อุบัติเหตุ / เจ็บป่วย" data-color="#ea580c"
                        style="background:#ea580c; border-color:#c2410c;">
                        <i class="bi bi-bandaid-fill me-1"></i>อุบัติเหตุ / เจ็บป่วย
                    </button>
                </div>
                <div class="col-6">
                    <button type="button" class="btn w-100 py-2 fw-semibold text-dark btn-incident-report"
                        data-type="INCIDENT_ABNORMAL" data-severity="MEDIUM" data-label="เหตุผิดปกติ / อุปสรรค" data-color="#eab308"
                        style="background:#facc15; border-color:#eab308;">
                        <i class="bi bi-exclamation-circle-fill me-1"></i>เหตุผิดปกติ
                    </button>
                </div>
                <div class="col-6">
                    <button type="button" class="btn w-100 py-2 fw-semibold text-white btn-incident-report"
                        data-type="INCIDENT_GENERAL" data-severity="LOW" data-label="รายงานสถานการณ์" data-color="#0284c7"
                        style="background:#0284c7; border-color:#0369a1;">
                        <i class="bi bi-info-circle-fill me-1"></i>รายงานสถานการณ์
                    </button>
                </div>
            </div>
            <div id="myIncidentHistory" class="mt-3 d-flex flex-column gap-1 small"></div>
        </div>
    </div>

            <div class="text-center text-muted small mt-2">
                <i class="bi bi-lock-fill me-1"></i>บันทึกและส่งเฉพาะพิกัดจริงที่ GPS อ่านได้ ไม่มีพิกัดตัวอย่าง
            </div>
        </div><!-- /Right Column -->
    </div><!-- /row -->
</div>

<!-- Fullscreen Tactical Blackout Overlay -->
<div id="overlayDim" style="display: none; position: fixed; inset: 0; background: #000; z-index: 9999; flex-direction: column; align-items: center; justify-content: center; color: #555; user-select: none;">
    <i class="bi bi-moon-stars fs-1 mb-3 opacity-50"></i>
    <p class="mb-1">โหมดประหยัดพลังงานกำลังพล</p>
    <small>แตะหน้าจอ 1 ครั้งเพื่อเปิดหน้าจอตามปกติ</small>
</div>

<?php
$extraScripts = '
<script src="assets/js/mgrs_utils.js?v=' . time() . '"></script>
<script src="assets/js/idb_storage.js?v=' . time() . '"></script>
<script src="assets/js/network_manager.js?v=' . time() . '"></script>
<script src="assets/js/sync_engine.js?v=' . time() . '"></script>
<script src="assets/js/tracker_pwa.js?v=' . time() . '"></script>
<script>
    document.getElementById("btnCopyMgrs")?.addEventListener("click", async () => {
        const mgrsText = document.getElementById("dispMgrs")?.innerText || "";
        if (!mgrsText || mgrsText === "-") return;
        try {
            await navigator.clipboard.writeText(mgrsText);
            window.showGpsToast(`คัดลอกพิกัด MGRS: ${mgrsText}`, "success");
        } catch (e) {
            window.showGpsToast(mgrsText, "info");
        }
    });

    document.getElementById("btnManualSync")?.addEventListener("click", async () => {
        if (window.syncEngine) {
            const res = await window.syncEngine.triggerSync();
            if (res.status === "empty") {
                window.showGpsToast("ไม่มีข้อมูล GPS ค้างส่ง", "info");
            } else if (res.status === "offline") {
                window.showGpsToast("ออฟไลน์ ข้อมูลจริงยังอยู่ในเครื่องและจะส่งเมื่อเชื่อมต่อได้", "warning");
            } else if (res.status === "in_progress") {
                window.showGpsToast("กำลังส่งข้อมูล GPS อยู่", "info");
            } else if (res.status === "not_ready") {
                window.showGpsToast("ยังไม่มีรอบติดตามที่ยืนยันกับเซิร์ฟเวอร์", "warning");
            } else if (res.status === "failed") {
                window.showGpsToast(`ส่งไม่สำเร็จ ข้อมูลยังค้างในเครื่อง: ${res.error}`, "error");
            } else {
                const summary = `ยืนยันแล้ว ${res.accepted + res.duplicates} จุด (รับใหม่ ${res.accepted}, ซ้ำ ${res.duplicates})`;
                const pending = res.remaining > 0 ? ` · ค้างส่ง ${res.remaining} จุด` : "";
                const rejected = res.rejected > 0 ? ` · ไม่ผ่าน ${res.rejected} จุด` : "";
                window.showGpsToast(`${summary}${pending}${rejected}`, res.remaining || res.rejected ? "warning" : "success");
            }
        }
    });

    document.getElementById("btnJoinBySecretCode")?.addEventListener("click", async () => {
        const input = document.getElementById("joinSecretCodeInput");
        const code = input?.value.trim() || "";
        if (!code) {
            window.showGpsToast("กรุณาระบุรหัสลับรอบการฝึก", "warning");
            return;
        }
        const btn = document.getElementById("btnJoinBySecretCode");
        btn.disabled = true;
        try {
            const csrf = document.getElementById("csrfToken").value;
            const res = await fetch("api/auth/join-training.php", {
                method: "POST",
                headers: { "Content-Type": "application/json", "X-CSRF-Token": csrf },
                body: JSON.stringify({ secret_code: code, csrf_token: csrf })
            });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || "เข้าร่วมไม่สำเร็จ");
            await window.gpsAlert("เข้าร่วมรอบการฝึกสำเร็จ", data.data?.session_name || "", "success");
            window.location.reload();
        } catch (err) {
            window.showGpsToast(err.message, "error");
            btn.disabled = false;
        }
    });

    document.getElementById("btnLogout")?.addEventListener("click", async () => {
        if (await window.gpsConfirm("ยืนยันออกจากระบบ?", "การติดตามตำแหน่งจะหยุดลง", "ออกจากระบบ", "warning")) {
            if (window.pwaTracker) {
                await window.pwaTracker.stopTracking();
            }
            const csrf = document.getElementById("csrfToken").value;
            await fetch("api/auth/logout.php", {
                method: "POST",
                headers: { "Content-Type": "application/json", "X-CSRF-Token": csrf },
                body: JSON.stringify({ reason: "TRACKER_LOGOUT" })
            });
            window.location.href = "login.php?logged_out=1";
        }
    });

    async function loadMyIncidentHistory() {
        const box = document.getElementById("myIncidentHistory");
        if (!box) return;
        try {
            const res = await fetch("api/v1/tracking/report-incident.php");
            if (!res.ok) return;
            const json = await res.json();
            const items = Array.isArray(json.data) ? json.data.slice(0, 3) : [];
            if (items.length === 0) {
                box.innerHTML = "";
                return;
            }
            const sevColors = { CRITICAL: "#dc2626", HIGH: "#ea580c", MEDIUM: "#eab308", LOW: "#0284c7" };
            const stLabels = { TRIGGERED: "รอรับทราบ", ACKNOWLEDGED: "รับทราบแล้ว", RESOLVED: "ปิดเคสแล้ว" };
            box.innerHTML = `<div class="text-muted fw-semibold mb-1" style="font-size:0.75rem;">รายการแจ้งเหตุล่าสุดของคุณ:</div>` + items.map((it) => {
                const c = sevColors[it.severity] || "#64748b";
                const st = stLabels[it.status] || it.status;
                const timeStr = it.triggered_at ? new Date(it.triggered_at).toLocaleTimeString("th-TH") : "";
                return `
                    <div class="p-2 rounded bg-dark bg-opacity-50" style="border-left: 4px solid ${c}; font-size: 0.78rem;">
                        <div class="d-flex justify-content-between align-items-center">
                            <strong class="text-white text-truncate me-2">${String(it.message || "").replace(/</g, "&lt;")}</strong>
                            <span class="badge bg-secondary">${st}</span>
                        </div>
                        <div class="text-muted" style="font-size:0.7rem;">เวลาแจ้ง: ${timeStr}</div>
                    </div>
                `;
            }).join("");
        } catch (_e) {}
    }

    async function getCurrentCoordsForIncident() {
        const latEl = parseFloat(document.getElementById("dispLat")?.textContent || "");
        const lonEl = parseFloat(document.getElementById("dispLon")?.textContent || "");
        if (Number.isFinite(latEl) && Number.isFinite(lonEl)) {
            return { lat: latEl, lng: lonEl };
        }
        if (!navigator.geolocation) return { lat: null, lng: null };
        return new Promise((resolve) => {
            navigator.geolocation.getCurrentPosition(
                (pos) => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
                () => resolve({ lat: null, lng: null }),
                { enableHighAccuracy: true, timeout: 5000 }
            );
        });
    }

    document.querySelectorAll(".btn-incident-report").forEach((btn) => {
        btn.addEventListener("click", async () => {
            const eventType = btn.dataset.type;
            const severity = btn.dataset.severity;
            const label = btn.dataset.label;
            const color = btn.dataset.color || "#0284c7";
            const coords = await getCurrentCoordsForIncident();
            const coordLabel = (coords.lat !== null && coords.lng !== null)
                ? `${coords.lat.toFixed(6)}, ${coords.lng.toFixed(6)}`
                : "ไม่พบพิกัด GPS (จะส่งเฉพาะข้อความ)";

            const result = await Swal.fire({
                title: `<span style="color:${color}; font-size:1.15rem;">🚨 ${label}</span>`,
                html: `
                    <div class="text-start">
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">หัวข้อเหตุการณ์</label>
                            <input id="incTitle" class="form-control form-control-sm" value="${label}" placeholder="ระบุหัวข้อเหตุการณ์">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">รายละเอียด / สถานการณ์</label>
                            <textarea id="incDesc" class="form-control form-control-sm" rows="3" placeholder="อธิบายเหตุการณ์ จำนวนผู้เกี่ยวข้อง หรือความช่วยเหลือที่ต้องการ..."></textarea>
                        </div>
                        <div class="small text-muted">📍 พิกัดที่จะแนบ: <strong class="font-monospace">${coordLabel}</strong></div>
                    </div>
                `,
                showCancelButton: true,
                confirmButtonText: "ส่งแจ้งเตือนทันที",
                cancelButtonText: "ยกเลิก",
                confirmButtonColor: color,
                focusConfirm: false,
                preConfirm: () => {
                    const title = document.getElementById("incTitle")?.value.trim() || "";
                    const description = document.getElementById("incDesc")?.value.trim() || "";
                    if (!title && !description) {
                        Swal.showValidationMessage("กรุณากรอกหัวข้อหรือรายละเอียดเหตุการณ์");
                        return false;
                    }
                    return { title, description };
                }
            });

            if (!result.isConfirmed || !result.value) return;
            try {
                const csrf = document.getElementById("csrfToken").value;
                const res = await fetch("api/v1/tracking/report-incident.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/json", "X-CSRF-Token": csrf },
                    body: JSON.stringify({
                        event_type: eventType,
                        severity,
                        title: result.value.title,
                        description: result.value.description,
                        latitude: coords.lat,
                        longitude: coords.lng,
                        csrf_token: csrf
                    })
                });
                const json = await res.json();
                if (!res.ok || !json.success) throw new Error(json.message || "ส่งแจ้งเตือนไม่สำเร็จ");
                window.showGpsToast("ส่งแจ้งเตือนไปยังศูนย์ควบคุมแล้ว", "success");
                loadMyIncidentHistory();
            } catch (err) {
                window.gpsAlert("ส่งแจ้งเตือนไม่สำเร็จ", err.message, "error");
            }
        });
    });

    loadMyIncidentHistory();
</script>
';
require_once __DIR__ . '/../src/Views/sb_layout_foot.php';
?>
