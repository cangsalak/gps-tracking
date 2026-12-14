<section id="tab-units" class="admin-tab-pane active" data-can-manage="<?= $canManageUnits ? 'true' : 'false' ?>">
    <div class="data-card">
        <div class="data-card-header">
            <h2>โครงสร้างหน่วยและสังกัด (Organizational Units)</h2>
            <?php if ($canManageUnits): ?>
                <button id="btnOpenAddUnit" class="btn btn-primary" style="font-size: 0.85rem;">+ เพิ่มหน่วยฝึก</button>
            <?php endif; ?>
        </div>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>รหัสหน่วย</th>
                        <th>ชื่อหน่วย / สังกัด</th>
                        <th>หน่วยบังคับบัญชาเหนือกว่า</th>
                        <th>ผู้บังคับหน่วย</th>
                        <th>คำอธิบาย</th>
                        <th>กำลังพลสังกัด</th>
                        <th>สถานะ</th>
                        <th>การจัดการ</th>
                    </tr>
                </thead>
                <tbody id="unitsTableBody">
                    <tr><td colspan="9" style="text-align: center; padding: 2rem;">กำลังโหลดโครงสร้างหน่วย...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</section>
