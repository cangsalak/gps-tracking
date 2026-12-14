/**
 * Automatic Synchronization Engine (Client-Side).
 * 
 * Uploads offline GPS records in batches of 50 with UUID idempotency keys.
 * Never deletes records before server confirmation (At-least-once delivery).
 */

class SyncEngine {
    constructor(storage, netManager) {
        this.storage = storage;
        this.netManager = netManager;
        this.isSyncing = false;
        this.batchSize = 50;
        this.retryAttempts = 0;
        this.csrfToken = '';
        this.trackingSessionReady = false;

        this.initEventListeners();
    }

    setCsrfToken(token) {
        this.csrfToken = token;
    }

    setTrackingSessionReady(isReady) {
        this.trackingSessionReady = isReady;
    }

    initEventListeners() {
        window.addEventListener('network-status-changed', (e) => {
            const { state } = e.detail;
            if (state === 'ONLINE_SERVER' || state === 'LOCAL_SERVER') {
                this.triggerSync();
            }
        });
    }

    async triggerSync() {
        const emptySummary = { accepted: 0, duplicates: 0, rejected: 0 };
        if (!this.storage.db) return { status: 'not_ready', ...emptySummary, remaining: 0 };
        if (!this.trackingSessionReady) {
            return {
                status: 'not_ready',
                ...emptySummary,
                remaining: await this.storage.getPendingCount()
            };
        }
        if (this.isSyncing) {
            return {
                status: 'in_progress',
                ...emptySummary,
                remaining: await this.storage.getPendingCount()
            };
        }
        if (!this.netManager.isReachable()) {
            return {
                status: 'offline',
                ...emptySummary,
                remaining: await this.storage.getPendingCount()
            };
        }

        const pendingCount = await this.storage.getPendingCount();
        if (pendingCount === 0) {
            return { status: 'empty', ...emptySummary, remaining: 0 };
        }

        this.isSyncing = true;
        this.netManager.setState('SYNCING', { pendingCount });

        try {
            const summary = await this.processQueue();
            this.retryAttempts = 0;
            // Return to reachable state
            this.netManager.checkReachability();
            const remaining = await this.storage.getPendingCount();
            return {
                status: remaining === 0 && summary.rejected === 0 ? 'complete' : 'partial',
                ...summary,
                remaining
            };
        } catch (err) {
            const errorMessage = err instanceof Error ? err.message : String(err);
            console.error('[SyncEngine] Sync failed:', errorMessage);
            this.retryAttempts++;
            this.netManager.setState('SYNC_ERROR', { error: errorMessage, retryAttempts: this.retryAttempts });

            // Exponential backoff retry (min 3s, max 30s)
            const delay = Math.min(30000, Math.pow(2, this.retryAttempts) * 1500);
            setTimeout(() => this.triggerSync(), delay);
            return {
                status: 'failed',
                ...emptySummary,
                remaining: await this.storage.getPendingCount(),
                error: errorMessage
            };
        } finally {
            this.isSyncing = false;
        }
    }

    async processQueue() {
        const summary = { accepted: 0, duplicates: 0, rejected: 0 };
        while (this.netManager.isReachable()) {
            const records = await this.storage.getPendingRecords(this.batchSize);
            if (!records || records.length === 0) break;

            const batchId = this.generateUUID();
            const payload = {
                batch_idempotency_key: batchId,
                sync_source: this.netManager.getState() === 'LOCAL_SERVER' ? 'LOCAL_WIFI' : 'INTERNET',
                records: records.map((r) => ({
                    local_id: r.local_id,
                    idempotency_key: r.idempotency_key,
                    sequence_no: r.sequence_no,
                    latitude: r.latitude,
                    longitude: r.longitude,
                    accuracy: r.accuracy,
                    battery_level: r.battery_level,
                    altitude: r.altitude,
                    altitude_accuracy: r.altitude_accuracy,
                    speed: r.speed,
                    heading: r.heading,
                    recorded_at: r.recorded_at
                }))
            };

            const res = await fetch(window.gpsUrl ? window.gpsUrl('api/v1/gps/sync.php') : 'api/v1/gps/sync.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': this.csrfToken
                },
                body: JSON.stringify(payload)
            });

            if (!res.ok) {
                const errData = await res.json().catch(() => ({}));
                throw new Error(errData.message || `HTTP ${res.status}`);
            }

            const data = await res.json();
            if (
                !data.success ||
                !data.data ||
                !Array.isArray(data.data.accepted_ids) ||
                !Array.isArray(data.data.duplicate_ids) ||
                !Array.isArray(data.data.rejected_ids)
            ) {
                throw new Error('เซิร์ฟเวอร์ตอบผลการ Sync GPS ไม่ถูกต้อง');
            }
            const accepted = data.data.accepted_ids;
            const duplicates = data.data.duplicate_ids;
            const rejected = data.data.rejected_ids;
            const confirmedIds = [...accepted, ...duplicates];
            summary.accepted += accepted.length;
            summary.duplicates += duplicates.length;
            summary.rejected += rejected.length;

            // Mark confirmed records as SYNCED in local database
            await this.storage.markRecordsSynced(confirmedIds);
            await this.storage.markRecordsRejected(rejected);

            // Notify UI
            window.dispatchEvent(new CustomEvent('sync-progress', {
                detail: {
                    batch_id: batchId,
                    accepted: accepted.length,
                    duplicates: duplicates.length,
                    rejected: rejected.length,
                    remaining: await this.storage.getPendingCount(),
                    rejectedTotal: await this.storage.getRejectedCount()
                }
            }));
        }
        return summary;
    }

    generateUUID() {
        const secureCrypto = globalThis.crypto;
        if (typeof secureCrypto?.randomUUID === 'function') {
            return secureCrypto.randomUUID();
        }
        if (typeof secureCrypto?.getRandomValues !== 'function') {
            throw new Error('Secure random IDs are not supported by this browser.');
        }

        const bytes = secureCrypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
        return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
    }
}

window.syncEngine = new SyncEngine(window.idbStorage, window.networkManager);
