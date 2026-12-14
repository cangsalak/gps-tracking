/**
 * IndexedDB Storage Engine for Offline GPS Telemetry.
 * Manages local persistence with Storage Persistence API.
 */

class IDBStorage {
    constructor() {
        this.dbName = 'PersonnelGPSTrackerDB';
        this.dbVersion = 3;
        this.db = null;
        this.ownerUserId = null;
        this.trainingSessionId = null;
    }

    async init(ownerUserId, trainingSessionId) {
        const parsedOwnerId = Number(ownerUserId);
        if (!Number.isSafeInteger(parsedOwnerId) || parsedOwnerId <= 0) {
            throw new Error('A valid signed-in user is required for local GPS storage.');
        }
        this.ownerUserId = parsedOwnerId;
        const parsedTrainingSessionId = Number(trainingSessionId);
        this.trainingSessionId = Number.isSafeInteger(parsedTrainingSessionId) && parsedTrainingSessionId > 0
            ? parsedTrainingSessionId
            : null;

        return new Promise((resolve, reject) => {
            const request = indexedDB.open(this.dbName, this.dbVersion);

            request.onupgradeneeded = (e) => {
                const db = e.target.result;
                let gpsStore;

                // 1. gps_records store
                if (!db.objectStoreNames.contains('gps_records')) {
                    gpsStore = db.createObjectStore('gps_records', { keyPath: 'local_id', autoIncrement: true });
                    gpsStore.createIndex('idempotency_key', 'idempotency_key', { unique: true });
                    gpsStore.createIndex('sync_status', 'sync_status', { unique: false });
                    gpsStore.createIndex('recorded_at', 'recorded_at', { unique: false });
                    gpsStore.createIndex('sequence_no', 'sequence_no', { unique: false });
                } else {
                    gpsStore = e.target.transaction.objectStore('gps_records');
                }
                if (!gpsStore.indexNames.contains('owner_session_sync_status')) {
                    gpsStore.createIndex(
                        'owner_session_sync_status',
                        ['owner_user_id', 'training_session_id', 'sync_status'],
                        { unique: false }
                    );
                }

                // 2. tracking_sessions store
                if (!db.objectStoreNames.contains('tracking_sessions')) {
                    db.createObjectStore('tracking_sessions', { keyPath: 'session_id' });
                }

                // 3. sync_queue store
                if (!db.objectStoreNames.contains('sync_queue')) {
                    db.createObjectStore('sync_queue', { keyPath: 'queue_id', autoIncrement: true });
                }

                // 4. sync_batches store
                if (!db.objectStoreNames.contains('sync_batches')) {
                    db.createObjectStore('sync_batches', { keyPath: 'batch_id' });
                }

                // 5. app_settings store
                if (!db.objectStoreNames.contains('app_settings')) {
                    db.createObjectStore('app_settings', { keyPath: 'key' });
                }

                // 6. offline_map_metadata store
                if (!db.objectStoreNames.contains('offline_map_metadata')) {
                    db.createObjectStore('offline_map_metadata', { keyPath: 'tile_key' });
                }
            };

            request.onsuccess = (e) => {
                this.db = e.target.result;
                this.requestPersistence();
                resolve(this.db);
            };

            request.onerror = (e) => {
                reject(e.target.error);
            };
        });
    }

    async requestPersistence() {
        if (navigator.storage && navigator.storage.persist) {
            const isPersisted = await navigator.storage.persist();
            console.log(`[Storage] Persisted status: ${isPersisted}`);
        }
    }

