<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/init.php';

use App\Middleware\AuthMiddleware;
use App\Services\TrainingService;

$user = AuthMiddleware::requireRoles([
    'SUPER_ADMIN', 'ADMINISTRATOR', 'TRAINING_COMMANDER', 'UNIT_COMMANDER', 'MONITORING_OFFICER', 'AUDITOR'
], true);

$sessions = TrainingService::listSessions();
$pageTitle = 'วัดระยะทางและคำนวณพื้นที่ - Distance & Area Measurement';
$activeNav = 'geofence';
$fullHeightLayout = true;
$extraHead = '
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin=""/>
    <link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" crossorigin=""/>
';

require_once __DIR__ . '/../src/Views/sb_layout_head.php';
?>

<div class="map-full-layout" id="measureLayoutRoot">
    <aside class="map-sidebar" style="width: 350px;">
        <div class="p-3 border-bottom border-secondary border-opacity-25 d-flex justify-content-between align-items-center gap-1">
            <div>
                <h6 class="mb-0 fw-bold text-white"><i class="bi bi-rulers text-info me-1"></i>วัดระยะ / หาพื้นที่</h6>
                <small class="text-muted">คลิกบนแผนที่เพื่อวัดระยะ มุมทิศ และพื้นที่</small>
            </div>
            <div class="d-flex gap-1 flex-shrink-0">
                <button type="button" id="btnMyLocation" class="btn btn-sm btn-outline-info" title="เลื่อนแผนที่ไปตำแหน่งปัจจุบัน">
                    <i class="bi bi-crosshair"></i>
                </button>
                <button type="button" id="btnToggle3D" class="btn btn-sm btn-outline-warning fw-semibold" title="สลับโหมด 2D / 3D ภูมิประเทศ">
                    3D
                </button>
                <button type="button" id="btnToggleFullscreen" class="btn btn-sm btn-outline-light" title="ขยายเต็มหน้าจอ">
                    <i class="bi bi-arrows-fullscreen"></i>
                </button>
            </div>
        </div>

        <div class="p-3 d-flex flex-column gap-3 border-bottom border-secondary border-opacity-25">
            <div>
                <label class="form-label small text-muted mb-1">1. โหมดการวัด</label>
                <div class="btn-group w-100 btn-group-sm" role="group">
                    <input type="radio" class="btn-check" name="measureMode" id="modeDistance" value="DISTANCE" checked>
                    <label class="btn btn-outline-info" for="modeDistance"><i class="bi bi-signpost-2 me-1"></i>วัดระยะ</label>

                    <input type="radio" class="btn-check" name="measureMode" id="modeArea" value="AREA">
                    <label class="btn btn-outline-warning" for="modeArea"><i class="bi bi-pentagon me-1"></i>หาพื้นที่</label>

                    <input type="radio" class="btn-check" name="measureMode" id="modeCircle" value="CIRCLE">
                    <label class="btn btn-outline-success" for="modeCircle"><i class="bi bi-circle me-1"></i>รัศมีวงกลม</label>
                </div>
            </div>

            <!-- ตัวเลือกการคำนวณระยะทางตามพื้นดิน & ค้นหาปลายทาง -->
            <div id="distanceRoutingControls" class="d-flex flex-column gap-2 p-2 rounded border border-info border-opacity-25 bg-info bg-opacity-10">
                <div>
                    <label class="form-label small text-info mb-1 fw-semibold"><i class="bi bi-signpost-split me-1"></i>วิธีคำนวณระยะทาง</label>
                    <select id="routeMethodSelect" class="form-select form-select-sm bg-dark text-light border-secondary">
                        <option value="ROAD_DRIVING" selected>🚗 ตามถนน / เส้นทางพื้นดิน (รถยนต์)</option>
                        <option value="ROAD_FOOT">🚶 เดินเท้า / เส้นทางเดิน</option>
                        <option value="STRAIGHT">📏 เส้นตรง (Air-line)</option>
                    </select>
                </div>
                <div>
                    <label class="form-label small text-info mb-1 fw-semibold"><i class="bi bi-search me-1"></i>ค้นหาพื้นที่ / ปลายทาง</label>
                    <div class="input-group input-group-sm">
                        <input type="text" id="placeSearchInput" class="form-control bg-dark text-light border-secondary" placeholder="เช่น ค่ายสุรนารี, โรงพยาบาล...">
                        <button class="btn btn-info text-dark fw-semibold" type="button" id="btnPlaceSearch" title="ค้นหาสถานที่"><i class="bi bi-search"></i></button>
                    </div>
                    <div id="placeSearchResults" class="list-group list-group-flush mt-1 rounded overflow-auto d-none" style="max-height:150px;font-size:0.75rem;"></div>
                </div>
            </div>

            <div id="circleRadiusWrap" class="d-none">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label class="form-label small text-muted mb-0">รัศมีวงกลม (เมตร)</label>
                    <strong class="small text-info" id="radiusBadge">500 ม.</strong>
                </div>
                <input type="range" class="form-range" id="measureRadiusRange" min="50" max="20000" step="50" value="500">
                <input type="number" id="measureRadiusInput" class="form-control form-control-sm mt-1" value="500" min="10" max="100000">
            </div>

            <div class="d-flex gap-1">
                <button type="button" id="btnUndoMeasure" class="btn btn-ghost btn-sm flex-grow-1" disabled>
                    <i class="bi bi-arrow-counterclockwise me-1"></i>ย้อนกลับ
                </button>
                <button type="button" id="btnClearMeasure" class="btn btn-ghost btn-sm flex-grow-1">
                    <i class="bi bi-trash me-1"></i>ล้าง
                </button>
                <button type="button" id="btnCopyMeasure" class="btn btn-outline-info btn-sm" title="คัดลอกผลลัพธ์" disabled>
                    <i class="bi bi-clipboard"></i>
                </button>
                <button type="button" id="btnExportCsv" class="btn btn-outline-success btn-sm" title="ส่งออก CSV" disabled>
                    <i class="bi bi-filetype-csv"></i> CSV
                </button>
            </div>

            <div class="row g-2">
                <div class="col-5">
                    <label class="form-label small text-muted mb-1">ระบบพิกัด</label>
                    <select id="coordFormatSelect" class="form-select form-select-sm">
                        <option value="GPS" selected>GPS (Lat/Lng)</option>
                        <option value="MGRS">MGRS (ทหาร)</option>
                    </select>
                </div>
                <div class="col-7">
                    <label class="form-label small text-muted mb-1">อ้างอิงแผนการฝึก</label>
                    <select id="refSessionSelect" class="form-select form-select-sm">
                        <option value="">-- ไม่แสดง --</option>
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?= (int)$s['id'] ?>" <?= ($s['status'] ?? '') === 'ACTIVE' ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string)$s['session_name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <!-- Live Measurement Results -->
        <div class="personnel-list-scroll p-3">
            <div class="p-3 rounded bg-dark bg-opacity-50 border border-info border-opacity-25 mb-3">
                <div class="small text-muted mb-1" id="resultModeLabel">ระยะทางรวม (Distance)</div>
                <div class="fs-4 fw-bold text-info" id="primaryResult">0.00 ม.</div>
                <div class="small text-white-50 mt-1" id="secondaryResult">คลิกบนแผนที่เพื่อเริ่มวางจุดวัด</div>
            </div>

            <div id="thaiAreaBox" class="p-2 rounded bg-dark bg-opacity-25 border border-secondary border-opacity-25 mb-3 d-none">
                <div class="small text-muted mb-1">ขนาดพื้นที่มาตราไทย</div>
                <div class="fw-semibold text-warning" id="thaiAreaText">0 ไร่ 0 งาน 0.0 ตร.วา</div>
                <div class="small text-muted mt-1" id="perimeterText">ความยาวรอบรูป: 0.00 ม.</div>
            </div>

            <div id="travelTimeBox" class="p-2 rounded bg-dark bg-opacity-25 border border-secondary border-opacity-25 mb-3 d-none">
                <div class="small text-muted mb-1">ประมาณการเวลาเดินทาง</div>
                <div class="small text-white d-flex justify-content-between">
                    <span>🚶 เดินเท้า (4 กม./ชม.):</span>
                    <strong id="walkTimeText">-</strong>
                </div>
                <div class="small text-white d-flex justify-content-between mt-1">
                    <span>🚙 ยานพาหนะ (40 กม./ชม.):</span>
                    <strong id="driveTimeText">-</strong>
                </div>
            </div>

            <div class="small fw-semibold text-muted mb-2"><i class="bi bi-list-ol me-1"></i>รายละเอียดจุดและช่วง (Segments)</div>
            <div id="segmentList" class="d-flex flex-column gap-1 small">
                <div class="text-center text-muted py-2">ยังไม่มีจุดวัด</div>
            </div>
        </div>
    </aside>

    <main class="map-container" style="position: relative;">
        <div id="map"></div>
        <div class="map-overlay-badge" style="z-index: 450;">
            <i class="bi bi-rulers text-info"></i>
            <span id="mapHintText">โหมดวัดระยะ: คลิกบนแผนที่เพื่อวางจุดที่ 1, 2, 3...</span>
        </div>
    </main>
