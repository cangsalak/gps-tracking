<section id="tab-personnel" class="admin-tab-pane active">
    <div class="data-card">
        <div class="data-card-header">
            <h2>จัดการข้อมูลกำลังพล (Personnel Management)</h2>
            <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                <button id="btnOpenAddPersonnel" class="btn btn-primary" style="font-size: 0.85rem;">+ เพิ่มกำลังพล</button>
                <button id="btnOpenImportCsv" class="btn btn-secondary" style="font-size: 0.85rem;">📥 นำเข้า CSV</button>
                <button id="btnExportCsv" class="btn btn-secondary" style="font-size: 0.85rem;">📤 ส่งออก CSV</button>
            </div>
        </div>

        <div style="display: flex; gap: 0.75rem; margin-bottom: 1rem; flex-wrap: wrap;">
            <input type="text" id="personnelSearchInput" class="form-control" placeholder="🔍 ค้นหาชื่อ / รหัส / ยศ..." style="max-width: 280px; font-size: 0.85rem;">
            <select id="personnelUnitFilter" class="form-control" style="max-width: 200px; font-size: 0.85rem;">
                <option value="">ทุกหน่วย / สังกัด</option>
                <?php foreach ($units as $unit): ?>
                    <option value="<?= (int)$unit['id'] ?>"><?= htmlspecialchars((string)$unit['unit_name'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
            <button id="btnSearchPersonnel" class="btn btn-secondary" style="font-size: 0.85rem;">ค้นหา</button>
        </div>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>ยศ - ชื่อ สกุล</th>
                        <th>รหัสประจำตัว</th>
                        <th>สังกัด / หน่วย</th>
                        <th>ตำแหน่ง</th>
                        <th>หมู่เลือด</th>
                        <th>เบอร์ติดต่อฉุกเฉิน</th>
                        <th>บทบาท (Role)</th>
                        <th>สถานะ</th>
                        <th>การจัดการ</th>
                    </tr>
                </thead>
                <tbody id="personnelTableBody">
                    <tr><td colspan="10" style="text-align: center; padding: 2rem;">กำลังโหลดข้อมูลกำลังพล...</td></tr>
                </tbody>
            </table>
        </div>

        <div style="margin-top: 1rem; display: flex; justify-content: space-between; align-items: center;">
            <span id="personnelPageInfo" style="font-size: 0.8rem; color: #6c757d;"></span>
            <div style="display: flex; gap: 0.5rem;">
                <button id="btnPersonnelPrev" class="btn btn-secondary" style="padding: 0.35rem 0.75rem; font-size: 0.8rem;">◀ ก่อนหน้า</button>
                <button id="btnPersonnelNext" class="btn btn-secondary" style="padding: 0.35rem 0.75rem; font-size: 0.8rem;">ถัดไป ▶</button>
            </div>
        </div>
    </div>
</section>
