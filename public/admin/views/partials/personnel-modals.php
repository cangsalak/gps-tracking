<div id="modalPersonnel" class="admin-modal">
    <div class="admin-modal-dialog">
        <div class="admin-modal-header">
            <h3 id="modalPersonnelTitle">เพิ่มข้อมูลกำลังพล</h3>
            <button class="modal-close-btn" onclick="closeModal('modalPersonnel')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <input type="hidden" id="pFormId">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="pFormUsername">ชื่อผู้ใช้ (Username) *</label>
                    <input type="text" id="pFormUsername" class="form-control" placeholder="เช่น soldier_01">
                </div>
                <div class="form-group">
                    <label class="form-label" for="pFormPassword">รหัสผ่าน (Password)</label>
                    <input type="password" id="pFormPassword" class="form-control" placeholder="เว้นว่างหากไม่เปลี่ยน">
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="pFormRank">ยศ (Rank)</label>
                    <input type="text" id="pFormRank" class="form-control" placeholder="เช่น สิบเอก, พลทหาร">
                </div>
                <div class="form-group">
                    <label class="form-label" for="pFormFullName">ชื่อ - นามสกุล *</label>
                    <input type="text" id="pFormFullName" class="form-control" placeholder="เช่น สมชาย ใจดี">
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="pFormPersonnelId">รหัสประจำตัวกำลังพล *</label>
                    <input type="text" id="pFormPersonnelId" class="form-control" placeholder="เช่น TRN-001">
                </div>
                <div class="form-group">
                    <label class="form-label" for="pFormServiceNo">หมายเลขประจำตัวทหาร (Service No.)</label>
                    <input type="text" id="pFormServiceNo" class="form-control" placeholder="เช่น SN-2026-001">
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="pFormUnit">สังกัด / หน่วยฝึก *</label>
                    <select id="pFormUnit" class="form-control">
                        <?php foreach ($units as $unit): ?>
                            <option value="<?= (int)$unit['id'] ?>"><?= htmlspecialchars((string)$unit['unit_name'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="pFormRole">บทบาท (Role) *</label>
                    <select id="pFormRole" class="form-control">
                        <option value="6">กำลังพลผู้รับการฝึก</option>
                        <option value="5">เจ้าหน้าที่เฝ้าตรวจ</option>
                        <option value="4">ผู้บังคับหน่วย</option>
                        <option value="3">ผู้บังคับบัญชาการฝึก</option>
                        <option value="2">ผู้ดูแลระบบ</option>
                        <option value="7">ผู้ตรวจสอบระบบ</option>
                    </select>
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 2fr 1fr 1.5fr; gap: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="pFormPosition">ตำแหน่ง (Position)</label>
                    <input type="text" id="pFormPosition" class="form-control" placeholder="เช่น พลลาดตระเวน, ผบ.หมู่">
                </div>
                <div class="form-group">
                    <label class="form-label" for="pFormBlood">หมู่เลือด</label>
                    <select id="pFormBlood" class="form-control">
                        <option value="O">O</option>
                        <option value="A">A</option>
                        <option value="B">B</option>
                        <option value="AB">AB</option>
                        <option value="O-">O-</option>
                        <option value="A-">A-</option>
                        <option value="B-">B-</option>
                        <option value="AB-">AB-</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="pFormEmergencyPhone">เบอร์ติดต่อกรณีฉุกเฉิน</label>
                    <input type="text" id="pFormEmergencyPhone" class="form-control" placeholder="เช่น 0812345678">
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="pFormEmergencyName">ชื่อผู้ติดต่อฉุกเฉิน</label>
                    <input type="text" id="pFormEmergencyName" class="form-control" placeholder="ชื่อผู้ติดต่อฉุกเฉิน">
                </div>
                <div class="form-group">
                    <label class="form-label" for="pFormAllergies">ประวัติแพ้ยา / อาหาร</label>
                    <input type="text" id="pFormAllergies" class="form-control" placeholder="ไม่มี">
                </div>
                <div class="form-group">
                    <label class="form-label" for="pFormMedicalNotes">ข้อมูลทางการแพทย์</label>
                    <input type="text" id="pFormMedicalNotes" class="form-control" placeholder="โรคประจำตัว / หมายเหตุ">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label" for="pFormTrainingSession">รอบการฝึกที่เข้าร่วม (Training Session)</label>
                <select id="pFormTrainingSession" class="form-control">
                    <option value="">-- ยังไม่กำหนดรอบการฝึก --</option>
                    <?php foreach (($trainingSessions ?? []) as $ts): ?>
                        <?php if (in_array($ts['status'] ?? '', ['ACTIVE', 'SCHEDULED'], true)): ?>
                            <option value="<?= (int)$ts['id'] ?>" data-status="<?= htmlspecialchars((string)$ts['status'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars((string)$ts['session_name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string)$ts['status'], ENT_QUOTES, 'UTF-8') ?>)
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="pFormAddress">ที่อยู่ปัจจุบัน</label>
                <textarea id="pFormAddress" class="form-control" rows="2" maxlength="500" placeholder="ที่อยู่ (ไม่บังคับ)"></textarea>
            </div>
        </div>
        <div class="admin-modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('modalPersonnel')">ยกเลิก</button>
            <button id="btnSavePersonnel" class="btn btn-primary">บันทึกข้อมูล</button>
        </div>
    </div>
</div>

<div id="modalImportCsv" class="admin-modal">
    <div class="admin-modal-dialog">
        <div class="admin-modal-header">
            <h3>นำเข้าข้อมูลกำลังพล (CSV Batch Import)</h3>
            <button class="modal-close-btn" onclick="closeModal('modalImportCsv')">&times;</button>
        </div>
        <div class="admin-modal-body">
            <p style="font-size: 0.85rem; color: #6c757d;">
                รูปแบบคอลัมน์ CSV: <code>username, full_name, personnel_id, unit_id, rank, service_number, blood_type, phone, address (optional)</code>
            </p>
            <textarea id="csvContentInput" class="form-control" rows="8" placeholder="วางข้อมูล CSV ที่นี่ หรือเลือกไฟล์..."></textarea>
        </div>
        <div class="admin-modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('modalImportCsv')">ยกเลิก</button>
            <button id="btnSubmitCsvImport" class="btn btn-primary">เริ่มการนำเข้า</button>
        </div>
    </div>
</div>
