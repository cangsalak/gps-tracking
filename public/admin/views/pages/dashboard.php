<section id="tab-dashboard" class="admin-tab-pane active">
    <div class="data-card-header">
        <h2>ภาพรวมและสถานะระบบ (System Overview)</h2>
        <span id="kpiUpdateTime" style="font-size: 0.8rem; color: #6c757d;"></span>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-card-title">กำลังพลทั้งหมด</span>
            <div class="stat-card-value" id="statPersonnelTotal">-</div>
            <span class="stat-card-desc" id="statPersonnelActive">ออนไลน์ / ประจำการ</span>
        </div>
        <div class="stat-card">
            <span class="stat-card-title">รอบการฝึกที่เปิดอยู่</span>
            <div class="stat-card-value" id="statActiveSessions" style="color: #198754;">-</div>
            <span class="stat-card-desc">Active Training Sessions</span>
        </div>
        <div class="stat-card">
            <span class="stat-card-title">เหตุการณ์เตือนภัยค้างอยู่</span>
            <div class="stat-card-value" id="statUnresolvedAlerts" style="color: #dc3545;">-</div>
            <span class="stat-card-desc" id="statCriticalAlerts">รอผู้บังคับบัญชารับทราบ</span>
        </div>
        <div class="stat-card">
            <span class="stat-card-title">แผนที่ภูมิประเทศ (Terrain)</span>
            <div class="stat-card-value" style="font-size: 1.25rem; color: #0d6efd;">Google Terrain</div>
            <span class="stat-card-desc">Active Map Provider</span>
        </div>
        <div class="stat-card">
            <span class="stat-card-title">พิกัด GPS ในฐานข้อมูล</span>
            <div class="stat-card-value" id="statGpsPoints">-</div>
            <span class="stat-card-desc">PostgreSQL + PostGIS Partitioned</span>
        </div>
    </div>

    <div class="data-card">
        <h3>สถานะความสมบูรณ์ของระบบ (System Health & Ingestion Rate)</h3>
        <div class="admin-health-grid">
            <div style="background: #f8f9fa; border: 1px solid #dee2e6; padding: 1rem; border-radius: 0.375rem;">
                <strong>ความจุและสมรรถนะ:</strong>
                <ul style="margin-top: 0.5rem; font-size: 0.85rem; color: #495057; line-height: 1.6;">
                    <li>Ingestion Target: 40 records/sec (รองรับ 200 กำลังพล)</li>
                    <li>Storage Engine: PostgreSQL 18 Partitioned Tables</li>
                    <li>Spatial Engine: PostGIS 3.7.0 GIST Indexing</li>
                    <li>Journal / Concurrency: Normal Sync, Row-level Locking</li>
                </ul>
            </div>
            <div style="background: #f8f9fa; border: 1px solid #dee2e6; padding: 1rem; border-radius: 0.375rem;">
                <strong>ความพร้อมของเครือข่ายสนาม:</strong>
                <ul style="margin-top: 0.5rem; font-size: 0.85rem; color: #495057; line-height: 1.6;">
                    <li>Online Mode: เชื่อมต่อ Internet ปกติ</li>
                    <li>Tactical Wi-Fi Mode: ส่งพิกัดผ่านเครือข่ายสนาม</li>
                    <li>Offline Store-and-Forward: IndexedDB PWA Local Buffer</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="data-card" style="margin-top: 1.5rem;">
        <div class="data-card-header">
            <h2>สรุปเหตุการณ์ Geofence</h2>
        </div>
        <div style="display: flex; flex-wrap: wrap; align-items: end; gap: 1rem; margin-bottom: 1rem;">
            <div>
                <label for="geofenceSummaryStartTime" class="form-label">ตั้งแต่</label>
                <input id="geofenceSummaryStartTime" type="datetime-local" class="form-control">
            </div>
            <div>
                <label for="geofenceSummaryEndTime" class="form-label">ถึง</label>
                <input id="geofenceSummaryEndTime" type="datetime-local" class="form-control">
            </div>
            <button id="btnLoadGeofenceSummary" type="button" class="btn btn-primary">
                แสดงสรุป
            </button>
        </div>
        <p id="geofenceSummaryStatus" role="status" aria-live="polite">
            เลือกช่วงเวลาเพื่อดูสรุปเหตุการณ์
        </p>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th scope="col">Geofence</th>
                        <th scope="col">เหตุการณ์รวม</th>
                        <th scope="col">เข้า</th>
                        <th scope="col">ออก</th>
                        <th scope="col">ค้างในเขต</th>
                        <th scope="col">กำลังพล</th>
                        <th scope="col">เหตุการณ์ล่าสุด (UTC)</th>
                    </tr>
                </thead>
                <tbody id="geofenceSummaryTableBody">
                    <tr><td colspan="7">ยังไม่มีข้อมูลสรุป</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</section>
