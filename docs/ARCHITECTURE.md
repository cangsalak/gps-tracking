# System Architecture

## 1. Hybrid Offline-First GPS Pipeline
1. **Device Capture (`public/tracker.php` + `public/assets/js/tracker_pwa.js`)**:
   - Uses `navigator.geolocation.watchPosition()` with `enableHighAccuracy: true`.
   - Saves every GPS point to **IndexedDB** (`idb_storage.js`) first at the interval configured in `system_settings.gps_tracking_interval_seconds` (default `5s`).
   - Sends a lightweight heartbeat to `POST /api/tracking/heartbeat.php` every `heartbeat_interval_seconds` (default `10s`).
2. **Store-and-Forward Sync (`sync_engine.js` -> `POST /api/v1/gps/sync.php`)**:
   - Batches pending points with `batch_idempotency_key` and per-point `idempotency_key`.
   - `IngestionService::processSyncBatch()` deduplicates via `location_deduplication`, inserts into partitioned `locations` table, and performs a **non-reverting upsert** on `live_locations` (`WHERE EXCLUDED.recorded_at >= live_locations.recorded_at`).

## 2. 3-State Personnel Status (Server-Side)
Computed in `public/api/v1/tracking/live-locations.php`:
- **ONLINE** (`#3b82f6` Blue): `logout_at IS NULL` and `seconds_since_heartbeat <= online_timeout_seconds` (default `15s`).
- **OFFLINE** (`#f59e0b` Yellow): `logout_at IS NULL` and heartbeat elapsed > `online_timeout_seconds`.
- **LOGOUT** (`#ef4444` Red): Explicit logout recorded (`logout_at IS NOT NULL`) via `POST /api/auth/logout.php`.

## 3. Secret-Code Self-Registration Flow
1. Admin creates a Training Session in `public/admin/index.php` with `prefix_code` (e.g., `HMC-`) and `secret_code` (e.g., `HMC2026`).
2. Trainee opens `public/register.php`, verifies `secret_code` via `POST /api/auth/verify-training-code.php`.
3. Trainee submits 10-digit military ID (`1234567890`), self-entered unit name, position, phone, and password.
4. `POST /api/auth/register.php` creates `personnel_id = HMC-1234567890`, forces role `PERSONNEL`, creates/links the unit, and auto-enrolls the user in `training_session_members`.
5. Personnel can update their own unit, rank, position, and phone from `public/tracker.php` (`POST /api/auth/update-profile.php`). Admin can promote/change roles from `public/admin/index.php`.

## 4. Shared Layout & Subdomain Routing
- **Shared Layout**: `src/Views/sb_layout_head.php` and `src/Views/sb_layout_foot.php` provide unified Top Navbar (with Global Personnel Search), collapsible Left Sidebar (state persisted in `gps_sidenav_toggled` cookie + `sessionStorage`), Bootstrap 5.3, Bootstrap Icons, SweetAlert2 helpers, and `window.GPS_DEFAULT_MAP_PROVIDER` / `window.GPS_USER_ROLE`.
- **Subdomain Routing**: Root `.htaccess` (Apache) and root `index.php` (PHP fallback) route `/` and `/page.php` directly to `public/` while blocking access to `src/`, `config/`, `database/`, `logs/`, `backups/`, `scripts/`, and `tests/`.

## 5. Alert Evaluation
- Active `GEOFENCE_EXIT` rules are evaluated in the same transaction as each GPS location update, using the actual geofence transition rather than every heartbeat.
- Alert events are deduplicated per rule, personnel, and event type within `debounce_seconds`; when coordinates exist, the configured GPS accuracy radius also limits deduplication to the same location.
- Active `NO_SIGNAL` rules are evaluated by `scripts/evaluate_alerts.php`. Schedule it once per minute with the system PHP CLI; a rule's `threshold_value` is the signal timeout in seconds, or `system_settings.online_timeout_seconds` when unset.
- Example cron entry (replace the path and PHP binary with the deployment values):
  ```cron
  * * * * * cd /path/to/gps_tool && /usr/bin/php scripts/evaluate_alerts.php
  ```

## 6. Geofence Event Integrity & Reporting
- Realtime location updates and accepted store-and-forward points call the same transition evaluator within the enclosing ingestion transaction. Batch points are processed in recorded-time order; stale points that cannot advance `live_locations` do not affect geofence state.
- PostgreSQL evaluates each batch with one set-based PostGIS query for all active geofences and points, then inserts only ENTER/EXIT state changes. A per-user/tracking-session transaction advisory lock serializes competing requests; heartbeat repetitions while state is unchanged create no event.
- `evaluation_mode` distinguishes `REALTIME` from `BACKFILL_SYNC`. The same transaction writes one audit row per created transition with JSON context (geofence, coordinates, accuracy, timestamp, mode, and client-reported battery level when available).
- Admin reporting uses `GET /api/v1/tracking/geofence-summary.php` with required RFC 3339 `start_time` and `end_time` (maximum 90 days), plus optional `session_id` and `geofence_id` filters.
- Apply `database/migration_geofence_intelligence.sql` before deploying the service changes. It adds `audit_logs.context` and indexes for transition-state lookup, time-range aggregation, and active circle geography matching.
- Phase 2 alerting should consume committed geofence transitions or a scheduled state evaluator. Sustained dwell/inactivity requires an explicit duration threshold and deduplication window; avoid firing alerts directly from every GPS heartbeat.

## 7. Admin Management Center
- `public/admin/index.php` is the authenticated controller and accepts a whitelisted `?page=` route. The default route remains the dashboard; unknown routes return 404.
- Page markup lives in `public/admin/views/pages/`; personnel and alert dialogs are page-scoped partials in `public/admin/views/partials/`.
- The shared SB Admin head/footer retain authentication, CSRF, global navigation, and the GPS permission gate. `admin.js` initializes only the controller for the requested page.
- `?page=live-map` and `?page=geofences` route to the existing authenticated live map and Geofence Management pages; they reuse `public/dashboard.php` and `public/geofence.php` instead of duplicating those features.
- `?page=tactical-areas` manages training areas using the existing areas API.
- Page templates render service/API data; persistence and role checks remain in the existing authenticated APIs and services. No database or API contract migration is required for this refactor.
