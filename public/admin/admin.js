/**
 * Admin Management Center Master Controller
 * Personnel Live GPS Tracking System
 */

class AdminCenterApp {
    constructor() {
        this.csrfToken = document.getElementById('csrfToken').value;
        this.page = document.querySelector('[data-admin-page]')?.dataset.adminPage;
        this.adminMap = null;
        this.mapInitialized = false;
        this.areasLayerGroup = null;
        this.geofencesLayerGroup = null;
        this.sessionsById = new Map();

        // Pagination states
        this.personnelPage = 1;
        this.personnelLimit = 15;
        this.auditPage = 1;
        this.auditLimit = 10;
        this.auditHasMore = true;
        this.auditLoading = false;
        this.auditLoadedCount = 0;
        this.auditRequestVersion = 0;
        this.auditLogIds = new Set();
        this.auditAbortController = null;
        this.auditObserver = null;

        const pageInitializers = {
            dashboard: () => this.initOverviewTab(),
            personnel: () => {
                this.initPersonnelTab();
                this.loadPersonnel();
            },
            units: () => {
                this.initUnitsTab();
                this.loadUnits();
            },
            sessions: () => {
                this.initSessionsTab();
                this.loadSessions();
            },
            'tactical-areas': () => {
                this.initTacticalMapTab();
                this.setupAdminMap();
            },
            alerts: () => {
                this.initAlertsTab();
                this.loadAlerts();
            },
            rbac: () => {
                this.initRbacTab();
                this.loadRbac();
            },
            settings: () => {
                this.initSettingsTab();
                this.loadSettings();
            },
            'activity-log': () => {
                this.initAuditTab();
                this.loadAuditLogs();
            }
        };
        pageInitializers[this.page]?.();

        // Logout
        document.getElementById('btnAdminLogout')?.addEventListener('click', async () => {
            if ((await window.gpsConfirm('ยืนยันออกจากระบบศูนย์บริหารจัดการ?'))) {
                await fetch('../api/auth/logout.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken }
                });
                window.location.href = '../login.php';
            }
        });
    }

    /* -------------------------------------------------------------------------
       1. OVERVIEW TAB
       ------------------------------------------------------------------------- */
    initOverviewTab() {
        const startInput = document.getElementById('geofenceSummaryStartTime');
        const endInput = document.getElementById('geofenceSummaryEndTime');
        const asLocalInputValue = (date) => {
            const localDate = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
            return localDate.toISOString().slice(0, 16);
        };
        const now = new Date();
        startInput.value = asLocalInputValue(new Date(now.getTime() - 24 * 60 * 60 * 1000));
        endInput.value = asLocalInputValue(now);
        document.getElementById('btnLoadGeofenceSummary').addEventListener('click', () => {
            this.loadGeofenceSummary();
        });

        this.loadDashboardSummary();
        this.loadGeofenceSummary();
    }

    async loadDashboardSummary() {
        try {
            const res = await fetch('../api/v1/admin/dashboard-stats.php');
            const data = await res.json();
            if (data.success && data.data) {
                const d = data.data;
                document.getElementById('statPersonnelTotal').innerText = d.personnel.total;
                document.getElementById('statPersonnelActive').innerText = `ใช้งานปกติ ${d.personnel.active} นาย (ระงับ ${d.personnel.suspended})`;
                document.getElementById('statActiveSessions').innerText = d.sessions.active;
                document.getElementById('statUnresolvedAlerts').innerText = d.alerts.unresolved;
                document.getElementById('statCriticalAlerts').innerText = `ระดับวิกฤต (Critical): ${d.alerts.critical_unresolved} รายการ`;
                document.getElementById('statGpsPoints').innerText = Number(d.gps_storage.total_recorded_points).toLocaleString();
                document.getElementById('kpiUpdateTime').innerText = `อัปเดตล่าสุด: ${new Date().toLocaleTimeString('th-TH')}`;
            }
        } catch (e) {
            console.error('[ADMIN] Summary load error:', e);
        }
    }

    /* -------------------------------------------------------------------------
       2. PERSONNEL TAB
       ------------------------------------------------------------------------- */
    initPersonnelTab() {
        const searchInput = document.getElementById('personnelSearchInput');
        const unitFilter = document.getElementById('personnelUnitFilter');
        const btnSearch = document.getElementById('btnSearchPersonnel');
        const btnPrev = document.getElementById('btnPersonnelPrev');
        const btnNext = document.getElementById('btnPersonnelNext');

        btnSearch.addEventListener('click', () => {
            this.personnelPage = 1;
            this.loadPersonnel();
        });
        searchInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                this.personnelPage = 1;
                this.loadPersonnel();
            }
        });
        unitFilter.addEventListener('change', () => {
            this.personnelPage = 1;
            this.loadPersonnel();
        });

        btnPrev.addEventListener('click', () => {
            if (this.personnelPage > 1) {
                this.personnelPage--;
                this.loadPersonnel();
            }
        });
        btnNext.addEventListener('click', () => {
            this.personnelPage++;
            this.loadPersonnel();
        });

        // Add Personnel
        document.getElementById('btnOpenAddPersonnel').addEventListener('click', () => {
            document.getElementById('modalPersonnelTitle').innerText = 'เพิ่มข้อมูลกำลังพล';
            document.getElementById('pFormId').value = '';
            document.getElementById('pFormUsername').value = '';
            document.getElementById('pFormUsername').disabled = false;
            document.getElementById('pFormPassword').value = '';
            document.getElementById('pFormRank').value = 'พลทหาร';
            document.getElementById('pFormFullName').value = '';
            document.getElementById('pFormPersonnelId').value = '';
            document.getElementById('pFormServiceNo').value = '';
            document.getElementById('pFormPosition').value = '';
            document.getElementById('pFormEmergencyPhone').value = '';
            document.getElementById('pFormEmergencyName').value = '';
            document.getElementById('pFormAllergies').value = 'ไม่มี';
            document.getElementById('pFormMedicalNotes').value = '';
            document.getElementById('pFormAddress').value = '';
            const tsSel = document.getElementById('pFormTrainingSession');
            if (tsSel) {
                const activeOpt = Array.from(tsSel.options).find(o => o.dataset.status === 'ACTIVE');
                tsSel.value = activeOpt ? activeOpt.value : '';
            }
            openModal('modalPersonnel');
        });

        // Save Personnel
        document.getElementById('btnSavePersonnel').addEventListener('click', async () => {
            await this.savePersonnelForm();
        });

        // Import CSV
        document.getElementById('btnOpenImportCsv').addEventListener('click', () => {
            document.getElementById('csvContentInput').value = '';
            openModal('modalImportCsv');
        });
        document.getElementById('btnSubmitCsvImport').addEventListener('click', async () => {
            await this.submitCsvImport();
        });

        // Export CSV
        document.getElementById('btnExportCsv').addEventListener('click', () => {
            const uid = unitFilter.value;
            window.location.href = `../api/v1/admin/personnel-csv.php?unit_id=${encodeURIComponent(uid)}`;
        });
    }

    async loadPersonnel() {
        const tbody = document.getElementById('personnelTableBody');
        const search = document.getElementById('personnelSearchInput').value.trim();
        const unitId = document.getElementById('personnelUnitFilter').value;

        tbody.innerHTML = '<tr><td colspan="10" style="text-align: center; padding: 1.5rem;">กำลังโหลดข้อมูล...</td></tr>';

        try {
            let url = `../api/v1/admin/users.php?page=${this.personnelPage}&limit=${this.personnelLimit}&search=${encodeURIComponent(search)}`;
            if (unitId) url += `&unit_id=${encodeURIComponent(unitId)}`;

            const res = await fetch(url);
            const data = await res.json();

            if (data.success && data.data) {
                const items = data.data.data;
                const total = data.data.total;
                const totalPages = data.data.pages || 1;

                document.getElementById('personnelPageInfo').innerText = `แสดงหน้า ${this.personnelPage} จาก ${totalPages} (ทั้งหมด ${total} นาย)`;
                document.getElementById('btnPersonnelPrev').disabled = this.personnelPage <= 1;
                document.getElementById('btnPersonnelNext').disabled = this.personnelPage >= totalPages;

                if (items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="10" style="text-align: center; padding: 1.5rem; color: #94a3b8;">ไม่พบข้อมูลกำลังพลที่ตรงกับเงื่อนไข</td></tr>';
                    return;
                }

                tbody.innerHTML = items.map(u => {
                    const statusBadge = u.status === 'ACTIVE' 
                        ? '<span class="badge badge-online">ACTIVE</span>' 
                        : '<span class="badge badge-offline">' + u.status + '</span>';
                    
                    return `
                        <tr>
                            <td>${u.id}</td>
                            <td><strong>${u.rank || '-'} ${u.full_name}</strong></td>
                            <td><code>${u.personnel_id}</code></td>
                            <td>${u.unit_name}</td>
                            <td>${u.position || '-'}</td>
                            <td><span style="font-weight: 600; color: #f59e0b;">${u.blood_type || '-'}</span></td>
                            <td>${u.emergency_contact_phone ? `<a href="tel:${u.emergency_contact_phone.replace(/[^0-9+]/g, '')}" style="color:#38bdf8; text-decoration:none;"><i class="bi bi-telephone-fill"></i> ${u.emergency_contact_phone}</a>` : '-'}</td>
                            <td><span title="${this.escapeHtml(u.role_name || '')}" style="font-size: 0.75rem; background: rgba(59,130,246,0.15); padding: 2px 6px; border-radius: 4px; color: #38bdf8;">${this.escapeHtml(this.getRoleThaiLabel(u.role_name, u.role_description))}</span></td>
                            <td>${statusBadge}</td>
                            <td style="white-space: nowrap;">
                                <button class="btn btn-primary" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;" onclick="adminApp.viewUserLogs(${u.id}, '${(u.full_name || '').replace(/'/g, "\\'")}', '${(u.personnel_id || '').replace(/'/g, "\\'")}')">📋 Log</button>
                                <button class="btn btn-secondary" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;" onclick="adminApp.editUser(${u.id})">แก้ไข</button>
                                <button class="btn btn-secondary" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;" onclick="adminApp.resetUserPass(${u.id})">รหัสผ่าน</button>
                                <button class="btn btn-danger" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;" onclick="adminApp.deleteUser(${u.id}, '${(u.full_name || '').replace(/'/g, "\\'")}')">ลบ</button>
                            </td>
                        </tr>
                    `;
                }).join('');
            }
        } catch (e) {
            console.error('[ADMIN] Load personnel error:', e);
            tbody.innerHTML = '<tr><td colspan="10" style="text-align: center; color: #ef4444; padding: 1.5rem;">เกิดข้อผิดพลาดในการโหลดข้อมูล</td></tr>';
        }
    }

    async editUser(id) {
        try {
            const res = await fetch(`../api/v1/admin/users.php?limit=1&search=&page=1`);
            const data = await res.json();
            // Fetch direct user
            const uRes = await fetch(`../api/v1/admin/users.php?limit=1000&page=1`);
            const uData = await uRes.json();
            const user = uData.data.data.find(x => x.id === id);
            if (!user) return window.gpsAlert('ไม่พบข้อมูลผู้ใช้งาน', '', 'error');

            document.getElementById('modalPersonnelTitle').innerText = 'แก้ไขข้อมูลกำลังพล';
            document.getElementById('pFormId').value = user.id;
            document.getElementById('pFormUsername').value = user.username;
            document.getElementById('pFormUsername').disabled = true;
            document.getElementById('pFormPassword').value = '';
            document.getElementById('pFormRank').value = user.rank || 'พลทหาร';
            document.getElementById('pFormFullName').value = user.full_name;
            document.getElementById('pFormPersonnelId').value = user.personnel_id;
            document.getElementById('pFormServiceNo').value = user.service_number || '';
            document.getElementById('pFormUnit').value = user.unit_id;
            document.getElementById('pFormRole').value = user.role_id;
            document.getElementById('pFormPosition').value = user.position || '';
            document.getElementById('pFormBlood').value = user.blood_type || 'O';
            document.getElementById('pFormEmergencyPhone').value = user.emergency_contact_phone || '';
            document.getElementById('pFormEmergencyName').value = user.emergency_contact_name || '';
            document.getElementById('pFormAllergies').value = user.allergies || 'ไม่มี';
            document.getElementById('pFormMedicalNotes').value = user.medical_notes || '';
            document.getElementById('pFormAddress').value = user.address || '';
            const tsSel = document.getElementById('pFormTrainingSession');
            if (tsSel) tsSel.value = user.training_session_id ? String(user.training_session_id) : '';

            openModal('modalPersonnel');
        } catch (e) {
            window.gpsAlert('เกิดข้อผิดพลาด: ' + e.message, '', 'error');
        }
    }

    async viewUserLogs(userId, fullName, personnelId) {
        try {
            const res = await fetch(`../api/v1/personnel/activity-logs.php?user_id=${encodeURIComponent(userId)}&per_page=30`);
            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || 'ไม่สามารถโหลด Log ได้');
            }
            const logs = json.data?.logs || [];
            const rowsHtml = logs.length === 0
                ? '<tr><td colspan="4" class="text-center text-muted py-3">ยังไม่มีประวัติกิจกรรมสำหรับผู้ใช้นี้</td></tr>'
                : logs.map(r => {
                    const dt = new Date(String(r.occurred_at || '').replace(' ', 'T'));
                    const timeStr = Number.isFinite(dt.getTime()) ? dt.toLocaleString('th-TH', { timeZone: 'Asia/Bangkok' }) : (r.occurred_at || '-');
                    const detail = r.event_detail && Object.keys(r.event_detail).length ? JSON.stringify(r.event_detail) : '-';
                    return `<tr>
                        <td class="text-nowrap small">${this.escapeHtml(timeStr)}</td>
                        <td><span class="badge bg-primary">${this.escapeHtml(r.event_type)}</span></td>
                        <td class="small"><code>${this.escapeHtml(detail)}</code></td>
                        <td class="small text-muted">${this.escapeHtml(r.client_ip || '-')}</td>
                    </tr>`;
                }).join('');

            await Swal.fire({
                title: `ประวัติกิจกรรม: ${this.escapeHtml(fullName || '')} (${this.escapeHtml(personnelId || '')})`,
                width: '56rem',
                background: '#fff',
                color: '#212529',
                confirmButtonText: 'ปิด',
                html: `<div style="max-height:420px;overflow:auto;text-align:left;">
                    <table class="table table-sm table-striped mb-0">
                        <thead><tr><th>เวลา (ไทย)</th><th>เหตุการณ์</th><th>รายละเอียด</th><th>IP</th></tr></thead>
                        <tbody>${rowsHtml}</tbody>
                    </table>
                </div>`
            });
        } catch (e) {
            window.gpsAlert('โหลดประวัติไม่สำเร็จ', e.message, 'error');
        }
    }

    async resetUserPass(id) {
        const newPass = await window.gpsPrompt('กรุณาระบุรหัสผ่านใหม่สำหรับผู้ใช้งานนี้ (อย่างน้อย 8 ตัวอักษร):');
        if (!newPass) return;
        if (newPass.length < 8) return window.gpsAlert('รหัสผ่านต้องมีความยาวอย่างน้อย 8 ตัวอักษร', '', 'error');

        try {
            const res = await fetch('../api/v1/admin/users.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ action: 'reset_password', id: id, new_password: newPass })
            });
            const data = await res.json();
            if (data.success) {
                window.gpsAlert('รีเซ็ตรหัสผ่านและเพิกถอนเซสชันเดิมสำเร็จ', '', 'success');
            } else {
                window.gpsAlert('ผิดพลาด: ' + data.message, '', 'error');
            }
        } catch (e) {
            window.gpsAlert('เกิดข้อผิดพลาดในการเชื่อมต่อ', '', 'error');
        }
    }

    async deleteUser(id, fullName) {
        if (!(await window.gpsConfirm(`ยืนยันการลบกำลังพล "${fullName}" (ID: ${id})?`, 'ข้อมูลพิกัดและประวัติที่เกี่ยวข้องของบุคคลนี้จะถูกลบทั้งหมด', 'ลบกำลังพล', 'warning'))) return;
        try {
            const res = await fetch('../api/v1/admin/users.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ action: 'delete', id: id })
            });
            const data = await res.json();
            if (data.success) {
                window.gpsAlert('ลบข้อมูลกำลังพลสำเร็จ', '', 'success');
                this.loadPersonnel();
            } else {
                window.gpsAlert('ลบไม่สำเร็จ: ' + data.message, '', 'error');
            }
        } catch (e) {
            window.gpsAlert('เกิดข้อผิดพลาดในการลบ: ' + e.message, '', 'error');
        }
    }

    async savePersonnelForm() {
        const id = document.getElementById('pFormId').value;
        const payload = {
            action: id ? 'update' : 'create',
            id: id ? parseInt(id, 10) : undefined,
            username: document.getElementById('pFormUsername').value.trim(),
            password: document.getElementById('pFormPassword').value,
            full_name: document.getElementById('pFormFullName').value.trim(),
            personnel_id: document.getElementById('pFormPersonnelId').value.trim(),
            rank: document.getElementById('pFormRank').value.trim(),
            position: document.getElementById('pFormPosition').value.trim(),
            service_number: document.getElementById('pFormServiceNo').value.trim(),
            unit_id: parseInt(document.getElementById('pFormUnit').value, 10),
            role_id: parseInt(document.getElementById('pFormRole').value, 10),
            blood_type: document.getElementById('pFormBlood').value,
            emergency_contact_phone: document.getElementById('pFormEmergencyPhone').value.trim(),
            emergency_contact_name: document.getElementById('pFormEmergencyName').value.trim(),
            allergies: document.getElementById('pFormAllergies').value.trim(),
            medical_notes: document.getElementById('pFormMedicalNotes').value.trim(),
            address: document.getElementById('pFormAddress').value.trim(),
            training_session_id: document.getElementById('pFormTrainingSession')?.value
                ? parseInt(document.getElementById('pFormTrainingSession').value, 10)
                : null
        };

        if (!payload.full_name || !payload.personnel_id || (!id && !payload.username)) {
            return window.gpsAlert('กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน', '', 'error');
        }

        try {
            const res = await fetch('../api/v1/admin/users.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (data.success) {
                window.gpsAlert(id ? 'แก้ไขข้อมูลสำเร็จ' : 'สร้างข้อมูลกำลังพลสำเร็จ', '', 'success');
                closeModal('modalPersonnel');
                this.loadPersonnel();
            } else {
                window.gpsAlert('ข้อผิดพลาด: ' + data.message, '', 'error');
            }
        } catch (e) {
            window.gpsAlert('ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้: ' + e.message, '', 'info');
        }
    }

    async submitCsvImport() {
        const text = document.getElementById('csvContentInput').value.trim();
        if (!text) return window.gpsAlert('กรุณาระบุเนื้อหา CSV', '', 'error');

        try {
            const res = await fetch('../api/v1/admin/personnel-csv.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ csv_content: text })
            });
            const data = await res.json();
            if (data.success) {
                window.gpsAlert(`นำเข้าสำเร็จ ${data.data.imported} รายการ`, '', 'success');
                closeModal('modalImportCsv');
                this.loadPersonnel();
            } else {
                window.gpsAlert('เกิดข้อผิดพลาด: ' + data.message, '', 'error');
            }
        } catch (e) {
            window.gpsAlert('การนำเข้าล้มเหลว: ' + e.message, '', 'error');
        }
    }

    /* -------------------------------------------------------------------------
       3. UNITS TAB
       ------------------------------------------------------------------------- */
    initUnitsTab() {
        const addUnitButton = document.getElementById('btnOpenAddUnit');
        if (!addUnitButton) return;

        addUnitButton.addEventListener('click', async () => {
            const code = await window.gpsPrompt('ระบุรหัสหน่วย (เช่น UNIT-CAV-01):');
            if (!code) return;
            const name = await window.gpsPrompt('ระบุชื่อหน่วย (เช่น กองร้อยทหารม้าลาดตระเวนที่ 1):');
            if (!name) return;
            this.createUnit(code, name);
        });
    }

    async loadUnits() {
        const tbody = document.getElementById('unitsTableBody');
        tbody.innerHTML = '<tr><td colspan="9" style="text-align: center; padding: 1.5rem;">กำลังโหลด...</td></tr>';
        try {
            const res = await fetch('../api/v1/admin/units.php');
            const data = await res.json();
            if (data.success && data.data) {
                const canManage = document.getElementById('tab-units').dataset.canManage === 'true';
                tbody.innerHTML = data.data.map(u => `
                    <tr>
                        <td>${u.id}</td>
                        <td><code>${u.unit_code}</code></td>
                        <td><strong>${u.unit_name}</strong></td>
                        <td>${u.parent_unit_name || '-'}</td>
                        <td>${u.commander_name || '-'}</td>
                        <td>${u.description || '-'}</td>
                        <td>${Number(u.personnel_count) || 0}</td>
                        <td><span class="badge badge-online">${u.status}</span></td>
                        <td style="white-space: nowrap;">${canManage ? `
                            <button class="btn btn-secondary" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;" onclick="adminApp.editUnit(${u.id}, '${(u.unit_code || '').replace(/'/g, "\\'")}', '${(u.unit_name || '').replace(/'/g, "\\'")}')">แก้ไข</button>
                            ${Number(u.personnel_count) > 0
                                ? `<button class="btn btn-danger" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;" disabled>ลบ</button><small class="d-block text-muted">ย้ายกำลังพล ${Number(u.personnel_count)} คนออกก่อน</small>`
                                : `<button class="btn btn-danger" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;" onclick="adminApp.deleteUnit(${u.id})">ลบ</button>`}
                        ` : '-'}</td>
                    </tr>
                `).join('');
            }
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="9" style="text-align: center; color: #ef4444;">โหลดข้อมูลหน่วยไม่สำเร็จ</td></tr>';
        }
    }

    async createUnit(code, name) {
        try {
            const res = await fetch('../api/v1/admin/units.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ action: 'create', unit_code: code, unit_name: name })
            });
            const data = await res.json();
            if (data.success) {
                window.gpsAlert('เพิ่มหน่วยสำเร็จ', '', 'success');
                this.loadUnits();
            } else {
                window.gpsAlert('ผิดพลาด: ' + data.message, '', 'error');
            }
        } catch (e) {
            window.gpsAlert('การสร้างหน่วยล้มเหลว', '', 'error');
        }
    }

    async editUnit(id, currentCode, currentName) {
        const res = await Swal.fire({
            title: 'แก้ไขข้อมูลหน่วย / สังกัด',
            background: '#fff', color: '#212529',
            html: `
                <input id="swalUnitCode" class="swal2-input" placeholder="รหัสหน่วย" value="${currentCode}">
                <input id="swalUnitName" class="swal2-input" placeholder="ชื่อหน่วย" value="${currentName}">
            `,
            showCancelButton: true,
            confirmButtonText: 'บันทึก',
            cancelButtonText: 'ยกเลิก',
            preConfirm: () => ({
                unit_code: document.getElementById('swalUnitCode').value.trim(),
                unit_name: document.getElementById('swalUnitName').value.trim()
            })
        });
        if (!res.isConfirmed || !res.value?.unit_code || !res.value?.unit_name) return;
        try {
            const apiRes = await fetch('../api/v1/admin/units.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ action: 'update', id, unit_code: res.value.unit_code, unit_name: res.value.unit_name })
            });
            const data = await apiRes.json();
            if (data.success) {
                window.gpsAlert('แก้ไขหน่วยสำเร็จ', '', 'success');
                this.loadUnits();
            } else {
                window.gpsAlert('ผิดพลาด: ' + data.message, '', 'error');
            }
        } catch (e) {
            window.gpsAlert('แก้ไขหน่วยไม่สำเร็จ: ' + e.message, '', 'error');
        }
    }

    async deleteUnit(id) {
        if (!(await window.gpsConfirm(
            'ยืนยันลบหน่วยนี้ถาวร?',
            'การลบไม่สามารถกู้คืนได้ และจะทำได้เฉพาะหน่วยที่ไม่มีสมาชิกหรือรายการอ้างอิง'
        ))) return;
        try {
            const res = await fetch('../api/v1/admin/units.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ action: 'delete', id: id })
            });
            const data = await res.json();
            if (data.success) {
                window.gpsAlert('ลบหน่วยถาวรสำเร็จ', '', 'success');
                this.loadUnits();
            } else {
                window.gpsAlert('ข้อผิดพลาด: ' + data.message, '', 'error');
            }
        } catch (e) {
            window.gpsAlert('ลบไม่สำเร็จ: ' + e.message, '', 'error');
        }
    }

    /* -------------------------------------------------------------------------
       4. SESSIONS TAB
       ------------------------------------------------------------------------- */
    initSessionsTab() {
        document.getElementById('btnOpenAddSession')?.addEventListener('click', () => this.openCreateSessionForm());

        document.getElementById('sessionsTableBody')?.addEventListener('click', (event) => {
            const target = event.target instanceof Element
                ? event.target.closest('[data-session-action]')
                : null;
            if (!target) return;

            const id = Number(target.dataset.sessionId);
            const session = this.sessionsById.get(id);
            if (!session) {
                window.gpsAlert('ไม่พบข้อมูลรอบการฝึก กรุณาโหลดรายการใหม่', '', 'error');
                return;
            }

            if (target.dataset.sessionAction === 'edit') {
                this.editSession(session);
            } else if (target.dataset.sessionAction === 'members') {
                this.manageSessionMembers(session);
            } else if (target.dataset.sessionAction === 'toggle') {
                this.toggleSession(id, target.dataset.nextStatus);
            } else if (target.dataset.sessionAction === 'next_phase') {
                this.openNextPhaseForm(session);
            } else if (target.dataset.sessionAction === 'delete') {
                this.deleteSession(id, session.session_name);
            }
        });
    }

    sessionDateTimeToInput(value) {
        const date = new Date(value);
        if (!Number.isFinite(date.getTime())) return '';
        const localDate = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
        return localDate.toISOString().slice(0, 19);
    }

    readSessionDateRange(startId, endId) {
        const startValue = document.getElementById(startId).value;
        const endValue = document.getElementById(endId).value;
        if (!startValue || !endValue) {
            Swal.showValidationMessage('กรุณาระบุวันเวลาเริ่มและวันเวลาสิ้นสุด');
            return null;
        }

        const startDate = new Date(startValue);
        const endDate = new Date(endValue);
        if (
            !Number.isFinite(startDate.getTime()) ||
            !Number.isFinite(endDate.getTime()) ||
            endDate <= startDate
        ) {
            Swal.showValidationMessage('วันเวลาสิ้นสุดต้องอยู่หลังวันเวลาเริ่ม');
            return null;
        }

        return {
            start_datetime: startDate.toISOString(),
            end_datetime: endDate.toISOString()
        };
    }

    async openCreateSessionForm(prefill = null) {
        const res = await Swal.fire({
            title: prefill ? 'สร้างห้วงการฝึกถัดไป' : 'สร้างรอบการฝึกใหม่',
            width: '38rem',
            background: '#fff', color: '#212529',
            html: `
                <div class="text-start">
                    <div class="mb-3">
                        <label for="swalSessName" class="form-label">ชื่อรอบการฝึก <span class="text-danger">*</span></label>
                        <input id="swalSessName" class="form-control" type="text" maxlength="160" value="${this.escapeHtml(prefill?.session_name || '')}" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-12 col-md-4">
                            <label for="swalSessPrefix" class="form-label">ตัวย่อรหัส</label>
                            <input id="swalSessPrefix" class="form-control" type="text" placeholder="เช่น HMC-" value="${this.escapeHtml(prefill?.prefix_code || '')}">
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="swalSessSecret" class="form-label">รหัสลับเข้าร่วม</label>
                            <input id="swalSessSecret" class="form-control" type="text" placeholder="เว้นว่างเพื่อให้ระบบสร้าง">
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="swalSessPhaseCount" class="form-label">แบ่งจำนวนห้วง</label>
                            <select id="swalSessPhaseCount" class="form-select">
                                <option value="1" selected>1 รอบ (ปกติ)</option>
                                <option value="2">2 ห้วง (ห้วง 1–2)</option>
                                <option value="3">3 ห้วง (ห้วง 1–3)</option>
                                <option value="4">4 ห้วง (ห้วง 1–4)</option>
                                <option value="5">5 ห้วง (ห้วง 1–5)</option>
                                <option value="6">6 ห้วง (ห้วง 1–6)</option>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-12 col-md-6">
                            <label for="swalSessStart" class="form-label">วันเวลาเริ่ม <span class="text-danger">*</span></label>
                            <input id="swalSessStart" class="form-control" type="datetime-local" step="1" value="${this.escapeHtml(prefill?.start_input || '')}" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="swalSessEnd" class="form-label">วันเวลาสิ้นสุด <span class="text-danger">*</span></label>
                            <input id="swalSessEnd" class="form-control" type="datetime-local" step="1" value="${this.escapeHtml(prefill?.end_input || '')}" required>
                        </div>
                    </div>
                    <div id="swalPhaseSchedulesWrap" class="mt-3 d-none">
                        <label class="form-label fw-semibold small text-primary mb-1">กำหนดวันเวลาแต่ละห้วง (ระบบเปิด ACTIVE / ปิด COMPLETED อัตโนมัติตามวันเวลา)</label>
                        <div id="swalPhaseScheduleList" class="border rounded p-2 bg-light" style="max-height:210px; overflow-y:auto;"></div>
                    </div>
                    <small class="form-text text-muted">ระบบจะเปิดใช้งาน <b>ACTIVE</b> และปิด <b>COMPLETED</b> ให้อัตโนมัติตามวันเวลาที่กำหนด</small>
                </div>
            `,
            didOpen: () => {
                const countEl = document.getElementById('swalSessPhaseCount');
                const startEl = document.getElementById('swalSessStart');
                const endEl = document.getElementById('swalSessEnd');
                const wrapEl = document.getElementById('swalPhaseSchedulesWrap');
                const listEl = document.getElementById('swalPhaseScheduleList');

                const renderPhaseInputs = () => {
                    const cnt = parseInt(countEl?.value || '1', 10) || 1;
                    if (!wrapEl || !listEl) return;
                    if (cnt <= 1) {
                        wrapEl.classList.add('d-none');
                        listEl.innerHTML = '';
                        return;
                    }
                    wrapEl.classList.remove('d-none');
                    const baseStart = startEl?.value ? new Date(startEl.value) : null;
                    const baseEnd = endEl?.value ? new Date(endEl.value) : null;
                    const spanMs = (baseStart && baseEnd && baseEnd > baseStart) ? (baseEnd.getTime() - baseStart.getTime()) : (24 * 3600 * 1000);
                    const toInput = (dt) => {
                        const local = new Date(dt.getTime() - dt.getTimezoneOffset() * 60000);
                        return local.toISOString().slice(0, 19);
                    };

                    let html = '';
                    for (let i = 1; i <= cnt; i++) {
                        let sVal = '';
                        let eVal = '';
                        if (baseStart && Number.isFinite(baseStart.getTime())) {
                            const ps = new Date(baseStart.getTime() + (i - 1) * spanMs);
                            const pe = new Date(ps.getTime() + spanMs);
                            sVal = toInput(ps);
                            eVal = toInput(pe);
                        }
                        html += `
                            <div class="row g-1 align-items-center mb-2">
                                <div class="col-12 col-sm-2"><strong class="small">ห้วง ${i}</strong></div>
                                <div class="col-6 col-sm-5"><input type="datetime-local" step="1" class="form-control form-control-sm swal-phase-start" data-phase="${i}" value="${sVal}"></div>
                                <div class="col-6 col-sm-5"><input type="datetime-local" step="1" class="form-control form-control-sm swal-phase-end" data-phase="${i}" value="${eVal}"></div>
                            </div>
                        `;
                    }
                    listEl.innerHTML = html;
                };

                countEl?.addEventListener('change', renderPhaseInputs);
                startEl?.addEventListener('change', renderPhaseInputs);
                endEl?.addEventListener('change', renderPhaseInputs);
            },
            showCancelButton: true,
            confirmButtonText: 'สร้างรอบการฝึก',
            cancelButtonText: 'ยกเลิก',
            preConfirm: () => {
                const sessionName = document.getElementById('swalSessName').value.trim();
                if (!sessionName) {
                    Swal.showValidationMessage('กรุณาระบุชื่อรอบการฝึก');
                    return false;
                }
                const cnt = parseInt(document.getElementById('swalSessPhaseCount')?.value || '1', 10) || 1;
                const dates = this.readSessionDateRange('swalSessStart', 'swalSessEnd');
                if (!dates) return false;

                const phases = [];
                if (cnt > 1) {
                    for (let i = 1; i <= cnt; i++) {
                        const sInput = document.querySelector(`.swal-phase-start[data-phase="${i}"]`)?.value;
                        const eInput = document.querySelector(`.swal-phase-end[data-phase="${i}"]`)?.value;
                        if (!sInput || !eInput) {
                            Swal.showValidationMessage(`กรุณาระบุวันเวลาเริ่มและสิ้นสุดของห้วงที่ ${i}`);
                            return false;
                        }
                        const sd = new Date(sInput);
                        const ed = new Date(eInput);
                        if (!Number.isFinite(sd.getTime()) || !Number.isFinite(ed.getTime()) || ed <= sd) {
                            Swal.showValidationMessage(`วันเวลาสิ้นสุดของห้วงที่ ${i} ต้องอยู่หลังวันเวลาเริ่ม`);
                            return false;
                        }
                        phases.push({ start_datetime: sd.toISOString(), end_datetime: ed.toISOString() });
                    }
                }
                return {
                    session_name: sessionName,
                    prefix_code: document.getElementById('swalSessPrefix').value.trim(),
                    secret_code: document.getElementById('swalSessSecret').value.trim(),
                    phase_count: cnt,
                    phases,
                    ...dates
                };
            }
        });
        if (res.isConfirmed && res.value) await this.createSession(res.value);
    }

    openNextPhaseForm(session) {
        const rawName = String(session.session_name || '').trim();
        const m = rawName.match(/^(.*?)(?:\s*-\s*ห้วงที่\s*(\d+))?$/);
        const base = (m && m[1] ? m[1] : rawName).trim();
        const nextNum = m && m[2] ? (parseInt(m[2], 10) + 1) : 2;
        this.openCreateSessionForm({
            session_name: `${base} - ห้วงที่ ${nextNum}`,
            prefix_code: session.prefix_code || '',
            start_input: this.sessionDateTimeToInput(session.start_datetime),
            end_input: this.sessionDateTimeToInput(session.end_datetime)
        });
    }

    async loadSessions() {
        const tbody = document.getElementById('sessionsTableBody');
        tbody.innerHTML = '<tr><td colspan="9" style="text-align: center; padding: 1.5rem;">กำลังโหลด...</td></tr>';
        try {
            const res = await fetch('../api/v1/admin/sessions.php');
            const data = await res.json();
            if (data.success && Array.isArray(data.data)) {
                this.sessionsById = new Map(data.data.map((session) => [Number(session.id), session]));
                const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                })[character]);
                tbody.innerHTML = data.data.map(s => {
                    const isActive = s.status === 'ACTIVE';
                    const badgeClass = isActive ? 'badge-online' : 'badge-offline';
                    const toggleAction = isActive ? 'COMPLETED' : 'ACTIVE';
                    const toggleLabel = isActive ? '⏹️ จบการฝึก' : '▶️ เริ่มการฝึก';
                    const startDate = new Date(s.start_datetime);
                    const endDate = new Date(s.end_datetime);
                    const displayedStart = Number.isFinite(startDate.getTime())
                        ? startDate.toLocaleString('th-TH')
                        : 'ไม่พบวันที่เริ่ม';
                    const displayedEnd = Number.isFinite(endDate.getTime())
                        ? endDate.toLocaleString('th-TH')
                        : 'ไม่พบวันที่สิ้นสุด';

                    return `
                        <tr>
                            <td>${s.id}</td>
                            <td>
                                <strong>${escapeHtml(s.session_name)}</strong>
                                ${s.active_phase_label ? `<div><span class="badge" style="background:rgba(14,165,233,0.2); color:#38bdf8; font-size:0.7rem;">🏷️ แสดงเฉพาะ: ${escapeHtml(s.active_phase_label)}</span></div>` : ''}
                            </td>
                            <td><code style="color:#38bdf8;">${escapeHtml(s.prefix_code || '-')}</code></td>
                            <td><code style="color:#fbbf24; font-weight:700;">${escapeHtml(s.secret_code || '-')}</code></td>
                            <td>${escapeHtml(displayedStart)}</td>
                            <td>${escapeHtml(displayedEnd)}</td>
                            <td><strong style="color: #38bdf8;">${Number(s.total_trainees) || 0}</strong> นาย</td>
                            <td><span class="badge ${badgeClass}">${escapeHtml(s.status)}</span></td>
                            <td style="white-space: nowrap;">
                                <button class="btn btn-primary" data-session-action="members" data-session-id="${Number(s.id)}" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;">👥 กำลังพล</button>
                                <button class="btn btn-secondary" data-session-action="next_phase" data-session-id="${Number(s.id)}" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;" title="สร้างห้วงถัดไปของการฝึกนี้">+ ห้วงถัดไป</button>
                                <button class="btn btn-secondary" data-session-action="toggle" data-session-id="${Number(s.id)}" data-next-status="${toggleAction}" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;">${toggleLabel}</button>
                                <button class="btn btn-secondary" data-session-action="edit" data-session-id="${Number(s.id)}" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;">แก้ไข</button>
                                <button class="btn btn-danger" data-session-action="delete" data-session-id="${Number(s.id)}" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;">ลบ</button>
                            </td>
                        </tr>
                    `;
                }).join('');
            }
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="9" style="text-align: center; color: #ef4444;">โหลดรอบการฝึกไม่สำเร็จ</td></tr>';
        }
    }

    async createSession(session) {
        const count = Math.max(1, Math.min(6, Number(session.phase_count) || 1));
        const phases = Array.isArray(session.phases) ? session.phases : [];
        try {
            for (let i = 1; i <= count; i++) {
                const name = count > 1 ? `${session.session_name} - ห้วงที่ ${i}` : session.session_name;
                const secret = session.secret_code
                    ? (count > 1 ? `${session.secret_code}-${i}` : session.secret_code)
                    : '';
                const pDates = phases[i - 1] || { start_datetime: session.start_datetime, end_datetime: session.end_datetime };
                const res = await fetch('../api/v1/admin/sessions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                    body: JSON.stringify({
                        action: 'create',
                        session_name: name,
                        prefix_code: session.prefix_code,
                        secret_code: secret,
                        start_datetime: pDates.start_datetime,
                        end_datetime: pDates.end_datetime
                    })
                });
                const data = await res.json();
                if (!data.success) {
                    window.gpsAlert('ผิดพลาด: ' + data.message, '', 'error');
                    this.loadSessions();
                    return;
                }
            }
            window.gpsAlert(
                count > 1 ? `สร้างรอบการฝึก ${count} ห้วงสำเร็จ` : 'สร้างรอบการฝึกสำเร็จ',
                'ระบบจะปรับสถานะ ACTIVE / COMPLETED ให้อัตโนมัติตามวันเวลาที่กำหนด',
                'success'
            );
            this.loadSessions();
        } catch (e) {
            window.gpsAlert('สร้างรอบการฝึกไม่สำเร็จ', '', 'error');
        }
    }

    async manageSessionMembers(session) {
        const sid = Number(session.id);
        const self = this;

        const renderModalContent = async () => {
            const [memRes, usrRes] = await Promise.all([
                fetch(`../api/v1/admin/sessions.php?session_id=${sid}&action=members`),
                fetch(`../api/v1/admin/users.php?limit=500&page=1`)
            ]);
            const memJson = await memRes.json();
            const usrJson = await usrRes.json();
            const members = memJson.success ? (memJson.data || []) : [];
            const allUsers = usrJson.success ? (usrJson.data?.data || []) : [];
            const memberIds = new Set(members.map(m => Number(m.user_id)));
            const candidates = allUsers.filter(u => !memberIds.has(Number(u.id)) && Number(u.role_id) !== 1);

            const enrolledEl = document.getElementById('smEnrolledList');
            const candEl = document.getElementById('smCandidateList');
            const enrolledCnt = document.getElementById('smEnrolledCount');
            const searchInput = document.getElementById('smSearchCandidate');

            if (enrolledCnt) enrolledCnt.textContent = String(members.length);

            if (enrolledEl) {
                const phaseOpts = ['', 'ห้วงที่ 1', 'ห้วงที่ 2', 'ห้วงที่ 3', 'ห้วงที่ 4'];
                enrolledEl.innerHTML = members.length === 0
                    ? '<div class="text-muted small py-2 text-center">ยังไม่มีกำลังพลในรอบการฝึกนี้</div>'
                    : members.map(m => {
                        const isDone = ['COMPLETED', 'EXCUSED'].includes(String(m.participation_status || '').toUpperCase());
                        return `
                        <div class="d-flex justify-content-between align-items-center border-bottom py-1 px-1 gap-1">
                            <div class="small text-truncate me-1" style="min-width:0; flex:1;">
                                <strong>${self.escapeHtml((m.rank ? m.rank + ' ' : '') + (m.full_name || m.username))}</strong>
                                ${isDone ? '<span class="badge bg-secondary ms-1" style="font-size:0.65rem;">จบห้วงแล้ว</span>' : ''}
                                <div class="text-muted" style="font-size:0.72rem;">${self.escapeHtml(m.personnel_id || '')} • ${self.escapeHtml(m.unit_name || '-')}</div>
                            </div>
                            <select class="form-select form-select-sm sm-phase-sel" data-uid="${Number(m.user_id)}" style="width:96px; font-size:0.72rem;">
                                ${phaseOpts.map(ph => `<option value="${ph}" ${(m.phase_label || '') === ph ? 'selected' : ''}>${ph || 'ไม่ระบุห้วง'}</option>`).join('')}
                            </select>
                            <button type="button" class="btn btn-sm ${isDone ? 'btn-outline-success' : 'btn-outline-warning'} py-0 px-1 sm-status-btn"
                                data-uid="${Number(m.user_id)}" data-next-status="${isDone ? 'ASSIGNED' : 'COMPLETED'}" style="font-size:0.7rem;"
                                title="${isDone ? 'เปิดให้ฝึกต่อ' : 'จบการฝึกห้วงของคนนี้ (ซ่อนจากแผนที่สด)'}">
                                ${isDone ? 'เปิดฝึก' : 'จบแล้ว'}
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 sm-kick-btn" data-uid="${Number(m.user_id)}" style="font-size:0.7rem;">ลบ</button>
                        </div>`;
                    }).join('');

                enrolledEl.querySelectorAll('.sm-phase-sel').forEach(sel => {
                    sel.addEventListener('change', async () => {
                        const uid = Number(sel.dataset.uid);
                        try {
                            const res = await fetch('../api/v1/admin/sessions.php', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': self.csrfToken },
                                body: JSON.stringify({ action: 'update_member_phase', id: sid, user_id: uid, phase_label: sel.value })
                            });
                            const data = await res.json();
                            if (!res.ok || !data.success) throw new Error(data.message || 'อัปเดตห้วงไม่สำเร็จ');
                            if (window.showGpsToast) window.showGpsToast('อัปเดตห้วงแล้ว', 'success');
                        } catch (err) {
                            if (window.showGpsToast) window.showGpsToast(err.message, 'error');
                        }
                    });
                });

                enrolledEl.querySelectorAll('.sm-status-btn').forEach(btn => {
                    btn.addEventListener('click', async () => {
                        const uid = Number(btn.dataset.uid);
                        const nextSt = btn.dataset.nextStatus;
                        btn.disabled = true;
                        try {
                            const res = await fetch('../api/v1/admin/sessions.php', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': self.csrfToken },
                                body: JSON.stringify({ action: 'update_member_phase', id: sid, user_id: uid, participation_status: nextSt })
                            });
                            const data = await res.json();
                            if (!res.ok || !data.success) throw new Error(data.message || 'อัปเดตสถานะไม่สำเร็จ');
                            await renderModalContent();
                            self.loadSessions();
                        } catch (err) {
                            btn.disabled = false;
                            if (window.showGpsToast) window.showGpsToast(err.message, 'error');
                        }
                    });
                });

                enrolledEl.querySelectorAll('.sm-kick-btn').forEach(btn => {
                    btn.addEventListener('click', async () => {
                        const uid = Number(btn.dataset.uid);
                        btn.disabled = true;
                        try {
                            const res = await fetch('../api/v1/admin/sessions.php', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': self.csrfToken },
                                body: JSON.stringify({ action: 'remove_member', id: sid, user_id: uid })
                            });
                            const data = await res.json();
                            if (!res.ok || !data.success) throw new Error(data.message || 'ไม่สามารถนำออกได้');
                            await renderModalContent();
                            self.loadSessions();
                        } catch (err) {
                            btn.disabled = false;
                            if (window.showGpsToast) window.showGpsToast(err.message, 'error');
                        }
                    });
                });
            }

            const renderCandidates = (q = '') => {
                if (!candEl) return;
                const needle = q.trim().toLowerCase();
                const filtered = candidates.filter(u =>
                    !needle ||
                    (u.full_name || '').toLowerCase().includes(needle) ||
                    (u.personnel_id || '').toLowerCase().includes(needle) ||
                    (u.username || '').toLowerCase().includes(needle) ||
                    (u.unit_name || '').toLowerCase().includes(needle)
                );
                candEl.innerHTML = filtered.length === 0
                    ? '<div class="text-muted small py-2 text-center">ไม่พบกำลังพลที่ยังไม่ได้เข้าร่วม</div>'
                    : filtered.map(u => `
                        <label class="d-flex align-items-center gap-2 border-bottom py-1 px-1 mb-0" style="cursor:pointer;">
                            <input type="checkbox" class="form-check-input mt-0 sm-cand-cb" value="${Number(u.id)}">
                            <div class="small text-truncate">
                                <strong>${self.escapeHtml((u.rank ? u.rank + ' ' : '') + (u.full_name || u.username))}</strong>
                                <div class="text-muted" style="font-size:0.72rem;">${self.escapeHtml(u.personnel_id || '')} • ${self.escapeHtml(u.unit_name || '-')}</div>
                            </div>
                        </label>
                    `).join('');
            };

            renderCandidates(searchInput ? searchInput.value : '');
            if (searchInput) {
                searchInput.oninput = () => renderCandidates(searchInput.value);
            }
        };

        await Swal.fire({
            title: `จัดการกำลังพล: ${this.escapeHtml(session.session_name)}`,
            width: '56rem',
            background: '#fff',
            color: '#212529',
            showConfirmButton: false,
            showCancelButton: true,
            cancelButtonText: 'ปิด',
            html: `
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 mb-3 rounded border bg-light text-start">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <strong class="small">🏷️ ห้วงที่กำลังแสดงบนแผนที่สด:</strong>
                        <select id="smActivePhaseSelect" class="form-select form-select-sm" style="width:auto;">
                            <option value="" ${!session.active_phase_label ? 'selected' : ''}>ทุกห้วงที่ยังไม่จบ</option>
                            <option value="ห้วงที่ 1" ${session.active_phase_label === 'ห้วงที่ 1' ? 'selected' : ''}>ห้วงที่ 1</option>
                            <option value="ห้วงที่ 2" ${session.active_phase_label === 'ห้วงที่ 2' ? 'selected' : ''}>ห้วงที่ 2</option>
                            <option value="ห้วงที่ 3" ${session.active_phase_label === 'ห้วงที่ 3' ? 'selected' : ''}>ห้วงที่ 3</option>
                            <option value="ห้วงที่ 4" ${session.active_phase_label === 'ห้วงที่ 4' ? 'selected' : ''}>ห้วงที่ 4</option>
                        </select>
                        <button type="button" id="smBtnSaveActivePhase" class="btn btn-sm btn-primary py-0 px-2">บันทึกห้วงแสดงผล</button>
                    </div>
                    <button type="button" id="smBtnCompletePhase" class="btn btn-sm btn-warning py-0 px-2 fw-semibold">✔ จบทั้งห้วงที่เลือก</button>
                </div>
                <div class="row g-3 text-start">
                    <div class="col-md-7">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <strong class="small">กำลังพลในรอบฝึก (<span id="smEnrolledCount">0</span> นาย)</strong>
                        </div>
                        <div id="smEnrolledList" class="border rounded p-2" style="max-height:320px; overflow-y:auto;">กำลังโหลด...</div>
                    </div>
                    <div class="col-md-5">
                        <div class="d-flex justify-content-between align-items-center gap-1 mb-2">
                            <select id="smAssignPhaseSelect" class="form-select form-select-sm" style="width:auto;">
                                <option value="">ไม่ระบุห้วง</option>
                                <option value="ห้วงที่ 1">ห้วงที่ 1</option>
                                <option value="ห้วงที่ 2">ห้วงที่ 2</option>
                                <option value="ห้วงที่ 3">ห้วงที่ 3</option>
                                <option value="ห้วงที่ 4">ห้วงที่ 4</option>
                            </select>
                            <button type="button" id="smBtnEnrollSelected" class="btn btn-sm btn-primary py-0 px-2">+ เพิ่มเข้าฝึก</button>
                        </div>
                        <input type="text" id="smSearchCandidate" class="form-control form-control-sm mb-2" placeholder="ค้นหาชื่อ, รหัสกำลังพล, สังกัด...">
                        <div id="smCandidateList" class="border rounded p-2" style="max-height:280px; overflow-y:auto;">กำลังโหลด...</div>
                    </div>
                </div>
            `,
            didOpen: async () => {
                await renderModalContent();
                document.getElementById('smBtnSaveActivePhase')?.addEventListener('click', async () => {
                    const phaseLabel = document.getElementById('smActivePhaseSelect')?.value || '';
                    try {
                        const res = await fetch('../api/v1/admin/sessions.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': self.csrfToken },
                            body: JSON.stringify({ action: 'set_active_phase', id: sid, phase_label: phaseLabel })
                        });
                        const data = await res.json();
                        if (!res.ok || !data.success) throw new Error(data.message || 'บันทึกไม่สำเร็จ');
                        session.active_phase_label = phaseLabel || null;
                        if (window.showGpsToast) window.showGpsToast(data.message || 'บันทึกห้วงสำเร็จ', 'success');
                        self.loadSessions();
                    } catch (err) {
                        if (window.showGpsToast) window.showGpsToast(err.message, 'error');
                    }
                });
                document.getElementById('smBtnCompletePhase')?.addEventListener('click', async () => {
                    const phaseLabel = document.getElementById('smActivePhaseSelect')?.value || '';
                    if (!phaseLabel) {
                        if (window.showGpsToast) window.showGpsToast('กรุณาเลือกห้วงที่ต้องการจบการฝึกก่อน', 'warning');
                        return;
                    }
                    try {
                        const res = await fetch('../api/v1/admin/sessions.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': self.csrfToken },
                            body: JSON.stringify({ action: 'complete_phase', id: sid, phase_label: phaseLabel })
                        });
                        const data = await res.json();
                        if (!res.ok || !data.success) throw new Error(data.message || 'ปิดห้วงไม่สำเร็จ');
                        if (window.showGpsToast) window.showGpsToast(data.message || 'ปิดห้วงสำเร็จ', 'success');
                        await renderModalContent();
                        self.loadSessions();
                    } catch (err) {
                        if (window.showGpsToast) window.showGpsToast(err.message, 'error');
                    }
                });
                document.getElementById('smBtnEnrollSelected')?.addEventListener('click', async () => {
                    const checked = Array.from(document.querySelectorAll('.sm-cand-cb:checked')).map(el => Number(el.value));
                    if (checked.length === 0) {
                        if (window.showGpsToast) window.showGpsToast('กรุณาเลือกกำลังพลอย่างน้อย 1 นาย', 'warning');
                        return;
                    }
                    const assignPhase = document.getElementById('smAssignPhaseSelect')?.value || '';
                    const btn = document.getElementById('smBtnEnrollSelected');
                    btn.disabled = true;
                    try {
                        const res = await fetch('../api/v1/admin/sessions.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': self.csrfToken },
                            body: JSON.stringify({ action: 'bulk_assign', id: sid, user_ids: checked, phase_label: assignPhase })
                        });
                        const data = await res.json();
                        if (!res.ok || !data.success) throw new Error(data.message || 'เพิ่มกำลังพลไม่สำเร็จ');
                        if (window.showGpsToast) window.showGpsToast(data.message || 'เพิ่มกำลังพลสำเร็จ', 'success');
                        await renderModalContent();
                        self.loadSessions();
                    } catch (err) {
                        if (window.showGpsToast) window.showGpsToast(err.message, 'error');
                    } finally {
                        btn.disabled = false;
                    }
                });
            }
        });
    }

    async toggleSession(id, newStatus) {
        try {
            const res = await fetch('../api/v1/admin/sessions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ action: 'toggle_status', id: id, status: newStatus })
            });
            const data = await res.json();
            if (data.success) {
                this.loadSessions();
            } else {
                window.gpsAlert('ผิดพลาด: ' + data.message, '', 'error');
            }
        } catch (e) {
            window.gpsAlert('เปลี่ยนสถานะไม่สำเร็จ', '', 'error');
        }
    }

    async editSession(session) {
        const res = await Swal.fire({
            title: 'แก้ไขรอบการฝึก',
            width: '38rem',
            background: '#fff', color: '#212529',
            html: `
                <div class="text-start">
                    <div class="mb-3">
                        <label for="swalEditSessName" class="form-label">ชื่อรอบการฝึก <span class="text-danger">*</span></label>
                        <input id="swalEditSessName" class="form-control" type="text" maxlength="160" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-12 col-md-6">
                            <label for="swalEditSessPrefix" class="form-label">ตัวย่อรหัส</label>
                            <input id="swalEditSessPrefix" class="form-control" type="text">
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="swalEditSessSecret" class="form-label">รหัสลับเข้าร่วม</label>
                            <input id="swalEditSessSecret" class="form-control" type="text">
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-12 col-md-6">
                            <label for="swalEditSessStart" class="form-label">วันเวลาเริ่ม <span class="text-danger">*</span></label>
                            <input id="swalEditSessStart" class="form-control" type="datetime-local" step="1" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="swalEditSessEnd" class="form-label">วันเวลาสิ้นสุด <span class="text-danger">*</span></label>
                            <input id="swalEditSessEnd" class="form-control" type="datetime-local" step="1" required>
                        </div>
                    </div>
                </div>
            `,
            didOpen: () => {
                document.getElementById('swalEditSessName').value = session.session_name || '';
                document.getElementById('swalEditSessPrefix').value = session.prefix_code || '';
                document.getElementById('swalEditSessSecret').value = session.secret_code || '';
                document.getElementById('swalEditSessStart').value = this.sessionDateTimeToInput(session.start_datetime);
                document.getElementById('swalEditSessEnd').value = this.sessionDateTimeToInput(session.end_datetime);
            },
            showCancelButton: true,
            confirmButtonText: 'บันทึก',
            cancelButtonText: 'ยกเลิก',
            preConfirm: () => {
                const sessionName = document.getElementById('swalEditSessName').value.trim();
                if (!sessionName) {
                    Swal.showValidationMessage('กรุณาระบุชื่อรอบการฝึก');
                    return false;
                }
                const dates = this.readSessionDateRange('swalEditSessStart', 'swalEditSessEnd');
                if (!dates) return false;
                return {
                    session_name: sessionName,
                    prefix_code: document.getElementById('swalEditSessPrefix').value.trim(),
                    secret_code: document.getElementById('swalEditSessSecret').value.trim(),
                    ...dates
                };
            }
        });
        if (!res.isConfirmed || !res.value) return;
        try {
            const apiRes = await fetch('../api/v1/admin/sessions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({
                    action: 'update',
                    id: session.id,
                    ...res.value
                })
            });
            const data = await apiRes.json();
            if (data.success) {
                window.gpsAlert('แก้ไขรอบการฝึกสำเร็จ', '', 'success');
                this.loadSessions();
            } else {
                window.gpsAlert('แก้ไขไม่สำเร็จ: ' + data.message, '', 'error');
            }
        } catch (e) {
            window.gpsAlert('แก้ไขรอบการฝึกไม่สำเร็จ', '', 'error');
        }
    }

    async deleteSession(id, name) {
        if (!(await window.gpsConfirm(`ยืนยันลบรอบการฝึก "${name}"?`, 'การลบจะลบข้อมูลสมาชิกและประวัติติดตามของรอบการฝึกนี้ด้วย', 'ลบรอบการฝึก', 'warning'))) return;
        try {
            const res = await fetch('../api/v1/admin/sessions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ action: 'delete', id: id })
            });
            const data = await res.json();
            if (data.success) {
                window.gpsAlert('ลบรอบการฝึกสำเร็จ', '', 'success');
                this.loadSessions();
            } else {
                window.gpsAlert('ลบไม่สำเร็จ: ' + data.message, '', 'error');
            }
        } catch (e) {
            window.gpsAlert('ลบรอบการฝึกไม่สำเร็จ', '', 'error');
        }
    }

    /* -------------------------------------------------------------------------
       5. TACTICAL MAP & AREAS TAB (GOOGLE MAPS TERRAIN)
       ------------------------------------------------------------------------- */
    initTacticalMapTab() {
        this.areaLayersById = new Map();
        this.selectedPlannerSessionId = null;
        this.selectedPlannerSession = null;
        this.plannerTool = 'draw';
        this.plannerFreehandActive = false;
        this.plannerFreehandPoints = [];
        this.plannerFreehandLine = null;
        this.plannerShowAll = false;

        document.getElementById('btnRefreshPlannerSessions')?.addEventListener('click', () => this.loadPlannerSessions());
        document.getElementById('btnBackToPlannerStep1')?.addEventListener('click', () => this.showPlannerStep(1));
        document.getElementById('btnImportKmlKmz')?.addEventListener('click', () => this.openImportKmlModal());
        document.getElementById('btnShowAllAreasInPlanner')?.addEventListener('click', () => {
            this.plannerShowAll = !this.plannerShowAll;
            const btn = document.getElementById('btnShowAllAreasInPlanner');
            if (btn) btn.textContent = this.plannerShowAll ? 'แสดงเฉพาะรอบที่เลือก' : 'แสดงทั้งหมดทุกรอบ';
            this.loadTacticalAreas();
        });

        document.querySelectorAll('.planner-tool-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.planner-tool-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                this.plannerTool = btn.dataset.tool || 'draw';
                const symPicker = document.getElementById('plannerSymbolPicker');
                if (symPicker) symPicker.classList.toggle('d-none', this.plannerTool !== 'marker');
                const hint = document.getElementById('plannerToolHint');
                if (this.adminMap) {
                    this.adminMap.dragging.enable();
                    this.adminMap.getContainer().style.cursor = this.plannerTool === 'draw' ? '' : 'crosshair';
                }
                if (hint) {
                    if (this.plannerTool === 'marker') {
                        hint.textContent = '📍 โหมดปักหมุด/สัญลักษณ์: เลือกสัญลักษณ์และสีด้านบน แล้วคลิกบนแผนที่เพื่อปักหมุด';
                    } else if (this.plannerTool === 'freehand') {
                        hint.textContent = '✏️ โหมดวาดอิสระ (Canvas): กดค้างแล้วลากบนแผนที่เพื่อวาดขอบเขตพื้นที่';
                    } else {
                        hint.textContent = '💡 ใช้เครื่องมือวาดทางซ้ายบนของแผนที่ (Polygon, เส้นทาง Polyline, สี่เหลี่ยม, วงกลม)';
                    }
                }
            });
        });

        this.loadPlannerSessions();
    }

    showPlannerStep(step) {
        const s1 = document.getElementById('plannerStep1');
        const s2 = document.getElementById('plannerStep2');
        const b1 = document.getElementById('badgeStep1');
        const b2 = document.getElementById('badgeStep2');
        if (step === 1) {
            s1?.classList.remove('d-none');
            s2?.classList.add('d-none');
            if (b1) b1.className = 'badge bg-primary px-2 py-1';
            if (b2) b2.className = 'badge bg-secondary px-2 py-1';
        } else {
            s1?.classList.add('d-none');
            s2?.classList.remove('d-none');
            if (b1) b1.className = 'badge bg-success px-2 py-1';
            if (b2) b2.className = 'badge bg-primary px-2 py-1';
            this.setupAdminMap();
        }
    }

    async loadPlannerSessions() {
        const tbody = document.getElementById('plannerSessionsBody');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 1.5rem;">กำลังโหลดรอบการฝึก...</td></tr>';
        try {
            const res = await fetch('../api/v1/admin/sessions.php');
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || 'โหลดไม่สำเร็จ');
            const rows = data.data || [];
            if (rows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 1.5rem; color: #94a3b8;">ยังไม่มีรอบการฝึก กรุณาสร้างที่เมนู "รอบการฝึก (Sessions)" ก่อน</td></tr>';
                return;
            }
            tbody.innerHTML = rows.map(s => {
                const startStr = new Date(s.start_datetime).toLocaleString('th-TH');
                const endStr = new Date(s.end_datetime).toLocaleString('th-TH');
                const badgeCls = s.status === 'ACTIVE' ? 'badge-online' : 'badge-offline';
                return `
                    <tr>
                        <td>${Number(s.id)}</td>
                        <td><strong>${this.escapeHtml(s.session_name)}</strong></td>
                        <td><code>${this.escapeHtml(s.prefix_code || '-')}</code></td>
                        <td><code>${this.escapeHtml(s.secret_code || '-')}</code></td>
                        <td class="small">${this.escapeHtml(startStr)} - ${this.escapeHtml(endStr)}</td>
                        <td>${Number(s.total_trainees) || 0} นาย</td>
                        <td><span class="badge ${badgeCls}">${this.escapeHtml(s.status)}</span></td>
                        <td>
                            <button type="button" class="btn btn-primary btn-sm py-1 px-2 planner-select-sess-btn" data-sid="${Number(s.id)}">เข้าสู่วางแผน Canvas →</button>
                        </td>
                    </tr>
                `;
            }).join('');

            const byId = new Map(rows.map(r => [Number(r.id), r]));
            tbody.querySelectorAll('.planner-select-sess-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const sess = byId.get(Number(btn.dataset.sid));
                    if (sess) this.selectPlannerSession(sess);
                });
            });
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; color: #ef4444;">โหลดรอบการฝึกไม่สำเร็จ: ${this.escapeHtml(e.message)}</td></tr>`;
        }
    }

    selectPlannerSession(session) {
        this.selectedPlannerSessionId = Number(session.id);
        this.selectedPlannerSession = session;
        this.plannerShowAll = false;
        const btnAll = document.getElementById('btnShowAllAreasInPlanner');
        if (btnAll) btnAll.textContent = 'แสดงทั้งหมดทุกรอบ';

        const titleEl = document.getElementById('plannerSelectedTitle');
        const metaEl = document.getElementById('plannerSelectedMeta');
        if (titleEl) titleEl.textContent = `แผนการฝึก: ${session.session_name} (${session.status})`;
        if (metaEl) {
            const s = new Date(session.start_datetime).toLocaleString('th-TH');
            const e = new Date(session.end_datetime).toLocaleString('th-TH');
            metaEl.textContent = `ตัวย่อ: ${session.prefix_code || '-'} | รหัสลับ: ${session.secret_code || '-'} | ช่วงเวลา: ${s} - ${e} | กำลังพล: ${session.total_trainees || 0} นาย`;
        }
        this.showPlannerStep(2);
    }

    setupAdminMap() {
        if (!this.mapInitialized) {
            this.mapInitialized = true;
            setTimeout(() => {
                const container = document.getElementById('adminMapContainer');
                if (!container) return;

                // Google Maps Terrain Primary
                const googleTerrain = L.tileLayer('https://mt{s}.google.com/vt/lyrs=p&x={x}&y={y}&z={z}', {
                    maxZoom: 20,
                    subdomains: ['0', '1', '2', '3'],
                    attribution: '&copy; Google Maps'
                });
                const googleSatellite = L.tileLayer('https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', {
                    maxZoom: 20,
                    subdomains: ['0', '1', '2', '3'],
                    attribution: '&copy; Google Maps'
                });
                const googleStreets = L.tileLayer('https://mt{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', {
                    maxZoom: 20,
                    subdomains: ['0', '1', '2', '3'],
                    attribution: '&copy; Google Maps'
                });
                const osm = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap'
                });

                const adminLayerMap = {
                    google_terrain: googleTerrain,
                    google_satellite: googleSatellite,
                    google_hybrid: googleSatellite,
                    google_streets: googleStreets,
                    osm: osm
                };
                const initialAdminLayer = adminLayerMap[window.GPS_DEFAULT_MAP_PROVIDER] || googleTerrain;

                this.adminMap = L.map('adminMapContainer', {
                    preferCanvas: true,
                    layers: [initialAdminLayer]
                }).setView([13.7563, 100.5018], 13);
                this.adminCanvasRenderer = L.canvas({ padding: 0.5 });

                this.areasLayerGroup = L.layerGroup().addTo(this.adminMap);
                this.geofencesLayerGroup = L.layerGroup().addTo(this.adminMap);

                L.control.layers({
                    '🏔️ Google Maps ภูมิประเทศ (Terrain)': googleTerrain,
                    '🛰️ Google Maps ดาวเทียม (Hybrid)': googleSatellite,
                    '🗺️ Google Maps ถนน (Streets)': googleStreets,
                    '🌐 OpenStreetMap': osm
                }, {
                    '🔶 พื้นที่ฝึกยุทธวิธี (Tactical Areas)': this.areasLayerGroup,
                    '⭕ ขอบเขต Geofences': this.geofencesLayerGroup
                }, { position: 'topright' }).addTo(this.adminMap);

                // Leaflet Draw Control
                const drawControl = new L.Control.Draw({
                    draw: {
                        polygon: {
                            allowIntersection: false,
                            showArea: true,
                            shapeOptions: { color: '#06b6d4', weight: 2, fillOpacity: 0.2 }
                        },
                        polyline: {
                            shapeOptions: { color: '#f59e0b', weight: 4 }
                        },
                        rectangle: {
                            shapeOptions: { color: '#3b82f6', weight: 2, fillOpacity: 0.2 }
                        },
                        circle: {
                            shapeOptions: { color: '#ef4444', weight: 2, fillOpacity: 0.15 }
                        },
                        circlemarker: false,
                        marker: true
                    }
                });
                this.adminMap.addControl(drawControl);

                this.adminMap.on(L.Draw.Event.CREATED, async (e) => {
                    const layer = e.layer;
                    const type = e.layerType;
                    const color = document.getElementById('plannerColorPicker')?.value || '#06b6d4';
                    let geometry;
                    let defaultStyle = { color, kind: type.toUpperCase() };

                    if (type === 'circle' && typeof layer.getLatLng === 'function' && typeof layer.getRadius === 'function') {
                        const center = layer.getLatLng();
                        const radiusM = layer.getRadius();
                        const pts = [];
                        const steps = 32;
                        for (let i = 0; i <= steps; i++) {
                            const angle = (i / steps) * 2 * Math.PI;
                            const dLat = (radiusM * Math.cos(angle)) / 111320;
                            const dLon = (radiusM * Math.sin(angle)) / (111320 * Math.cos(center.lat * Math.PI / 180));
                            pts.push([center.lng + dLon, center.lat + dLat]);
                        }
                        geometry = { type: 'Polygon', coordinates: [pts] };
                    } else if (type === 'marker') {
                        const ll = layer.getLatLng();
                        geometry = { type: 'Point', coordinates: [ll.lng, ll.lat] };
                        defaultStyle.icon = document.getElementById('plannerSymbolSelect')?.value || '📍';
                        defaultStyle.kind = 'MARKER';
                    } else {
                        geometry = layer.toGeoJSON().geometry;
                    }
                    await this.openCreateAreaDetailsModal(geometry, defaultStyle);
                });

                this.adminMap.on('click', async (e) => {
                    if (this.plannerTool !== 'marker') return;
                    const color = document.getElementById('plannerColorPicker')?.value || '#ef4444';
                    const icon = document.getElementById('plannerSymbolSelect')?.value || '📍';
                    const geometry = { type: 'Point', coordinates: [e.latlng.lng, e.latlng.lat] };
                    await this.openCreateAreaDetailsModal(geometry, { color, icon, kind: 'MARKER' });
                });

                this.adminMap.on('mousedown', (e) => {
                    if (this.plannerTool !== 'freehand') return;
                    this.plannerFreehandActive = true;
                    this.adminMap.dragging.disable();
                    this.plannerFreehandPoints = [[e.latlng.lat, e.latlng.lng]];
                    this.plannerFreehandLine = L.polyline(this.plannerFreehandPoints, {
                        renderer: this.adminCanvasRenderer,
                        color: document.getElementById('plannerColorPicker')?.value || '#10b981',
                        weight: 3,
                        dashArray: '4,4'
                    }).addTo(this.areasLayerGroup);
                });

                this.adminMap.on('mousemove', (e) => {
                    if (this.plannerTool !== 'freehand' || !this.plannerFreehandActive) return;
                    this.plannerFreehandPoints.push([e.latlng.lat, e.latlng.lng]);
                    if (this.plannerFreehandLine) this.plannerFreehandLine.setLatLngs(this.plannerFreehandPoints);
                });

                const finishAdminFreehand = async () => {
                    if (!this.plannerFreehandActive) return;
                    this.plannerFreehandActive = false;
                    this.adminMap.dragging.enable();
                    if (this.plannerFreehandLine) {
                        this.areasLayerGroup.removeLayer(this.plannerFreehandLine);
                        this.plannerFreehandLine = null;
                    }
                    if (this.plannerFreehandPoints.length < 3) return;
                    const pts = [];
                    for (const pt of this.plannerFreehandPoints) {
                        if (pts.length === 0 || this.adminMap.distance(pts[pts.length - 1], pt) >= 15) {
                            pts.push(pt);
                        }
                    }
                    if (pts.length < 3) return;
                    const ring = pts.map(p => [p[1], p[0]]);
                    ring.push(ring[0]);
                    const color = document.getElementById('plannerColorPicker')?.value || '#10b981';
                    await this.openCreateAreaDetailsModal({ type: 'Polygon', coordinates: [ring] }, { color, kind: 'FREEHAND' });
                };
                this.adminMap.on('mouseup', finishAdminFreehand);

                this.adminMap.invalidateSize();
                this.lastLoadedAreas = [];
                this.adminMap3dCtrl = window.Map3DHelper ? window.Map3DHelper.attach({
                    leafletMap: this.adminMap,
                    mapEl: document.getElementById('adminMapContainer'),
                    containerEl: document.getElementById('adminMapWrap') || container.parentElement,
                    buttonEl: document.getElementById('btnToggle3DAdmin'),
                    getGeoJson: () => ({
                        type: 'FeatureCollection',
                        features: (this.lastLoadedAreas || []).filter(a => a.geometry).map(a => ({
                            type: 'Feature',
                            geometry: a.geometry,
                            properties: {
                                color: a.style?.color || '#06b6d4',
                                label: `${a.style?.icon ? a.style.icon + ' ' : ''}${a.area_name || ''}`
                            }
                        }))
                    })
                }) : null;
                this.loadTacticalAreas();
            }, 100);
        } else if (this.adminMap) {
            setTimeout(() => this.adminMap.invalidateSize(), 150);
            this.loadTacticalAreas();
        }
    }

    async loadTacticalAreas() {
        const tbody = document.getElementById('areasTableBody');
        tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; padding: 1.5rem;">กำลังโหลด...</td></tr>';

        try {
            const url = (!this.plannerShowAll && this.selectedPlannerSessionId)
                ? `../api/v1/admin/areas.php?session_id=${encodeURIComponent(this.selectedPlannerSessionId)}`
                : '../api/v1/admin/areas.php';
            const res = await fetch(url);
            const data = await res.json();
            if (data.success && data.data) {
                this.lastLoadedAreas = data.data;
                this.areasLayerGroup.clearLayers();
                if (this.areaLayersById) this.areaLayersById.clear();

                tbody.innerHTML = data.data.length === 0
                    ? '<tr><td colspan="7" style="text-align: center; padding: 1.5rem; color: #94a3b8;">ยังไม่มีแผนการฝึกในรอบนี้ — วาดบนแผนที่ ปักหมุด หรือนำเข้า KML / KMZ</td></tr>'
                    : data.data.map(a => {
                        const st = a.style || {};
                        const color = st.color || '#06b6d4';
                        const iconChar = st.icon || (a.geometry?.type === 'Point' ? '📍' : (a.geometry?.type === 'LineString' ? '〰️' : '🔶'));

                        if (a.geometry && this.adminMap) {
                            const poly = L.geoJSON(a.geometry, {
                                renderer: this.adminCanvasRenderer,
                                style: { color, weight: a.geometry.type === 'LineString' ? 4 : 2, fillColor: color, fillOpacity: 0.2 },
                                pointToLayer: (_f, latlng) => {
                                    if (st.icon) {
                                        return L.marker(latlng, {
                                            icon: L.divIcon({
                                                className: 'tactical-symbol-marker',
                                                html: `<div style="background:${color};color:#fff;border:2px solid #fff;border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;font-size:16px;box-shadow:0 2px 6px rgba(0,0,0,0.4);">${this.escapeHtml(st.icon)}</div>`,
                                                iconSize: [32, 32],
                                                iconAnchor: [16, 16]
                                            })
                                        });
                                    }
                                    return L.circleMarker(latlng, {
                                        renderer: this.adminCanvasRenderer, radius: 7, color, fillColor: color, fillOpacity: 0.75, weight: 2
                                    });
                                }
                            }).addTo(this.areasLayerGroup);
                            poly.bindPopup(
                                `<strong>${this.escapeHtml(iconChar)} ${this.escapeHtml(a.area_name)}</strong><br/>` +
                                `รหัส: <code>${this.escapeHtml(a.area_code)}</code><br/>` +
                                `ประเภท: ${this.escapeHtml(a.area_type)}<br/>` +
                                `ความสูง: ${a.min_elevation ?? 0} - ${a.max_elevation ?? 0} ม.` +
                                (a.description ? `<br/><small>${this.escapeHtml(a.description)}</small>` : '')
                            );
                            if (this.areaLayersById) this.areaLayersById.set(Number(a.id), poly);
                        }

                        return `
                            <tr>
                                <td>${a.id}</td>
                                <td><span class="me-1">${this.escapeHtml(iconChar)}</span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:${this.escapeHtml(color)};margin-right:4px;"></span><strong>${this.escapeHtml(a.area_name)}</strong>${a.description ? `<div class="text-muted" style="font-size:0.75rem;">${this.escapeHtml(a.description)}</div>` : ''}</td>
                                <td><code>${this.escapeHtml(a.area_code)}</code></td>
                                <td><span style="font-size: 0.75rem; background: rgba(6,182,212,0.15); color: #06b6d4; padding: 2px 6px; border-radius: 4px;">${this.escapeHtml(a.area_type)}</span></td>
                                <td>${a.min_elevation ?? 0} - ${a.max_elevation ?? 0} ม.</td>
                                <td><span class="badge badge-online">${this.escapeHtml(a.status)}</span></td>
                                <td style="white-space: nowrap;">
                                    <button class="btn btn-primary" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;" onclick="adminApp.focusArea(${a.id})">🔍 ซูม</button>
                                    <button class="btn btn-secondary" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;" onclick="adminApp.deleteArea(${a.id})">ลบ</button>
                                </td>
                            </tr>
                        `;
                    }).join('');

                if (this.adminMap && this.areasLayerGroup.getLayers().length > 0 && typeof this.areasLayerGroup.getBounds === 'function') {
                    const bounds = this.areasLayerGroup.getBounds();
                    if (bounds.isValid()) {
                        this.adminMap.fitBounds(bounds.pad(0.2));
                    }
                }
                this.adminMap3dCtrl?.sync();
            }
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: #ef4444;">โหลดพื้นที่ไม่สำเร็จ</td></tr>';
        }
    }

    focusArea(id) {
        if (!this.adminMap || !this.areaLayersById) return;
        const layer = this.areaLayersById.get(Number(id));
        if (!layer) return;
        if (typeof layer.getBounds === 'function') {
            const bounds = layer.getBounds();
            if (bounds.isValid()) this.adminMap.fitBounds(bounds.pad(0.25));
        }
        layer.openPopup();
    }

    async openCreateAreaDetailsModal(geometry, style = null) {
        const defaultCode = 'TAC-' + Math.floor(Math.random() * 9000 + 1000);
        const isMarker = style?.kind === 'MARKER';
        const res = await Swal.fire({
            title: isMarker ? 'รายละเอียดหมุด / สัญลักษณ์ยุทธวิธี' : 'รายละเอียดพื้นที่ / เส้นทางฝึกทางยุทธวิธี',
            width: '36rem',
            background: '#fff',
            color: '#212529',
            html: `
                <div class="text-start">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">ชื่อพื้นที่ฝึก <span class="text-danger">*</span></label>
                        <input id="swalAreaName" class="form-control form-control-sm" placeholder="เช่น พื้นที่ฝึกเขาชะโงก">
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">รหัสพื้นที่</label>
                            <input id="swalAreaCode" class="form-control form-control-sm" value="${defaultCode}">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">ประเภทพื้นที่</label>
                            <select id="swalAreaType" class="form-select form-select-sm">
                                <option value="TRAINING_GROUND">TRAINING_GROUND (พื้นที่ฝึก)</option>
                                <option value="RESTRICTED_ZONE">RESTRICTED_ZONE (เขตหวงห้าม)</option>
                                <option value="CHECKPOINT">CHECKPOINT (จุดตรวจ/จุดสกัด)</option>
                                <option value="STAGING_AREA">STAGING_AREA (จุดรวมพล)</option>
                                <option value="DANGER_ZONE">DANGER_ZONE (เขตอันตราย)</option>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">ความสูงต่ำสุด (ม.)</label>
                            <input id="swalAreaMinEl" type="number" step="0.1" class="form-control form-control-sm" placeholder="0">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">ความสูงสูงสุด (ม.)</label>
                            <input id="swalAreaMaxEl" type="number" step="0.1" class="form-control form-control-sm" placeholder="0">
                        </div>
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-semibold">รายละเอียดเพิ่มเติม</label>
                        <textarea id="swalAreaDesc" class="form-control form-control-sm" rows="2" placeholder="ระบุรายละเอียดภูมิประเทศหรือข้อควรระวัง"></textarea>
                    </div>
                </div>
            `,
            showCancelButton: true,
            confirmButtonText: 'บันทึกพื้นที่',
            cancelButtonText: 'ยกเลิก',
            preConfirm: () => {
                const name = document.getElementById('swalAreaName').value.trim();
                if (!name) {
                    Swal.showValidationMessage('กรุณาระบุชื่อพื้นที่ฝึก');
                    return false;
                }
                const minElVal = document.getElementById('swalAreaMinEl').value;
                const maxElVal = document.getElementById('swalAreaMaxEl').value;
                return {
                    area_name: name,
                    area_code: document.getElementById('swalAreaCode').value.trim() || defaultCode,
                    area_type: document.getElementById('swalAreaType').value,
                    min_elevation: minElVal !== '' ? parseFloat(minElVal) : null,
                    max_elevation: maxElVal !== '' ? parseFloat(maxElVal) : null,
                    description: document.getElementById('swalAreaDesc').value.trim()
                };
            }
        });
        if (!res.isConfirmed || !res.value) return;
        await this.saveTacticalArea({
            ...res.value,
            training_session_id: this.selectedPlannerSessionId,
            style
        }, geometry);
    }

    async openImportKmlModal() {
        const res = await Swal.fire({
            title: 'นำเข้าขอบเขตพื้นที่จาก KML / KMZ',
            width: '36rem',
            background: '#fff',
            color: '#212529',
            html: `
                <div class="text-start">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">เลือกไฟล์ .kml หรือ .kmz <span class="text-danger">*</span></label>
                        <input id="swalKmlFile" type="file" accept=".kml,.kmz" class="form-control form-control-sm">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">ชื่อพื้นที่ฝึก (เว้นว่าง = ใช้ชื่อจากในไฟล์)</label>
                        <input id="swalKmlName" class="form-control form-control-sm" placeholder="เว้นว่างเพื่อใช้ชื่อ Placemark ในไฟล์">
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">รหัสพื้นที่ (ไม่บังคับ)</label>
                            <input id="swalKmlCode" class="form-control form-control-sm" placeholder="สร้างอัตโนมัติถ้าเว้นว่าง">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">ประเภทพื้นที่</label>
                            <select id="swalKmlType" class="form-select form-select-sm">
                                <option value="TRAINING_GROUND">TRAINING_GROUND (พื้นที่ฝึก)</option>
                                <option value="RESTRICTED_ZONE">RESTRICTED_ZONE (เขตหวงห้าม)</option>
                                <option value="CHECKPOINT">CHECKPOINT (จุดตรวจ/จุดสกัด)</option>
                                <option value="STAGING_AREA">STAGING_AREA (จุดรวมพล)</option>
                                <option value="DANGER_ZONE">DANGER_ZONE (เขตอันตราย)</option>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">ความสูงต่ำสุด (ม.)</label>
                            <input id="swalKmlMinEl" type="number" step="0.1" class="form-control form-control-sm" placeholder="ดึงจากไฟล์อัตโนมัติถ้ามี">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">ความสูงสูงสุด (ม.)</label>
                            <input id="swalKmlMaxEl" type="number" step="0.1" class="form-control form-control-sm" placeholder="ดึงจากไฟล์อัตโนมัติถ้ามี">
                        </div>
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-semibold">รายละเอียดเพิ่มเติม (ไม่บังคับ)</label>
                        <textarea id="swalKmlDesc" class="form-control form-control-sm" rows="2" placeholder="เว้นว่าง = ใช้คำอธิบายจากในไฟล์"></textarea>
                    </div>
                </div>
            `,
            showCancelButton: true,
            confirmButtonText: 'นำเข้าและแสดงบนแผนที่',
            cancelButtonText: 'ยกเลิก',
            preConfirm: async () => {
                const fileInput = document.getElementById('swalKmlFile');
                const file = fileInput?.files?.[0];
                if (!file) {
                    Swal.showValidationMessage('กรุณาเลือกไฟล์ .kml หรือ .kmz');
                    return false;
                }
                const fd = new FormData();
                fd.append('action', 'import_kml');
                fd.append('file', file);
                if (this.selectedPlannerSessionId) {
                    fd.append('training_session_id', String(this.selectedPlannerSessionId));
                }
                fd.append('area_name', document.getElementById('swalKmlName').value.trim());
                fd.append('area_code', document.getElementById('swalKmlCode').value.trim());
                fd.append('area_type', document.getElementById('swalKmlType').value);
                fd.append('min_elevation', document.getElementById('swalKmlMinEl').value);
                fd.append('max_elevation', document.getElementById('swalKmlMaxEl').value);
                fd.append('description', document.getElementById('swalKmlDesc').value.trim());

                const apiRes = await fetch('../api/v1/admin/areas.php', {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': this.csrfToken },
                    body: fd
                });
                const json = await apiRes.json();
                if (!apiRes.ok || !json.success) {
                    Swal.showValidationMessage(json.message || 'นำเข้าไฟล์ไม่สำเร็จ');
                    return false;
                }
                return json;
            }
        });
        if (res.isConfirmed && res.value) {
            window.gpsAlert(res.value.message || 'นำเข้าไฟล์สำเร็จ', '', 'success');
            this.loadTacticalAreas();
        }
    }

    async saveTacticalArea(metaOrName, geometry) {
        const meta = typeof metaOrName === 'string'
            ? {
                area_name: metaOrName,
                area_code: 'TAC-' + Math.floor(Math.random() * 9000 + 1000),
                area_type: 'TRAINING_GROUND'
            }
            : metaOrName;
        try {
            const res = await fetch('../api/v1/admin/areas.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({
                    action: 'create',
                    ...meta,
                    geojson: geometry
                })
            });
            const data = await res.json();
            if (data.success) {
                window.gpsAlert('บันทึกพื้นที่ยุทธวิธีสำเร็จ', '', 'success');
                this.loadTacticalAreas();
            } else {
                window.gpsAlert('ผิดพลาด: ' + data.message, '', 'error');
            }
        } catch (e) {
            window.gpsAlert('การบันทึกล้มเหลว: ' + e.message, '', 'error');
        }
    }

    async deleteArea(id) {
        if (!(await window.gpsConfirm('ยืนยันลบพื้นที่ฝึกนี้?'))) return;
        try {
            const res = await fetch('../api/v1/admin/areas.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ action: 'delete', id: id })
            });
            const data = await res.json();
            if (data.success) {
                window.gpsAlert('ลบพื้นที่สำเร็จ', '', 'success');
                this.loadTacticalAreas();
            }
        } catch (e) {
            window.gpsAlert('ลบไม่สำเร็จ: ' + e.message, '', 'error');
        }
    }

    /* -------------------------------------------------------------------------
       6. ALERTS & RULES TAB
       ------------------------------------------------------------------------- */
    initAlertsTab() {
        document.getElementById('btnConfirmAckAlert').addEventListener('click', async () => {
            const id = document.getElementById('ackEventId').value;
            const notes = document.getElementById('ackNotesInput').value.trim();
            if (!notes) return window.gpsAlert('กรุณาระบุข้อความสั่งการ/รับทราบ', '', 'error');

            try {
                const res = await fetch('../api/v1/admin/alerts.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                    body: JSON.stringify({ action: 'acknowledge', id: parseInt(id, 10), notes: notes })
                });
                const data = await res.json();
                if (data.success) {
                    window.gpsAlert('ลงนามรับทราบสำเร็จ', '', 'success');
                    closeModal('modalAckAlert');
                    this.loadAlerts();
                } else {
                    window.gpsAlert('ผิดพลาด: ' + data.message, '', 'error');
                }
            } catch (e) {
                window.gpsAlert('ไม่สามารถรับทราบเหตุเตือนได้', '', 'info');
            }
        });

        document.getElementById('btnOpenAddRule').addEventListener('click', async () => {
            const name = await window.gpsPrompt('ระบุชื่อกฎการแจ้งเตือน (เช่น แจ้งเตือนออกนอกขอบเขตการฝึก):');
            if (!name) return;

            const typeResult = await Swal.fire({
                title: 'เลือกประเภทเหตุการณ์',
                input: 'select',
                inputOptions: {
                    GEOFENCE_EXIT: 'ออกนอกขอบเขต Geofence',
                    NO_SIGNAL: 'ขาดสัญญาณขณะรอบติดตามทำงาน'
                },
                inputPlaceholder: 'เลือกประเภทเหตุการณ์',
                showCancelButton: true,
                confirmButtonText: 'ถัดไป',
                cancelButtonText: 'ยกเลิก',
                background: '#fff',
                color: '#212529'
            });
            if (!typeResult.isConfirmed || !typeResult.value) return;

            this.createAlertRule(name, typeResult.value);
        });
    }

    async loadAlerts() {
        const tbodyEvents = document.getElementById('alertEventsTableBody');
        const tbodyRules = document.getElementById('alertRulesTableBody');

        tbodyEvents.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 1.5rem;">กำลังโหลดเหตุการณ์...</td></tr>';

        try {
            // Load Events
            const resE = await fetch('../api/v1/admin/alerts.php?type=events&limit=20');
            const dataE = await resE.json();
            if (dataE.success && dataE.data) {
                const events = dataE.data.data;
                if (events.length === 0) {
                    tbodyEvents.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 1.5rem; color: #10b981;">ไม่มีเหตุการณ์เตือนภัยค้างอยู่ (ระบบปกติ)</td></tr>';
                } else {
                    tbodyEvents.innerHTML = events.map(e => {
                        const isTriggered = e.status === 'TRIGGERED';
                        const sevColor = e.severity === 'CRITICAL' ? '#ef4444' : (e.severity === 'HIGH' ? '#f59e0b' : '#38bdf8');
                        const statusBadge = isTriggered 
                            ? `<span class="badge badge-error">TRIGGERED</span>` 
                            : `<span class="badge badge-online">${e.status}</span>`;

                        const ackButton = isTriggered 
                            ? `<button class="btn btn-primary" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;" onclick="adminApp.openAckModal(${e.id})">ลงนามรับทราบ</button>`
                            : `<span style="font-size: 0.75rem; color: #94a3b8;">${e.ack_by_name || 'รับทราบแล้ว'}</span>`;

                        return `
                            <tr>
                                <td>${new Date(e.triggered_at).toLocaleTimeString('th-TH')}</td>
                                <td><span style="font-weight: 700; color: ${sevColor};">${e.severity}</span></td>
                                <td><code>${e.event_type}</code></td>
                                <td><strong>${e.personnel_name}</strong></td>
                                <td>${e.message}</td>
                                <td>${e.latitude ? e.latitude.toFixed(4) + ', ' + e.longitude.toFixed(4) : '-'}</td>
                                <td>${statusBadge}</td>
                                <td>${ackButton}</td>
                            </tr>
                        `;
                    }).join('');
                }
            }

            // Load Rules
            const resR = await fetch('../api/v1/admin/alerts.php?type=rules');
            const dataR = await resR.json();
            if (dataR.success && dataR.data) {
                tbodyRules.innerHTML = dataR.data.map(r => `
                    <tr>
                        <td>${r.id}</td>
                        <td><strong>${r.rule_name}</strong></td>
                        <td><code>${r.rule_type}</code></td>
                        <td><span style="font-weight: 600; color: #f59e0b;">${r.severity}</span></td>
                        <td>${r.threshold_value || '-'}</td>
                        <td>${r.debounce_seconds} วินาที</td>
                        <td><span class="badge badge-online">ACTIVE</span></td>
                        <td>
                            <button class="btn btn-secondary" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;" onclick="adminApp.deleteAlertRule(${r.id})">ลบ</button>
                        </td>
                    </tr>
                `).join('');
            }
        } catch (e) {
            tbodyEvents.innerHTML = '<tr><td colspan="8" style="text-align: center; color: #ef4444;">เกิดข้อผิดพลาดในการโหลด</td></tr>';
        }
    }

    async loadGeofenceSummary() {
        const startInput = document.getElementById('geofenceSummaryStartTime');
        const endInput = document.getElementById('geofenceSummaryEndTime');
        const status = document.getElementById('geofenceSummaryStatus');
        const tbody = document.getElementById('geofenceSummaryTableBody');
        const button = document.getElementById('btnLoadGeofenceSummary');
        const start = new Date(startInput.value);
        const end = new Date(endInput.value);

        if (!startInput.value || !endInput.value || Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) {
            status.textContent = 'กรุณาระบุเวลาเริ่มต้นและสิ้นสุดให้ถูกต้อง';
            return;
        }
        if (end <= start) {
            status.textContent = 'เวลาสิ้นสุดต้องอยู่หลังเวลาเริ่มต้น';
            return;
        }

        const query = new URLSearchParams({
            start_time: start.toISOString(),
            end_time: end.toISOString()
        });
        button.disabled = true;
        status.textContent = 'กำลังโหลดสรุปเหตุการณ์...';
        tbody.replaceChildren();

        try {
            const response = await fetch(`../api/v1/tracking/geofence-summary.php?${query}`);
            const result = await response.json();
            if (!response.ok || !result.success || !result.data) {
                throw new Error(result.message || 'ไม่สามารถโหลดสรุปเหตุการณ์ได้');
            }

            const { totals, geofences } = result.data;
            status.textContent = `พบ ${Number(totals.event_count).toLocaleString()} เหตุการณ์ จาก ${Number(totals.geofence_count).toLocaleString()} Geofence`;

            if (geofences.length === 0) {
                const row = document.createElement('tr');
                const cell = document.createElement('td');
                cell.colSpan = 7;
                cell.textContent = 'ไม่มีเหตุการณ์ในช่วงเวลาที่เลือก';
                row.append(cell);
                tbody.append(row);
                return;
            }

            geofences.forEach((geofence) => {
                const row = document.createElement('tr');
                const values = [
                    geofence.geofence_name,
                    geofence.event_count,
                    geofence.enter_count,
                    geofence.exit_count,
                    geofence.dwell_count,
                    geofence.personnel_count,
                    new Date(geofence.last_event_at).toLocaleString('th-TH', { timeZone: 'Asia/Bangkok' })
                ];
                values.forEach((value) => {
                    const cell = document.createElement('td');
                    cell.textContent = String(value);
                    row.append(cell);
                });
                tbody.append(row);
            });
        } catch (error) {
            status.textContent = `โหลดสรุปไม่สำเร็จ: ${error.message}`;
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 7;
            cell.textContent = 'เกิดข้อผิดพลาดในการโหลดข้อมูล';
            row.append(cell);
            tbody.append(row);
        } finally {
            button.disabled = false;
        }
    }

    openAckModal(eventId) {
        document.getElementById('ackEventId').value = eventId;
        document.getElementById('ackNotesInput').value = '';
        openModal('modalAckAlert');
    }

    async createAlertRule(name, ruleType) {
        try {
            const res = await fetch('../api/v1/admin/alerts.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({
                    action: 'create_rule',
                    rule_name: name,
                    rule_type: ruleType,
                    severity: ruleType === 'GEOFENCE_EXIT' ? 'CRITICAL' : 'HIGH',
                    threshold_value: null,
                    debounce_seconds: 30,
                    is_active: true
                })
            });
            const data = await res.json();
            if (data.success) {
                window.gpsAlert('สร้างกฎการแจ้งเตือนสำเร็จ', '', 'success');
                this.loadAlerts();
            }
        } catch (e) {
            window.gpsAlert('สร้างกฎไม่สำเร็จ', '', 'error');
        }
    }

    async deleteAlertRule(id) {
        if (!(await window.gpsConfirm('ยืนยันลบกฎการแจ้งเตือนนี้?'))) return;
        try {
            const res = await fetch('../api/v1/admin/alerts.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ action: 'delete_rule', id: id })
            });
            const data = await res.json();
            if (data.success) {
                this.loadAlerts();
            }
        } catch (e) {
            window.gpsAlert('ลบกฎไม่สำเร็จ', '', 'error');
        }
    }

    /* -------------------------------------------------------------------------
       7. RBAC & PERMISSIONS TAB
       ------------------------------------------------------------------------- */
    initRbacTab() {
        const roleSelect = document.getElementById('rbacRoleSelect');
        roleSelect.addEventListener('change', () => {
            const rid = parseInt(roleSelect.value, 10);
            if (rid) this.loadRolePermissions(rid);
        });

        document.getElementById('btnSaveRolePermissions').addEventListener('click', async () => {
            const rid = parseInt(roleSelect.value, 10);
            if (!rid) return window.gpsAlert('กรุณาเลือกบทบาท', '', 'error');

            const checkedBoxes = document.querySelectorAll('input[name="rbac_perm"]:checked');
            const pids = Array.from(checkedBoxes).map(cb => parseInt(cb.value, 10));

            try {
                const res = await fetch('../api/v1/admin/roles.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                    body: JSON.stringify({ role_id: rid, permission_ids: pids })
                });
                const data = await res.json();
                if (data.success) {
                    window.gpsAlert('บันทึกสิทธิ์ของบทบาทสำเร็จ', '', 'success');
                } else {
                    window.gpsAlert('ผิดพลาด: ' + data.message, '', 'error');
                }
            } catch (e) {
                window.gpsAlert('บันทึกสิทธิ์ไม่สำเร็จ', '', 'error');
            }
        });
    }

    escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        }[ch]));
    }

    getRoleThaiLabel(roleName, roleDescription = '') {
        const map = {
            SUPER_ADMIN: 'ผู้ดูแลระบบสูงสุด',
            ADMINISTRATOR: 'ผู้ดูแลระบบ',
            TRAINING_COMMANDER: 'ผู้บังคับบัญชาการฝึก',
            UNIT_COMMANDER: 'ผู้บังคับหน่วย',
            MONITORING_OFFICER: 'เจ้าหน้าที่เฝ้าตรวจ',
            PERSONNEL: 'กำลังพลผู้รับการฝึก',
            AUDITOR: 'ผู้ตรวจสอบระบบ',
            COMMANDER: 'ผู้บังคับบัญชา',
            OFFICER: 'นายทหาร',
            TRAINEE: 'ผู้รับการฝึก'
        };
        const code = String(roleName || '').toUpperCase();
        return (roleDescription && String(roleDescription).trim()) || map[code] || roleName || '-';
    }

    async loadRbac() {
        const roleSelect = document.getElementById('rbacRoleSelect');
        const container = document.getElementById('permissionsContainer');
        try {
            const res = await fetch('../api/v1/admin/roles.php');
            const data = await res.json();
            if (!res.ok || !data.success || !data.data) {
                throw new Error(data.message || `HTTP ${res.status}`);
            }
            this.allPermissions = data.data.permissions || [];
            const roles = data.data.roles || [];
            const defaultRoleId = roles.some(r => Number(r.id) === 2) ? 2 : Number(roles[0]?.id || 0);
            roleSelect.innerHTML = roles.map(r => `
                <option value="${r.id}" ${Number(r.id) === defaultRoleId ? 'selected' : ''}>${this.escapeHtml(this.getRoleThaiLabel(r.role_name, r.description))} (${this.escapeHtml(r.role_name)})</option>
            `).join('');

            if (defaultRoleId) {
                await this.loadRolePermissions(defaultRoleId);
            } else if (container) {
                container.innerHTML = '<div style="color: #94a3b8;">ไม่พบข้อมูลบทบาท</div>';
            }
        } catch (e) {
            console.error('RBAC load error:', e);
            if (container) {
                container.innerHTML = `<div style="color: #ef4444;">โหลดรายการสิทธิ์ไม่สำเร็จ: ${this.escapeHtml(e.message || 'Unknown error')}</div>`;
            }
        }
    }

    async loadRolePermissions(roleId) {
        const container = document.getElementById('permissionsContainer');
        try {
            const res = await fetch(`../api/v1/admin/roles.php?role_id=${roleId}`);
            const data = await res.json();
            if (!res.ok || !data.success || !data.data) {
                throw new Error(data.message || `HTTP ${res.status}`);
            }
            const assignedIds = new Set((data.data.assigned_permission_ids || []).map(Number));
            const perms = data.data.permissions || [];

            container.innerHTML = perms.map(p => {
                const isChecked = assignedIds.has(Number(p.id)) ? 'checked' : '';
                const code = this.escapeHtml(p.permission_code || p.code || '');
                const desc = this.escapeHtml(p.description || p.name || '-');
                return `
                    <label style="display: flex; align-items: flex-start; gap: 0.5rem; background: rgba(255,255,255,0.03); padding: 0.75rem; border-radius: 8px; cursor: pointer;">
                        <input type="checkbox" name="rbac_perm" value="${p.id}" ${isChecked} style="margin-top: 3px;">
                        <div>
                            <strong style="font-size: 0.85rem; color: #fff;">${code}</strong>
                            <div style="font-size: 0.75rem; color: #94a3b8;">${desc}</div>
                        </div>
                    </label>
                `;
            }).join('');
        } catch (e) {
            container.innerHTML = `<div style="color: #ef4444;">โหลดสิทธิ์ไม่สำเร็จ: ${this.escapeHtml(e.message || 'Unknown error')}</div>`;
        }
    }

    /* -------------------------------------------------------------------------
       8. SETTINGS & MAINTENANCE TAB
       ------------------------------------------------------------------------- */
    initSettingsTab() {
        document.getElementById('btnSaveSystemSettings').addEventListener('click', async () => {
            const settings = [
                { key: 'default_map_provider', value: document.getElementById('cfgMapProvider').value },
                { key: 'gps_tracking_interval_seconds', value: parseInt(document.getElementById('cfgGpsInterval').value, 10) },
                { key: 'offline_sync_batch_size', value: parseInt(document.getElementById('cfgSyncBatch').value, 10) },
                { key: 'stale_location_timeout_seconds', value: parseInt(document.getElementById('cfgStaleTimeout').value, 10) },
                { key: 'retention_gps_days', value: parseInt(document.getElementById('cfgRetentionDays').value, 10) },
                { key: 'esp32_device_token', value: (document.getElementById('cfgEsp32Token')?.value || '').trim() }
            ];

            for (const s of settings) {
                await fetch('../api/v1/admin/settings.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                    body: JSON.stringify(s)
                });
            }
            window.GPS_DEFAULT_MAP_PROVIDER = document.getElementById('cfgMapProvider').value;
            window.gpsAlert('บันทึกการตั้งค่าระบบและแผนที่เรียบร้อย', '', 'success');
        });

        // Maintenance
        document.getElementById('btnRunAnalyze').addEventListener('click', async () => {
            const res = await fetch('../api/v1/admin/maintenance.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ action: 'vacuum_analyze' })
            });
            const data = await res.json();
            window.gpsAlert(data.message, '', 'info');
        });

        document.getElementById('btnRunPrune').addEventListener('click', async () => {
            const days = await window.gpsPrompt('ล้างพิกัดเก่าเกินกี่วัน? (ค่าเริ่มต้น 90 วัน):', '90');
            if (!days) return;
            const res = await fetch('../api/v1/admin/maintenance.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ action: 'retention_prune', days: parseInt(days, 10) })
            });
            const data = await res.json();
            window.gpsAlert(data.message, '', 'info');
        });

        document.getElementById('btnRunBackup').addEventListener('click', async () => {
            const res = await fetch('../api/system/backup.php');
            const data = await res.json();
            window.gpsAlert(data.message || 'สำรองข้อมูลสำเร็จ', '', 'success');
        });
    }

    async loadSettings() {
        try {
            const res = await fetch('../api/v1/admin/settings.php');
            const data = await res.json();
            if (data.success && data.data) {
                const s = data.data;
                if (s.default_map_provider) document.getElementById('cfgMapProvider').value = s.default_map_provider.value;
                if (s.gps_tracking_interval_seconds) document.getElementById('cfgGpsInterval').value = s.gps_tracking_interval_seconds.value;
                if (s.offline_sync_batch_size) document.getElementById('cfgSyncBatch').value = s.offline_sync_batch_size.value;
                if (s.stale_location_timeout_seconds) document.getElementById('cfgStaleTimeout').value = s.stale_location_timeout_seconds.value;
                if (s.retention_gps_days) document.getElementById('cfgRetentionDays').value = s.retention_gps_days.value;
                if (s.esp32_device_token && document.getElementById('cfgEsp32Token')) {
                    document.getElementById('cfgEsp32Token').value = s.esp32_device_token.value || '';
                }
            }
            const genBtn = document.getElementById('btnGenEsp32Token');
            if (genBtn && !genBtn.dataset.bound) {
                genBtn.dataset.bound = '1';
                genBtn.addEventListener('click', () => {
                    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
                    let tok = 'esp32_';
                    for (let i = 0; i < 20; i++) tok += chars[Math.floor(Math.random() * chars.length)];
                    const inp = document.getElementById('cfgEsp32Token');
                    if (inp) inp.value = tok;
                });
            }
        } catch (e) {
            console.error('Settings load error:', e);
        }
    }

    /* -------------------------------------------------------------------------
       9. AUDIT TAB
       ------------------------------------------------------------------------- */
    initAuditTab() {
        const searchInput = document.getElementById('auditSearchInput');
        const loadMoreButton = document.getElementById('auditLoadMoreButton');
        const sentinel = document.getElementById('auditLogSentinel');

        searchInput?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') this.resetAuditLogs();
        });

        loadMoreButton?.addEventListener('click', () => this.loadAuditLogs());

        if (sentinel && 'IntersectionObserver' in window) {
            this.auditObserver = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) this.loadAuditLogs();
            }, { rootMargin: '350px 0px' });
            this.auditObserver.observe(sentinel);
        }
    }

    resetAuditLogs() {
        const tbody = document.getElementById('auditTableBody');
        const status = document.getElementById('auditLogStatus');
        const loadMoreButton = document.getElementById('auditLoadMoreButton');
        if (!tbody || !status || !loadMoreButton) return;

        this.auditRequestVersion++;
        this.auditAbortController?.abort();
        this.auditAbortController = null;
        this.auditLoading = false;
        this.auditPage = 1;
        this.auditHasMore = true;
        this.auditLoadedCount = 0;
        this.auditLogIds.clear();
        tbody.replaceChildren();
        status.textContent = 'กำลังโหลดบันทึก...';
        loadMoreButton.hidden = true;
        this.loadAuditLogs();
    }

    async loadAuditLogs() {
        const tbody = document.getElementById('auditTableBody');
        const status = document.getElementById('auditLogStatus');
        const loadMoreButton = document.getElementById('auditLoadMoreButton');
        const searchInput = document.getElementById('auditSearchInput');
        if (!tbody || !status || !loadMoreButton || !searchInput || this.auditLoading || !this.auditHasMore) return;

        const page = this.auditPage;
        const requestVersion = this.auditRequestVersion;
        const controller = new AbortController();
        this.auditAbortController = controller;
        this.auditLoading = true;
        loadMoreButton.hidden = true;
        status.textContent = page === 1 ? 'กำลังโหลดบันทึก...' : 'กำลังโหลดบันทึกเพิ่มเติม...';
        if (page === 1) tbody.replaceChildren();

        try {
            const search = searchInput.value.trim();
            const res = await fetch(
                `../api/v1/admin/audit-logs.php?page=${page}&limit=${this.auditLimit}&search=${encodeURIComponent(search)}`,
                { signal: controller.signal }
            );
            const data = await res.json();
            if (!res.ok || !data.success || !Array.isArray(data.data?.data)) {
                throw new Error(data.message || `HTTP ${res.status}`);
            }
            if (requestVersion !== this.auditRequestVersion) return;

            const items = data.data.data;
            const newItems = items.filter((item) => {
                const id = String(item.id);
                if (this.auditLogIds.has(id)) return false;
                this.auditLogIds.add(id);
                return true;
            });
            if (newItems.length > 0) {
                const escapeHtml = (value) => String(value ?? '-').replace(/[&<>"']/g, (character) => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                })[character]);
                tbody.insertAdjacentHTML('beforeend', newItems.map((a) => {
                    let details = a.context ?? '-';
                    if (typeof details === 'string' && details !== '-') {
                        try {
                            details = JSON.stringify(JSON.parse(details), null, 2);
                        } catch {
                            details = String(details);
                        }
                    } else if (typeof details !== 'string') {
                        details = JSON.stringify(details, null, 2);
                    }

                    return `
                        <tr>
                            <td data-label="เวลา">${escapeHtml(new Date(a.created_at).toLocaleString('th-TH'))}</td>
                            <td data-label="ผู้ดำเนินการ"><strong>${escapeHtml(a.full_name || a.username || 'System')}</strong></td>
                            <td data-label="การกระทำ"><code>${escapeHtml(a.action)}</code></td>
                            <td data-label="ประเภทข้อมูล">${escapeHtml(a.entity_type)}</td>
                            <td data-label="Record ID">${escapeHtml(a.entity_id)}</td>
                            <td data-label="IP Address"><span style="font-family: monospace; font-size: 0.75rem;">${escapeHtml(a.ip_address)}</span></td>
                            <td data-label="รายละเอียด"><pre class="audit-details">${escapeHtml(details)}</pre></td>
                        </tr>
                    `;
                }).join(''));
            }

            this.auditLoadedCount = this.auditLogIds.size;
            const total = Number(data.data.total) || 0;
            const totalPages = Number(data.data.pages) || Math.ceil(total / this.auditLimit);
            this.auditHasMore = items.length > 0 && page < totalPages;
            this.auditPage = this.auditHasMore ? page + 1 : page;

            if (this.auditLoadedCount === 0) {
                status.textContent = 'ไม่พบบันทึกการกระทำ';
            } else if (this.auditHasMore) {
                status.textContent = `แสดงแล้ว ${this.auditLoadedCount} จาก ${total} รายการ เลื่อนลงหรือกดโหลดเพิ่มเติม`;
                loadMoreButton.textContent = 'โหลดเพิ่มเติม';
                loadMoreButton.hidden = false;
            } else {
                status.textContent = `โหลดบันทึกครบแล้ว ${this.auditLoadedCount} รายการ`;
            }
        } catch (e) {
            if (requestVersion === this.auditRequestVersion && e.name !== 'AbortError') {
                status.textContent = `โหลดบันทึกไม่สำเร็จ: ${e.message}`;
                loadMoreButton.textContent = 'ลองอีกครั้ง';
                loadMoreButton.hidden = false;
            }
        } finally {
            if (requestVersion === this.auditRequestVersion) {
                this.auditLoading = false;
                this.auditAbortController = null;
            }
        }
    }
}

// Global modal helpers
function openModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('show');
}
function closeModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('show');
}

document.addEventListener('DOMContentLoaded', () => {
    window.adminApp = new AdminCenterApp();
});
