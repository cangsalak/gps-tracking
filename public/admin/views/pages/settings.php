<section id="tab-settings" class="admin-tab-pane active">
    <div class="data-card">
        <div class="data-card-header">
            <h2>การตั้งค่าระบบและแผนที่ (System Configuration)</h2>
            <button id="btnSaveSystemSettings" class="btn btn-primary" style="font-size: 0.85rem;">💾 บันทึกการตั้งค่า</button>
        </div>

        <div class="admin-settings-grid">
            <div class="form-group">
                <label for="cfgMapProvider" class="form-label">แผนที่ฐานเริ่มต้น (Default Map Provider):</label>
                <select id="cfgMapProvider" class="form-control">
                    <option value="google_terrain">🏔️ Google Maps ภูมิประเทศ (Terrain) [แนะนำ]</option>
                    <option value="google_satellite">🛰️ Google Maps ภาพถ่ายดาวเทียม (Hybrid)</option>
                    <option value="google_streets">🗺️ Google Maps แผนที่ถนน (Streets)</option>
                    <option value="osm">🌐 OpenStreetMap (มาตรฐาน)</option>
                </select>
                <small style="color: #6c757d;">แสดงผลเส้นชั้นความสูงและภูมิประเทศจริงอย่างสมบูรณ์</small>
            </div>

            <div class="form-group">
                <label for="cfgGpsInterval" class="form-label">ความถี่ส่งพิกัด GPS อัตโนมัติ (วินาที):</label>
                <input type="number" id="cfgGpsInterval" class="form-control" value="5" min="1" max="60">
                <small style="color: #6c757d;">ค่ามาตรฐาน: 5 วินาที ตามข้อกำหนดระบบ</small>
            </div>

            <div class="form-group">
                <label for="cfgSyncBatch" class="form-label">จำนวนพิกัดสูงสุดต่อการ Sync ออฟไลน์ (Batch Size):</label>
                <input type="number" id="cfgSyncBatch" class="form-control" value="50" min="10" max="200">
                <small style="color: #6c757d;">ป้องกันการส่งข้อมูลล้นเครือข่ายสนาม</small>
            </div>

            <div class="form-group">
                <label for="cfgStaleTimeout" class="form-label">ระยะเวลาเตือนพิกัดขาดหาย / Stale (วินาที):</label>
                <input type="number" id="cfgStaleTimeout" class="form-control" value="60" min="10" max="600">
            </div>

            <div class="form-group">
                <label for="cfgRetentionDays" class="form-label">ระยะเวลาเก็บประวัติพิกัด GPS (วัน):</label>
                <input type="number" id="cfgRetentionDays" class="form-control" value="90" min="7" max="730">
            </div>

            <div class="form-group">
                <label for="cfgEsp32Token" class="form-label">ESP32 Device Token (สำหรับการ์ด/บอร์ด ESP32):</label>
                <div style="display:flex; gap:0.5rem;">
                    <input type="text" id="cfgEsp32Token" class="form-control" placeholder="ระบุ Token หรือกดสุ่มเพื่อสร้าง">
                    <button type="button" id="btnGenEsp32Token" class="btn btn-secondary" style="white-space:nowrap;">🎲 สุ่ม Token</button>
                </div>
                <small style="color: #6c757d;">ใช้กรอกในหน้าตั้งค่าบนจอ ESP32 เพื่อเชื่อมต่อ <code>api/v1/esp32/ingest.php</code></small>
            </div>
        </div>
    </div>

    <div class="data-card">
        <h2>การบำรุงรักษาฐานข้อมูล (Database Maintenance & Backup)</h2>
        <p style="font-size: 0.85rem; color: #6c757d; margin-top: 0.5rem;">
            การจัดการ Partition PostGIS, การเพิ่มประสิทธิภาพ Index และการสำรองข้อมูลตามมาตรฐานทางทหาร
        </p>

        <div style="display: flex; gap: 1rem; margin-top: 1.25rem; flex-wrap: wrap;">
            <button id="btnRunAnalyze" class="btn btn-secondary">⚡ Optimize & Analyze Index</button>
            <button id="btnRunPrune" class="btn btn-secondary">🧹 ล้างพิกัดเก่าเกินกำหนด (Prune)</button>
            <button id="btnRunBackup" class="btn btn-primary">💾 สำรองข้อมูลทันที (Snapshot Backup)</button>
        </div>
    </div>
</section>
