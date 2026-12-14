<section id="tab-tactical-map" class="admin-tab-pane active">
    <div class="data-card">
        <div class="data-card-header" style="flex-wrap: wrap; gap: 0.75rem;">
            <div>
                <h2>วางแผนการฝึกทางยุทธวิธี (Tactical Training Planner)</h2>
                <span style="font-size: 0.8rem; color: #0d6efd;">กำหนดแผนการฝึก วาดเส้นทาง พื้นที่ ปักหมุด/สัญลักษณ์ยุทธวิธี และแสดงผลบนแผนที่ Realtime</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span id="badgeStep1" class="badge bg-primary px-2 py-1">Step 1: เลือกรอบการฝึก</span>
                <span class="text-muted">→</span>
                <span id="badgeStep2" class="badge bg-secondary px-2 py-1">Step 2: Canvas วางแผน</span>
            </div>
        </div>

        <!-- STEP 1: SELECT TRAINING SESSION -->
        <div id="plannerStep1" class="mt-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h5 class="mb-0 fw-semibold">ขั้นที่ 1: เลือกรอบการฝึกทางยุทธวิธี (Training Sessions)</h5>
                <button id="btnRefreshPlannerSessions" class="btn btn-secondary btn-sm">🔄 โหลดรอบการฝึกใหม่</button>
            </div>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>ชื่อรอบการฝึก</th>
                            <th>ตัวย่อ</th>
                            <th>รหัสลับ</th>
                            <th>วันเวลาเริ่ม - สิ้นสุด</th>
                            <th>กำลังพล</th>
                            <th>สถานะ</th>
                            <th>ดำเนินการ</th>
                        </tr>
                    </thead>
                    <tbody id="plannerSessionsBody">
                        <tr><td colspan="8" style="text-align: center; padding: 2rem;">กำลังโหลดรอบการฝึก...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- STEP 2: CANVAS PLANNER -->
        <div id="plannerStep2" class="d-none mt-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 p-2 mb-3 rounded border border-info border-opacity-50" style="background: rgba(6, 182, 212, 0.08);">
                <div>
                    <div class="fw-bold text-primary" id="plannerSelectedTitle">-</div>
                    <div class="small text-muted" id="plannerSelectedMeta">-</div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <button id="btnBackToPlannerStep1" class="btn btn-secondary btn-sm">← เปลี่ยนรอบการฝึก (Step 1)</button>
                    <button id="btnImportKmlKmz" class="btn btn-info text-dark fw-semibold btn-sm">📥 นำเข้า KML / KMZ</button>
                    <a id="btnExportPlannerGeojson" href="../api/v1/admin/areas.php?format=geojson" class="btn btn-secondary btn-sm">📤 ส่งออก GeoJSON</a>
                </div>
            </div>

            <!-- Tactical Canvas Toolbar -->
            <div class="p-2 mb-2 rounded border d-flex flex-wrap align-items-center justify-content-between gap-2" style="background: #f8fafc;">
                <div class="d-flex flex-wrap align-items-center gap-1">
                    <span class="small fw-semibold text-muted me-1">เครื่องมือ Canvas:</span>
                    <button type="button" class="btn btn-sm btn-outline-primary planner-tool-btn active" data-tool="draw">✋ เลือก / ใช้เครื่องมือแผนที่</button>
                    <button type="button" class="btn btn-sm btn-outline-success planner-tool-btn" data-tool="freehand">✏️ วาดอิสระ (Freehand)</button>
                    <button type="button" class="btn btn-sm btn-outline-danger planner-tool-btn" data-tool="marker">📍 ปักหมุด / สัญลักษณ์</button>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" id="btnToggle3DAdmin" class="btn btn-sm btn-outline-warning fw-semibold">3D</button>
                    <div id="plannerSymbolPicker" class="d-none d-flex align-items-center gap-1 flex-wrap">
                        <span class="small fw-semibold text-muted">สัญลักษณ์:</span>
                        <select id="plannerSymbolSelect" class="form-select form-select-sm" style="width: auto;">
                            <option value="🏕️">🏕️ ฐาน / จุดรวมพล</option>
                            <option value="🎯">🎯 เป้าหมาย / ที่หมาย</option>
                            <option value="🛡️">🛡️ จุดตรวจ / จุดสกัด</option>
                            <option value="⚠️">⚠️ เขตอันตราย</option>
                            <option value="🏥">🏥 จุดปฐมพยาบาล</option>
                            <option value="📡">📡 จุดถ่ายทอดสัญญาณ</option>
                            <option value="🚁">🚁 จุดขึ้น-ลง ฮ.</option>
                            <option value="🚩">🚩 จุดนัดพบ / ธง</option>
                        </select>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <span class="small fw-semibold text-muted">สี:</span>
                        <input type="color" id="plannerColorPicker" value="#06b6d4" class="form-control form-control-color form-control-sm" title="เลือกสีแผนการฝึก">
                    </div>
                </div>
            </div>

            <div id="plannerToolHint" class="small text-primary mb-2">
                💡 ใช้เครื่องมือวาดทางซ้ายบนของแผนที่ (Polygon, เส้นทาง Polyline, สี่เหลี่ยม, วงกลม) หรือเลือก "วาดอิสระ" / "ปักหมุด / สัญลักษณ์" ด้านบน
            </div>

            <div id="adminMapWrap" style="position: relative; width: 100%; height: 540px; border-radius: 0.375rem; overflow: hidden; border: 1px solid #dee2e6; margin-bottom: 1.5rem; background: #f8f9fa;">
                <div id="adminMapContainer" style="width: 100%; height: 100%;"></div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-2">
                <h3 class="mb-0">องค์ประกอบแผนการฝึกในรอบนี้ (Areas, Routes & Symbols)</h3>
                <button id="btnShowAllAreasInPlanner" class="btn btn-outline-secondary btn-sm">แสดงทั้งหมดทุกรอบ</button>
            </div>
            <div class="table-responsive" style="margin-top: 0.5rem;">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>สัญลักษณ์ / ชื่อรายการ</th>
                            <th>รหัส</th>
                            <th>ประเภท</th>
                            <th>ความสูง (ม.)</th>
                            <th>สถานะ</th>
                            <th>การจัดการ</th>
                        </tr>
                    </thead>
                    <tbody id="areasTableBody">
                        <tr><td colspan="7" style="text-align: center; padding: 2rem;">กำลังโหลดข้อมูลแผนการฝึก...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