</div>

<?php
$extraScripts = '
<script src="assets/js/mgrs_utils.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js" crossorigin=""></script>
<script src="assets/js/map_3d_helper.js"></script>
<script>
    const map = L.map("map", { attributionControl: false, preferCanvas: true }).setView([13.7563, 100.5018], 13);
    const canvasRenderer = L.canvas({ padding: 0.5 });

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

    const measureLayerGroup = L.layerGroup().addTo(map);
    const routeOverlayGroup = L.layerGroup().addTo(map);
    const personnelLayerGroup = L.layerGroup().addTo(map);
    const refPlanLayerGroup = L.layerGroup().addTo(map);
    const selfMarkerGroup   = L.layerGroup().addTo(map);

    L.control.layers(baseLayers, {
        "📏 เส้น/พื้นที่ที่วัด": measureLayerGroup,
        "🛣️ เส้นทางตามถนน": routeOverlayGroup,
        "👥 ตำแหน่งกำลังพล": personnelLayerGroup,
        "🔶 แผนการฝึกอ้างอิง": refPlanLayerGroup,
        "📍 ตำแหน่งของฉัน": selfMarkerGroup
    }, { position: "topright" }).addTo(map);

    [150, 400].forEach(ms => setTimeout(() => map.invalidateSize(), ms));
    window.addEventListener("resize", () => map.invalidateSize());

    let mode = "DISTANCE";
    let routeMethod = "ROAD_DRIVING";
    let coordFormat = "GPS";
    let points = [];
    let circleCenter = null;
    let myCurrentLocation = null;
    let lastRouteData = null;
    let routeRequestSeq = 0;
    let lastSummaryText = "";
    let refAreasCache = [];
    let livePersonnelCache = [];

    const distanceRoutingControls = document.getElementById("distanceRoutingControls");
    const routeMethodSelect = document.getElementById("routeMethodSelect");
    const placeSearchInput  = document.getElementById("placeSearchInput");
    const btnPlaceSearch    = document.getElementById("btnPlaceSearch");
    const placeSearchResults = document.getElementById("placeSearchResults");

    const primaryResult   = document.getElementById("primaryResult");
    const secondaryResult = document.getElementById("secondaryResult");
    const resultModeLabel = document.getElementById("resultModeLabel");
    const thaiAreaBox     = document.getElementById("thaiAreaBox");
    const thaiAreaText    = document.getElementById("thaiAreaText");
    const perimeterText   = document.getElementById("perimeterText");
    const travelTimeBox   = document.getElementById("travelTimeBox");
    const walkTimeText    = document.getElementById("walkTimeText");
    const driveTimeText   = document.getElementById("driveTimeText");
    const segmentList     = document.getElementById("segmentList");
    const btnUndo         = document.getElementById("btnUndoMeasure");
    const btnCopy         = document.getElementById("btnCopyMeasure");
    const btnExportCsv    = document.getElementById("btnExportCsv");
    const coordSelect     = document.getElementById("coordFormatSelect");
    const circleWrap      = document.getElementById("circleRadiusWrap");
    const radiusRange     = document.getElementById("measureRadiusRange");
    const radiusInput     = document.getElementById("measureRadiusInput");
    const radiusBadge     = document.getElementById("radiusBadge");
    const mapHintText     = document.getElementById("mapHintText");
    const refSelect       = document.getElementById("refSessionSelect");
    const layoutRoot      = document.getElementById("measureLayoutRoot");
    const btnFullscreen   = document.getElementById("btnToggleFullscreen");

    function formatCoord(lat, lng) {
        if (coordFormat === "MGRS" && window.MGRSConverter) {
            return window.MGRSConverter.forward(lat, lng, true);
        }
        return `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
    }

    function toMgrs(lat, lng) {
        return window.MGRSConverter ? window.MGRSConverter.forward(lat, lng, true) : "";
    }

    function pointInRing(lat, lng, ring) {
        let inside = false;
        for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
            const xi = ring[i][1], yi = ring[i][0];
            const xj = ring[j][1], yj = ring[j][0];
            const intersect = ((yi > lng) !== (yj > lng)) && (lat < (xj - xi) * (lng - yi) / ((yj - yi) || 1e-12) + xi);
            if (intersect) inside = !inside;
        }
        return inside;
    }

    function findLocationContext(lat, lng) {
        const matches = [];
        for (const a of refAreasCache) {
            const g = a.geometry;
            if (!g) continue;
            if (g.type === "Polygon" && Array.isArray(g.coordinates?.[0]) && pointInRing(lat, lng, g.coordinates[0])) {
                matches.push(a.area_name);
            }
        }
        return matches.length ? matches.join("; ") : "นอกพื้นที่อ้างอิง / พื้นที่ทั่วไป";
    }

    function fmtDist(m) {
        return m >= 1000 ? `${(m / 1000).toFixed(3)} กม. (${Math.round(m).toLocaleString()} ม.)` : `${m.toFixed(1)} ม.`;
    }

    function fmtTime(hours) {
        const mins = Math.round(hours * 60);
        if (mins < 60) return `${mins} นาที`;
        const h = Math.floor(mins / 60);
        const m = mins % 60;
        return `${h} ชม. ${m} นาที`;
    }

    function calcBearing(p1, p2) {
        const toRad = d => d * Math.PI / 180;
        const toDeg = r => r * 180 / Math.PI;
        const lat1 = toRad(p1[0]), lat2 = toRad(p2[0]);
        const dLon = toRad(p2[1] - p1[1]);
        const y = Math.sin(dLon) * Math.cos(lat2);
        const x = Math.cos(lat1) * Math.sin(lat2) - Math.sin(lat1) * Math.cos(lat2) * Math.cos(dLon);
        return (toDeg(Math.atan2(y, x)) + 360) % 360;
    }

    // Spherical excess geodesic area in square meters (WGS84 approx)
    function calcGeodesicArea(latlngs) {
        if (latlngs.length < 3) return 0;
        const R = 6378137;
        const toRad = d => d * Math.PI / 180;
        let area = 0;
        for (let i = 0; i < latlngs.length; i++) {
            const p1 = latlngs[i];
            const p2 = latlngs[(i + 1) % latlngs.length];
            area += toRad(p2[1] - p1[1]) * (2 + Math.sin(toRad(p1[0])) + Math.sin(toRad(p2[0])));
        }
        return Math.abs(area * R * R / 2.0);
    }

    function fmtThaiArea(sqm) {
        const totalSqWah = sqm / 4.0;
        const rai = Math.floor(totalSqWah / 400);
        const remAfterRai = totalSqWah - rai * 400;
        const ngan = Math.floor(remAfterRai / 100);
        const wah = remAfterRai - ngan * 100;
        return `${rai.toLocaleString()} ไร่ ${ngan} งาน ${wah.toFixed(1)} ตร.วา`;
    }

    function redraw() {
        measureLayerGroup.clearLayers();
        routeOverlayGroup.clearLayers();
        lastRouteData = null;
        routeRequestSeq++;
        btnUndo.disabled = mode === "CIRCLE" ? !circleCenter : points.length === 0;
        btnCopy.disabled = true;
        btnExportCsv.disabled = true;
        thaiAreaBox.classList.add("d-none");
        travelTimeBox.classList.add("d-none");
        lastSummaryText = "";

        if (mode === "CIRCLE") {
            resultModeLabel.textContent = "พื้นที่วงกลมและรัศมี (Circle)";
            if (!circleCenter) {
                primaryResult.textContent = "0.00 ตร.ม.";
                secondaryResult.textContent = "คลิกบนแผนที่เพื่อวางจุดกึ่งกลางวงกลม";
                segmentList.innerHTML = `<div class="text-center text-muted py-2">ยังไม่มีจุดศูนย์กลาง</div>`;
                return;
            }
            const r = Math.max(10, parseFloat(radiusInput.value) || 500);
            const area = Math.PI * r * r;
            const circum = 2 * Math.PI * r;
            L.circleMarker(circleCenter, { renderer: canvasRenderer, radius: 6, color: "#fff", fillColor: "#10b981", fillOpacity: 1, weight: 2 }).addTo(measureLayerGroup);
            L.circle(circleCenter, { renderer: canvasRenderer, radius: r, color: "#10b981", fillColor: "#10b981", fillOpacity: 0.18, weight: 2 }).addTo(measureLayerGroup);

            primaryResult.textContent = area >= 1_000_000
                ? `${(area / 1_000_000).toFixed(3)} ตร.กม.`
                : `${Math.round(area).toLocaleString()} ตร.ม.`;
            secondaryResult.textContent = `รัศมี: ${fmtDist(r)} • เส้นผ่านศูนย์กลาง: ${fmtDist(r * 2)}`;
            thaiAreaBox.classList.remove("d-none");
            thaiAreaText.textContent = fmtThaiArea(area);
            perimeterText.textContent = `เส้นรอบวง: ${fmtDist(circum)}`;
            segmentList.innerHTML = `<div class="p-2 rounded bg-dark bg-opacity-25">ศูนย์กลาง (${coordFormat}): <strong>${formatCoord(circleCenter[0], circleCenter[1])}</strong><div class="text-muted" style="font-size:0.72rem;">ตำแหน่ง: ${findLocationContext(circleCenter[0], circleCenter[1])}</div></div>`;
            lastSummaryText = `วงกลม รัศมี ${r} ม. | ศูนย์กลาง ${formatCoord(circleCenter[0], circleCenter[1])} | พื้นที่ ${Math.round(area).toLocaleString()} ตร.ม. (${fmtThaiArea(area)})`;
            btnCopy.disabled = false;
            btnExportCsv.disabled = false;
            return;
        }

        points.forEach((pt, idx) => {
            L.circleMarker(pt, {
                renderer: canvasRenderer,
                radius: 6,
                color: "#fff",
                fillColor: idx === 0 ? "#10b981" : "#38bdf8",
                fillOpacity: 1,
                weight: 2
            }).addTo(measureLayerGroup).bindTooltip(`จุดที่ ${idx + 1}: ${formatCoord(pt[0], pt[1])}`, { direction: "top" });
        });

        if (mode === "DISTANCE") {
            resultModeLabel.textContent = routeMethod === "STRAIGHT" ? "ระยะทางเส้นตรง (Air-line)" : "ระยะทางตามพื้นดิน / ถนน";
            if (points.length === 0) {
                primaryResult.textContent = "0.00 ม.";
                secondaryResult.textContent = "คลิกบนแผนที่ หรือค้นหาปลายทางเพื่อวัดระยะ";
                segmentList.innerHTML = `<div class="text-center text-muted py-2">ยังไม่มีจุดวัด</div>`;
                return;
            }
            let totalM = 0;
            const segHtml = [];
            for (let i = 1; i < points.length; i++) {
                const segM = map.distance(points[i - 1], points[i]);
                const brg = calcBearing(points[i - 1], points[i]);
                totalM += segM;
                segHtml.push(`
                    <div class="p-1 px-2 rounded bg-dark bg-opacity-25">
                        <div class="d-flex justify-content-between">
                            <span>ช่วง ${i} → ${i + 1} (${Math.round(brg)}°)</span>
                            <strong class="text-info">${fmtDist(segM)}</strong>
                        </div>
                        <div class="text-muted" style="font-size:0.7rem;">จุด ${i + 1}: ${formatCoord(points[i][0], points[i][1])}</div>
                    </div>
                `);
            }

            if (points.length >= 2) {
                if (routeMethod === "STRAIGHT") {
                    L.polyline(points, { renderer: canvasRenderer, color: "#38bdf8", weight: 3 }).addTo(measureLayerGroup);
                } else {
                    L.polyline(points, { renderer: canvasRenderer, color: "#38bdf8", weight: 2, dashArray: "5,6", opacity: 0.45 }).addTo(routeOverlayGroup);
                }
            }

            primaryResult.textContent = fmtDist(totalM);
            secondaryResult.textContent = points.length >= 2 && routeMethod !== "STRAIGHT"
                ? `กำลังคำนวณเส้นทางตามพื้นดิน... (เส้นตรง ${fmtDist(totalM)})`
                : `จำนวน ${points.length} จุด (${Math.max(0, points.length - 1)} ช่วง)`;
            segmentList.innerHTML = segHtml.length
                ? `<div class="p-1 px-2 rounded bg-dark bg-opacity-25 text-muted" style="font-size:0.7rem;">จุด 1: ${formatCoord(points[0][0], points[0][1])}</div>` + segHtml.join("")
                : `<div class="p-1 px-2 rounded bg-dark bg-opacity-25 text-muted" style="font-size:0.7rem;">จุด 1: ${formatCoord(points[0][0], points[0][1])} (คลิกจุดที่ 2 หรือค้นหาปลายทาง)</div>`;
            if (totalM > 0) {
                travelTimeBox.classList.remove("d-none");
                walkTimeText.textContent = fmtTime((totalM / 1000) / 4);
                driveTimeText.textContent = fmtTime((totalM / 1000) / 40);
                lastSummaryText = `ระยะทางรวม: ${fmtDist(totalM)} (${points.length} จุด)`;
                btnCopy.disabled = false;
                btnExportCsv.disabled = false;
            }

            if (points.length >= 2 && routeMethod !== "STRAIGHT") {
                const reqSeq = routeRequestSeq;
                const profile = routeMethod === "ROAD_FOOT" ? "foot" : "driving";
                fetchRoadRoute(points, profile, totalM, reqSeq);
            }
            return;
        }

        // AREA mode
        resultModeLabel.textContent = "ขนาดพื้นที่ (Area)";
        if (points.length === 0) {
            primaryResult.textContent = "0.00 ตร.ม.";
            secondaryResult.textContent = "คลิกอย่างน้อย 3 จุดบนแผนที่เพื่อคำนวณพื้นที่";
            segmentList.innerHTML = `<div class="text-center text-muted py-2">ยังไม่มีจุดวัด</div>`;
            return;
        }
        if (points.length === 2) {
            L.polyline(points, { renderer: canvasRenderer, color: "#f59e0b", weight: 2, dashArray: "5,5" }).addTo(measureLayerGroup);
        } else if (points.length >= 3) {
            L.polygon(points, { renderer: canvasRenderer, color: "#f59e0b", fillColor: "#f59e0b", fillOpacity: 0.2, weight: 2 }).addTo(measureLayerGroup);
        }

        const area = calcGeodesicArea(points);
        let perim = 0;
        for (let i = 0; i < points.length; i++) {
            if (points.length >= 2 && (i < points.length - 1 || points.length >= 3)) {
                perim += map.distance(points[i], points[(i + 1) % points.length]);
            }
        }

        if (points.length < 3) {
            primaryResult.textContent = "0.00 ตร.ม.";
            secondaryResult.textContent = `วางแล้ว ${points.length}/3 จุด (ต้องการอย่างน้อย 3 จุด)`;
            segmentList.innerHTML = points.map((p, i) => `<div class="p-1 px-2 rounded bg-dark bg-opacity-25">จุด ${i + 1}: ${formatCoord(p[0], p[1])}</div>`).join("");
        } else {
            primaryResult.textContent = area >= 1_000_000
                ? `${(area / 1_000_000).toFixed(3)} ตร.กม.`
                : `${Math.round(area).toLocaleString()} ตร.ม.`;
            secondaryResult.textContent = `${(area / 1_000_000).toFixed(4)} ตร.กม. • ${points.length} มุม`;
            thaiAreaBox.classList.remove("d-none");
            thaiAreaText.textContent = fmtThaiArea(area);
            perimeterText.textContent = `ความยาวรอบรูป: ${fmtDist(perim)}`;
            segmentList.innerHTML = points.map((p, i) => `<div class="p-1 px-2 rounded bg-dark bg-opacity-25">มุม ${i + 1}: ${formatCoord(p[0], p[1])}<div class="text-muted" style="font-size:0.68rem;">${findLocationContext(p[0], p[1])}</div></div>`).join("");
            lastSummaryText = `พื้นที่: ${Math.round(area).toLocaleString()} ตร.ม. (${fmtThaiArea(area)}) | รอบรูป: ${fmtDist(perim)}`;
            btnCopy.disabled = false;
            btnExportCsv.disabled = false;
        }
    }

    function clearMeasure() {
        points = [];
        circleCenter = null;
        redraw();
    }

    document.querySelectorAll("input[name=measureMode]").forEach((radio) => {
        radio.addEventListener("change", () => {
            mode = radio.value;
            clearMeasure();
            circleWrap.classList.toggle("d-none", mode !== "CIRCLE");
            distanceRoutingControls?.classList.toggle("d-none", mode !== "DISTANCE");
            if (mode === "DISTANCE") {
                mapHintText.textContent = "โหมดวัดระยะ: คลิกบนแผนที่ หรือค้นหาปลายทางเพื่อวัดระยะตามพื้นดิน";
            } else if (mode === "AREA") {
                mapHintText.textContent = "โหมดหาพื้นที่: คลิกอย่างน้อย 3 จุดเพื่อสร้างรูปหลายเหลี่ยม";
            } else {
                mapHintText.textContent = "โหมดวงกลม: คลิกวางจุดกึ่งกลางแล้วปรับรัศมี";
            }
        });
    });

    routeMethodSelect?.addEventListener("change", () => {
        routeMethod = routeMethodSelect.value;
        redraw();
    });

    function setCircleRadius(val) {
        const r = Math.max(10, Math.min(100000, parseInt(val, 10) || 500));
        radiusInput.value = r;
        radiusRange.value = Math.min(20000, r);
        radiusBadge.textContent = r >= 1000 ? `${(r / 1000).toFixed(2)} กม.` : `${r.toLocaleString()} ม.`;
        if (mode === "CIRCLE") redraw();
    }
    radiusRange.addEventListener("input", () => setCircleRadius(radiusRange.value));
    radiusInput.addEventListener("input", () => setCircleRadius(radiusInput.value));

    document.getElementById("btnClearMeasure").addEventListener("click", clearMeasure);
    btnUndo.addEventListener("click", () => {
        if (mode === "CIRCLE") {
            circleCenter = null;
        } else if (points.length > 0) {
            points.pop();
        }
        redraw();
    });

    btnCopy.addEventListener("click", async () => {
        if (!lastSummaryText) return;
        try {
            await navigator.clipboard.writeText(lastSummaryText);
            window.showGpsToast("คัดลอกผลการวัดแล้ว", "success");
        } catch (_e) {
            window.showGpsToast(lastSummaryText, "info");
        }
    });

    map.on("click", (e) => {
        const { lat, lng } = e.latlng;
        if (mode === "CIRCLE") {
            circleCenter = [lat, lng];
        } else {
            points.push([lat, lng]);
        }
        redraw();
    });

    coordSelect?.addEventListener("change", () => {
        coordFormat = coordSelect.value;
        redraw();
    });

    btnFullscreen?.addEventListener("click", async () => {
        try {
            if (!document.fullscreenElement) {
                await (layoutRoot || document.documentElement).requestFullscreen();
                btnFullscreen.innerHTML = `<i class="bi bi-fullscreen-exit"></i>`;
                btnFullscreen.title = "ออกจากเต็มหน้าจอ";
            } else {
                await document.exitFullscreen();
                btnFullscreen.innerHTML = `<i class="bi bi-arrows-fullscreen"></i>`;
                btnFullscreen.title = "ขยายเต็มหน้าจอ";
            }
        } catch (_e) {
            layoutRoot?.classList.toggle("position-fixed");
            layoutRoot?.classList.toggle("top-0");
            layoutRoot?.classList.toggle("start-0");
            layoutRoot?.classList.toggle("w-100");
            layoutRoot?.classList.toggle("h-100");
            if (layoutRoot) layoutRoot.style.zIndex = layoutRoot.classList.contains("position-fixed") ? "1060" : "";
        }
        setTimeout(() => map.invalidateSize(), 200);
    });
    document.addEventListener("fullscreenchange", () => {
        const isFs = Boolean(document.fullscreenElement);
        if (btnFullscreen) {
            btnFullscreen.innerHTML = isFs ? `<i class="bi bi-fullscreen-exit"></i>` : `<i class="bi bi-arrows-fullscreen"></i>`;
        }
        setTimeout(() => map.invalidateSize(), 200);
    });

    btnExportCsv?.addEventListener("click", () => {
        const csvEsc = (v) => `"${String(v ?? "").replace(/"/g, "\"\"")}"`;
        const refLabel = refSelect?.selectedOptions?.[0]?.textContent?.trim() || "-";
        const rows = [
            ["สรุปผลการวัดระยะ / หาพื้นที่"],
            ["โหมด", mode, "วิธีคำนวณ", mode === "DISTANCE" ? routeMethod : "-", "ระบบพิกัด", coordFormat, "รอบการฝึกอ้างอิง", refLabel],
            ["ผลลัพธ์หลัก", primaryResult.textContent, "รายละเอียด", secondaryResult.textContent, "ระยะตามเส้นทาง (เมตร)", lastRouteData ? Number(lastRouteData.distance_meters).toFixed(2) : "-", "มาตราไทย", thaiAreaBox.classList.contains("d-none") ? "-" : thaiAreaText.textContent],
            [],
            ["ลำดับ", "จุด", "Latitude", "Longitude", "MGRS", "ระยะช่วงเส้นตรง (เมตร)", "มุมทิศ (องศา)", "พื้นที่ / ตำแหน่งที่ตั้ง"]
        ];

        if (mode === "CIRCLE" && circleCenter) {
            const r = Math.max(10, parseFloat(radiusInput.value) || 500);
            rows.push([1, "ศูนย์กลางวงกลม", circleCenter[0].toFixed(6), circleCenter[1].toFixed(6), toMgrs(circleCenter[0], circleCenter[1]), r.toFixed(2), "-", findLocationContext(circleCenter[0], circleCenter[1])]);
        } else {
            points.forEach((pt, idx) => {
                const segM = idx > 0 ? map.distance(points[idx - 1], pt).toFixed(2) : "0.00";
                const brg = idx > 0 ? Math.round(calcBearing(points[idx - 1], pt)) : "-";
                rows.push([
                    idx + 1,
                    `จุดที่ ${idx + 1}`,
                    pt[0].toFixed(6),
                    pt[1].toFixed(6),
                    toMgrs(pt[0], pt[1]),
                    segM,
                    brg,
                    findLocationContext(pt[0], pt[1])
                ]);
            });
        }

        const csvContent = "\uFEFF" + rows.map(r => r.map(csvEsc).join(",")).join("\r\n");
        const blob = new Blob([csvContent], { type: "text/csv;charset=utf-8;" });
        const url = URL.createObjectURL(blob);
        const a = document.createElement("a");
        a.href = url;
        a.download = `measurement_${mode.toLowerCase()}_${new Date().toISOString().slice(0, 19).replace(/[:T]/g, "-")}.csv`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
        window.showGpsToast("ส่งออกไฟล์ CSV เรียบร้อยแล้ว", "success");
    });

    function focusMyLocation(silent = false) {
        if (!navigator.geolocation) {
            if (!silent) window.showGpsToast("เบราว์เซอร์ไม่รองรับ GPS", "warning");
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                const lat = pos.coords.latitude;
                const lng = pos.coords.longitude;
                myCurrentLocation = [lat, lng];
                selfMarkerGroup.clearLayers();
                L.circleMarker([lat, lng], {
                    renderer: canvasRenderer, radius: 8, color: "#fff", fillColor: "#06b6d4", fillOpacity: 1, weight: 2
                }).addTo(selfMarkerGroup).bindPopup(`<strong>📍 ตำแหน่งปัจจุบันของคุณ</strong><br>${formatCoord(lat, lng)}`);
                map.flyTo([lat, lng], 16);
                if (!silent) window.showGpsToast("เลื่อนแผนที่ไปยังตำแหน่งปัจจุบันแล้ว", "info");
            },
            () => {
                if (!silent) window.showGpsToast("ไม่สามารถดึงพิกัดปัจจุบันได้", "warning");
            },
            { enableHighAccuracy: true, timeout: 8000 }
        );
    }

    document.getElementById("btnMyLocation").addEventListener("click", () => focusMyLocation(false));

    async function loadReferenceSessionPlan(autoFit = false) {
        refPlanLayerGroup.clearLayers();
        refAreasCache = [];
        const sid = refSelect?.value || "";
        if (!sid) return;
        try {
            const res = await fetch(`api/v1/tracking/tactical-plan.php?session_id=${encodeURIComponent(sid)}`);
            if (!res.ok) return;
            const json = await res.json();
            if (!json.success || !Array.isArray(json.data)) return;
            refAreasCache = json.data;
            json.data.forEach((a) => {
                if (!a.geometry) return;
                const st = a.style || {};
                const color = st.color || "#06b6d4";
                const iconChar = st.icon || "";
                L.geoJSON(a.geometry, {
                    renderer: canvasRenderer,
                    style: { color, weight: a.geometry.type === "LineString" ? 3 : 2, fillColor: color, fillOpacity: 0.12, dashArray: "6,4" },
                    pointToLayer: (_f, latlng) => {
                        if (iconChar) {
                            return L.marker(latlng, {
                                icon: L.divIcon({
                                    className: "tactical-symbol-marker",
                                    html: `<div style="background:${color};color:#fff;border:2px solid #fff;border-radius:50%;width:26px;height:26px;display:flex;align-items:center;justify-content:center;font-size:13px;box-shadow:0 2px 5px rgba(0,0,0,0.4);">${String(iconChar).replace(/</g, "&lt;")}</div>`,
                                    iconSize: [26, 26], iconAnchor: [13, 13]
                                })
                            });
                        }
                        return L.circleMarker(latlng, { renderer: canvasRenderer, radius: 5, color, fillColor: color, fillOpacity: 0.65 });
                    }
                }).addTo(refPlanLayerGroup).bindTooltip(`${iconChar ? iconChar + " " : ""}${String(a.area_name).replace(/</g, "&lt;")}`);
            });
            if (autoFit && refPlanLayerGroup.getLayers().length > 0 && refPlanLayerGroup.getBounds) {
                const b = refPlanLayerGroup.getBounds();
                if (b.isValid()) map.fitBounds(b.pad(0.2));
            }
        } catch (_e) {}
    }

    refSelect?.addEventListener("change", () => loadReferenceSessionPlan(true));

    function buildMeasureGeoJson3D() {
        const features = [];
        if (mode === "CIRCLE" && circleCenter) {
            const r = Math.max(10, parseFloat(radiusInput.value) || 500);
            const ring = [];
            for (let i = 0; i <= 48; i++) {
                const ang = (i / 48) * 2 * Math.PI;
                const dLat = (r * Math.cos(ang)) / 111320;
                const dLon = (r * Math.sin(ang)) / (111320 * Math.cos(circleCenter[0] * Math.PI / 180));
                ring.push([circleCenter[1] + dLon, circleCenter[0] + dLat]);
            }
            features.push({ type: "Feature", geometry: { type: "Polygon", coordinates: [ring] }, properties: { color: "#10b981" } });
            features.push({ type: "Feature", geometry: { type: "Point", coordinates: [circleCenter[1], circleCenter[0]] }, properties: { color: "#10b981" } });
        } else {
            points.forEach((p, idx) => {
                features.push({ type: "Feature", geometry: { type: "Point", coordinates: [p[1], p[0]] }, properties: { color: idx === 0 ? "#10b981" : "#38bdf8", label: `จุด ${idx + 1}` } });
            });
            if (mode === "DISTANCE" && points.length >= 2) {
                const coords3d = (routeMethod !== "STRAIGHT" && lastRouteData?.geometry?.coordinates?.length >= 2)
                    ? lastRouteData.geometry.coordinates
                    : points.map(p => [p[1], p[0]]);
                const color3d = (routeMethod !== "STRAIGHT" && lastRouteData && !lastRouteData.fallback) ? "#10b981" : "#38bdf8";
                features.push({ type: "Feature", geometry: { type: "LineString", coordinates: coords3d }, properties: { color: color3d } });
            } else if (mode === "AREA" && points.length >= 3) {
                const ring = points.map(p => [p[1], p[0]]);
                ring.push(ring[0]);
                features.push({ type: "Feature", geometry: { type: "Polygon", coordinates: [ring] }, properties: { color: "#f59e0b" } });
            }
        }
        refAreasCache.filter(a => a.geometry).forEach(a => {
            features.push({ type: "Feature", geometry: a.geometry, properties: { label: a.area_name, color: a.style?.color || "#06b6d4" } });
        });
        livePersonnelCache.forEach(p => {
            const lat = parseFloat(p.latitude);
            const lng = parseFloat(p.longitude);
            if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
            const st = String(p.computed_status || "OFFLINE").toUpperCase();
            const c = st === "ONLINE" || st === "LIVE" ? "#3b82f6" : (st === "LOGOUT" ? "#ef4444" : "#f59e0b");
            features.push({
                type: "Feature",
                geometry: { type: "Point", coordinates: [lng, lat] },
                properties: { label: formatPersonnelName(p), color: c }
            });
        });
        return { type: "FeatureCollection", features };
    }

    const map3dCtrl = window.Map3DHelper ? window.Map3DHelper.attach({
        leafletMap: map,
        mapEl: document.getElementById("map"),
        containerEl: document.querySelector(".map-container"),
        buttonEl: document.getElementById("btnToggle3D"),
        getGeoJson: buildMeasureGeoJson3D,
        on3DClick: (lat, lng) => {
            if (mode === "CIRCLE") {
                circleCenter = [lat, lng];
            } else {
                points.push([lat, lng]);
            }
            redraw();
        }
    }) : null;

    const origRedraw = redraw;
    redraw = function () {
        origRedraw();
        map3dCtrl?.sync();
    };

    async function fetchRoadRoute(routePts, profile, straightTotalM, reqSeq) {
        try {
            const res = await fetch("api/v1/tracking/route.php", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ points: routePts, profile })
            });
            const json = await res.json();
            if (reqSeq !== routeRequestSeq || mode !== "DISTANCE") return;
            if (!res.ok || !json.success || !json.data) {
                secondaryResult.textContent = `ไม่พบข้อมูลเส้นทาง (ใช้ระยะเส้นตรง ${fmtDist(straightTotalM)})`;
                return;
            }
            const data = json.data;
            lastRouteData = data;
            routeOverlayGroup.clearLayers();

            if (data.geometry) {
                L.geoJSON(data.geometry, {
                    style: {
                        color: data.fallback ? "#f59e0b" : "#10b981",
                        weight: 5,
                        opacity: 0.9,
                        dashArray: data.fallback ? "6,6" : null
                    }
                }).addTo(routeOverlayGroup);
            }

            const roadM = Number(data.distance_meters) || straightTotalM;
            const durSec = Number(data.duration_seconds) || 0;
            primaryResult.textContent = fmtDist(roadM);
            if (data.fallback) {
                secondaryResult.textContent = `ไม่พบถนนเชื่อมต่อ • ใช้ระยะเส้นตรง (${routePts.length} จุด)`;
            } else {
                const modeLabel = profile === "foot" ? "เดินเท้าตามทาง" : "ตามถนนรถยนต์";
                secondaryResult.textContent = `${modeLabel} • เส้นตรง ${fmtDist(straightTotalM)}`;
            }

            travelTimeBox.classList.remove("d-none");
            if (profile === "foot") {
                walkTimeText.textContent = durSec > 0 ? fmtTime(durSec / 3600) : fmtTime((roadM / 1000) / 4);
                driveTimeText.textContent = fmtTime((roadM / 1000) / 40);
            } else {
                walkTimeText.textContent = fmtTime((roadM / 1000) / 4);
                driveTimeText.textContent = durSec > 0 ? fmtTime(durSec / 3600) : fmtTime((roadM / 1000) / 40);
            }

            if (Array.isArray(data.legs) && data.legs.length === routePts.length - 1) {
                const segHtml = [`<div class="p-1 px-2 rounded bg-dark bg-opacity-25 text-muted" style="font-size:0.7rem;">จุด 1: ${formatCoord(routePts[0][0], routePts[0][1])}</div>`];
                data.legs.forEach((leg, i) => {
                    const legM = Number(leg.distance_meters) || 0;
                    const legMin = Math.max(1, Math.round((Number(leg.duration_seconds) || 0) / 60));
                    const brg = calcBearing(routePts[i], routePts[i + 1]);
                    segHtml.push(`
                        <div class="p-1 px-2 rounded bg-dark bg-opacity-25">
                            <div class="d-flex justify-content-between">
                                <span>ช่วง ${i + 1} → ${i + 2} (${Math.round(brg)}°)</span>
                                <strong class="text-success">${fmtDist(legM)}</strong>
                            </div>
                            <div class="d-flex justify-content-between text-muted" style="font-size:0.68rem;">
                                <span>~${legMin} นาที</span>
                                <span>${formatCoord(routePts[i + 1][0], routePts[i + 1][1])}</span>
                            </div>
                        </div>
                    `);
                });
                segmentList.innerHTML = segHtml.join("");
            }

            lastSummaryText = `ระยะทางตามเส้นทาง: ${fmtDist(roadM)} (เส้นตรง ${fmtDist(straightTotalM)}, ${routePts.length} จุด)`;
            map3dCtrl?.sync();
        } catch (_err) {
            if (reqSeq === routeRequestSeq && mode === "DISTANCE") {
                secondaryResult.textContent = `เชื่อมต่อระบบเส้นทางไม่ได้ • แสดงระยะเส้นตรง (${fmtDist(straightTotalM)})`;
            }
        }
    }

    async function searchPlaces() {
        const q = (placeSearchInput?.value || "").trim();
        if (q.length < 2) {
            window.showGpsToast("กรุณาพิมพ์ชื่อสถานที่อย่างน้อย 2 ตัวอักษร", "warning");
            return;
        }
        placeSearchResults.classList.remove("d-none");
        placeSearchResults.innerHTML = `<div class="list-group-item bg-dark text-muted py-2 text-center">กำลังค้นหา...</div>`;
        try {
            const res = await fetch(`api/v1/tracking/search-place.php?q=${encodeURIComponent(q)}`);
            const json = await res.json();
            const items = json?.data || [];
            if (!res.ok || !json.success || items.length === 0) {
                placeSearchResults.innerHTML = `<div class="list-group-item bg-dark text-muted py-2 text-center">ไม่พบสถานที่ที่ค้นหา</div>`;
                return;
            }
            placeSearchResults.innerHTML = "";
            items.forEach((item) => {
                const btn = document.createElement("button");
                btn.type = "button";
                btn.className = "list-group-item list-group-item-action bg-dark text-light border-secondary py-1 px-2 text-start";
                btn.innerHTML = `<div class="fw-semibold text-truncate">${item.name}</div><div class="text-muted" style="font-size:0.68rem;">${item.lat.toFixed(5)}, ${item.lng.toFixed(5)}</div>`;
                btn.addEventListener("click", () => {
                    if (mode !== "DISTANCE") {
                        document.getElementById("modeDistance").checked = true;
                        mode = "DISTANCE";
                        circleWrap.classList.add("d-none");
                        distanceRoutingControls?.classList.remove("d-none");
                        points = [];
                    }
                    if (points.length === 0 && myCurrentLocation) {
                        points = [myCurrentLocation, [item.lat, item.lng]];
                        window.showGpsToast(`วัดระยะจากตำแหน่งปัจจุบัน → ${item.name.split(",")[0]}`, "success");
                    } else {
                        points.push([item.lat, item.lng]);
                        if (points.length === 1) {
                            window.showGpsToast("ปักหมุดปลายทางแล้ว คลิกจุดเริ่มต้นหรือเปิด GPS", "info");
                        }
                    }
                    placeSearchResults.classList.add("d-none");
                    redraw();
                    if (points.length >= 2) {
                        map.fitBounds(L.latLngBounds(points), { padding: [50, 50], maxZoom: 15 });
                    } else {
                        map.flyTo([item.lat, item.lng], 15);
                    }
                });
                placeSearchResults.appendChild(btn);
            });
        } catch (_err) {
            placeSearchResults.innerHTML = `<div class="list-group-item bg-dark text-danger py-2 text-center">ค้นหาไม่สำเร็จ</div>`;
        }
    }

    btnPlaceSearch?.addEventListener("click", searchPlaces);
    placeSearchInput?.addEventListener("keydown", (e) => {
        if (e.key === "Enter") {
            e.preventDefault();
            searchPlaces();
        }
    });

    function escapeHtmlGeo(val) {
        return String(val ?? "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
    }

    function formatPersonnelName(p) {
        const rank = String(p?.rank || "").trim();
        const fullName = String(p?.full_name || "").trim();
        if (!rank) return fullName || "กำลังพล";
        if (!fullName) return rank;
        if (fullName === rank || fullName.startsWith(rank + " ")) return fullName;
        return `${rank} ${fullName}`;
    }

    window.addMeasurePointFromPersonnel = function (lat, lng, label) {
        const ptLat = parseFloat(lat);
        const ptLng = parseFloat(lng);
        if (!Number.isFinite(ptLat) || !Number.isFinite(ptLng)) return;
        if (mode === "CIRCLE") {
            circleCenter = [ptLat, ptLng];
        } else {
            if (points.length === 0 && myCurrentLocation) {
                points = [myCurrentLocation, [ptLat, ptLng]];
            } else {
                points.push([ptLat, ptLng]);
            }
        }
        map.closePopup();
        redraw();
        window.showGpsToast(`เพิ่มจุดวัด: ${label || formatCoord(ptLat, ptLng)}`, "success");
    };

    async function loadLivePersonnel() {
        try {
            const res = await fetch("api/v1/tracking/live-locations.php?include_viewer=1");
            if (!res.ok) return;
            const json = await res.json();
            if (!json.success || !json.data) return;
            const list = Array.isArray(json.data.personnel) ? json.data.personnel : [];
            livePersonnelCache = list;
            personnelLayerGroup.clearLayers();

            list.forEach((p) => {
                const lat = parseFloat(p.latitude);
                const lng = parseFloat(p.longitude);
                if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

                const status = String(p.computed_status || "OFFLINE").toUpperCase();
                const color = status === "ONLINE" || status === "LIVE"
                    ? "#3b82f6"
                    : (status === "LOGOUT" ? "#ef4444" : "#f59e0b");
                const displayName = formatPersonnelName(p);
                const speedKmh = p.speed ? (Number(p.speed) * 3.6).toFixed(1) : "0.0";
                const mgrsText = window.MGRSConverter ? window.MGRSConverter.forward(lat, lng, true) : "-";

                const marker = L.circleMarker([lat, lng], {
                    renderer: canvasRenderer,
                    radius: 7,
                    color: "#ffffff",
                    weight: 2,
                    fillColor: color,
                    fillOpacity: 0.95
                }).addTo(personnelLayerGroup);

                marker.bindTooltip(escapeHtmlGeo(displayName), {
                    permanent: true,
                    direction: "top",
                    offset: [0, -8],
                    className: "bg-dark text-light border border-secondary px-1 py-0 rounded"
                });

                marker.bindPopup(`
                    <div style="font-size:12.5px; line-height:1.45; min-width:200px; color:#1e293b;">
                        <strong style="font-size:13.5px; color:#0f172a;">${escapeHtmlGeo(displayName)}</strong><br/>
                        ${p.personnel_id ? `รหัส: <strong>${escapeHtmlGeo(p.personnel_id)}</strong><br/>` : ""}
                        ${p.unit_name ? `สังกัด: ${escapeHtmlGeo(p.unit_name)}<br/>` : ""}
                        สถานะ: <strong style="color:${color};">${escapeHtmlGeo(status)}</strong> (${speedKmh} กม./ชม.)<br/>
                        พิกัด: <span style="font-family:monospace;">${lat.toFixed(6)}, ${lng.toFixed(6)}</span><br/>
                        MGRS: <strong style="color:#b45309; font-family:monospace;">${escapeHtmlGeo(mgrsText)}</strong>
                        <div style="margin-top:8px; padding-top:6px; border-top:1px solid #e2e8f0;">
                            <button type="button" data-lat="${lat}" data-lng="${lng}" data-label="${escapeHtmlGeo(displayName)}"
                                onclick="window.addMeasurePointFromPersonnel(this.dataset.lat, this.dataset.lng, this.dataset.label)"
                                style="width:100%; background:#0284c7; color:#fff; border:none; border-radius:6px; padding:5px 8px; font-size:12px; cursor:pointer; font-weight:600;">
                                📏 ใช้เป็นจุดวัดระยะ / พื้นที่
                            </button>
                        </div>
                    </div>
                `);
            });
            map3dCtrl?.sync();
        } catch (_err) {
            // Keep existing markers on transient polling errors
        }
    }

    loadReferenceSessionPlan(false);
    loadLivePersonnel();
    setInterval(loadLivePersonnel, 10000);
    focusMyLocation(true);
    redraw();
</script>
';
require_once __DIR__ . '/../src/Views/sb_layout_foot.php';
?>
