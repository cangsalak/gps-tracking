/**
 * Smart Hybrid Network & Endpoint Reachability Manager.
 * 
 * Uses Active Probing against /api/v1/system/health instead of navigator.onLine.
 * Dispatches 'network-status-changed' events.
 */

class NetworkManager {
    constructor() {
        this.state = 'OFFLINE'; // ONLINE_SERVER | LOCAL_SERVER | OFFLINE | SYNCING | SYNC_ERROR
        this.probeInterval = null;
        this.healthEndpoint = window.gpsUrl ? window.gpsUrl('api/v1/system/health.php') : 'api/v1/system/health.php';
        this.listeners = [];
        this.consecutiveFailures = 0;
    }

    startMonitoring(intervalMs = 4000) {
        this.checkReachability();
        this.probeInterval = setInterval(() => this.checkReachability(), intervalMs);

        window.addEventListener('online', () => this.checkReachability());
        window.addEventListener('offline', () => this.setState('OFFLINE'));
    }

    async checkReachability() {
        // Fast probe with 2.5-second timeout
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 2500);

        try {
            const res = await fetch(this.healthEndpoint + '?t=' + Date.now(), {
                method: 'GET',
                cache: 'no-store',
                signal: controller.signal
            });

            clearTimeout(timeoutId);

            if (res.ok) {
                const data = await res.json();
                this.consecutiveFailures = 0;
                
                // Determine whether connected to Internet Cloud or Local Wi-Fi Server
                const isLocal = window.location.hostname === 'localhost' 
                    || window.location.hostname.startsWith('192.168.')
                    || window.location.hostname.startsWith('10.')
                    || window.location.hostname.endsWith('.local');

                const newState = isLocal ? 'LOCAL_SERVER' : 'ONLINE_SERVER';
                this.setState(newState, data.data);
            } else {
                throw new Error(`Server returned HTTP ${res.status}`);
            }
        } catch (err) {
            clearTimeout(timeoutId);
            this.consecutiveFailures++;
            if (this.consecutiveFailures >= 2) {
                this.setState('OFFLINE', { reason: err.message });
            }
        }
    }

    setState(newState, details = null) {
        if (this.state !== newState) {
            const prevState = this.state;
            this.state = newState;
            console.log(`[NetworkManager] State changed: ${prevState} -> ${newState}`);

            const event = new CustomEvent('network-status-changed', {
                detail: { state: newState, prevState, details }
            });
            window.dispatchEvent(event);
        }
    }

    getState() {
        return this.state;
    }

    isReachable() {
        return this.state === 'ONLINE_SERVER' || this.state === 'LOCAL_SERVER' || this.state === 'SYNCING';
    }
}

window.networkManager = new NetworkManager();
