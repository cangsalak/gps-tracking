/**
 * Live Map Dashboard Engine (Leaflet.js + Bootstrap 5 + 3-State Status)
 *
 * 3-State Marker Colors:
 *   ONLINE  -> Blue   (#3b82f6)
 *   OFFLINE -> Yellow (#f59e0b)
 *   LOGOUT  -> Red    (#ef4444)
 */
class LiveMapDashboard {
    constructor() {
        this.csrfToken = document.getElementById('csrfToken')?.value || '';
        this.map = null;
        this.activeTileLayer = null;
        this.currentProviderIndex = 0;
        this.markers = new Map(); // userId -> { marker, circle, data }
        this.geofenceLayerGroup = null;
        this.allPersonnel = [];
        this.isLimitedView = document.querySelector('.map-container')?.dataset.viewMode === 'limited';
        this.viewer = window.GPS_VIEWER || {};
        this.viewerId = Number(this.viewer.user_id);
        this.serverViewerLocation = null;
        this.viewerLocation = null;
        this.viewerLocationSource = null;
        this.viewerMarker = null;
        this.viewerCircle = null;
        this.hasFocusedViewer = false;
        this.browserFallbackRequested = false;
        this.includeViewerLocation = true;
        this.seenAlertIds = new Set();
        const urlParams = new URLSearchParams(window.location.search);
        this.pendingFocusUserId = urlParams.get('focus_user')
            ? parseInt(urlParams.get('focus_user'), 10)
            : null;

        // UI elements
        this.filterUnit = document.getElementById('filterUnit');
        this.filterSession = document.getElementById('filterSession');
        this.filterPhase = document.getElementById('filterPhase');
        this.searchInput = document.getElementById('searchInput');
        this.personnelContainer = document.getElementById('personnelContainer');
        this.cntTotal = document.getElementById('cntTotal');
        this.cntOnline = document.getElementById('cntOnline');
        this.cntOffline = document.getElementById('cntOffline');
        this.cntLogout = document.getElementById('cntLogout');
        this.btnFitAll = document.getElementById('btnFitAll');
        this.btnFocusSelf = document.getElementById('btnFocusSelf');
        this.mapProviderText = document.getElementById('mapProviderText');
        this.mapDot = document.getElementById('mapDot');
        this.selfLocationStatus = document.getElementById('selfLocationStatus');

        // Multi-Provider Configuration with Google Maps Terrain Primary
        this.baseLayers = {
            '🏔️ Google Maps ภูมิประเทศ (Terrain)': L.tileLayer('https://mt{s}.google.com/vt/lyrs=p&x={x}&y={y}&z={z}', {
                maxZoom: 20, subdomains: ['0', '1', '2', '3'], attribution: '&copy; Google Maps'
            }),
            '🛰️ Google Maps ดาวเทียม (Hybrid)': L.tileLayer('https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', {
                maxZoom: 20, subdomains: ['0', '1', '2', '3'], attribution: '&copy; Google Maps'
            }),
            '🗺️ Google Maps ถนน (Streets)': L.tileLayer('https://mt{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', {
                maxZoom: 20, subdomains: ['0', '1', '2', '3'], attribution: '&copy; Google Maps'
            }),
            '🌐 OpenStreetMap (สำรอง)': L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19, attribution: '&copy; OpenStreetMap contributors'
            })
        };

        this.tileProviders = [
            { name: 'Google Maps ภูมิประเทศ (Terrain)' },
            { name: 'Google Maps ดาวเทียม (Hybrid)' },
            { name: 'Google Maps ถนน (Streets)' },
            { name: 'OpenStreetMap Standard' }
        ];

        this.initMap();
        this.initEventListeners();
        this.loadGeofences();
        this.loadTacticalPlan();
        this.startPollingLoop();
    }

    initMap() {
        this.map = L.map('map', {
            zoomControl: false,
            attributionControl: true,
            preferCanvas: true
        });
        this.map.fitWorld({ animate: false });

        L.control.zoom({ position: 'topright' }).addTo(this.map);
        this.geofenceLayerGroup = L.layerGroup().addTo(this.map);
        this.tacticalPlanLayerGroup = L.layerGroup().addTo(this.map);

        L.control.layers(this.baseLayers, {
            '⭕ ขอบเขตการฝึก (Geofence)': this.geofenceLayerGroup,
            '🔶 แผนการฝึก / สัญลักษณ์ยุทธวิธี': this.tacticalPlanLayerGroup
        }, { position: 'topright', collapsed: true }).addTo(this.map);

        this.tacticalPlanFeatures = [];
        this.map3dCtrl = window.Map3DHelper ? window.Map3DHelper.attach({
            leafletMap: this.map,
            mapEl: document.getElementById('map'),
            containerEl: document.querySelector('.map-container'),
            buttonEl: document.getElementById('btnToggle3D'),
            getGeoJson: () => {
                const features = [];
                (this.allPersonnel || []).forEach(p => {
                    const lat = parseFloat(p.latitude);
                    const lng = parseFloat(p.longitude);
                    if (Number.isFinite(lat) && Number.isFinite(lng)) {
                        features.push({
                            type: 'Feature',
                            geometry: { type: 'Point', coordinates: [lng, lat] },
                            properties: {
                                color: this.getStatusColor(p.connection_status),
                                label: this.formatDisplayName(p, p.username || '')
                            }
                        });
                    }
                });
                (this.tacticalPlanFeatures || []).forEach(a => {
                    if (a.geometry) {
                        features.push({
                            type: 'Feature',
                            geometry: a.geometry,
                            properties: { color: a.style?.color || '#06b6d4', label: a.area_name || '' }
                        });
                    }
                });
                return { type: 'FeatureCollection', features };
            }
        }) : null;

        this.map.on('baselayerchange', (e) => {
            this.activeTileLayer = e.layer;
            this.setMapStatus('#10b981', `● ${e.name}`);
        });

        // Load Primary Tile Provider based on system_settings.default_map_provider
        const providerMap = {
            google_terrain: 0,
            google_satellite: 1,
            google_hybrid: 1,
            google_streets: 2,
            osm: 3
        };
        const defaultIdx = providerMap[window.GPS_DEFAULT_MAP_PROVIDER] ?? 0;
        this.loadTileProvider(defaultIdx);

        [100, 350, 800].forEach(ms => setTimeout(() => { if (this.map) this.map.invalidateSize(); }, ms));
    }

    loadTileProvider(index) {
        if (index >= this.tileProviders.length) {
            this.setMapStatus('#f59e0b', 'โหมดออฟไลน์: ไม่มีแผนที่ฐาน (พิกัด GPS ยังทำงานปกติ)');
            return;
        }
        this.currentProviderIndex = index;
        const provider = this.tileProviders[index];
        if (this.activeTileLayer) this.map.removeLayer(this.activeTileLayer);

        this.setMapStatus('#3b82f6', `กำลังโหลด: ${provider.name}...`);
        const baseKeys = Object.keys(this.baseLayers);
        this.activeTileLayer = this.baseLayers[baseKeys[index]];

        let loadSuccess = false;
        let failCount = 0;

        this.activeTileLayer.on('tileload', () => {
            if (!loadSuccess) {
                loadSuccess = true;
                this.setMapStatus('#10b981', `● แผนที่ออนไลน์ (${provider.name})`);
            }
        });
        this.activeTileLayer.on('tileerror', () => {
            failCount++;
            if (failCount >= 4 && !loadSuccess) {
                this.loadTileProvider(index + 1);
            }
        });

        this.activeTileLayer.addTo(this.map);
    }

    setMapStatus(dotColor, text) {
        if (!this.mapProviderText || !this.mapDot) return;
        this.mapDot.style.backgroundColor = dotColor;
        this.mapDot.style.boxShadow = `0 0 8px ${dotColor}`;
        this.mapProviderText.innerText = text;
    }

    initEventListeners() {
        this.searchInput?.addEventListener('input', () => this.renderPersonnelList());
        this.filterUnit?.addEventListener('change', () => this.fetchLiveLocations());
        this.filterPhase?.addEventListener('change', () => this.fetchLiveLocations());
        this.filterSession?.addEventListener('change', () => {
            this.fetchLiveLocations();
            this.loadGeofences();
            this.loadTacticalPlan();
        });
        this.btnFitAll?.addEventListener('click', () => this.fitAllPersonnel());
        this.btnFocusSelf?.addEventListener('click', () => {
            if (!this.viewerLocation) this.browserFallbackRequested = false;
            this.focusViewer(true);
        });

        window.addEventListener('gps-position-acquired', (event) => {
            this.applyBrowserPosition(event.detail);
        });
        window.addEventListener('gps-position-error', (event) => {
            this.showSelfLocationStatus(this.browserLocationErrorMessage(event.detail));
        });
        window.addEventListener('profile-photo-updated', (event) => {
            const photoUrl = event.detail?.profile_photo_url;
            if (Number(event.detail?.user_id) === this.viewerId && typeof photoUrl === 'string') {
                this.serverViewerLocation = {
                    ...(this.serverViewerLocation || this.viewer),
                    profile_photo_url: photoUrl,
                };
                if (this.viewerLocation) {
                    this.setViewerMarker({ ...this.viewerLocation, profile_photo_url: photoUrl }, this.viewerLocationSource);
                }
            }
            this.fetchLiveLocations();
        });

        window.addEventListener('resize', () => { if (this.map) this.map.invalidateSize(); });
        window.addEventListener('orientationchange', () => {
            setTimeout(() => { if (this.map) this.map.invalidateSize(); }, 250);
        });
    }

    startPollingLoop() {
        this.fetchLiveLocations();
        this.pollInterval = setInterval(() => this.fetchLiveLocations(), 3000);
    }

    async fetchLiveLocations() {
        const unitId = this.filterUnit?.value || '';
        const sessionId = this.filterSession?.value || '';
        const phase = this.filterPhase?.value || '';
        let url = (window.gpsUrl ? window.gpsUrl('api/v1/tracking/live-locations.php') : 'api/v1/tracking/live-locations.php') + '?';
        if (this.includeViewerLocation) url += 'include_viewer_location=1&';
        if (unitId) url += `unit_id=${encodeURIComponent(unitId)}&`;
        if (sessionId) url += `session_id=${encodeURIComponent(sessionId)}&`;
        if (phase) url += `phase=${encodeURIComponent(phase)}&`;

        try {
            const res = await fetch(url);
            const json = await res.json();
            if (!res.ok || !json.success || !json.data) {
                throw new Error(json.message || `Live location request failed (${res.status})`);
            }

            const list = Array.isArray(json.data) ? json.data : (json.data.personnel || []);
            const summary = json.data.summary || null;
            this.allPersonnel = list;
            this.updateMarkers(list, summary);
            this.renderPersonnelList();
            this.loadTacticalPlan();
            this.map3dCtrl?.sync();
            if (json.data.viewer_location) {
                this.applyServerViewerLocation(json.data.viewer_location);
            } else {
                const ownRecord = list.find((person) => Number(person.user_id) === this.viewerId);
                if (ownRecord) {
                    this.applyServerViewerLocation({ ...this.serverViewerLocation, ...ownRecord });
                }
            }
            this.includeViewerLocation = false;

            if (this.pendingFocusUserId) {
                const targetId = this.pendingFocusUserId;
                this.pendingFocusUserId = null;
                this.focusPersonnel(targetId);
            } else {
                this.focusViewerFirst();
            }
        } catch (error) {
            console.warn('[LIVE_MAP] Polling warning:', error);
            if (!this.pendingFocusUserId && !this.hasFocusedViewer) {
                this.requestBrowserFallback();
            }
        }
    }

    formatDisplayName(person, fallback = 'ผู้ใช้') {
        const rank = String(person?.rank || '').trim();
        const fullName = String(person?.full_name || '').trim();
        if (!rank) return fullName || fallback;
        if (!fullName) return rank;
        if (fullName === rank || fullName.startsWith(rank + ' ')) return fullName;
        return `${rank} ${fullName}`;
    }

    getStatusColor(status) {
        if (this.isLimitedView) return '#3b82f6';
        if (status === 'ONLINE' || status === 'LIVE') return '#3b82f6'; // Blue
        if (status === 'LOGOUT') return '#ef4444'; // Red
        return '#f59e0b'; // Yellow/Amber (OFFLINE / STALE)
    }

    getAlertStyle(alert) {
        const sev = String(alert?.severity || 'LOW').toUpperCase();
        const map = {
            CRITICAL: { color: '#ef4444', bg: '#fef2f2', text: '#991b1b', cls: 'gps-alert-frame-critical', label: 'ฉุกเฉิน / SOS', icon: '🚨' },
            HIGH: { color: '#f97316', bg: '#fff7ed', text: '#9a3412', cls: 'gps-alert-frame-high', label: 'อุบัติเหตุ / เจ็บป่วย', icon: '🟠' },
            MEDIUM: { color: '#eab308', bg: '#fefce8', text: '#854d0e', cls: 'gps-alert-frame-medium', label: 'เหตุผิดปกติ', icon: '🟡' },
            LOW: { color: '#0284c7', bg: '#f0f9ff', text: '#075985', cls: 'gps-alert-frame-low', label: 'รายงานสถานการณ์', icon: '🔵' }
        };
        return map[sev] || map.LOW;
    }

    buildIncidentFrameHtml(p) {
        const alert = p?.active_alert;
        if (!alert) return '';
        const st = this.getAlertStyle(alert);
        const isTriggered = String(alert.status || '').toUpperCase() === 'TRIGGERED';
        const statusText = isTriggered ? 'รอรับทราบ (TRIGGERED)' : 'รับทราบแล้ว (ACKNOWLEDGED)';
        const timeText = this.formatGpsTime(alert.triggered_at);
        const canAck = !this.isLimitedView;
        const ackBtn = (canAck && isTriggered)
            ? `<button type="button" onclick="window.handleIncidentAction(${alert.id}, 'acknowledge')"
                style="flex:1; background:#d97706; color:#fff; border:none; border-radius:6px; padding:4px 8px; font-size:11.5px; cursor:pointer; font-weight:600;">
                ✓ รับทราบ
               </button>`
            : '';
        const resolveBtn = canAck
            ? `<button type="button" onclick="window.handleIncidentAction(${alert.id}, 'resolve')"
                style="flex:1; background:#16a34a; color:#fff; border:none; border-radius:6px; padding:4px 8px; font-size:11.5px; cursor:pointer; font-weight:600;">
                ✔ ปิดเคส
               </button>`
            : '';
        const blinkClass = isTriggered ? 'gps-alert-blink' : '';

        return `
            <div class="${blinkClass}" style="margin-top:8px; border:2px solid ${st.color}; background:${st.bg}; color:${st.text}; border-radius:8px; padding:8px;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; margin-bottom:4px;">
                    <strong style="font-size:12.5px;">${st.icon} ${this.escapeHtml(st.label)}</strong>
                    <span style="font-size:10.5px; font-weight:700; padding:1px 6px; border-radius:999px; background:${st.color}; color:#fff;">
                        ${this.escapeHtml(statusText)}
                    </span>
                </div>
                <div style="font-size:12.5px; font-weight:600; color:#0f172a; margin-bottom:4px; word-break:break-word;">
                    ${this.escapeHtml(alert.message || '-')}
                </div>
                <div style="font-size:11px; color:#475569;">
                    เวลาแจ้ง: ${this.escapeHtml(timeText)}
                </div>
                ${(ackBtn || resolveBtn) ? `<div style="display:flex; gap:6px; margin-top:6px;">${ackBtn}${resolveBtn}</div>` : ''}
            </div>
        `;
    }

    createCustomMarkerIcon(status, name, profilePhotoUrl = null, isSelf = false, activeAlert = null) {
        const color = isSelf && this.viewerLocationSource === 'BROWSER'
            ? '#0891b2'
            : this.getStatusColor(status);
        const initials = String(name || '')
            .trim()
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => Array.from(part)[0] || '')
            .join('') || '•';
        const avatar = profilePhotoUrl
            ? `<img src="${this.escapeHtml(profilePhotoUrl)}" alt="">`
            : '';
        const alertStyle = activeAlert ? this.getAlertStyle(activeAlert) : null;
        const alertRingClass = activeAlert && String(activeAlert.status || '').toUpperCase() === 'TRIGGERED'
            ? 'gps-alert-blink'
            : '';
        const alertBadge = alertStyle
            ? `<span class="gps-marker-alert-badge ${alertRingClass}" style="background:${alertStyle.color};" title="${this.escapeHtml(alertStyle.label)}">!</span>`
            : '';
        return L.divIcon({
            className: 'custom-personnel-marker',
            html: `
                <div class="gps-personnel-marker ${isSelf ? 'gps-personnel-marker-self' : ''}" style="--marker-color:${alertStyle ? alertStyle.color : color}">
                    <div class="gps-personnel-marker-label">${alertStyle ? `${alertStyle.icon} ` : ''}${isSelf ? 'คุณ · ' : ''}${this.escapeHtml(name)}</div>
                    <div class="gps-personnel-marker-avatar ${alertRingClass}">
                        <span aria-hidden="true">${this.escapeHtml(initials)}</span>
                        ${avatar}
                        ${alertBadge}
                    </div>
                </div>
            `,
            iconSize: [42, 50],
            iconAnchor: [21, 50],
            popupAnchor: [0, -48]
        });
    }

    buildPopupHtml(p, status) {
        const displayName = this.formatDisplayName(p);
        const photoMarkup = p.profile_photo_url
            ? `<img class="gps-self-popup-photo" src="${this.escapeHtml(p.profile_photo_url)}" alt="">`
            : '';
        if (this.isLimitedView) {
            const hasCoords = p.latitude !== null && p.longitude !== null && p.latitude !== undefined && p.longitude !== undefined;
            const latVal = hasCoords ? parseFloat(p.latitude) : null;
            const lonVal = hasCoords ? parseFloat(p.longitude) : null;
            const gpsText = hasCoords ? `${latVal.toFixed(6)}, ${lonVal.toFixed(6)}` : 'ไม่มีพิกัด';
            const mgrsText = (hasCoords && window.MGRSConverter) ? window.MGRSConverter.forward(latVal, lonVal, true) : '-';
            const cleanPhone = String(p.phone || '').replace(/[^0-9+]/g, '');
            const phoneHtml = cleanPhone
                ? `<a href="tel:${this.escapeHtml(cleanPhone)}" style="color:#2563eb; text-decoration:underline; font-weight:600;"><i class="bi bi-telephone-fill"></i> ${this.escapeHtml(p.phone)}</a>`
                : 'ไม่ระบุ';
            return `
                <div style="font-family: sans-serif; font-size: 13px; line-height: 1.45; color: #1e293b; min-width: 210px;">
                    <div class="gps-self-popup-header">
                        ${photoMarkup}
                        <strong style="font-size: 14px; color: #0f172a;">${this.escapeHtml(displayName)}</strong>
                    </div>
                    GPS: <strong style="font-family:monospace;">${this.escapeHtml(gpsText)}</strong><br/>
                    MGRS: <strong style="color:#b45309; font-family:monospace;">${this.escapeHtml(mgrsText)}</strong><br/>
                    ${this.renderGeoBadgeHtml(p.latitude, p.longitude)}
                    เบอร์โทร: ${phoneHtml}
                </div>
            `;
        }

        const color = this.getStatusColor(status);
        const speedKmh = p.speed ? (p.speed * 3.6).toFixed(1) : '0.0';
        const accM = Math.round(p.accuracy || 10);
        const gpsTime = this.formatGpsTime(p.recorded_at);
        const receivedTime = this.formatGpsTime(p.received_at);
        const heartbeatTimestamp = this.parseGpsTimestamp(p.heartbeat_at);
        const hbTime = Number.isFinite(heartbeatTimestamp)
            ? new Date(heartbeatTimestamp).toLocaleTimeString('th-TH')
            : '-';
        const logoutTime = this.formatGpsTime(p.logout_at);
        const logoutInfo = status === 'LOGOUT' && p.logout_at
            ? `<div>เวลา Logout: <strong style="color:#dc2626">${this.escapeHtml(logoutTime)}</strong></div>`
            : '';
        const mgrsText = (window.MGRSConverter && p.latitude !== null && p.longitude !== null)
            ? window.MGRSConverter.forward(parseFloat(p.latitude), parseFloat(p.longitude), true)
            : '-';

        const incidentFrameHtml = this.buildIncidentFrameHtml(p);
        return `
            <div style="font-family: sans-serif; font-size: 13px; line-height: 1.45; color: #1e293b; min-width: 240px; max-width: 300px;">
                <div style="border:1px solid #cbd5e1; border-radius:8px; padding:8px; background:#f8fafc;">
                    <div class="gps-self-popup-header">
                        ${photoMarkup}
                        <strong style="font-size: 14px; color: #0f172a;">${this.escapeHtml(displayName)}</strong>
                    </div>
                    รหัส: <strong>${this.escapeHtml(p.personnel_id)}</strong><br/>
                    MGRS: <strong style="color:#b45309; font-family:monospace;">${this.escapeHtml(mgrsText)}</strong><br/>
                    ${this.renderGeoBadgeHtml(p.latitude, p.longitude)}
                    สังกัด: ${this.escapeHtml(p.unit_name)} (${this.escapeHtml(p.unit_code)})<br/>
                    ${p.phase_label ? `ห้วงการฝึก: <strong style="color:#0284c7;">${this.escapeHtml(p.phase_label)}</strong><br/>` : ''}
                    สถานะ: <span style="font-weight:bold; color:${color};">${status}</span><br/>
                    ความเร็ว: <strong>${speedKmh} กม./ชม.</strong> | แม่นยำ: ±${accM} ม.<br/>
                    เวลา GPS จากอุปกรณ์: ${this.escapeHtml(gpsTime)}<br/>
                    เวลาเซิร์ฟเวอร์รับพิกัด: ${this.escapeHtml(receivedTime)}<br/>
                    Heartbeat ล่าสุด: ${hbTime}
                    ${logoutInfo}
                    <div style="margin-top: 8px; padding-top: 6px; border-top: 1px solid #e2e8f0;">
                        <button type="button" onclick="window.openActivityLogModal(${p.user_id}, '${this.escapeAttr(displayName)}', '${this.escapeAttr(p.personnel_id)}')"
                            style="width:100%; background:#0f172a; color:#fff; border:none; border-radius:6px; padding:5px 8px; font-size:12px; cursor:pointer;">
                            📋 ดู Activity Log
                        </button>
                    </div>
                </div>
                ${incidentFrameHtml}
            </div>
        `;
    }

    updateMarkers(personnelList, summary = null) {
        const activeIds = new Set();
        let totalCount = personnelList.length;
        let onlineCount = 0;
        let offlineCount = 0;
        let logoutCount = 0;

        personnelList.forEach((p) => {
            const uid = parseInt(p.user_id, 10);
            const status = this.isLimitedView ? 'LIMITED' : (p.computed_status || 'OFFLINE');

            if (status === 'ONLINE' || status === 'LIVE') onlineCount++;
            else if (status === 'LOGOUT') logoutCount++;
            else offlineCount++;

            if (!p.has_gps && (p.latitude === null || p.longitude === null)) {
                return; // Skip map marker if no coordinates yet
            }

            activeIds.add(uid);
            const lat = parseFloat(p.latitude);
            const lon = parseFloat(p.longitude);
            const color = this.getStatusColor(status);
            const popupContent = this.buildPopupHtml(p, status);
            const isSelf = uid === this.viewerId;
            const displayName = this.formatDisplayName(p);

            if (this.markers.has(uid)) {
                const record = this.markers.get(uid);
                record.marker.setLatLng([lat, lon]);
                record.marker.setIcon(this.createCustomMarkerIcon(status, displayName, p.profile_photo_url, isSelf, p.active_alert));
                record.marker.setPopupContent(popupContent);
                record.circle.setLatLng([lat, lon]);
                record.circle.setRadius(Math.max(p.accuracy || 10, 5));
                record.circle.setStyle({ color, fillColor: color });
                record.data = p;
                this.attachAvatarFallback(record.marker);
            } else {
                const marker = L.marker([lat, lon], {
                    icon: this.createCustomMarkerIcon(status, displayName, p.profile_photo_url, isSelf, p.active_alert)
                }).addTo(this.map).bindPopup(popupContent);
                this.attachAvatarFallback(marker);

                // When clicking a LOGOUT marker, also offer immediate Activity Log access in popup
                const circle = L.circle([lat, lon], {
                    radius: Math.max(p.accuracy || 10, 5),
                    color, fillColor: color, fillOpacity: 0.12, weight: 1
                }).addTo(this.map);

                this.markers.set(uid, { marker, circle, data: p });
            }
        });

        for (const [uid, record] of this.markers.entries()) {
            if (!activeIds.has(uid)) {
                this.map.removeLayer(record.marker);
                this.map.removeLayer(record.circle);
                this.markers.delete(uid);
            }
        }

        if (summary) {
            totalCount   = summary.total ?? totalCount;
            onlineCount  = summary.online ?? onlineCount;
            offlineCount = summary.offline ?? offlineCount;
            logoutCount  = summary.logout ?? logoutCount;
        }

        if (this.cntTotal)   this.cntTotal.innerText   = totalCount;
        if (this.cntOnline)  this.cntOnline.innerText  = onlineCount;
        if (this.cntOffline) this.cntOffline.innerText = offlineCount;
        if (this.cntLogout)  this.cntLogout.innerText  = logoutCount;

        this.checkNewIncidents(personnelList);
    }

    applyServerViewerLocation(location) {
        if (!location || Number(location.user_id) !== this.viewerId) return;
        this.serverViewerLocation = location;

        if (location.latitude === null || location.longitude === null) return;
        const latitude = Number(location.latitude);
        const longitude = Number(location.longitude);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) return;

        const serverTimestamp = this.parseGpsTimestamp(location.recorded_at);
        const browserTimestamp = Number(this.viewerLocation?.position_timestamp);
        if (
            this.viewerLocationSource === 'BROWSER' &&
            Number.isFinite(browserTimestamp) &&
            Number.isFinite(serverTimestamp) &&
            serverTimestamp < browserTimestamp
        ) {
            this.setViewerMarker({
                ...location,
                ...this.viewerLocation,
                profile_photo_url: location.profile_photo_url || this.viewerLocation.profile_photo_url,
            }, 'BROWSER');
            return;
        }

        this.setViewerMarker(location, 'SERVER');
    }

    focusViewerFirst() {
        if (this.pendingFocusUserId || this.hasFocusedViewer) return;
        if (
            this.viewerLocation &&
            Number.isFinite(Number(this.viewerLocation.latitude)) &&
            Number.isFinite(Number(this.viewerLocation.longitude))
        ) {
            this.focusViewer();
            return;
        }
        this.requestBrowserFallback();
    }

    requestBrowserFallback() {
        if (this.pendingFocusUserId || this.browserFallbackRequested) return;
        this.browserFallbackRequested = true;

        if (window.GPS_CURRENT_POSITION) {
            this.applyBrowserPosition(window.GPS_CURRENT_POSITION);
            return;
        }
        if (window.GPS_GEOLOCATION_CHECK_PENDING) {
            this.showSelfLocationStatus('ไม่พบพิกัดในระบบ กำลังรอผล GPS จากเบราว์เซอร์');
            return;
        }
        if (!navigator.geolocation) {
            this.showSelfLocationStatus('อุปกรณ์นี้ไม่รองรับ GPS และยังไม่มีพิกัดที่บันทึกไว้');
            return;
        }

        this.showSelfLocationStatus('ไม่พบพิกัดในระบบ กำลังขอ GPS สดจากอุปกรณ์นี้');
        navigator.geolocation.getCurrentPosition(
            (position) => this.applyBrowserPosition({
                latitude: position.coords.latitude,
                longitude: position.coords.longitude,
                accuracy: position.coords.accuracy,
                timestamp: position.timestamp,
            }),
            (error) => this.showSelfLocationStatus(this.browserLocationErrorMessage(error)),
            { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 }
        );
    }

    applyBrowserPosition(position) {
        if (
            !position ||
            position.latitude === null ||
            position.longitude === null ||
            !Number.isFinite(Number(position.latitude)) ||
            !Number.isFinite(Number(position.longitude))
        ) {
            this.showSelfLocationStatus('เบราว์เซอร์ไม่ได้ส่งพิกัด GPS ที่ถูกต้อง');
            return;
        }
        if (this.viewerLocationSource === 'SERVER') return;

        const timestamp = Number(position.timestamp);
        const location = {
            ...(this.serverViewerLocation || this.viewer),
            latitude: Number(position.latitude),
            longitude: Number(position.longitude),
            accuracy: Number.isFinite(Number(position.accuracy)) ? Number(position.accuracy) : null,
            recorded_at: Number.isFinite(timestamp) ? new Date(timestamp).toISOString() : null,
            position_timestamp: timestamp,
            computed_status: 'GPS สด',
        };
        this.setViewerMarker(location, 'BROWSER');
    }

    setViewerMarker(location, source) {
        if (location.latitude === null || location.longitude === null) return;
        const latitude = Number(location.latitude);
        const longitude = Number(location.longitude);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) return;

        const previousSource = this.viewerLocationSource;
        const previousBrowserTimestamp = Number(this.viewerLocation?.position_timestamp);
        const serverTimestamp = this.parseGpsTimestamp(location.recorded_at);
        const browserFixIsNewer = source === 'SERVER' &&
            previousSource === 'BROWSER' &&
            Number.isFinite(previousBrowserTimestamp) &&
            Number.isFinite(serverTimestamp) &&
            serverTimestamp >= previousBrowserTimestamp;
        this.viewerLocation = { ...location, latitude, longitude };
        this.viewerLocationSource = source;
        const status = source === 'BROWSER' ? 'GPS สด' : (location.computed_status || 'OFFLINE');
        const icon = this.createCustomMarkerIcon(
            status,
            this.formatDisplayName({ rank: location.rank || this.viewer.rank, full_name: location.full_name || this.viewer.full_name }),
            location.profile_photo_url,
            true
        );
        const popup = this.buildViewerPopupHtml(location, source);
        const color = source === 'BROWSER' ? '#0891b2' : this.getStatusColor(status);
        const markerRecord = this.markers.get(this.viewerId);
        let marker;

        if (markerRecord) {
            marker = markerRecord.marker;
            marker.setLatLng([latitude, longitude]);
            marker.setIcon(icon);
            marker.setPopupContent(popup);
            markerRecord.circle.setLatLng([latitude, longitude]);
            markerRecord.circle.setRadius(Math.max(Number(location.accuracy) || 10, 5));
            markerRecord.circle.setStyle({ color, fillColor: color });
            markerRecord.data = location;
            this.removeSeparateViewerMarker();
        } else {
            if (this.viewerMarker) {
                marker = this.viewerMarker;
                marker.setLatLng([latitude, longitude]);
                marker.setIcon(icon);
                marker.setPopupContent(popup);
            } else {
                marker = L.marker([latitude, longitude], { icon })
                    .addTo(this.map)
                    .bindPopup(popup);
                this.viewerMarker = marker;
            }

            const radius = Math.max(Number(location.accuracy) || 10, 5);
            if (this.viewerCircle) {
                this.viewerCircle.setLatLng([latitude, longitude]);
                this.viewerCircle.setRadius(radius);
                this.viewerCircle.setStyle({ color, fillColor: color });
            } else {
                this.viewerCircle = L.circle([latitude, longitude], {
                    radius,
                    color,
                    fillColor: color,
                    fillOpacity: 0.1,
                    weight: 2,
                }).addTo(this.map);
            }
        }

        this.attachAvatarFallback(marker);
        this.showSelfLocationStatus(
            source === 'SERVER'
                ? `พิกัดล่าสุดของคุณจากระบบ · ${this.formatGpsTime(location.recorded_at)}`
                : 'GPS สดจากอุปกรณ์นี้ · พิกัดนี้แสดงบนแผนที่เท่านั้น ไม่ได้บันทึกหรือส่งเข้าระบบ'
        );

        if (!this.pendingFocusUserId && (!this.hasFocusedViewer || browserFixIsNewer)) {
            this.focusViewer();
        }
    }

    removeSeparateViewerMarker() {
        if (this.viewerMarker) this.map.removeLayer(this.viewerMarker);
        if (this.viewerCircle) this.map.removeLayer(this.viewerCircle);
        this.viewerMarker = null;
        this.viewerCircle = null;
    }

    focusViewer(openPopup = false) {
        const location = this.viewerLocation;
        if (!location) {
            this.requestBrowserFallback();
            return;
        }
        const latitude = Number(location.latitude);
        const longitude = Number(location.longitude);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
            this.requestBrowserFallback();
            return;
        }

        const marker = this.markers.get(this.viewerId)?.marker || this.viewerMarker;
        const zoom = Math.max(this.map.getZoom(), 16);
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            this.map.setView([latitude, longitude], zoom);
        } else {
            this.map.flyTo([latitude, longitude], zoom, { duration: 0.8 });
        }
        if (openPopup) {
            marker?.openPopup();
        }
        this.hasFocusedViewer = true;
    }

    buildViewerPopupHtml(location, source) {
        const photo = location.profile_photo_url
            ? `<img class="gps-self-popup-photo" src="${this.escapeHtml(location.profile_photo_url)}" alt="">`
            : '';
        const latNum = Number(location.latitude);
        const lonNum = Number(location.longitude);
        const coordinates = `${latNum.toFixed(6)}, ${lonNum.toFixed(6)}`;
        const mgrsText = (window.MGRSConverter && Number.isFinite(latNum) && Number.isFinite(lonNum))
            ? window.MGRSConverter.forward(latNum, lonNum, true)
            : '-';
        const cleanPhone = String(location.phone || '').replace(/[^0-9+]/g, '');
        const phoneHtml = cleanPhone
            ? `<a href="tel:${this.escapeHtml(cleanPhone)}" style="color:#2563eb; text-decoration:underline; font-weight:600;"><i class="bi bi-telephone-fill"></i> ${this.escapeHtml(location.phone)}</a>`
            : '';
        const status = source === 'BROWSER'
            ? 'GPS สดจากอุปกรณ์นี้ (ไม่บันทึก)'
            : (location.computed_status || 'OFFLINE');
        const displayName = [location.rank, location.full_name || this.viewer.full_name || 'ผู้ใช้'].filter(Boolean).join(' ');
        const lines = [
            location.personnel_id ? `รหัส: ${this.escapeHtml(location.personnel_id)}` : '',
            location.position ? `ตำแหน่ง: ${this.escapeHtml(location.position)}` : '',
            location.unit_name ? `หน่วย: ${this.escapeHtml(location.unit_name)}` : '',
            location.session_name ? `รอบฝึก: ${this.escapeHtml(location.session_name)}` : '',
            phoneHtml ? `เบอร์โทร: ${phoneHtml}` : '',
            `สถานะ: <strong>${this.escapeHtml(status)}</strong>`,
            `พิกัด: <span style="font-family:monospace;">${this.escapeHtml(coordinates)}</span>`,
            `MGRS: <strong style="color:#b45309; font-family:monospace;">${this.escapeHtml(mgrsText)}</strong>`,
            `ความแม่นยำ: ±${Math.round(Number(location.accuracy) || 0)} ม.`,
            `เวลา GPS จากอุปกรณ์: ${this.escapeHtml(this.formatGpsTime(location.recorded_at))}`,
            source === 'SERVER' && location.received_at
                ? `เวลาเซิร์ฟเวอร์รับพิกัด: ${this.escapeHtml(this.formatGpsTime(location.received_at))}`
                : '',
            source === 'SERVER' && location.heartbeat_at
                ? `Heartbeat ล่าสุด: ${this.escapeHtml(this.formatGpsTime(location.heartbeat_at))}`
                : '',
        ].filter(Boolean);

        return `
            <div class="gps-viewer-popup" style="font-size:13px;line-height:1.5;color:#1e293b;min-width:230px">
                <div class="gps-self-popup-header">
                    ${photo}
                    <div>
                        <strong>${this.escapeHtml(displayName)}</strong><br>
                        <small>ตำแหน่งของฉัน</small>
                    </div>
                </div>
                ${lines.map((line) => `<div>${line}</div>`).join('')}
            </div>
        `;
    }

    attachAvatarFallback(marker) {
        const image = marker.getElement()?.querySelector('.gps-personnel-marker-avatar img');
        image?.addEventListener('error', () => image.remove(), { once: true });
    }

    showSelfLocationStatus(message) {
        if (this.selfLocationStatus) this.selfLocationStatus.textContent = message;
    }

    browserLocationErrorMessage(error) {
        const messages = {
            1: 'ไม่พบพิกัดในระบบ และเบราว์เซอร์ไม่ได้รับอนุญาตให้ใช้ GPS',
            2: 'ไม่พบพิกัดในระบบ และอุปกรณ์อ่านตำแหน่ง GPS ไม่ได้',
            3: 'ไม่พบพิกัดในระบบ และการอ่าน GPS หมดเวลา',
        };
        return messages[Number(error?.code)] || 'ไม่พบพิกัดในระบบและอ่าน GPS สดจากอุปกรณ์ไม่ได้';
    }

    parseGpsTimestamp(value) {
        if (!value) return Number.NaN;
        const text = String(value).trim()
            .replace(/^(\d{4}-\d{2}-\d{2})\s+/, '$1T')
            .replace(/(T\d{2}:\d{2}:\d{2}(?:\.\d+)?)([+-]\d{2})$/, '$1$2:00')
            .replace(/(T\d{2}:\d{2}:\d{2}(?:\.\d+)?)([+-]\d{2})(\d{2})$/, '$1$2:$3');
        const normalized = /(?:Z|[+-]\d{2}:\d{2})$/i.test(text) ? text : `${text}Z`;
        return Date.parse(normalized);
    }

    formatGpsTime(value) {
        const timestamp = this.parseGpsTimestamp(value);
        return Number.isFinite(timestamp)
            ? new Date(timestamp).toLocaleString('th-TH')
            : 'ไม่ทราบเวลา';
    }

    fitAllPersonnel() {
        const mapMarkers = Array.from(this.markers.values()).map((record) => record.marker);
        if (this.viewerMarker) mapMarkers.push(this.viewerMarker);
        if (mapMarkers.length === 0) return;
        const group = new L.featureGroup(mapMarkers);
        this.map.fitBounds(group.getBounds().pad(0.15));
    }

    renderPersonnelList() {
        const query = (this.searchInput?.value || '').toLowerCase().trim();
        const filtered = this.allPersonnel.filter((p) => {
            const searchableFields = this.isLimitedView
                ? [p.rank, p.full_name, p.address, p.phone]
                : [p.rank, p.full_name, p.personnel_id, p.unit_name];
            return searchableFields.some((value) => value && value.toLowerCase().includes(query));
        });

        if (filtered.length === 0) {
            this.personnelContainer.innerHTML = '<div class="text-center text-muted py-4 small">ไม่พบกำลังพลที่ตรงกับเงื่อนไข</div>';
            return;
        }

        this.personnelContainer.innerHTML = filtered.map((p) => {
            const displayName = this.formatDisplayName(p);
            const alert = p.active_alert || null;
            const alertStyle = alert ? this.getAlertStyle(alert) : null;
            const isTriggered = alert && String(alert.status || '').toUpperCase() === 'TRIGGERED';
            const alertCardClass = alertStyle
                ? `${alertStyle.cls} ${isTriggered ? 'gps-alert-blink' : ''}`
                : '';
            const alertBadgeHtml = alertStyle
                ? `<div class="mt-1 px-2 py-1 rounded d-flex justify-content-between align-items-center" style="background:${alertStyle.color}; color:#fff; font-size:0.7rem; font-weight:600;">
                        <span class="text-truncate me-1">${alertStyle.icon} ${this.escapeHtml(alertStyle.label)}</span>
                        <span>${isTriggered ? 'แจ้งใหม่' : 'รับทราบ'}</span>
                   </div>`
                : '';

            if (this.isLimitedView) {
                const hasCoords = p.latitude !== null && p.longitude !== null && p.latitude !== undefined && p.longitude !== undefined;
                const latVal = hasCoords ? parseFloat(p.latitude) : null;
                const lonVal = hasCoords ? parseFloat(p.longitude) : null;
                const gpsText = hasCoords ? `${latVal.toFixed(6)}, ${lonVal.toFixed(6)}` : 'ไม่มีพิกัด';
                const mgrsText = (hasCoords && window.MGRSConverter) ? window.MGRSConverter.forward(latVal, lonVal, true) : '-';
                const cleanPhone = String(p.phone || '').replace(/[^0-9+]/g, '');
                const phoneHtml = cleanPhone
                    ? `<a href="tel:${this.escapeHtml(cleanPhone)}" onclick="event.stopPropagation();" class="text-info text-decoration-none fw-semibold"><i class="bi bi-telephone-fill me-1"></i>${this.escapeHtml(p.phone)}</a>`
                    : 'ไม่ระบุ';
                return `
                    <div class="personnel-item ${alertCardClass}" onclick="window.dashboardApp.focusPersonnel(${p.user_id})">
                        <strong class="text-white small">${this.escapeHtml(displayName)}</strong>
                        ${alertBadgeHtml}
                        <div class="text-muted mt-1" style="font-size: 0.75rem;">
                            <div>GPS: <span class="font-monospace">${this.escapeHtml(gpsText)}</span></div>
                            <div>MGRS: <span class="font-monospace text-warning">${this.escapeHtml(mgrsText)}</span></div>
                            ${hasCoords ? this.renderGeoBadgeHtml(latVal, lonVal, 'text-info') : ''}
                            <div>เบอร์โทร: ${phoneHtml}</div>
                        </div>
                    </div>
                `;
            }

            const status = p.computed_status || 'OFFLINE';
            let badgeCls = 'badge-status-offline';
            if (status === 'ONLINE' || status === 'LIVE') badgeCls = 'badge-status-online';
            else if (status === 'LOGOUT') badgeCls = 'badge-status-logout';

            const speed = p.speed ? (p.speed * 3.6).toFixed(1) : '0.0';
            const gpsBadge = p.has_gps || p.latitude !== null ? '' : '<span class="text-muted ms-1">(ไม่มีพิกัด)</span>';
            const phasePill = p.phase_label ? `<span class="badge bg-info bg-opacity-25 text-info ms-1" style="font-size:0.65rem;">${this.escapeHtml(p.phase_label)}</span>` : '';

            return `
                <div class="personnel-item ${alertCardClass}" onclick="window.dashboardApp.focusPersonnel(${p.user_id})">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <strong class="text-white small">${this.escapeHtml(displayName)}${phasePill}</strong>
                        <span class="badge-status ${badgeCls}">
                            <span class="pulse-dot"></span>${status}
                        </span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center text-muted" style="font-size: 0.75rem;">
                        <span>รหัส: ${this.escapeHtml(p.personnel_id)}${gpsBadge}</span>
                        <div class="d-flex align-items-center gap-2">
                            <span>${speed} กม./ชม.</span>
                            <button type="button" class="btn btn-sm btn-ghost py-0 px-1" style="font-size:0.7rem;"
                                onclick="event.stopPropagation(); window.openActivityLogModal(${p.user_id}, '${this.escapeAttr(displayName)}', '${this.escapeAttr(p.personnel_id)}')"
                                title="ดู Activity Log">
                                <i class="bi bi-journal-text"></i>
                            </button>
                        </div>
                    </div>
                    ${(p.has_gps || p.latitude !== null) ? this.renderGeoBadgeHtml(p.latitude, p.longitude, 'text-info mt-1') : ''}
                    ${alertBadgeHtml}
                </div>
            `;
        }).join('');
    }

    focusPersonnel(userId) {
        if (Number(userId) === this.viewerId) {
            this.focusViewer(true);
            return;
        }
        if (this.markers.has(userId)) {
            const { marker } = this.markers.get(userId);
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                this.map.setView(marker.getLatLng(), 17);
            } else {
                this.map.flyTo(marker.getLatLng(), 17, { duration: 0.8 });
            }
            marker.openPopup();
        } else {
            const p = this.allPersonnel.find(x => parseInt(x.user_id, 10) === userId);
            if (p && !this.isLimitedView) {
                window.openActivityLogModal?.(p.user_id, this.formatDisplayName(p), p.personnel_id);
            }
        }
    }

    async loadGeofences() {
        const sessionId = this.filterSession?.value || '';
        this.geofenceLayerGroup.clearLayers();
        if (!sessionId) return;

        try {
            const res = await fetch(`api/geofences/list.php?session_id=${encodeURIComponent(sessionId)}`);
            const data = await res.json();
            if (data.success && Array.isArray(data.data)) {
                data.data.forEach((gf) => {
                    if (gf.geometry_type === 'CIRCLE') {
                        const center = gf.geometry_data;
                        L.circle([center[0], center[1]], {
                            radius: parseFloat(gf.radius),
                            color: '#ef4444', fillColor: '#ef4444', fillOpacity: 0.15, weight: 2, dashArray: '5, 5'
                        }).addTo(this.geofenceLayerGroup).bindTooltip(`⭕ เขตฝึก: ${gf.name}`);
                    } else if (gf.geometry_type === 'POLYGON') {
                        L.polygon(gf.geometry_data, {
                            color: '#f59e0b', fillColor: '#f59e0b', fillOpacity: 0.15, weight: 2
                        }).addTo(this.geofenceLayerGroup).bindTooltip(`🔶 เขตฝึก: ${gf.name}`);
                    }
                });
            }
        } catch (e) {
            console.warn('[GEOFENCE] Load warning:', e);
        }
    }

    async loadTacticalPlan() {
        if (!this.tacticalPlanLayerGroup) return;
        const sessionId = this.filterSession?.value || '';
        try {
            const url = sessionId
                ? `api/v1/tracking/tactical-plan.php?session_id=${encodeURIComponent(sessionId)}`
                : 'api/v1/tracking/tactical-plan.php';
            const res = await fetch(url);
            if (!res.ok) return;
            const json = await res.json();
            if (!json.success || !Array.isArray(json.data)) return;

            this.tacticalPlanLayerGroup.clearLayers();
            this.tacticalPlanFeatures = json.data;
            json.data.forEach((a) => {
                if (!a.geometry) return;
                const st = a.style || {};
                const color = st.color || '#06b6d4';
                const iconChar = st.icon || '';
                const layer = L.geoJSON(a.geometry, {
                    style: { color, weight: a.geometry.type === 'LineString' ? 4 : 2, fillColor: color, fillOpacity: 0.16 },
                    pointToLayer: (_f, latlng) => {
                        if (iconChar) {
                            return L.marker(latlng, {
                                icon: L.divIcon({
                                    className: 'tactical-symbol-marker',
                                    html: `<div style="background:${this.escapeAttr(color)};color:#fff;border:2px solid #fff;border-radius:50%;width:30px;height:30px;display:flex;align-items:center;justify-content:center;font-size:15px;box-shadow:0 2px 6px rgba(0,0,0,0.4);">${this.escapeHtml(iconChar)}</div>`,
                                    iconSize: [30, 30],
                                    iconAnchor: [15, 15]
                                })
                            });
                        }
                        return L.circleMarker(latlng, { radius: 6, color, fillColor: color, fillOpacity: 0.75, weight: 2 });
                    }
                }).addTo(this.tacticalPlanLayerGroup);
                layer.bindTooltip(`${iconChar ? iconChar + ' ' : ''}${this.escapeHtml(a.area_name)}`);
                layer.bindPopup(
                    `<strong>${this.escapeHtml(iconChar)} ${this.escapeHtml(a.area_name)}</strong><br>` +
                    `<small>${this.escapeHtml(a.area_type || '')} (${this.escapeHtml(a.area_code || '')})</small>` +
                    (a.description ? `<br><small>${this.escapeHtml(a.description)}</small>` : '')
                );
            });
        } catch (e) {
            console.warn('[TACTICAL_PLAN] Load warning:', e);
        }
    }

    renderGeoBadgeHtml(latRaw, lngRaw, extraClass = '') {
        const lat = parseFloat(latRaw);
        const lng = parseFloat(lngRaw);
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) return '';
        if (!this.geoCache) this.geoCache = new Map();
        if (!this.geoPending) this.geoPending = new Set();

        const key = `${lat.toFixed(3)},${lng.toFixed(3)}`;
        const cached = this.geoCache.get(key);
        if (!cached && !this.geoPending.has(key)) {
            this.geoPending.add(key);
            fetch(`api/v1/tracking/reverse-geocode.php?lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}`)
                .then((r) => r.json())
                .then((json) => {
                    const label = json?.data?.label || 'ไม่ระบุอำเภอ/จังหวัด';
                    this.geoCache.set(key, label);
                    document.querySelectorAll(`[data-geo-key="${key}"]`).forEach((el) => {
                        el.textContent = `📍 ${label}`;
                    });
                })
                .catch(() => {})
                .finally(() => this.geoPending.delete(key));
        }

        const display = cached || 'กำลังค้นหาอำเภอ/จังหวัด...';
        return `<div class="${extraClass}" style="font-size:0.75rem;" data-geo-key="${key}">📍 ${this.escapeHtml(display)}</div>`;
    }

    checkNewIncidents(personnelList) {
        if (typeof Swal === 'undefined') return;
        const triggered = (personnelList || []).filter(
            (p) => p.active_alert && String(p.active_alert.status || '').toUpperCase() === 'TRIGGERED'
        );
        for (const p of triggered) {
            const aid = Number(p.active_alert.id);
            if (!aid || this.seenAlertIds.has(aid)) continue;
            this.seenAlertIds.add(aid);
            const st = this.getAlertStyle(p.active_alert);
            const displayName = this.formatDisplayName(p);
            Swal.fire({
                toast: true,
                position: 'top-end',
                title: `${st.icon} ${st.label}: ${displayName}`,
                text: p.active_alert.message || '',
                icon: p.active_alert.severity === 'CRITICAL' ? 'error' : 'warning',
                showConfirmButton: true,
                confirmButtonText: 'ดูบนแผนที่',
                confirmButtonColor: st.color,
                timer: 12000,
                timerProgressBar: true
            }).then((res) => {
                if (res.isConfirmed) {
                    this.focusPersonnel(Number(p.user_id));
                }
            });
            break;
        }
    }

    escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, (m) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[m]));
    }

    escapeAttr(str) {
        return String(str ?? '').replace(/'/g, "\\'").replace(/"/g, '&quot;');
    }
}

window.handleIncidentAction = async function (eventId, action) {
    try {
        const csrf = document.getElementById('csrfToken')?.value || '';
        const res = await fetch('api/v1/tracking/report-incident.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ id: eventId, action, csrf_token: csrf })
        });
        const json = await res.json();
        if (!res.ok || !json.success) {
            throw new Error(json.message || 'ดำเนินการไม่สำเร็จ');
        }
        window.showGpsToast?.(json.message || 'อัปเดตสถานะแล้ว', 'success');
        window.dashboardApp?.fetchLocations?.();
    } catch (err) {
        window.showGpsToast?.(err.message || 'เกิดข้อผิดพลาด', 'error');
    }
};

document.addEventListener('DOMContentLoaded', () => {
    window.dashboardApp = new LiveMapDashboard();
});
