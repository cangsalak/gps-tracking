<section id="tab-alerts" class="admin-tab-pane active">
    <div class="data-card">
        <div class="data-card-header">
            <h2>เหตุการณ์แจ้งเตือนและข้อกำหนดความปลอดภัย (Alert Management)</h2>
            <button id="btnOpenAddRule" class="btn btn-primary" style="font-size: 0.85rem;">+ สร้างกฎการแจ้งเตือนใหม่</button>
        </div>

        <h3 style="margin-bottom: 0.75rem;">เหตุการณ์แจ้งเตือนที่เกิดขึ้นจริง (Alert Events)</h3>
        <div class="table-responsive" style="margin-bottom: 2rem;">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>เวลา</th>
                        <th>ระดับความรุนแรง</th>
                        <th>ประเภท</th>
                        <th>กำลังพล</th>
                        <th>ข้อความเหตุการณ์</th>
                        <th>พิกัด (Lat, Lon)</th>
                        <th>สถานะ</th>
                        <th>การรับทราบ / จัดการ</th>
                    </tr>
                </thead>
                <tbody id="alertEventsTableBody">
                    <tr><td colspan="8" style="text-align: center; padding: 2rem;">กำลังโหลดรายการแจ้งเตือน...</td></tr>
                </tbody>
            </table>
        </div>

        <h3 style="margin-bottom: 0.75rem;">กฎการตรวจจับอัตโนมัติ (Alert Rules)</h3>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>ชื่อกฎ</th>
                        <th>ประเภทเงื่อนไข</th>
                        <th>ความรุนแรง</th>
                        <th>เกณฑ์จำกัด (Threshold)</th>
                        <th>หน่วงเวลา (Debounce)</th>
                        <th>เปิดใช้งาน</th>
                        <th>การจัดการ</th>
                    </tr>
                </thead>
                <tbody id="alertRulesTableBody">
                    <tr><td colspan="8" style="text-align: center; padding: 2rem;">กำลังโหลดกฎแจ้งเตือน...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</section>
