<section id="tab-rbac" class="admin-tab-pane active">
    <div class="data-card">
        <div class="data-card-header">
            <h2>จัดการสิทธิ์และบทบาทผู้ใช้งาน (Role-Based Access Control)</h2>
            <button id="btnSaveRolePermissions" class="btn btn-success" style="font-size: 0.85rem;">💾 บันทึกสิทธิ์ของบทบาท</button>
        </div>

        <div style="margin-bottom: 1.5rem;">
            <label for="rbacRoleSelect" class="form-label">เลือกบทบาทที่ต้องการกำหนดสิทธิ์:</label>
            <select id="rbacRoleSelect" class="form-control" style="max-width: 350px;">
                <option value="">-- กำลังโหลดบทบาท --</option>
            </select>
        </div>

        <h3>รายการสิทธิ์ในระบบ (Permissions Matrix):</h3>
        <div id="permissionsContainer" class="admin-permissions-grid">
            กำลังโหลดรายการสิทธิ์...
        </div>
    </div>
</section>
