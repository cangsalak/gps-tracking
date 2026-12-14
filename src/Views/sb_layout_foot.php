    </div><!-- /#layoutSidenav_content -->
</div><!-- /#layoutSidenav -->

<!-- Toast Notification Container -->
<div class="toast-container-custom" id="toastContainer"></div>

<div class="modal fade" id="profilePhotoModal" tabindex="-1" aria-labelledby="profilePhotoModalTitle" aria-describedby="profilePhotoHelp" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form id="profilePhotoForm">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="profilePhotoModalTitle">
                        <i class="bi bi-person-vcard text-primary me-2"></i>ข้อมูลส่วนตัว / รูปโปรไฟล์
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิดหน้าต่าง"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 align-items-center mb-3 pb-3 border-bottom">
                        <div class="col-auto">
                            <div class="profile-photo-preview-wrap mb-0">
                                <img id="profilePhotoPreview" alt="ตัวอย่างรูปโปรไฟล์" hidden>
                                <i class="bi bi-person-circle" id="profilePhotoPreviewFallback" aria-hidden="true"></i>
                            </div>
                        </div>
                        <div class="col">
                            <label class="form-label fw-semibold mb-1" for="profilePhotoInput">รูปโปรไฟล์ (ไม่บังคับเปลี่ยน)</label>
                            <input
                                id="profilePhotoInput"
                                class="form-control form-control-sm"
                                type="file"
                                name="photo"
                                accept="image/jpeg,image/png,image/webp"
                                aria-describedby="profilePhotoHelp profilePhotoMessage"
                            >
                            <p class="form-text mb-0" id="profilePhotoHelp">
                                รองรับ JPEG, PNG หรือ WebP ขนาดไม่เกิน 5 MB
                            </p>
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label small text-muted mb-1">รหัสประจำตัว</label>
                            <input type="text" id="upPersonnelId" class="form-control form-control-sm" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small text-muted mb-1">ชื่อผู้ใช้ (Username) <span class="text-danger">*</span></label>
                            <input type="text" id="upUsername" class="form-control form-control-sm" required maxlength="100" pattern="[A-Za-z0-9_.\-]{3,100}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small text-muted mb-1">บทบาท (Role)</label>
                            <input type="text" id="upRoleName" class="form-control form-control-sm" readonly>
                        </div>
                    </div>

                    <div class="row g-2">
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="upRank">ยศ</label>
                            <input type="text" id="upRank" class="form-control form-control-sm" maxlength="50" placeholder="เช่น พ.อ., ส.อ., นาย">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small mb-1" for="upFullName">ชื่อ - นามสกุล <span class="text-danger">*</span></label>
                            <input type="text" id="upFullName" class="form-control form-control-sm" maxlength="150" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1" for="upUnitId">สังกัด / หน่วย <span class="text-danger">*</span></label>
                            <select id="upUnitId" class="form-select form-select-sm" required></select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small mb-1" for="upPosition">ตำแหน่ง</label>
                            <input type="text" id="upPosition" class="form-control form-control-sm" maxlength="100">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1" for="upServiceNumber">เลขประจำตัวทหาร (10 หลัก)</label>
                            <input type="text" id="upServiceNumber" class="form-control form-control-sm" maxlength="50">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1" for="upBloodType">หมู่เลือด</label>
                            <select id="upBloodType" class="form-select form-select-sm">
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

                        <div class="col-md-6">
                            <label class="form-label small mb-1" for="upPhone">เบอร์โทรติดต่อ</label>
                            <input type="tel" id="upPhone" class="form-control form-control-sm" maxlength="50">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small mb-1" for="upEmergencyName">ชื่อผู้ติดต่อฉุกเฉิน</label>
                            <input type="text" id="upEmergencyName" class="form-control form-control-sm" maxlength="150">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small mb-1" for="upAllergies">ประวัติแพ้ยา / อาหาร</label>
                            <input type="text" id="upAllergies" class="form-control form-control-sm" placeholder="ไม่มี">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small mb-1" for="upMedicalNotes">ข้อมูลทางการแพทย์</label>
                            <input type="text" id="upMedicalNotes" class="form-control form-control-sm">
                        </div>

                        <div class="col-12">
                            <label class="form-label small mb-1" for="upAddress">ที่อยู่</label>
                            <textarea id="upAddress" class="form-control form-control-sm" rows="2" maxlength="500"></textarea>
                        </div>
                    </div>

                    <div id="profilePhotoMessage" class="small mt-2" role="status" aria-live="polite"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ปิด</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveProfilePhoto">
                        <i class="bi bi-check-circle me-1" aria-hidden="true"></i>บันทึกข้อมูลทั้งหมด
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bootstrap 5 Bundle JS & SweetAlert2 (Local) -->
<script src="<?= $basePrefix ?? '' ?>assets/vendor/bootstrap.bundle.min.js?v=<?= time() ?>"></script>
<script src="<?= $basePrefix ?? '' ?>assets/vendor/sweetalert2.all.min.js"></script>
<script>
// SweetAlert2 Global Helpers (SB Admin Theme)
window.gpsAlert = function (title, text = '', icon = 'info') {
    if (typeof Swal === 'undefined') { alert(text ? title + '\n' + text : title); return Promise.resolve(); }
    return Swal.fire({
        title, text, icon,
        background: '#fff', color: '#212529',
        confirmButtonColor: '#0d6efd', confirmButtonText: 'ตกลง'
    });
};

