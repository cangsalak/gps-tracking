# Database Schema Overview (PostgreSQL 18 + PostGIS 3.7)

Database: `gps_tracking`

## Core Identity & RBAC
- `users`: `id`, `username`, `password_hash`, `full_name`, `personnel_id` (e.g. `HMC-1234567890`), `unit_id`, `role_id`, `status`, `last_login_at`
- `personnel_profiles`: `user_id` (PK/FK), `rank`, `position`, `service_number`, `blood_type`, `address`, `emergency_contact_phone`, `profile_photo_path` (optional stored filename)
- `units`: `id`, `unit_code`, `unit_name`, `parent_unit_id`, `commander_id`, `description`, `status`
- `unit_transfers`: transfer history
- `roles`: 7 seeded roles (`SUPER_ADMIN`, `ADMINISTRATOR`, `TRAINING_COMMANDER`, `UNIT_COMMANDER`, `MONITORING_OFFICER`, `PERSONNEL`, `AUDITOR`)
- `permissions` & `role_permissions`: granular RBAC matrix
- `user_sessions`, `login_attempts`

## Training & Spatial Areas
- `training_sessions`: `id`, `session_name`, `prefix_code` (e.g. `HMC-`), `secret_code` (unique active join code), `start_datetime`, `end_datetime`, `status`, `created_by`
- `training_session_members`: `(training_session_id, user_id, participation_status)`
- `training_areas`: PostGIS polygon tactical areas (`geom`)
- `geofences`: PostGIS `CIRCLE` (point + `radius_meters`) and `POLYGON` (`geom`)
- `geofence_states`, `geofence_events` (one row per ENTER/EXIT transition, with REALTIME/BACKFILL_SYNC mode), `geofence_members`

## GPS Tracking & Telemetry
- `tracking_sessions`: per-user `ACTIVE` / `STOPPED` / `PAUSED` / `TIMEOUT` sessions
- `live_locations`: 1 row per user (`user_id` unique) with `latitude`, `longitude`, `geom` (generated PostGIS point), `accuracy`, `speed`, `heading`, `recorded_at`, `received_at`, `heartbeat_at`, `logout_at`, `logout_reason`, `connection_status`
- `locations`: range-partitioned time-series table (`locations_2026_11`, `locations_2026_12`, `locations_default`)
- `location_deduplication`, `location_ingestion_batches`, `sync_audit_logs`

## Alerts, Activity & Audit
- `alert_rules`, `alert_events`, `alert_acknowledgements`, `notification_channels`, `notification_deliveries`
- `activity_logs_detail`: per-user timeline (`LOGIN`, `LOGOUT`, `REGISTER`, `PROFILE_UPDATE`, `GPS_STARTED`, `GPS_STOPPED`, `GPS_PERMISSION_DENIED`, etc.)
- `audit_logs`: admin & security audit trail; nullable JSONB `context` records geofence event details
- `system_settings`: JSONB key-value runtime configuration (`default_map_provider`, `gps_tracking_interval_seconds`, `heartbeat_interval_seconds`, `online_timeout_seconds`, `offline_timeout_seconds`, etc.)
- `data_retention_jobs`

`migration_geofence_intelligence.sql` adds the audit context column, a latest-transition lookup index, time-range reporting index, and a partial GiST geography index for active circle geofences.

Apply `migration_personnel_address.sql` to add the optional personnel address field to existing databases. It is additive and preserves existing profile data.

Apply `migration_personnel_profile_photo.sql` to add the optional stored profile photo filename. Photo files are stored outside the web root.
