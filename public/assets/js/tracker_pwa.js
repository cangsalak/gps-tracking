/**
 * PWA GPS Tracker Controller.
 * Integrates Geolocation, IndexedDB, Network Manager, and Screen WakeLock.
 */

class PWATrackerController {
    constructor() {
        this.csrfToken = document.getElementById('csrfToken').value;
        this.sequenceNo = 0;
        this.watchId = null;
        this.gpsTimer = null;
        this.heartbeatTimer = null;
        this.wakeLock = null;
        this.isTracking = false;
        this.isStarting = false;
        this.isSavingPosition = false;
        this.storageReady = false;
        this.userId = Number(window.GPS_TRACKER_USER_ID);
        this.trainingSessionId = Number(window.GPS_ACTIVE_TRAINING_SESSION_ID);
        this.serverTrackingStarted = false;
        this.currentCoords = null;
        this.currentPosition = null;
        this.lastRecordedPositionTimestamp = 0;
        this.batteryLevel = null;
        this.gpsIntervalMs = 5000;
        this.heartbeatIntervalMs = 10000;

        // UI elements
        this.badgeNetwork = document.getElementById('badgeNetwork');
        this.badgeGps = document.getElementById('badgeGps');
        this.textPendingCount = document.getElementById('textPendingCount');
        this.dispLat = document.getElementById('dispLat');
        this.dispLon = document.getElementById('dispLon');
        this.dispAcc = document.getElementById('dispAcc');
        this.dispSpeed = document.getElementById('dispSpeed');
        this.dispMgrs = document.getElementById('dispMgrs');
        this.gpsDataNotice = document.getElementById('gpsDataNotice');
        this.badgeStorage = document.getElementById('badgeStorage');
        this.pendingOwnershipWarning = document.getElementById('pendingOwnershipWarning');
        this.rejectedGpsWarning = document.getElementById('rejectedGpsWarning');
        this.deviceInfo = document.getElementById('deviceInfo');
        this.btnStart = document.getElementById('btnStart');
        this.btnStop = document.getElementById('btnStop');
        this.btnDim = document.getElementById('btnDim');
        this.overlayDim = document.getElementById('overlayDim');

        if (this.deviceInfo) {
            const deviceLabel = navigator.userAgentData?.model || navigator.userAgent;
            const deviceText = this.deviceInfo.querySelector('span');
            if (deviceText) deviceText.innerText = `อุปกรณ์ที่เข้าสู่ระบบ: ${deviceLabel}`;
        }

        this.init();
    }

    async init() {
        try {
            await window.idbStorage.init(this.userId, this.trainingSessionId);
            this.storageReady = true;
            if (this.badgeStorage) {
                this.badgeStorage.className = 'badge bg-success bg-opacity-10 text-success border border-success border-opacity-25';
                this.badgeStorage.innerText = 'พร้อมบันทึกในเครื่อง';
            }
        } catch (error) {
            console.error('[PWA] Local GPS storage unavailable:', error);
            if (this.badgeStorage) {
                this.badgeStorage.className = 'badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25';
                this.badgeStorage.innerText = 'บันทึกในเครื่องไม่ได้';
            }
            if (this.gpsDataNotice) {
                this.gpsDataNotice.innerText = 'เริ่มติดตามไม่ได้ เพราะอุปกรณ์บันทึกข้อมูล GPS อย่างปลอดภัยไม่ได้';
            }
            if (this.btnStart) this.btnStart.disabled = true;
            window.gpsAlert('เตรียมอุปกรณ์ไม่สำเร็จ', 'ไม่สามารถเตรียมพื้นที่เก็บข้อมูล GPS ในเครื่องได้ กรุณาลองใหม่หรือติดต่อผู้ดูแลระบบ', 'error');
            return;
        }

        window.syncEngine.setCsrfToken(this.csrfToken);
        this.monitorBatteryState();
        this.initEventListeners();

        // 2. Start Network reachability monitoring
        window.networkManager.startMonitoring();
        this.onNetworkStateChanged(window.networkManager.getState());

        // 3. Load runtime config from system_settings
        try {
            const cfgRes = await fetch('api/v1/system/config.php');
            if (cfgRes.ok) {
                const cfgJson = await cfgRes.json();
                const cfg = cfgJson.data || {};
                if (cfg.gps_tracking_interval_seconds) {
                    this.gpsIntervalMs = Math.max(2000, parseInt(cfg.gps_tracking_interval_seconds, 10) * 1000);
                }
                if (cfg.heartbeat_interval_seconds) {
                    this.heartbeatIntervalMs = Math.max(3000, parseInt(cfg.heartbeat_interval_seconds, 10) * 1000);
                }
            }
        } catch (e) { /* offline fallback to defaults */ }

        // 4. Register Service Worker
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('service-worker.js')
                .then(() => console.log('[PWA] Service Worker registered'))
                .catch((e) => console.warn('[PWA] SW register failed:', e));
        }