window.gpsConfirm = async function (title, text = '', confirmText = 'ยืนยัน', icon = 'warning') {
    if (typeof Swal === 'undefined') return confirm(text ? title + '\n' + text : title);
    const res = await Swal.fire({
        title, text, icon,
        showCancelButton: true,
        background: '#fff', color: '#212529',
        confirmButtonColor: icon === 'warning' || icon === 'error' ? '#dc3545' : '#0d6efd',
        cancelButtonColor: '#6c757d',
        confirmButtonText: confirmText,
        cancelButtonText: 'ยกเลิก',
        reverseButtons: true
    });
    return res.isConfirmed;
};

window.gpsPrompt = async function (title, defaultValue = '', placeholder = '') {
    if (typeof Swal === 'undefined') return prompt(title, defaultValue);
    const res = await Swal.fire({
        title,
        input: 'text',
        inputValue: defaultValue,
        inputPlaceholder: placeholder,
        showCancelButton: true,
        background: '#fff', color: '#212529',
        confirmButtonColor: '#0d6efd',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'ตกลง',
        cancelButtonText: 'ยกเลิก',
        inputValidator: (val) => {
            if (!val || !val.trim()) return 'กรุณาระบุข้อมูล';
        }
    });
    return res.isConfirmed ? res.value : null;
};
// Shared Sidebar Toggle & Global Logout
(function () {
    const toggleBtn = document.getElementById('sidebarToggle');
    const isDesktopNav = () => window.matchMedia('(min-width: 992px)').matches;
    const savedNavPreference = () => {
        const sessionValue = sessionStorage.getItem('gps_sidenav_toggled');
        if (sessionValue !== null) return sessionValue;
        const cookieValue = document.cookie.split('; ').find((value) => value.startsWith('gps_sidenav_toggled='));
        return cookieValue ? cookieValue.split('=')[1] : '0';
    };
    let desktopNav = isDesktopNav();
    if (desktopNav && savedNavPreference() === '1') {
        document.body.classList.add('sb-sidenav-toggled');
    }
    const syncSidebarState = () => {
        const desktop = isDesktopNav();
        if (desktop !== desktopNav) {
            document.body.classList.toggle('sb-sidenav-toggled', desktop && savedNavPreference() === '1');
            desktopNav = desktop;
        }
        toggleBtn?.setAttribute(
            'aria-expanded',
            String(desktop ? !document.body.classList.contains('sb-sidenav-toggled') : document.body.classList.contains('sb-sidenav-toggled'))
        );
    };
    syncSidebarState();
    window.addEventListener('resize', syncSidebarState);

    if (toggleBtn) {
        toggleBtn.addEventListener('click', (e) => {
            e.preventDefault();
            const desktop = isDesktopNav();
            const isToggled = document.body.classList.toggle('sb-sidenav-toggled');
            const isCollapsed = desktop && isToggled;
            sessionStorage.setItem('gps_sidenav_toggled', isCollapsed ? '1' : '0');
            document.cookie = `gps_sidenav_toggled=${isCollapsed ? '1' : '0'}; path=/; SameSite=Lax`;
            toggleBtn.setAttribute('aria-expanded', String(desktop ? !isCollapsed : isToggled));
            // Trigger Leaflet resize if map exists
            setTimeout(() => window.dispatchEvent(new Event('resize')), 320);
        });
    }

    // Close mobile sidebar when clicking backdrop
    document.addEventListener('click', (e) => {
        if (!isDesktopNav() && document.body.classList.contains('sb-sidenav-toggled')) {
            const nav = document.getElementById('layoutSidenav_nav');
            const btn = document.getElementById('sidebarToggle');
            if (nav && !nav.contains(e.target) && btn && !btn.contains(e.target)) {
                document.body.classList.remove('sb-sidenav-toggled');
                toggleBtn?.setAttribute('aria-expanded', 'false');
            }
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !isDesktopNav() && document.body.classList.contains('sb-sidenav-toggled')) {
            document.body.classList.remove('sb-sidenav-toggled');
            toggleBtn?.setAttribute('aria-expanded', 'false');
        }
    });

    // Global Logout
    const btnGlobalLogout = document.getElementById('btnGlobalLogout');
    if (btnGlobalLogout) {
        btnGlobalLogout.addEventListener('click', async () => {
            if (!(await window.gpsConfirm('ยืนยันออกจากระบบ?', 'คุณต้องการออกจากระบบใช่หรือไม่', 'ออกจากระบบ', 'question'))) return;
            const csrf = document.getElementById('csrfToken')?.value || '';
            await fetch('<?= $basePrefix ?? '' ?>api/auth/logout.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify({ reason: 'USER_LOGOUT' })
            }).catch(() => {});
            window.location.href = '<?= $basePrefix ?? '' ?>login.php?logged_out=1';
        });
    }

    // Helper Toast (SweetAlert2 Toast)
    window.showGpsToast = function (message, type = 'info') {
        if (typeof Swal !== 'undefined') {
            const iconMap = { success: 'success', danger: 'error', error: 'error', warning: 'warning', info: 'info' };
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: iconMap[type] || 'info',
                title: message,
                showConfirmButton: false,
                timer: 3200,
                timerProgressBar: true,
                background: '#fff',
                color: '#212529'
            });
            return;
        }
    };

    // Global Personnel Search on Top Navbar
    const navInput = document.getElementById('globalNavSearchInput');
    const navResults = document.getElementById('globalNavSearchResults');
    const navWrap = document.getElementById('globalNavSearchWrap');
    let navTimer = null;

    if (navInput && navResults) {
        navInput.addEventListener('input', () => {
            clearTimeout(navTimer);
            const q = navInput.value.trim();
            if (!q) {
                navResults.classList.add('d-none');
                navResults.innerHTML = '';
                return;
            }
            navTimer = setTimeout(async () => {
                try {
                    const res = await fetch(`<?= $basePrefix ?? '' ?>api/v1/personnel/search.php?q=${encodeURIComponent(q)}`);
                    const json = await res.json();
                    const list = json.data || [];
                    if (list.length === 0) {
                        navResults.innerHTML = '<div class="list-group-item text-muted small">ไม่พบกำลังพลที่ค้นหา</div>';
                    } else {
                        navResults.innerHTML = list.map((p) => {
                            const st = p.computed_status || 'OFFLINE';
                            const cls = st === 'ONLINE' ? 'badge-status-online' : (st === 'LOGOUT' ? 'badge-status-logout' : 'badge-status-offline');
                            return `
                                <button type="button" class="list-group-item list-group-item-action py-2 px-3"
                                    onclick="window.handleNavSearchSelect(${p.id})">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <strong class="small">${String(p.full_name).replace(/</g,'&lt;')}</strong>
                                        <span class="badge-status ${cls}" style="font-size:0.65rem;">${st}</span>
                                    </div>
                                    <div class="text-muted" style="font-size:0.72rem;">${p.personnel_id || '-'} • ${p.unit_name || '-'}</div>
                                </button>
                            `;
                        }).join('');
                    }
                    navResults.classList.remove('d-none');
                } catch (err) {
                    console.warn('[NAV_SEARCH] error:', err);
                }
            }, 250);
        });

        document.addEventListener('click', (e) => {
            if (navWrap && !navWrap.contains(e.target)) {
                navResults.classList.add('d-none');
            }
        });
    }

    window.handleNavSearchSelect = function (userId) {
        if (navResults) navResults.classList.add('d-none');
        if (window.dashboardApp && typeof window.dashboardApp.focusPersonnel === 'function') {
            window.dashboardApp.focusPersonnel(userId);
        } else {
            window.location.href = `<?= $basePrefix ?? '' ?>dashboard.php?focus_user=${userId}`;
        }
    };

    // Mandatory Auto-GPS Permission Check on Login (All roles EXCEPT SUPER_ADMIN)
    (function enforceMandatoryGpsPermission() {
        const role = (window.GPS_USER_ROLE || '').toUpperCase();
        if (role === 'SUPER_ADMIN' || !role) return;

        let isGpsLogoutInProgress = false;
        async function forceLogoutCountdown(reasonText) {
            if (isGpsLogoutInProgress) return;
            isGpsLogoutInProgress = true;
            const csrf = document.getElementById('csrfToken')?.value || '';
            // Log permission denial to activity_logs_detail
            fetch('<?= $basePrefix ?? '' ?>api/tracking/log-event.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify({ event_type: 'GPS_PERMISSION_DENIED', detail: { reason: reasonText, role } })
            }).catch(() => {});

            const performLogout = async () => {
                await fetch('<?= $basePrefix ?? '' ?>api/auth/logout.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                    body: JSON.stringify({ reason: 'GPS_PERMISSION_DENIED' })
                }).catch(() => {});
                window.location.href = '<?= $basePrefix ?? '' ?>login.php?logged_out=1';
            };

            let secondsLeft = 10;
            let timerInterval = null;

            if (typeof Swal !== 'undefined') {
                await Swal.fire({
                    icon: 'error',
                    title: 'จำเป็นต้องอนุญาตสิทธิ์ GPS',
                    html: `
                        <p class="mb-2">${reasonText}</p>
                        <p class="text-warning mb-0">กรุณาเปิดสิทธิ์ GPS แล้วเข้าสู่ระบบใหม่อีกครั้ง<br>
                        แตะ “ออกจากระบบ” ภายใน <strong id="gpsCountdownSec" class="fs-4 text-danger">${secondsLeft}</strong> วินาที หรือรอให้ระบบออกจากระบบอัตโนมัติ</p>
                    `,
                    background: '#fff',
                    color: '#212529',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showCancelButton: false,
                    confirmButtonColor: '#ef4444',
                    confirmButtonText: 'ออกจากระบบ',
                    didOpen: () => {
                        const secEl = document.getElementById('gpsCountdownSec');
                        timerInterval = setInterval(() => {
                            secondsLeft--;
                            if (secEl) secEl.textContent = String(Math.max(0, secondsLeft));
                            if (secondsLeft <= 0) {
                                clearInterval(timerInterval);
                                Swal.close();
                            }
                        }, 1000);
                    },
                    willClose: () => {
                        if (timerInterval) clearInterval(timerInterval);
                    }
                });
                await performLogout();
            } else {
                setTimeout(performLogout, 10000);
            }
        }

        window.forceGpsLogoutCountdown = forceLogoutCountdown;

        if (!navigator.geolocation) {
            window.GPS_GEOLOCATION_CHECK_PENDING = false;
            window.dispatchEvent(new CustomEvent('gps-position-error', {
                detail: { code: 2, message: 'เบราว์เซอร์นี้ไม่รองรับ GPS' }
            }));
            forceLogoutCountdown('อุปกรณ์หรือเบราว์เซอร์นี้ไม่รองรับ GPS Geolocation');
            return;
        }

        window.GPS_GEOLOCATION_CHECK_PENDING = true;
        navigator.geolocation.getCurrentPosition(
            (position) => {
                const fix = {
                    latitude: position.coords.latitude,
                    longitude: position.coords.longitude,
                    accuracy: position.coords.accuracy,
                    timestamp: position.timestamp
                };
                window.GPS_GEOLOCATION_CHECK_PENDING = false;
                window.GPS_CURRENT_POSITION = fix;
                window.dispatchEvent(new CustomEvent('gps-position-acquired', { detail: fix }));
                // GPS permission granted — if on tracker.php and not yet tracking, auto-start
                if (
                    window.pwaTracker &&
                    !window.pwaTracker.isTracking &&
                    window.GPS_HAS_ACTIVE_TRAINING_SESSION
                ) {
                    window.pwaTracker.startTracking();
                }
            },
            (err) => {
                window.GPS_GEOLOCATION_CHECK_PENDING = false;
                window.dispatchEvent(new CustomEvent('gps-position-error', {
                    detail: { code: err.code, message: err.message || 'อ่านตำแหน่ง GPS ไม่สำเร็จ' }
                }));
                if (err.code === 1) {
                    window.GPS_PERMISSION_DENIED = true;
                    forceLogoutCountdown('ท่านปฏิเสธการอนุญาตเข้าถึงตำแหน่ง GPS');
                }
            },
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 15000 }
        );
    })();
})();
</script>
<script>
// Global Background GPS & Heartbeat Tracker: keeps ONLINE + GPS alive on ANY authenticated page
(function startGlobalBackgroundGps() {
    const csrf = document.getElementById('csrfToken')?.value || '';
    const appUrl = (p) => (typeof window.gpsUrl === 'function' ? window.gpsUrl(p) : ('<?= $basePrefix ?? '' ?>' + p));

    // 1. Immediate & continuous heartbeat on EVERY page (even during page transition or before GPS lock)
    const sendKeepAliveHeartbeat = () => {
        if (window.GPS_PERMISSION_DENIED) return;
        if (document.visibilityState !== 'visible') return;
        fetch(appUrl('api/tracking/heartbeat.php'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ connection_status: 'ONLINE' }),
            keepalive: true
        }).catch(() => {});
    };
    sendKeepAliveHeartbeat();
    setInterval(sendKeepAliveHeartbeat, 8000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') sendKeepAliveHeartbeat();
    });

    const path = window.location.pathname || '';
    if (path.endsWith('/tracker.php') || path.endsWith('tracker.php')) return;
    if (!navigator.geolocation) return;

    let trackingStarted = false;
    let startingPromise = null;
    let lastSyncMs = 0;
    let lastPos = null;
    let seqNo = 0;

    const ensureTrackingStarted = async () => {
        if (trackingStarted) return true;
        if (startingPromise) return startingPromise;
        startingPromise = fetch(appUrl('api/tracking/start.php'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: '{}'
        })
            .then((r) => r.ok)
            .then((ok) => { trackingStarted = ok; return ok; })
            .catch(() => false)
            .finally(() => { startingPromise = null; });
        return startingPromise;
    };

    const syncPosition = async (pos, force = false) => {
        if (!pos || window.GPS_PERMISSION_DENIED) return;
        lastPos = pos;
        const now = Date.now();
        if (!force && now - lastSyncMs < 5000) return;
        lastSyncMs = now;

        sendKeepAliveHeartbeat();

        const started = await ensureTrackingStarted();
        if (!started) return;

        seqNo += 1;
        const uuid = (crypto.randomUUID ? crypto.randomUUID() : `${now}-${seqNo}-${Math.random().toString(16).slice(2)}`);
        const record = {
            idempotency_key: uuid,
            sequence_no: seqNo,
            latitude: pos.coords.latitude,
            longitude: pos.coords.longitude,
            accuracy: pos.coords.accuracy ?? 15,
            speed: pos.coords.speed ?? null,
            heading: pos.coords.heading ?? null,
            recorded_at: new Date(pos.timestamp || now).toISOString()
        };

        fetch(appUrl('api/v1/gps/sync.php'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({
                batch_idempotency_key: `bg-${uuid}`,
                sync_source: 'INTERNET',
                records: [record]
            })
        }).catch(() => {});
    };

    const onGpsFix = (pos) => {
        window.dispatchEvent(new CustomEvent('gps-position-acquired', {
            detail: {
                latitude: pos.coords.latitude,
                longitude: pos.coords.longitude,
                accuracy: pos.coords.accuracy,
                speed: pos.coords.speed,
                heading: pos.coords.heading,
                timestamp: pos.timestamp
            }
        }));
        syncPosition(pos);
    };

    navigator.geolocation.getCurrentPosition(onGpsFix, () => {}, { enableHighAccuracy: true, maximumAge: 15000, timeout: 10000 });
    navigator.geolocation.watchPosition(onGpsFix, () => {}, { enableHighAccuracy: true, maximumAge: 5000, timeout: 15000 });
    setInterval(() => {
        if (lastPos && document.visibilityState === 'visible') {
            syncPosition(lastPos);
        }
    }, 10000);
})();
</script>
<script src="<?= $basePrefix ?? '' ?>assets/js/profile_photo.js?v=<?= time() ?>"></script>
<script>
(function initializeMapPanelToggle() {
    const layout = document.getElementById('mapLayout');
    const sidebar = document.getElementById('sidebarPanel');
    const toggleButton = document.getElementById('btnToggleMapPanel');
    const reopenButton = document.getElementById('btnShowMapPanel');
    if (!layout || !sidebar || !toggleButton || !reopenButton) return;

    const setCollapsed = (collapsed, moveFocus = false) => {
        layout.classList.toggle('map-panel-collapsed', collapsed);
        toggleButton.setAttribute('aria-expanded', String(!collapsed));
        reopenButton.hidden = !collapsed;
        window.setTimeout(() => window.dispatchEvent(new Event('resize')), 320);
        if (moveFocus) (collapsed ? reopenButton : toggleButton).focus();
    };

    setCollapsed(window.matchMedia('(max-width: 767.98px)').matches);
    toggleButton.addEventListener('click', () => setCollapsed(true, true));
    reopenButton.addEventListener('click', () => setCollapsed(false, true));
})();

