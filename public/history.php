<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/init.php';

use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\PersonnelService;

$user = AuthMiddleware::requireRoles([
    'SUPER_ADMIN', 'ADMINISTRATOR', 'COMMANDER', 'OFFICER',
    'TRAINING_COMMANDER', 'UNIT_COMMANDER', 'MONITORING_OFFICER',
    'PERSONNEL', 'TRAINEE'
]);
$csrfToken = Session::getCsrfToken();
$roleName = strtoupper((string)($user['role_name'] ?? ''));
$isSelfOnly = in_array($roleName, ['PERSONNEL', 'TRAINEE'], true);
$personnel = $isSelfOnly
    ? [[
        'id' => (int)$user['id'],
        'rank' => (string)($user['rank'] ?? ''),
        'full_name' => (string)($user['full_name'] ?? ''),
        'personnel_id' => (string)($user['personnel_id'] ?? ''),
    ]]
    : PersonnelService::listPersonnel();

$pageTitle = 'ตรวจสอบเส้นทางย้อนหลัง - Route History';
$activeNav = 'history';
$fullHeightLayout = true;
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin=""/>'
    . '<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" crossorigin=""/>';

require_once __DIR__ . '/../src/Views/sb_layout_head.php';
?>

<div class="map-full-layout" id="mapLayout">
    <aside class="map-sidebar" id="sidebarPanel">
        <div class="p-3 border-bottom border-secondary border-opacity-25">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <h6 class="mb-0 fw-bold text-white"><i class="bi bi-signpost-split text-info me-1"></i>ตัวกรองประวัติเส้นทาง</h6>
                    <small class="text-muted">เลือกกำลังพลและช่วงเวลา</small>
                </div>
                <button id="btnToggleMapPanel" class="btn btn-sm btn-ghost map-panel-toggle" type="button" aria-controls="sidebarPanel" aria-expanded="true" aria-label="ซ่อนตัวกรอง" title="ซ่อนตัวกรอง">
                    <i class="bi bi-layout-sidebar-inset" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <form id="filterForm" class="p-3 d-flex flex-column gap-3">
            <?php if ($isSelfOnly): ?>
            <div>
                <label for="userLabel" class="form-label small text-muted mb-1">กำลังพล</label>
                <input
                    id="userLabel"
                    class="form-control form-control-sm"
                    value="<?= htmlspecialchars(trim(($personnel[0]['rank'] ?? '') . ' ' . $personnel[0]['full_name']) . ' (' . $personnel[0]['personnel_id'] . ')', ENT_QUOTES, 'UTF-8') ?>"
                    readonly
                >
                <input type="hidden" id="userSelect" value="<?= (int)$user['id'] ?>">
                <div class="form-text">แสดงประวัติเส้นทางของบัญชีคุณเท่านั้น</div>
            </div>
            <?php else: ?>
            <div>
                <label for="userSelect" class="form-label small text-muted mb-1">กำลังพล</label>
                <select id="userSelect" class="form-select form-select-sm" required>
                    <option value="">-- เลือกกำลังพล --</option>
                    <?php foreach ($personnel as $p): ?>
                        <option value="<?= $p['id'] ?>">
                            <?= htmlspecialchars(trim(($p['rank'] ?? '') . ' ' . $p['full_name']), ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($p['personnel_id'], ENT_QUOTES, 'UTF-8') ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div>
                <label for="startDate" class="form-label small text-muted mb-1">ตั้งแต่วันที่/เวลา</label>
                <input type="datetime-local" id="startDate" class="form-control form-control-sm">
            </div>

            <div>
                <label for="endDate" class="form-label small text-muted mb-1">ถึงวันที่/เวลา</label>
                <input type="datetime-local" id="endDate" class="form-control form-control-sm">
            </div>

            <button type="submit" class="btn btn-primary btn-sm w-100">
                <i class="bi bi-search me-1"></i>แสดงเส้นทาง
            </button>

            <button type="button" id="btnExportCsv" class="btn btn-ghost btn-sm w-100">
                <i class="bi bi-download me-1"></i>Export CSV
            </button>
        </form>

        <div class="p-3 border-top border-secondary border-opacity-25 mt-auto bg-dark bg-opacity-25">
            <div class="small fw-semibold text-muted mb-2">สรุปเส้นทาง (Route Telemetry)</div>
            <div class="d-flex justify-content-between small mb-1">
                <span>จำนวนจุดพิกัด:</span>
                <strong id="statPoints" class="text-white">0 จุด</strong>
            </div>
            <div class="d-flex justify-content-between small">
                <span>ระยะทางรวมโดยประมาณ:</span>
                <strong id="statDistance" class="text-info">0.00 กม.</strong>
            </div>
        </div>
    </aside>

    <main class="map-container">
        <div id="map"></div>
        <button id="btnToggle3D" class="btn btn-outline-warning btn-sm fw-semibold shadow" type="button" title="สลับแผนที่ 2D / 3D ภูมิประเทศ" style="position:absolute;bottom:1.25rem;left:1rem;z-index:1001;">3D</button>
        <button id="btnShowMapPanel" class="btn btn-light map-panel-reopen" type="button" aria-controls="sidebarPanel" aria-label="แสดงตัวกรองเส้นทาง" hidden>
            <i class="bi bi-funnel me-1" aria-hidden="true"></i>ตัวกรองเส้นทาง
        </button>
    </main>
</div>

<?php
$extraScripts = '
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js" crossorigin=""></script>
<script src="assets/js/map_3d_helper.js?v=' . time() . '"></script>
<script>
    const map = L.map("map", { attributionControl: false }).setView([0, 0], 2);
    const baseLayers = {
        "🏔️ Google Maps ภูมิประเทศ": L.tileLayer("https://mt{s}.google.com/vt/lyrs=p&x={x}&y={y}&z={z}", { maxZoom: 20, subdomains: ["0","1","2","3"] }),
        "🛰️ Google Maps ดาวเทียม (Hybrid)": L.tileLayer("https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}", { maxZoom: 20, subdomains: ["0","1","2","3"] }),
        "🗺️ Google Maps ถนน (Streets)": L.tileLayer("https://mt{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}", { maxZoom: 20, subdomains: ["0","1","2","3"] }),
        "🌐 OpenStreetMap": L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", { maxZoom: 19 })
    };
    const providerKeyMap = {
        google_terrain: "🏔️ Google Maps ภูมิประเทศ",
        google_satellite: "🛰️ Google Maps ดาวเทียม (Hybrid)",
        google_hybrid: "🛰️ Google Maps ดาวเทียม (Hybrid)",
        google_streets: "🗺️ Google Maps ถนน (Streets)",
        osm: "🌐 OpenStreetMap"
    };
    (baseLayers[providerKeyMap[window.GPS_DEFAULT_MAP_PROVIDER]] || baseLayers["🏔️ Google Maps ภูมิประเทศ"]).addTo(map);
    L.control.layers(baseLayers, null, { position: "topright" }).addTo(map);
    setTimeout(() => map.invalidateSize(), 150);
    setTimeout(() => map.invalidateSize(), 400);
    window.addEventListener("resize", () => map.invalidateSize());

    let pathLine = null, startMarker = null, endMarker = null, currentLocationMarker = null;
    const history3dCtrl = window.Map3DHelper ? window.Map3DHelper.attach({
        leafletMap: map,
        mapEl: document.getElementById("map"),
        containerEl: document.querySelector(".map-container"),
        buttonEl: document.getElementById("btnToggle3D"),
        getGeoJson: () => {
            const features = [];
            if (pathLine) {
                const latlngs = pathLine.getLatLngs();
                if (latlngs.length >= 2) {
                    features.push({
                        type: "Feature",
                        geometry: { type: "LineString", coordinates: latlngs.map(ll => [ll.lng, ll.lat]) },
                        properties: { color: "#3b82f6" }
                    });
                }
            }
            if (startMarker) {
                const ll = startMarker.getLatLng();
                features.push({ type: "Feature", geometry: { type: "Point", coordinates: [ll.lng, ll.lat] }, properties: { color: "#10b981", label: "จุดเริ่มต้น" } });
            }
            if (endMarker) {
                const ll = endMarker.getLatLng();
                features.push({ type: "Feature", geometry: { type: "Point", coordinates: [ll.lng, ll.lat] }, properties: { color: "#ef4444", label: "จุดล่าสุด" } });
            }
            if (currentLocationMarker) {
                const ll = currentLocationMarker.getLatLng();
                features.push({ type: "Feature", geometry: { type: "Point", coordinates: [ll.lng, ll.lat] }, properties: { color: "#06b6d4", label: "ตำแหน่งปัจจุบัน" } });
            }
            return { type: "FeatureCollection", features };
        }
    }) : null;
    let routeSearchSubmitted = false, hasDraggedMap = false;
    let hasBrowserPosition = false;
    let currentLocationMessage = "ยังไม่มีพิกัด GPS ปัจจุบันหรือพิกัดล่าสุดในระบบ";

    map.on("dragstart", () => { hasDraggedMap = true; });

    function showCurrentLocation(fix, source) {
        if (fix?.latitude === null || fix?.latitude === undefined || fix.latitude === "" ||
            fix?.longitude === null || fix?.longitude === undefined || fix.longitude === "") {
            return false;
        }

        const latitude = Number(fix.latitude);
        const longitude = Number(fix.longitude);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude) ||
            latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) {
            return false;
        }

        const accuracy = fix.accuracy === null || fix.accuracy === undefined || fix.accuracy === ""
            ? NaN
            : Number(fix.accuracy);
        const popup = document.createElement("div");
        const title = document.createElement("strong");
        title.textContent = source === "BROWSER" ? "ตำแหน่งปัจจุบัน (GPS)" : "พิกัด GPS ล่าสุดที่บันทึก";
        popup.appendChild(title);
        if (source === "BROWSER" && Number.isFinite(accuracy)) {
            const accuracyText = document.createElement("div");
            accuracyText.textContent = `ความแม่นยำ ±${Math.round(accuracy)} ม.`;
            popup.appendChild(accuracyText);
        } else if (source === "SERVER" && fix.received_at) {
            const receivedAt = new Date(fix.received_at);
            const receivedText = document.createElement("div");
            receivedText.textContent = Number.isNaN(receivedAt.getTime())
                ? "เวลาอัปเดตไม่ทราบ"
                : `รับข้อมูลเมื่อ ${receivedAt.toLocaleString("th-TH")}`;
            popup.appendChild(receivedText);
        }
        const location = [latitude, longitude];
        const isFirstFix = currentLocationMarker === null;

        if (currentLocationMarker) {
            currentLocationMarker.setLatLng(location).setPopupContent(popup);
        } else {
            currentLocationMarker = L.circleMarker(location, {
                radius: 9,
                color: "#0369a1",
                weight: 3,
                fillColor: "#38bdf8",
                fillOpacity: 1
            }).addTo(map).bindPopup(popup);
        }

        if (!routeSearchSubmitted && !hasDraggedMap) {
            if (isFirstFix) {
                map.setView(location, 16);
            } else {
                map.flyTo(location, Math.max(map.getZoom(), 16), { duration: 0.8 });
            }
        }
        return true;
    }

    window.addEventListener("gps-position-acquired", (event) => {
        hasBrowserPosition = showCurrentLocation(event.detail, "BROWSER") || hasBrowserPosition;
    });
    if (window.GPS_CURRENT_POSITION) {
        hasBrowserPosition = showCurrentLocation(window.GPS_CURRENT_POSITION, "BROWSER");
    }

    async function loadLatestServerLocation() {
        if ((window.GPS_USER_ROLE || "").toUpperCase() === "TRAINEE") return;

        try {
            const response = await fetch("api/v1/tracking/live-locations.php?include_viewer_location=1");
            const result = await response.json();
            if (!response.ok || !result.success || !result.data) {
                throw new Error(result.message || `โหลดตำแหน่งล่าสุดไม่สำเร็จ (${response.status})`);
            }

            if (hasBrowserPosition) return;
            const location = result.data.viewer_location;
            if (!location || location.latitude === null || location.longitude === null) return;
            showCurrentLocation(location, "SERVER");
        } catch (error) {
            currentLocationMessage = `โหลดพิกัดล่าสุดไม่สำเร็จ: ${error.message}`;
            console.warn("[HISTORY] Current location fallback failed:", error);
        }
    }

    loadLatestServerLocation();
    window.setTimeout(() => {
        if (!currentLocationMarker) window.showGpsToast(currentLocationMessage, "warning");
    }, 11000);

    function haversineDistance(lat1, lon1, lat2, lon2) {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat/2) ** 2 + Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLon/2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    document.getElementById("filterForm").addEventListener("submit", async (e) => {
        e.preventDefault();
        routeSearchSubmitted = true;
        const uid = document.getElementById("userSelect").value;
        const start = document.getElementById("startDate").value;
        const end = document.getElementById("endDate").value;

        let url = `api/tracking/history.php?user_id=${encodeURIComponent(uid)}`;
        if (start) url += `&start_date=${encodeURIComponent(start.replace("T", " ") + ":00")}`;
        if (end) url += `&end_date=${encodeURIComponent(end.replace("T", " ") + ":00")}`;

        try {
            const res = await fetch(url);
            const data = await res.json();
            if (!data.success) throw new Error(data.message);

            const points = data.data;
            document.getElementById("statPoints").innerText = `${points.length} จุด`;

            if (pathLine) map.removeLayer(pathLine);
            if (startMarker) map.removeLayer(startMarker);
            if (endMarker) map.removeLayer(endMarker);

            if (points.length === 0) {
                window.showGpsToast("ไม่พบประวัติพิกัดในช่วงเวลาที่ระบุ", "warning");
                document.getElementById("statDistance").innerText = "0.00 กม.";
                return;
            }

            const latLngs = [];
            let totalDistKm = 0;

            for (let i = 0; i < points.length; i++) {
                const lat = parseFloat(points[i].latitude);
                const lon = parseFloat(points[i].longitude);
                latLngs.push([lat, lon]);
                if (i > 0) {
                    totalDistKm += haversineDistance(parseFloat(points[i-1].latitude), parseFloat(points[i-1].longitude), lat, lon);
                }
            }

            document.getElementById("statDistance").innerText = `${totalDistKm.toFixed(2)} กม.`;
            pathLine = L.polyline(latLngs, { color: "#3b82f6", weight: 4, opacity: 0.85, dashArray: "8, 8" }).addTo(map);
            startMarker = L.circleMarker(latLngs[0], { radius: 8, color: "#10b981", fillColor: "#10b981", fillOpacity: 1 }).addTo(map).bindPopup(`จุดเริ่มต้น: ${points[0].recorded_at}`);
            endMarker = L.circleMarker(latLngs[latLngs.length - 1], { radius: 8, color: "#ef4444", fillColor: "#ef4444", fillOpacity: 1 }).addTo(map).bindPopup(`จุดล่าสุด: ${points[points.length - 1].recorded_at}`);
            map.fitBounds(pathLine.getBounds(), { padding: [50, 50] });
            history3dCtrl?.sync();
        } catch (err) {
            window.showGpsToast("เกิดข้อผิดพลาด: " + err.message, "danger");
        }
    });

    document.getElementById("btnExportCsv").addEventListener("click", () => {
        const uid = document.getElementById("userSelect").value;
        if (!uid) {
            window.showGpsToast("กรุณาเลือกกำลังพลก่อน Export CSV", "warning");
            return;
        }
        const start = document.getElementById("startDate").value;
        const end = document.getElementById("endDate").value;
        let url = `api/tracking/history.php?user_id=${encodeURIComponent(uid)}&format=csv`;
        if (start) url += `&start_date=${encodeURIComponent(start.replace("T", " ") + ":00")}`;
        if (end) url += `&end_date=${encodeURIComponent(end.replace("T", " ") + ":00")}`;
        window.location.href = url;
    });
</script>
';
require_once __DIR__ . '/../src/Views/sb_layout_foot.php';
?>