        try {
            await this.updatePendingCount();
        } catch (error) {
            console.error('[PWA] Unable to read local GPS queue:', error);
            if (this.badgeStorage) this.badgeStorage.innerText = 'อ่านคิวข้อมูลไม่ได้';
            if (this.btnStart) this.btnStart.disabled = true;
            window.gpsAlert('อ่านข้อมูลในเครื่องไม่ได้', 'ไม่สามารถตรวจสอบคิว GPS ได้ จึงปิดการเริ่มติดตามไว้เพื่อป้องกันข้อมูลผิดบัญชี', 'error');
        }
    }

    monitorBatteryState() {
        if (typeof navigator.getBattery !== 'function') return;

        navigator.getBattery().then((battery) => {
            const updateLevel = () => {
                this.batteryLevel = Math.round(battery.level * 100);
            };
            updateLevel();
            battery.addEventListener('levelchange', updateLevel);
        }).catch((error) => {
            console.warn('[PWA] Battery status unavailable:', error);
        });
    }

    initEventListeners() {
        this.btnStart.addEventListener('click', () => this.startTracking());
        this.btnStop.addEventListener('click', () => this.stopTracking());
        
        // Tactical Dimming
        if (this.btnDim) {
            this.btnDim.addEventListener('click', () => {
                this.overlayDim.style.display = 'flex';
            });
        }
        if (this.overlayDim) {
            this.overlayDim.addEventListener('click', () => {
                this.overlayDim.style.display = 'none';
            });
        }

        // Network status change listener
        window.addEventListener('network-status-changed', (e) => {
            this.onNetworkStateChanged(e.detail.state);
        });

        // Sync progress listener
        window.addEventListener('sync-progress', () => {
            this.updatePendingCount().catch((error) => {
                console.error('[PWA] Could not update GPS queue status:', error);
            });
        });

        // WakeLock re-request & immediate GPS/Sync recovery when returning from minimized tab/app
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible' && this.isTracking) {
                this.requestWakeLock();
                if (window.networkManager.isReachable()) {
                    this.sendHeartbeat('ONLINE');
                    window.syncEngine.triggerSync();
                }
            }
        });
    }

    onNetworkStateChanged(state) {
        if (this.badgeNetwork) {
            this.badgeNetwork.className = 'badge';

            if (state === 'ONLINE_SERVER') {
                this.badgeNetwork.classList.add('badge-online');
                this.badgeNetwork.innerHTML = '<span class="pulse-dot"></span> อินเทอร์เน็ต (Online)';
            } else if (state === 'LOCAL_SERVER') {
                this.badgeNetwork.classList.add('badge-stale');
                this.badgeNetwork.innerHTML = '<span class="pulse-dot"></span> Wi-Fi ภายใน (Local)';
            } else if (state === 'SYNCING') {
                this.badgeNetwork.classList.add('badge-stale');
                this.badgeNetwork.innerHTML = '<span class="pulse-dot"></span> กำลังส่งข้อมูล (Syncing)';
            } else {
                this.badgeNetwork.classList.add('badge-offline');
                this.badgeNetwork.innerHTML = '<span class="pulse-dot"></span> ออฟไลน์ (Offline Mode)';
            }
        }

        if (!window.networkManager.isReachable()) return;
        if (this.isTracking && !this.serverTrackingStarted) {
            this.ensureServerTracking();
        } else if (this.serverTrackingStarted) {
            window.syncEngine.triggerSync();
        }
    }

    async updatePendingCount() {
        const count = await window.idbStorage.getPendingCount();
        const otherUserCount = await window.idbStorage.getOtherUserPendingCount();
        const rejectedCount = await window.idbStorage.getRejectedCount();
        if (this.textPendingCount) {
            this.textPendingCount.innerText = `${count} จุด`;
        }
        if (this.pendingOwnershipWarning) {
            this.pendingOwnershipWarning.hidden = otherUserCount === 0;
            this.pendingOwnershipWarning.innerText = otherUserCount > 0
                ? `มีข้อมูลค้าง ${otherUserCount} จุดจากบัญชีอื่น รอบฝึกอื่น หรือรุ่นก่อน ระบบจะไม่ส่งด้วยบัญชี/รอบฝึกปัจจุบัน`
                : '';
        }
        if (this.rejectedGpsWarning) {
            this.rejectedGpsWarning.hidden = rejectedCount === 0;
            this.rejectedGpsWarning.innerText = rejectedCount > 0
                ? `เซิร์ฟเวอร์ปฏิเสธข้อมูล GPS ${rejectedCount} จุด ข้อมูลยังเก็บไว้ในเครื่องและจะไม่ส่งซ้ำอัตโนมัติ`
                : '';
        }
    }

    async requestWakeLock() {
        if ('wakeLock' in navigator) {
            try {
                this.wakeLock = await navigator.wakeLock.request('screen');
            } catch (err) {
                console.warn('WakeLock failed:', err);
            }
        }
    }

    releaseWakeLock() {
        if (this.wakeLock) {
            this.wakeLock.release().catch(() => {});
            this.wakeLock = null;
        }
    }

    async startTracking() {
        if (!window.GPS_HAS_ACTIVE_TRAINING_SESSION || !Number.isSafeInteger(this.trainingSessionId) || this.trainingSessionId <= 0) {
            window.gpsAlert('ยังเริ่มติดตามไม่ได้', 'ไม่พบรอบฝึกที่เปิดใช้งานและมอบหมายให้บัญชีนี้', 'warning');
            return;
        }
        if (!this.storageReady) {
            window.gpsAlert('ยังเริ่มติดตามไม่ได้', 'อุปกรณ์ยังไม่พร้อมบันทึกพิกัดจริงอย่างปลอดภัย', 'error');
            return;
        }
        if (this.isTracking || this.isStarting) return;
        if (!navigator.geolocation) {
            window.gpsAlert('ไม่รองรับ GPS', 'เบราว์เซอร์ไม่รองรับ GPS Geolocation', 'error');
            return;
        }

        this.isStarting = true;
        try {
            if (window.networkManager.isReachable()) {
                await this.startServerTracking();
            } else if (!this.serverTrackingStarted) {
                window.syncEngine.setTrackingSessionReady(false);
            }

            this.isTracking = true;
            this.btnStart.style.display = 'none';
            this.btnStop.style.display = 'block';
            this.badgeGps.className = 'badge badge-online';
            this.badgeGps.innerText = 'GPS กำลังติดตาม';

            this.requestWakeLock();

            // Check if running inside Capacitor Native App (Android/iOS Background GPS)
            const bgPlugin = window.Capacitor?.isNativePlatform?.()
                ? window.Capacitor?.Plugins?.BackgroundGeolocation
                : null;

            if (bgPlugin) {
                this.nativeWatcherId = await bgPlugin.addWatcher(
                    {
                        backgroundMessage: 'กำลังส่งพิกัดกำลังพลต่อเนื่องในพื้นหลัง...',
                        backgroundTitle: 'GPS Tracking Active',
                        requestPermissions: true,
                        stale: false,
                        distanceFilter: 5
                    },
                    (location, error) => {
                        if (error) {
                            this.onPositionError(error);
                            return;
                        }
                        if (location) {
                            this.onPositionUpdate({
                                coords: {
                                    latitude: location.latitude,
                                    longitude: location.longitude,
                                    accuracy: location.accuracy ?? 10,
                                    altitude: location.altitude ?? null,
                                    altitudeAccuracy: location.altitudeAccuracy ?? null,
                                    speed: location.speed ?? 0,
                                    heading: location.bearing ?? null
                                },
                                timestamp: location.time || Date.now()
                            });
                        }
                    }
                );
            } else {
                // Standard Web Browser / PWA Geolocation Watch
                this.watchId = navigator.geolocation.watchPosition(
                    (pos) => this.onPositionUpdate(pos),
                    (err) => this.onPositionError(err),
                    { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 }
                );
            }

            this.gpsTimer = setInterval(() => {
                this.recordCurrentGPS();
            }, this.gpsIntervalMs);

            // Start Heartbeat loop (default 10s)
            this.sendHeartbeat('ONLINE');
            this.heartbeatTimer = setInterval(() => {
                if (window.networkManager.isReachable()) {
                    this.sendHeartbeat('ONLINE');
                }
            }, this.heartbeatIntervalMs);

            if (this.serverTrackingStarted) {
                await window.syncEngine.triggerSync();
            }
        } catch (err) {
            this.isTracking = false;
            if (this.watchId) navigator.geolocation.clearWatch(this.watchId);
            if (this.gpsTimer) clearInterval(this.gpsTimer);
            if (this.heartbeatTimer) clearInterval(this.heartbeatTimer);
            this.releaseWakeLock();
            this.btnStart.style.display = 'block';
            this.btnStop.style.display = 'none';
            if (this.serverTrackingStarted && window.networkManager.isReachable()) {
                try {
                    await this.stopServerTracking();
                } catch (stopError) {
                    console.error('[PWA] Could not close failed start session:', stopError);
                }
            }
            window.gpsAlert('เริ่มการติดตามไม่สำเร็จ', err.message || 'เกิดข้อผิดพลาดที่ไม่ทราบสาเหตุ', 'error');
        } finally {
            this.isStarting = false;
        }
    }

    async startServerTracking() {
        const response = await fetch('api/tracking/start.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken }
        });
        const result = await response.json();
        const trackingSessionId = Number(result.data?.tracking_session_id);
        const serverTrainingSessionId = Number(result.data?.training_session?.id);
        if (
            !response.ok ||
            !result.success ||
            !Number.isSafeInteger(trackingSessionId) ||
            trackingSessionId <= 0 ||
            serverTrainingSessionId !== this.trainingSessionId
        ) {
            throw new Error(result.message || 'เซิร์ฟเวอร์ไม่อนุญาตให้เริ่มติดตาม');
        }

        this.serverTrackingStarted = true;
        window.syncEngine.setTrackingSessionReady(true);
    }

    async ensureServerTracking() {
        if (!this.isTracking || this.serverTrackingStarted || this.isStarting) return;
        this.isStarting = true;
        try {
            await this.startServerTracking();
            if (!this.isTracking) {
                await this.stopServerTracking();
                return;
            }
            await window.syncEngine.triggerSync();
        } catch (error) {
            const message = error instanceof Error ? error.message : String(error);
            console.error('[PWA] Could not start server tracking after reconnect:', message);
            window.showGpsToast(`เชื่อมต่อแล้ว แต่ยังเริ่มรอบติดตามบนเซิร์ฟเวอร์ไม่ได้: ${message}`, 'warning');
        } finally {
            this.isStarting = false;
        }
    }

    async sendHeartbeat(status = 'ONLINE') {
        if (!window.networkManager.isReachable()) return;
        try {
            await fetch('api/tracking/heartbeat.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                body: JSON.stringify({ connection_status: status })
            });
        } catch (e) {
            console.warn('[HEARTBEAT] failed:', e);
        }
    }

    onPositionUpdate(pos) {
        this.currentCoords = pos.coords;
        this.currentPosition = pos;
        if (this.gpsDataNotice) this.gpsDataNotice.innerText = 'รับพิกัดจริงจาก GPS แล้ว';
        if (this.dispLat) this.dispLat.innerText = pos.coords.latitude.toFixed(6);
        if (this.dispLon) this.dispLon.innerText = pos.coords.longitude.toFixed(6);
        if (this.dispAcc) this.dispAcc.innerText = `±${Math.round(pos.coords.accuracy)} ม.`;
        if (this.dispSpeed) {
            const spd = pos.coords.speed ? (pos.coords.speed * 3.6).toFixed(1) : '0.0';
            this.dispSpeed.innerText = `${spd} กม./ชม.`;
        }
        if (this.dispMgrs && window.MGRSConverter) {
            this.dispMgrs.innerText = window.MGRSConverter.forward(pos.coords.latitude, pos.coords.longitude, true);
        }
    }

    onPositionError(err) {
        console.error('GPS Read Error:', err);
        this.currentCoords = null;
        this.currentPosition = null;
        if (this.gpsDataNotice) this.gpsDataNotice.innerText = 'ยังไม่มีพิกัดจริงจาก GPS';
        if (this.dispLat) this.dispLat.innerText = '-';
        if (this.dispLon) this.dispLon.innerText = '-';
        if (this.dispAcc) this.dispAcc.innerText = '-';
        if (this.dispMgrs) this.dispMgrs.innerText = '-';
        if (this.dispSpeed) this.dispSpeed.innerText = '-';
        if (this.badgeGps) {
            this.badgeGps.className = 'badge-status badge-status-logout';
            const msgMap = {
                1: 'ไม่ได้รับอนุญาตเข้าถึง GPS (Permission Denied)',
                2: 'ไม่พบสัญญาณดาวเทียม GPS (Position Unavailable)',
                3: 'หมดเวลาค้นหาสัญญาณ GPS (Timeout)'
            };
            this.badgeGps.innerHTML = `<i class="bi bi-exclamation-triangle-fill"></i> ${msgMap[err.code] || 'สัญญาณ GPS อับ/ขัดข้อง'}`;
        }
        this.sendHeartbeat('GPS_ERROR');
        if (err.code === 1) {
            this.stopTracking();
            window.forceGpsLogoutCountdown?.('ท่านปฏิเสธการอนุญาตเข้าถึงตำแหน่ง GPS');
        }
    }

    async recordCurrentGPS() {
        const position = this.currentPosition;
        const positionTimestamp = Number(position?.timestamp);
        if (
            !this.isTracking ||
            !this.storageReady ||
            !position ||
            !Number.isFinite(positionTimestamp) ||
            positionTimestamp <= this.lastRecordedPositionTimestamp ||
            this.isSavingPosition
        ) return;

        const coords = position.coords;
        if (!Number.isFinite(coords.latitude) || !Number.isFinite(coords.longitude)) return;

        this.isSavingPosition = true;
        try {
            const record = {
                idempotency_key: window.syncEngine.generateUUID(),
                sequence_no: this.sequenceNo + 1,
                latitude: coords.latitude,
                longitude: coords.longitude,
                accuracy: coords.accuracy,
                battery_level: this.batteryLevel,
                altitude: coords.altitude,
                altitude_accuracy: coords.altitudeAccuracy,
                speed: coords.speed,
                heading: coords.heading,
                recorded_at: new Date(positionTimestamp).toISOString()
            };

            await window.idbStorage.saveGpsRecord(record);
            this.sequenceNo++;
            this.lastRecordedPositionTimestamp = positionTimestamp;
            await this.updatePendingCount();

            if (window.networkManager.isReachable()) {
                await window.syncEngine.triggerSync();
            }
        } catch (error) {
            console.error('[PWA] GPS fix was not saved or synced:', error);
            if (this.badgeStorage) {
                this.badgeStorage.className = 'badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25';
                this.badgeStorage.innerText = 'บันทึกพิกัดไม่สำเร็จ';
            }
            if (this.gpsDataNotice) {
                this.gpsDataNotice.innerText = 'พิกัดจริงยังไม่ถูกบันทึก จึงยังไม่ส่งออกจากอุปกรณ์';
            }
        } finally {
            this.isSavingPosition = false;
        }
    }

    async stopTracking() {
        if (this.isTracking) {
            await this.recordCurrentGPS();
        }
        this.isTracking = false;
        if (this.nativeWatcherId && window.Capacitor?.Plugins?.BackgroundGeolocation) {
            window.Capacitor.Plugins.BackgroundGeolocation.removeWatcher({ id: this.nativeWatcherId }).catch(() => {});
            this.nativeWatcherId = null;
        }
        if (this.watchId) navigator.geolocation.clearWatch(this.watchId);
        if (this.gpsTimer) clearInterval(this.gpsTimer);
        if (this.heartbeatTimer) clearInterval(this.heartbeatTimer);
        this.releaseWakeLock();

        if (window.networkManager.isReachable() && this.serverTrackingStarted) {
            const syncResult = await window.syncEngine.triggerSync();
            if (syncResult.remaining > 0) {
                window.showGpsToast(`ยังมีข้อมูล GPS ${syncResult.remaining} จุดค้างในเครื่อง`, 'warning');
            }
            try {
                await this.stopServerTracking();
            } catch (error) {
                const message = error instanceof Error ? error.message : String(error);
                console.error('[PWA] Could not stop server tracking:', message);
                window.showGpsToast(`หยุดพิกัดในเครื่องแล้ว แต่แจ้งเซิร์ฟเวอร์ไม่สำเร็จ: ${message}`, 'warning');
            }
        }

        this.btnStart.style.display = 'block';
        this.btnStop.style.display = 'none';
        if (this.badgeGps) {
            this.badgeGps.className = 'badge badge-offline';
            this.badgeGps.innerText = 'หยุดการติดตามแล้ว';
        }
    }

    async stopServerTracking() {
        const response = await fetch('api/tracking/stop.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken }
        });
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.message || 'เซิร์ฟเวอร์ยืนยันการหยุดติดตามไม่ได้');
        }

        this.serverTrackingStarted = false;
        window.syncEngine.setTrackingSessionReady(false);
    }
}

document.addEventListener('DOMContentLoaded', () => {
    window.pwaTracker = new PWATrackerController();
});
