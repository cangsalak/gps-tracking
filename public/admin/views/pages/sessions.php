<section id="tab-sessions" class="admin-tab-pane active">
    <div class="data-card">
        <div class="data-card-header">
            <h2>รอบการฝึกทางยุทธวิธี (Training Sessions)</h2>
            <button id="btnOpenAddSession" class="btn btn-primary" style="font-size: 0.85rem;">+ สร้างรอบการฝึกใหม่</button>
        </div>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>ชื่อรอบการฝึก</th>
                        <th>ตัวย่อ (Prefix)</th>
                        <th>รหัสลับ (Secret Code)</th>
                        <th>วันเวลาเริ่ม</th>
                        <th>วันเวลาสิ้นสุด</th>
                        <th>จำนวนกำลังพล</th>
                        <th>สถานะ</th>
                        <th>การจัดการ</th>
                    </tr>
                </thead>
                <tbody id="sessionsTableBody">
                    <tr><td colspan="9" style="text-align: center; padding: 2rem;">กำลังโหลดรอบการฝึก...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</section>
