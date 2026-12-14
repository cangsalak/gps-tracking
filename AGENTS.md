# AGENTS.md — AI Developer & Operations Guide

> Read this file first before modifying any code in `/Users/cangsalak/project/gps_tool`.

## 1. Project Identity & Stack
- **System**: Personnel Live GPS Tracking System (Hybrid Offline-First, Production)
- **Backend**: PHP 8.x Vanilla (no framework), `declare(strict_types=1);` in every PHP file
- **Database**: PostgreSQL 18 + PostGIS 3.7 (`dbname=gps_tracking`, `user=cangsalak`)
- **Frontend**: Bootstrap 5.3.3 + Bootstrap Icons 1.11.3 + SweetAlert2 11 (all vendored locally in `public/assets/vendor/`)
- **Map Engine**: Leaflet.js with Google Maps (`lyrs=p` Terrain, `lyrs=y` Hybrid, `lyrs=m` Streets) + OpenStreetMap fallback, controlled dynamically by `system_settings.default_map_provider`
- **Offline Storage**: IndexedDB (`public/assets/js/idb_storage.js`) + Store-and-Forward Sync (`sync_engine.js`)

## 2. Hard Rules (Never Violate)
1. **No Mock / Fake Data**: Never insert demo/fake GPS points or sample personnel into production flows.
2. **Server-Side Authority**:
   - Personnel status (`ONLINE`, `OFFLINE`, `LOGOUT`) is computed server-side in `public/api/v1/tracking/live-locations.php`.
   - Registration (`public/api/auth/register.php`) ALWAYS forces `role = PERSONNEL`.
   - `user_id` for GPS sync and heartbeats ALWAYS comes from `AuthMiddleware::authenticate()`.
3. **UI Consistency**:
   - All authenticated pages MUST use `src/Views/sb_layout_head.php` and `src/Views/sb_layout_foot.php`.
   - NEVER use native browser `alert()`, `confirm()`, or `prompt()`. Always use `window.gpsAlert()`, `await window.gpsConfirm()`, `await window.gpsPrompt()`, or `window.showGpsToast()` (backed by SweetAlert2).
   - Sidebar collapsed state is persisted via `gps_sidenav_toggled` cookie + `sessionStorage`.
4. **Auto-GPS Permission Gate**:
   - Every authenticated role **except `SUPER_ADMIN`** is automatically prompted for GPS permission on page load (`sb_layout_foot.php`). If denied, it logs `GPS_PERMISSION_DENIED`, shows a 10-second SweetAlert2 countdown, and forces logout.

## 3. Running & Testing Commands
- **Start local PHP server**:
  ```bash
  php -S 0.0.0.0:8000 -t public public/router.php
  ```
- **Run full health & syntax check + tests**:
  ```bash
  ./scripts/dev_check.sh
  ```
- **Run specific Python test suites**:
  ```bash
  python3 tests/test_3state_and_activity.py
  python3 tests/test_admin_center.py
  ```
- **Default Admin Account**: `admin` / `Admin@GPSTracker2026!` (`SUPER_ADMIN`)

## 4. Directory Layout
- `public/` — Web root (`dashboard.php`, `tracker.php`, `history.php`, `geofence.php`, `login.php`, `register.php`, `admin/index.php`)
- `public/api/` — REST API endpoints
- `public/assets/vendor/` — Local Bootstrap 5, Bootstrap Icons, SweetAlert2
- `src/Core/` — `Database.php`, `Request.php`, `Response.php`, `Session.php`
- `src/Middleware/` — `AuthMiddleware.php`, `CsrfMiddleware.php`
- `src/Services/` — Business logic (`AdminService`, `AuthService`, `TrackingService`, `IngestionService`, `GeofenceService`, `TrainingService`, `ActivityLogService`, `AuditService`, `AreaService`, `AlertService`, `PersonnelService`)
- `src/Views/` — Shared Bootstrap 5 / SB Admin layout (`sb_layout_head.php`, `sb_layout_foot.php`)
- `.htaccess` & `index.php` — Root subdomain routing into `public/` without needing `/public` in URLs
- `docs/` — Detailed `ARCHITECTURE.md`, `API_REFERENCE.md`, `DATABASE_SCHEMA.md`