(function initializeGlobalSosNavbarAlert() {
    const btn = document.getElementById('globalSosNavbarBtn');
    const iconEl = document.getElementById('globalSosNavbarIcon');
    const labelEl = document.getElementById('globalSosNavbarLabel');
    const countEl = document.getElementById('globalSosNavbarCount');
    const topnav = document.querySelector('.sb-topnav');
    if (!btn) return;

    const basePrefix = <?= json_encode($basePrefix ?? '') ?>;
    const roleName = <?= json_encode(strtoupper((string)($user['role_name'] ?? ''))) ?>;
    const canManageAlerts = !['PERSONNEL', 'TRAINEE'].includes(roleName);
    let latestAlerts = [];

    const sevStyles = {
        CRITICAL: { bg: '#dc2626', text: '#ffffff', icon: '🚨', label: 'ฉุกเฉิน / SOS' },
        HIGH:     { bg: '#ea580c', text: '#ffffff', icon: '🟠', label: 'อุบัติเหตุ' },
        MEDIUM:   { bg: '#facc15', text: '#111827', icon: '🟡', label: 'เหตุผิดปกติ' },
        LOW:      { bg: '#0284c7', text: '#ffffff', icon: '🔵', label: 'รายงานสถานการณ์' }
    };

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    const fmtDisplayName = (it) => {
        const rank = String(it.rank || '').trim();
        const fn = String(it.full_name || '').trim();
        if (!rank) return fn || 'กำลังพล';
        if (!fn) return rank;
        return (fn === rank || fn.startsWith(rank + ' ')) ? fn : `${rank} ${fn}`;
    };

    async function refreshNavbarAlerts() {
        try {
            const res = await fetch(`${basePrefix}api/v1/tracking/report-incident.php?scope=active`, { cache: 'no-store' });
            if (!res.ok) return;
            const json = await res.json();
            latestAlerts = Array.isArray(json.data) ? json.data : [];

            if (latestAlerts.length === 0) {
                btn.classList.add('d-none');
                btn.classList.remove('d-flex', 'gps-alert-blink');
                if (topnav) topnav.style.borderBottom = '';
                return;
            }

            const topAlert = latestAlerts[0];
            const st = sevStyles[String(topAlert.severity || 'LOW').toUpperCase()] || sevStyles.LOW;
            const hasTriggered = latestAlerts.some((a) => String(a.status || '').toUpperCase() === 'TRIGGERED');

            btn.classList.remove('d-none');
            btn.classList.add('d-flex');
            btn.style.backgroundColor = st.bg;
            btn.style.borderColor = st.bg;
            btn.style.color = st.text;
            btn.classList.toggle('gps-alert-blink', hasTriggered);

            if (iconEl) iconEl.textContent = st.icon;
            if (labelEl) labelEl.textContent = st.label;
            if (countEl) countEl.textContent = String(latestAlerts.length);
            if (topnav) topnav.style.borderBottom = `3px solid ${st.bg}`;
        } catch (_err) {
            // Keep previous state on transient network error
        }
    }

    window.globalNavbarAlertAction = async function (eventId, action) {
        try {
            const csrf = document.getElementById('csrfToken')?.value || '';
            const res = await fetch(`${basePrefix}api/v1/tracking/report-incident.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify({ id: eventId, action, csrf_token: csrf })
            });
            const json = await res.json();
            if (!res.ok || !json.success) throw new Error(json.message || 'ดำเนินการไม่สำเร็จ');
            window.showGpsToast?.(json.message || 'อัปเดตสถานะแล้ว', 'success');
            await refreshNavbarAlerts();
            window.dashboardApp?.fetchLocations?.();
            if (latestAlerts.length === 0) {
                Swal.close();
            } else {
                btn.click();
            }
        } catch (err) {
            window.showGpsToast?.(err.message || 'เกิดข้อผิดพลาด', 'error');
        }
    };

    window.focusAlertReporter = function (userId) {
        if (typeof Swal !== 'undefined') Swal.close();
        if (window.dashboardApp && typeof window.dashboardApp.focusPersonnel === 'function') {
            window.dashboardApp.focusPersonnel(Number(userId));
        } else {
            window.location.href = `${basePrefix}dashboard.php?focus_user=${encodeURIComponent(userId)}`;
        }
    };

    btn.addEventListener('click', () => {
        if (typeof Swal === 'undefined' || latestAlerts.length === 0) return;
        const rowsHtml = latestAlerts.map((it) => {
            const st = sevStyles[String(it.severity || 'LOW').toUpperCase()] || sevStyles.LOW;
            const isTrig = String(it.status || '').toUpperCase() === 'TRIGGERED';
            const timeStr = it.triggered_at ? new Date(it.triggered_at).toLocaleString('th-TH') : '-';
            const coordStr = (it.latitude !== null && it.longitude !== null)
                ? `${Number(it.latitude).toFixed(5)}, ${Number(it.longitude).toFixed(5)}`
                : 'ไม่มีพิกัด';
            return `
                <div class="${isTrig ? 'gps-alert-blink' : ''}" style="border:2px solid ${st.bg}; border-radius:10px; padding:10px; margin-bottom:8px; text-align:left; background:#fff;">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; margin-bottom:4px;">
                        <strong style="color:#0f172a; font-size:0.95rem;">${st.icon} ${esc(fmtDisplayName(it))}</strong>
                        <span style="background:${st.bg}; color:${st.text}; font-size:0.72rem; font-weight:700; padding:2px 8px; border-radius:999px;">
                            ${esc(st.label)} • ${isTrig ? 'รอรับทราบ' : 'รับทราบแล้ว'}
                        </span>
                    </div>
                    <div style="font-size:0.78rem; color:#475569; margin-bottom:4px;">
                        รหัส: <strong>${esc(it.personnel_id || '-')}</strong> • สังกัด: ${esc(it.unit_name || '-')}
                    </div>
                    <div style="font-size:0.86rem; color:#1e293b; font-weight:600; background:#f8fafc; padding:6px 8px; border-radius:6px; margin-bottom:6px;">
                        ${esc(it.message || '-')}
                    </div>
                    <div style="font-size:0.74rem; color:#64748b; margin-bottom:6px;">
                        🕒 ${esc(timeStr)} &nbsp;|&nbsp; 📍 ${esc(coordStr)}
                    </div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                        <button type="button" onclick="window.focusAlertReporter(${Number(it.user_id)})"
                            style="background:#0f172a; color:#fff; border:none; border-radius:6px; padding:4px 10px; font-size:0.78rem; cursor:pointer; font-weight:600;">
                            📍 ดูบนแผนที่
                        </button>
                        ${(canManageAlerts && isTrig) ? `
                        <button type="button" onclick="window.globalNavbarAlertAction(${Number(it.id)}, 'acknowledge')"
                            style="background:#d97706; color:#fff; border:none; border-radius:6px; padding:4px 10px; font-size:0.78rem; cursor:pointer; font-weight:600;">
                            ✓ รับทราบ
                        </button>` : ''}
                        ${canManageAlerts ? `
                        <button type="button" onclick="window.globalNavbarAlertAction(${Number(it.id)}, 'resolve')"
                            style="background:#16a34a; color:#fff; border:none; border-radius:6px; padding:4px 10px; font-size:0.78rem; cursor:pointer; font-weight:600;">
                            ✔ ปิดเคส
                        </button>` : ''}
                    </div>
                </div>
            `;
        }).join('');

        Swal.fire({
            title: `🚨 รายการแจ้งเตือนเหตุการณ์ (${latestAlerts.length})`,
            html: `<div style="max-height:60vh; overflow-y:auto; padding:2px;">${rowsHtml}</div>`,
            width: 580,
            showConfirmButton: true,
            confirmButtonText: 'ปิดหน้าต่าง',
            confirmButtonColor: '#334155'
        });
    });

    refreshNavbarAlerts();
    setInterval(refreshNavbarAlerts, 4000);
})();
</script>
<?= $extraScripts ?? '' ?>
</body>
</html>
