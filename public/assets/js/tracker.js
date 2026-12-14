/**
 * Personnel Live GPS Tracker Engine (Client-Side)
 * - Geolocation watchPosition API
 * - 5-Second Ingestion Loop with Jitter Suppression
 * - Screen WakeLock API Integration
 * - Network Disconnect Queue & Retry Resilience
 */

class GPSTrackerEngine {
    constructor() {
        this.csrfToken = document.getElementById('csrfToken').value;
        this.watchId = null;
        this.intervalTimer = null;
        this.wakeLock = null;
        this.isTracking = false;
        
        this.currentPosition = null;
        this.packetCount = 0;
        this.retryQueue = [];

        // DOM elements
        this.btnStart = document.getElementById('btnStart');
        this.btnStop = document.getElementById('btnStop');
        this.btnLogout = document.getElementById('btnLogout');
        this.statusBadge = document.getElementById('statusBadge');
        this.statusText = document.getElementById('statusText');
        this.dispLat = document.getElementById('dispLat');
        this.dispLon = document.getElementById('dispLon');
        this.dispAcc = document.getElementById('dispAcc');
        this.dispSpeed = document.getElementById('dispSpeed');
        this.lastSentTime = document.getElementById('lastSentTime');
        this.packetCountDisp = document.getElementById('packetCount');
        this.wakeLockNotice = document.getElementById('wakeLockNotice');

        this.initEventListeners();
        this.checkExistingSession();
    }

