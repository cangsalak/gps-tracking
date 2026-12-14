/**
 * Activity Log Modal Controller (Bootstrap 5)
 * Fetches GET /api/v1/personnel/activity-logs.php and renders timeline/table
 * with filters (event_type, date range, search), pagination, and CSV export.
 */
class ActivityLogModalController {
    constructor() {
        this.modalEl = document.getElementById('activityLogModal');
        if (!this.modalEl) return;
        this.modal = new bootstrap.Modal(this.modalEl);

        this.currentUserId = null;
        this.currentPage = 1;

        this.titleEl    = document.getElementById('actLogModalTitle');
        this.subTitleEl = document.getElementById('actLogModalSub');
        this.tbodyEl    = document.getElementById('actLogTableBody');
        this.pageInfoEl = document.getElementById('actLogPageInfo');
        this.filterType = document.getElementById('actFilterType');
        this.filterFrom = document.getElementById('actFilterFrom');
        this.filterTo   = document.getElementById('actFilterTo');
        this.filterSearch = document.getElementById('actFilterSearch');
        this.btnSearch  = document.getElementById('btnActSearch');
        this.btnExport  = document.getElementById('btnActExportCsv');
        this.btnPrev    = document.getElementById('btnActPrev');
        this.btnNext    = document.getElementById('btnActNext');

        this.bindEvents();
    }

    bindEvents() {
        this.btnSearch?.addEventListener('click', () => {
            this.currentPage = 1;
            this.loadLogs();
        });
        this.filterType?.addEventListener('change', () => {
            this.currentPage = 1;
            this.loadLogs();
        });
        this.btnPrev?.addEventListener('click', () => {
            if (this.currentPage > 1) {
                this.currentPage--;
                this.loadLogs();
            }
        });
        this.btnNext?.addEventListener('click', () => {
            this.currentPage++;
            this.loadLogs();
        });
        this.btnExport?.addEventListener('click', () => {
            if (!this.currentUserId) return;
            const params = this.buildQueryParams();
            params.set('export', 'csv');
            const base = window.gpsUrl ? window.gpsUrl('api/v1/personnel/activity-logs.php') : 'api/v1/personnel/activity-logs.php';
            window.open(`${base}?${params.toString()}`, '_blank');
        });
    }

    open(userId, fullName = '', personnelId = '') {
        this.currentUserId = userId;
        this.currentPage = 1;
        if (this.titleEl) {
            this.titleEl.innerHTML = `<i class="bi bi-journal-text text-info me-2"></i>ประวัติกิจกรรมกำลังพล: ${this.escapeHtml(fullName || '#' + userId)}`;
        }
        if (this.subTitleEl) {
            this.subTitleEl.innerText = personnelId ? `รหัสประจำตัว: ${personnelId}` : '';
        }
        this.modal.show();
        this.loadLogs();
    }

    buildQueryParams() {
        const params = new URLSearchParams();
        params.set('user_id', String(this.currentUserId));
        params.set('page', String(this.currentPage));
        params.set('per_page', '15');
        if (this.filterType?.value) params.set('event_type', this.filterType.value);
        if (this.filterFrom?.value) params.set('from', this.filterFrom.value);
        if (this.filterTo?.value)   params.set('to', this.filterTo.value);
        if (this.filterSearch?.value.trim()) params.set('search', this.filterSearch.value.trim());
        return params;
    }

    async loadLogs() {
        if (!this.currentUserId || !this.tbodyEl) return;
        this.tbodyEl.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4"><div class="spinner-border spinner-border-sm text-info me-2"></div>กำลังโหลดประวัติกิจกรรม...</td></tr>';

        try {
            const params = this.buildQueryParams();
            const base = window.gpsUrl ? window.gpsUrl('api/v1/personnel/activity-logs.php') : 'api/v1/personnel/activity-logs.php';
            const res = await fetch(`${base}?${params.toString()}`);
            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || 'ไม่สามารถโหลดข้อมูลได้');
            }

            const { logs, total, page, total_pages, personnel } = json.data;
            if (personnel && this.subTitleEl) {
                this.subTitleEl.innerText = `รหัส: ${personnel.personnel_id || '-'} | หน่วย: ${personnel.unit_name || '-'}`;
            }

            if (this.pageInfoEl) {
                this.pageInfoEl.innerText = `หน้า ${page} / ${total_pages} (ทั้งหมด ${total} รายการ)`;
            }
            if (this.btnPrev) this.btnPrev.disabled = page <= 1;
            if (this.btnNext) this.btnNext.disabled = page >= total_pages;

            if (!logs || logs.length === 0) {
                this.tbodyEl.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">ไม่พบประวัติกิจกรรมในช่วงที่เลือก</td></tr>';
                return;
            }

            this.tbodyEl.innerHTML = logs.map((row) => {
                const badge = this.renderEventBadge(row.event_type);
                const parsedDt = new Date(String(row.occurred_at || '').replace(' ', 'T'));
                const dt = Number.isFinite(parsedDt.getTime())
                    ? parsedDt.toLocaleString('th-TH', { timeZone: 'Asia/Bangkok' })
                    : String(row.occurred_at || '-');
                const detailStr = row.event_detail && Object.keys(row.event_detail).length > 0
                    ? `<code class="text-info small">${this.escapeHtml(JSON.stringify(row.event_detail))}</code>`
                    : '<span class="text-muted">-</span>';
                return `
                    <tr>
                        <td class="text-nowrap small">${dt}</td>
                        <td>${badge}</td>
                        <td>${detailStr}</td>
                        <td class="small text-muted">${this.escapeHtml(row.client_ip || '-')}</td>
                        <td class="small text-muted text-truncate" style="max-width: 180px;" title="${this.escapeHtml(row.device_info || '')}">
                            ${this.escapeHtml(row.device_info || '-')}
                        </td>
                    </tr>
                `;
            }).join('');
        } catch (err) {
            this.tbodyEl.innerHTML = `<tr><td colspan="5" class="text-center text-danger py-4">${this.escapeHtml(err.message)}</td></tr>`;
        }
    }

    renderEventBadge(type) {
        const map = {
            LOGIN:           'bg-primary bg-opacity-25 text-primary border border-primary border-opacity-25',
            LOGOUT:          'bg-danger bg-opacity-25 text-danger border border-danger border-opacity-25',
            GPS_STARTED:     'bg-success bg-opacity-25 text-success border border-success border-opacity-25',
            GPS_STOPPED:     'bg-warning bg-opacity-25 text-warning border border-warning border-opacity-25',
            GPS_ERROR:       'bg-danger bg-opacity-25 text-danger border border-danger border-opacity-25',
            NETWORK_ONLINE:  'bg-info bg-opacity-25 text-info border border-info border-opacity-25',
            NETWORK_OFFLINE: 'bg-warning bg-opacity-25 text-warning border border-warning border-opacity-25',
            HEARTBEAT_LOST:  'bg-warning bg-opacity-25 text-warning border border-warning border-opacity-25',
        };
        const cls = map[type] || 'bg-secondary bg-opacity-25 text-light';
        return `<span class="badge ${cls}">${this.escapeHtml(type)}</span>`;
    }

    escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, (m) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[m]));
    }
}

document.addEventListener('DOMContentLoaded', () => {
    window.activityLogModal = new ActivityLogModalController();
    window.openActivityLogModal = (userId, fullName, personnelId) => {
        window.activityLogModal?.open(userId, fullName, personnelId);
    };
});