    async saveGpsRecord(record) {
        if (!this.ownerUserId || !this.trainingSessionId) {
            throw new Error('Local GPS storage is not bound to an active training session.');
        }
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('gps_records', 'readwrite');
            const store = tx.objectStore('gps_records');

            const item = {
                ...record,
                owner_user_id: this.ownerUserId,
                training_session_id: this.trainingSessionId,
                sync_status: 'PENDING',
                created_at: new Date().toISOString()
            };

            const req = store.add(item);
            req.onsuccess = () => resolve(req.result);
            req.onerror = (e) => reject(e.target.error);
        });
    }

    async getPendingRecords(limit = 50) {
        if (!this.ownerUserId || !this.trainingSessionId) {
            return [];
        }
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('gps_records', 'readonly');
            const store = tx.objectStore('gps_records');
            const index = store.index('owner_session_sync_status');
            const req = index.getAll(
                IDBKeyRange.only([this.ownerUserId, this.trainingSessionId, 'PENDING']),
                limit
            );

            req.onsuccess = () => resolve(req.result || []);
            req.onerror = (e) => reject(e.target.error);
        });
    }

    async markRecordsSynced(localIds) {
        if (!localIds || localIds.length === 0) return;
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('gps_records', 'readwrite');
            const store = tx.objectStore('gps_records');

            let processed = 0;
            localIds.forEach((id) => {
                const getReq = store.get(id);
                getReq.onsuccess = () => {
                    const record = getReq.result;
                    if (
                        record &&
                        record.owner_user_id === this.ownerUserId &&
                        record.training_session_id === this.trainingSessionId
                    ) {
                        record.sync_status = 'SYNCED';
                        record.synced_at = new Date().toISOString();
                        store.put(record);
                    }
                    processed++;
                    if (processed === localIds.length) resolve();
                };
            });

            tx.onerror = (e) => reject(e.target.error);
        });
    }

    async markRecordsRejected(localIds) {
        if (!localIds || localIds.length === 0) return;
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('gps_records', 'readwrite');
            const store = tx.objectStore('gps_records');
            let processed = 0;

            localIds.forEach((id) => {
                const getReq = store.get(id);
                getReq.onsuccess = () => {
                    const record = getReq.result;
                    if (
                        record &&
                        record.owner_user_id === this.ownerUserId &&
                        record.training_session_id === this.trainingSessionId
                    ) {
                        record.sync_status = 'REJECTED';
                        record.rejected_at = new Date().toISOString();
                        store.put(record);
                    }
                    processed++;
                    if (processed === localIds.length) resolve();
                };
                getReq.onerror = (e) => reject(e.target.error);
            });

            tx.onerror = (e) => reject(e.target.error);
        });
    }

    async getPendingCount() {
        if (!this.ownerUserId || !this.trainingSessionId) {
            return 0;
        }
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('gps_records', 'readonly');
            const store = tx.objectStore('gps_records');
            const index = store.index('owner_session_sync_status');
            const req = index.count(
                IDBKeyRange.only([this.ownerUserId, this.trainingSessionId, 'PENDING'])
            );

            req.onsuccess = () => resolve(req.result || 0);
            req.onerror = (e) => reject(e.target.error);
        });
    }

    async getRejectedCount() {
        if (!this.ownerUserId || !this.trainingSessionId) {
            return 0;
        }
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('gps_records', 'readonly');
            const store = tx.objectStore('gps_records');
            const index = store.index('owner_session_sync_status');
            const req = index.count(
                IDBKeyRange.only([this.ownerUserId, this.trainingSessionId, 'REJECTED'])
            );

            req.onsuccess = () => resolve(req.result || 0);
            req.onerror = (e) => reject(e.target.error);
        });
    }

    async getOtherUserPendingCount() {
        if (!this.ownerUserId) {
            throw new Error('Local GPS storage is not bound to a signed-in user.');
        }
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('gps_records', 'readonly');
            const store = tx.objectStore('gps_records');
            const request = store.index('sync_status').openCursor('PENDING');
            let count = 0;

            request.onsuccess = () => {
                const cursor = request.result;
                if (!cursor) {
                    resolve(count);
                    return;
                }
                if (
                    cursor.value.owner_user_id !== this.ownerUserId ||
                    cursor.value.training_session_id !== this.trainingSessionId
                ) count++;
                cursor.continue();
            };
            request.onerror = (e) => reject(e.target.error);
        });
    }
}

window.idbStorage = new IDBStorage();