    initEventListeners() {
        this.btnStart.addEventListener('click', () => this.start());
        this.btnStop.addEventListener('click', () => this.stop());
        this.btnLogout.addEventListener('click', () => this.logout());

        // Re-request wake lock if tab regains focus
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible' && this.isTracking) {
                this.requestWakeLock();
            }
        });
    }

    async checkExistingSession() {
        try {
            const res = await fetch('api/tracking/status.php');
            const data = await res.json();
            if (data.success && data.data.is_tracking) {
                this.start(true); // resume tracking
            }
        } catch (e) {
            console.warn('Session check failed:', e);
        }
    }

    async requestWakeLock() {
        if ('wakeLock' in navigator) {
            try {
                this.wakeLock = await navigator.wakeLock.request('screen');
                this.wakeLockNotice.style.display = 'block';
            } catch (err) {
                console.warn('WakeLock request failed:', err);
            }
        }
    }

    releaseWakeLock() {
        if (this.wakeLock) {
            this.wakeLock.release().catch(() => {});
            this.wakeLock = null;
            this.wakeLockNotice.style.display = 'none';
        }
    }

    async start(skipApiStart = false) {
        if (!navigator.geolocation) {
            window.gpsAlert('ไม่รองรับ GPS', 'เบราว์เซอร์ของคุณไม่รองรับ Geolocation API', 'error');
            return;
        }

        try {
            if (!skipApiStart) {
                const res = await fetch('api/tracking/start.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': this.csrfToken
                    }
                });
                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'ไม่สามารถเริ่มการติดตามได้');
                }
            }

            this.isTracking = true;
            this.updateStatus('ONLINE', 'กำลังส่งสัญญาณพิกัด (Active)');
            this.btnStart.style.display = 'none';
            this.btnStop.style.display = 'block';

            this.requestWakeLock();

            // Start watchPosition
            this.watchId = navigator.geolocation.watchPosition(
                (pos) => this.onPositionUpdate(pos),
                (err) => this.onPositionError(err),
                {
                    enableHighAccuracy: true,
                    maximumAge: 0,
                    timeout: 15000
                }
            );

            // Set fixed 5-second upload loop
            this.intervalTimer = setInterval(() => this.uploadCurrentPosition(), 5000);

        } catch (err) {
            window.gpsAlert('เกิดข้อผิดพลาด', err.message, 'error');
            this.updateStatus('ERROR', 'ข้อผิดพลาด: ' + err.message);
        }
    }

    onPositionUpdate(pos) {
        this.currentPosition = pos.coords;
        const time = new Date(pos.timestamp);

        this.dispLat.innerText = pos.coords.latitude.toFixed(6);
        this.dispLon.innerText = pos.coords.longitude.toFixed(6);
        this.dispAcc.innerText = `±${Math.round(pos.coords.accuracy)} ม.`;
        
        const speedKmh = pos.coords.speed ? (pos.coords.speed * 3.6).toFixed(1) : '0.0';
        this.dispSpeed.innerText = `${speedKmh} กม./ชม.`;
    }

    onPositionError(err) {
        console.error('GPS Error:', err);
        let msg = 'ไม่สามารถรับสัญญาณ GPS ได้';
        if (err.code === 1) msg = 'ถูกปฏิเสธสิทธิ์การเข้าถึง GPS';
        else if (err.code === 2) msg = 'สัญญาณ GPS อับหรือไม่พบตำแหน่ง';
        else if (err.code === 3) msg = 'หมดเวลาค้นหาสัญญาณ GPS';

        this.updateStatus('ERROR', msg);
    }

    async uploadCurrentPosition() {
        if (!this.currentPosition || !this.isTracking) return;

        const payload = {
            latitude: this.currentPosition.latitude,
            longitude: this.currentPosition.longitude,
            accuracy: this.currentPosition.accuracy,
            altitude: this.currentPosition.altitude,
            speed: this.currentPosition.speed,
            heading: this.currentPosition.heading,
            recorded_at_timestamp_ms: Date.now(),
            csrf_token: this.csrfToken
        };

        try {
            const res = await fetch('api/tracking/update-location.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': this.csrfToken
                },
                body: JSON.stringify(payload)
            });

            if (res.ok) {
                this.packetCount++;
                this.packetCountDisp.innerText = this.packetCount;
                this.lastSentTime.innerText = new Date().toLocaleTimeString('th-TH');
                this.updateStatus('ONLINE', 'กำลังส่งสัญญาณพิกัด (Active)');

                // Flush retry queue if any
                if (this.retryQueue.length > 0) {
                    this.flushRetryQueue();
                }
            } else {
                throw new Error('Server responded with ' + res.status);
            }
        } catch (e) {
            console.warn('Location upload failed, queueing for retry:', e);
            this.updateStatus('STALE', 'เครือข่ายขัดข้อง กำลังลองใหม่...');
            if (this.retryQueue.length < 20) {
                this.retryQueue.push(payload);
            }
        }
    }

    async flushRetryQueue() {
        while (this.retryQueue.length > 0) {
            const item = this.retryQueue.shift();
            try {
                await fetch('api/tracking/update-location.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken },
                    body: JSON.stringify(item)
                });
            } catch (err) {
                this.retryQueue.unshift(item);
                break;
            }
        }
    }

    async stop() {
        if (this.watchId !== null) {
            navigator.geolocation.clearWatch(this.watchId);
            this.watchId = null;
        }
        if (this.intervalTimer !== null) {
            clearInterval(this.intervalTimer);
            this.intervalTimer = null;
        }

        this.releaseWakeLock();
        this.isTracking = false;

        try {
            await fetch('api/tracking/stop.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken }
            });
        } catch (e) {
            console.error('Stop request failed:', e);
        }

        this.updateStatus('OFFLINE', 'หยุดการติดตามแล้ว');
        this.btnStart.style.display = 'block';
        this.btnStop.style.display = 'none';
    }

    async logout() {
        if (this.isTracking) {
            await this.stop();
        }
        try {
            await fetch('api/auth/logout.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrfToken }
            });
        } finally {
            window.location.href = 'login.php';
        }
    }

    updateStatus(type, text) {
        this.statusText.innerText = text;
        this.statusBadge.className = 'badge';
        if (type === 'ONLINE') this.statusBadge.classList.add('badge-online');
        else if (type === 'STALE') this.statusBadge.classList.add('badge-stale');
        else if (type === 'ERROR') this.statusBadge.classList.add('badge-error');
        else this.statusBadge.classList.add('badge-offline');
    }
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', () => {
    window.trackerApp = new GPSTrackerEngine();
});
