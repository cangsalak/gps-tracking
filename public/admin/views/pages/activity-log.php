<section id="tab-audit" class="admin-tab-pane active">
    <div class="data-card">
        <div class="data-card-header">
            <h2>บันทึกประวัติการกระทำในระบบ (Audit Trail Logs)</h2>
            <input type="text" id="auditSearchInput" class="form-control" placeholder="🔍 ค้นหาการกระทำ / ผู้ใช้ / รายละเอียด..." style="max-width: 300px; font-size: 0.85rem;">
        </div>

        <div class="table-responsive">
            <table class="admin-table admin-table-cards">
                <thead>
                    <tr>
                        <th scope="col">เวลา (UTC+7)</th>
                        <th scope="col">ผู้ดำเนินการ</th>
                        <th scope="col">การกระทำ (Action)</th>
                        <th scope="col">ประเภทข้อมูล</th>
                        <th scope="col">Record ID</th>
                        <th scope="col">IP Address</th>
                        <th scope="col">รายละเอียด</th>
                    </tr>
                </thead>
                <tbody id="auditTableBody">
                    <tr><td colspan="7" style="text-align: center; padding: 2rem;">กำลังโหลดประวัติ Audit Logs...</td></tr>
                </tbody>
            </table>
        </div>
        <div class="audit-log-footer">
            <p id="auditLogStatus" class="audit-log-status" role="status" aria-live="polite">
                กำลังโหลดบันทึก...
            </p>
            <button id="auditLoadMoreButton" class="btn btn-secondary" type="button" hidden>
                โหลดเพิ่มเติม
            </button>
            <div id="auditLogSentinel" class="audit-log-sentinel" aria-hidden="true"></div>
        </div>
    </div>
</section>
