-- =============================================================================
-- PERSONNEL LIVE GPS TRACKING SYSTEM (HYBRID OFFLINE-FIRST PRODUCTION EDITION)
-- Target DBMS: PostgreSQL 16+ with PostGIS Extension
-- Spatial Reference System: WGS 84 (SRID 4326)
-- Partitioning Architecture: Range Partitioning by Month on `locations(recorded_at)`
-- =============================================================================

-- Enable PostGIS spatial capabilities
CREATE EXTENSION IF NOT EXISTS postgis;
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";

-- -----------------------------------------------------------------------------
-- 1. AUTHENTICATION MODULE
-- -----------------------------------------------------------------------------

DROP TABLE IF EXISTS permissions CASCADE;
CREATE TABLE permissions (
    id SERIAL PRIMARY KEY,
    permission_code VARCHAR(60) NOT NULL UNIQUE,
    description VARCHAR(255),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP()
);

DROP TABLE IF EXISTS roles CASCADE;
CREATE TABLE roles (
    id SERIAL PRIMARY KEY,
    role_name VARCHAR(50) NOT NULL UNIQUE,
    description VARCHAR(255),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP()
);

DROP TABLE IF EXISTS role_permissions CASCADE;
CREATE TABLE role_permissions (
    role_id INT NOT NULL REFERENCES roles(id) ON DELETE CASCADE,
    permission_id INT NOT NULL REFERENCES permissions(id) ON DELETE CASCADE,
    PRIMARY KEY (role_id, permission_id)
);

DROP TABLE IF EXISTS units CASCADE;
CREATE TABLE units (
    id SERIAL PRIMARY KEY,
    unit_code VARCHAR(50) NOT NULL UNIQUE,
    unit_name VARCHAR(150) NOT NULL,
    description TEXT,
    status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE', 'INACTIVE')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP()
);
CREATE INDEX idx_units_status ON units(status);

DROP TABLE IF EXISTS users CASCADE;
CREATE TABLE users (
    id SERIAL PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    personnel_id VARCHAR(50) NOT NULL UNIQUE,
    full_name VARCHAR(150) NOT NULL,
    unit_id INT NOT NULL REFERENCES units(id) ON DELETE RESTRICT,
    role_id INT NOT NULL REFERENCES roles(id) ON DELETE RESTRICT,
    status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE', 'SUSPENDED', 'INACTIVE')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    last_login_at TIMESTAMPTZ
);
CREATE INDEX idx_users_unit_role ON users(unit_id, role_id, status);

DROP TABLE IF EXISTS user_sessions CASCADE;
CREATE TABLE user_sessions (
    id VARCHAR(128) PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    ip_address INET NOT NULL,
    user_agent VARCHAR(255),
    payload TEXT NOT NULL,
    last_activity TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    expires_at TIMESTAMPTZ NOT NULL
);
CREATE INDEX idx_user_sessions_user ON user_sessions(user_id);
CREATE INDEX idx_user_sessions_expiry ON user_sessions(expires_at);

DROP TABLE IF EXISTS login_attempts CASCADE;
CREATE TABLE login_attempts (
    id BIGSERIAL PRIMARY KEY,
    ip_address INET NOT NULL,
    username VARCHAR(60) NOT NULL,
    attempted_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    success BOOLEAN NOT NULL DEFAULT FALSE
);
CREATE INDEX idx_login_attempts_ip_time ON login_attempts(ip_address, attempted_at);

-- -----------------------------------------------------------------------------
-- 2. ORGANIZATION & TRAINING MODULE
-- -----------------------------------------------------------------------------

DROP TABLE IF EXISTS training_sessions CASCADE;
CREATE TABLE training_sessions (
    id SERIAL PRIMARY KEY,
    session_name VARCHAR(150) NOT NULL,
    start_datetime TIMESTAMPTZ NOT NULL,
    end_datetime TIMESTAMPTZ NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'SCHEDULED' CHECK (status IN ('SCHEDULED', 'ACTIVE', 'PAUSED', 'COMPLETED', 'CANCELLED')),
    created_by INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP()
);
CREATE INDEX idx_training_status_dates ON training_sessions(status, start_datetime, end_datetime);

DROP TABLE IF EXISTS training_session_members CASCADE;
CREATE TABLE training_session_members (
    id SERIAL PRIMARY KEY,
    training_session_id INT NOT NULL REFERENCES training_sessions(id) ON DELETE CASCADE,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    participation_status VARCHAR(20) NOT NULL DEFAULT 'ASSIGNED' CHECK (participation_status IN ('ASSIGNED', 'CHECKED_IN', 'ACTIVE', 'EXCUSED', 'COMPLETED')),
    assigned_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    UNIQUE (training_session_id, user_id)
);
CREATE INDEX idx_tsm_session_status ON training_session_members(training_session_id, participation_status);

-- -----------------------------------------------------------------------------
-- 3. GPS TRACKING & BATCH INGESTION (OFFLINE-FIRST ENGINE)
-- -----------------------------------------------------------------------------

DROP TABLE IF EXISTS tracking_sessions CASCADE;
CREATE TABLE tracking_sessions (
    id BIGSERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    training_session_id INT NOT NULL REFERENCES training_sessions(id) ON DELETE RESTRICT,
    started_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    ended_at TIMESTAMPTZ,
    tracking_status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE' CHECK (tracking_status IN ('ACTIVE', 'PAUSED', 'STOPPED', 'TIMEOUT')),
    device_info VARCHAR(255),
    client_app_version VARCHAR(30)
);
CREATE INDEX idx_tracking_user_status ON tracking_sessions(user_id, tracking_status);

-- Dedup / Batch Ingestion Registry for Idempotency
DROP TABLE IF EXISTS location_ingestion_batches CASCADE;
CREATE TABLE location_ingestion_batches (
    id BIGSERIAL PRIMARY KEY,
    idempotency_key UUID NOT NULL UNIQUE,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    tracking_session_id BIGINT NOT NULL REFERENCES tracking_sessions(id) ON DELETE RESTRICT,
    batch_size INT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'PROCESSED' CHECK (status IN ('RECEIVED', 'PROCESSED', 'FAILED')),
    received_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    client_ip INET NOT NULL
);
CREATE INDEX idx_ingestion_user_time ON location_ingestion_batches(user_id, received_at);

-- Global Dedup Registry for Individual GPS Records (Solves Partitioned Table Unique Restriction)
DROP TABLE IF EXISTS location_deduplication CASCADE;
CREATE TABLE location_deduplication (
    idempotency_key UUID PRIMARY KEY,
    tracking_session_id BIGINT NOT NULL,
    sequence_no BIGINT NOT NULL,
    recorded_at TIMESTAMPTZ NOT NULL,
    received_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP()
);
CREATE INDEX idx_dedup_session_seq ON location_deduplication(tracking_session_id, sequence_no);

-- PARTITIONED TABLE: locations (Partitioned by Range on recorded_at)
DROP TABLE IF EXISTS locations CASCADE;
CREATE TABLE locations (
    id BIGSERIAL,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    tracking_session_id BIGINT NOT NULL REFERENCES tracking_sessions(id) ON DELETE RESTRICT,
    sequence_no BIGINT NOT NULL,
    latitude DOUBLE PRECISION NOT NULL,
    longitude DOUBLE PRECISION NOT NULL,
    geom GEOMETRY(Point, 4326) GENERATED ALWAYS AS (ST_SetSRID(ST_MakePoint(longitude, latitude), 4326)) STORED,
    accuracy REAL NOT NULL,
    altitude REAL,
    altitude_accuracy REAL,
    speed REAL,
    heading REAL,
    recorded_at TIMESTAMPTZ NOT NULL,
    received_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    sync_mode VARCHAR(20) NOT NULL DEFAULT 'ONLINE' CHECK (sync_mode IN ('ONLINE', 'LOCAL_WIFI', 'BATCH_OFFLINE')),
    PRIMARY KEY (id, recorded_at),
    UNIQUE (tracking_session_id, sequence_no, recorded_at)
) PARTITION BY RANGE (recorded_at);

-- Initial Monthly Partitions
CREATE TABLE locations_2026_11 PARTITION OF locations
    FOR VALUES FROM ('2026-11-01 00:00:00+00') TO ('2026-12-01 00:00:00+00');

CREATE TABLE locations_2026_12 PARTITION OF locations
    FOR VALUES FROM ('2026-12-01 00:00:00+00') TO ('2027-01-01 00:00:00+00');

CREATE TABLE locations_default PARTITION OF locations DEFAULT;

-- GiST & Composite Indexes on Partitioned Table
CREATE INDEX idx_locations_geom ON locations USING GIST (geom);
CREATE INDEX idx_locations_session_recorded ON locations(tracking_session_id, recorded_at ASC);
CREATE INDEX idx_locations_user_recorded ON locations(user_id, recorded_at ASC);

-- LIVE LOCATIONS: Fast 1-row per personnel state table
DROP TABLE IF EXISTS live_locations CASCADE;
CREATE TABLE live_locations (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
    tracking_session_id BIGINT NOT NULL REFERENCES tracking_sessions(id) ON DELETE CASCADE,
    sequence_no BIGINT NOT NULL,
    latitude DOUBLE PRECISION NOT NULL,
    longitude DOUBLE PRECISION NOT NULL,
    geom GEOMETRY(Point, 4326) GENERATED ALWAYS AS (ST_SetSRID(ST_MakePoint(longitude, latitude), 4326)) STORED,
    accuracy REAL NOT NULL,
    speed REAL,
    heading REAL,
    recorded_at TIMESTAMPTZ NOT NULL,
    received_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    connection_status VARCHAR(20) NOT NULL DEFAULT 'ONLINE' CHECK (connection_status IN ('LIVE', 'STALE', 'OFFLINE', 'GPS_ERROR', 'SYNC_PENDING', 'SYNC_ERROR')),
    pending_sync_count INT NOT NULL DEFAULT 0
);
CREATE INDEX idx_live_geom ON live_locations USING GIST (geom);
CREATE INDEX idx_live_status_received ON live_locations(connection_status, received_at);

-- -----------------------------------------------------------------------------
-- 4. GEOFENCING MODULE (POSTGIS SPATIAL ENGINE)
-- -----------------------------------------------------------------------------

DROP TABLE IF EXISTS geofences CASCADE;
CREATE TABLE geofences (
    id SERIAL PRIMARY KEY,
    training_session_id INT NOT NULL REFERENCES training_sessions(id) ON DELETE CASCADE,
    name VARCHAR(150) NOT NULL,
    geometry_type VARCHAR(20) NOT NULL CHECK (geometry_type IN ('CIRCLE', 'POLYGON')),
    geom GEOMETRY(Geometry, 4326) NOT NULL,
    radius_meters DOUBLE PRECISION,
    buffer_meters DOUBLE PRECISION DEFAULT 10.0,
    status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE', 'INACTIVE')),
    created_by INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP()
);
CREATE INDEX idx_geofences_geom ON geofences USING GIST (geom);
CREATE INDEX idx_geofences_session_status ON geofences(training_session_id, status);

DROP TABLE IF EXISTS geofence_members CASCADE;
CREATE TABLE geofence_members (
    geofence_id INT NOT NULL REFERENCES geofences(id) ON DELETE CASCADE,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    assigned_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    PRIMARY KEY (geofence_id, user_id)
);

DROP TABLE IF EXISTS geofence_states CASCADE;
CREATE TABLE geofence_states (
    geofence_id INT NOT NULL REFERENCES geofences(id) ON DELETE CASCADE,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    tracking_session_id BIGINT NOT NULL REFERENCES tracking_sessions(id) ON DELETE CASCADE,
    current_state VARCHAR(20) NOT NULL CHECK (current_state IN ('INSIDE', 'OUTSIDE', 'UNKNOWN')),
    last_transition_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    consecutive_samples INT NOT NULL DEFAULT 1,
    PRIMARY KEY (geofence_id, user_id, tracking_session_id)
);

DROP TABLE IF EXISTS geofence_events CASCADE;
CREATE TABLE geofence_events (
    id BIGSERIAL PRIMARY KEY,
    geofence_id INT NOT NULL REFERENCES geofences(id) ON DELETE RESTRICT,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    tracking_session_id BIGINT NOT NULL REFERENCES tracking_sessions(id) ON DELETE RESTRICT,
    event_type VARCHAR(20) NOT NULL CHECK (event_type IN ('ENTER', 'EXIT', 'DWELL')),
    geom GEOMETRY(Point, 4326) NOT NULL,
    occurred_at TIMESTAMPTZ NOT NULL,
    evaluated_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    evaluation_mode VARCHAR(20) NOT NULL DEFAULT 'REALTIME' CHECK (evaluation_mode IN ('REALTIME', 'BACKFILL_SYNC'))
);
CREATE INDEX idx_gfevent_geom ON geofence_events USING GIST (geom);
CREATE INDEX idx_gfevent_session_user ON geofence_events(tracking_session_id, user_id, occurred_at);
CREATE INDEX idx_gfevent_transition_state
    ON geofence_events(tracking_session_id, user_id, geofence_id, occurred_at DESC, id DESC)
    INCLUDE (event_type);
CREATE INDEX idx_gfevent_occurred_geofence
    ON geofence_events(occurred_at, geofence_id)
    INCLUDE (tracking_session_id, user_id, event_type);
CREATE INDEX idx_geofences_active_circle_geog
    ON geofences USING GIST ((geom::geography))
    WHERE status = 'ACTIVE' AND geometry_type = 'CIRCLE';

-- -----------------------------------------------------------------------------
-- 5. AUDIT, SYSTEM SETTINGS & RETENTION JOBS
-- -----------------------------------------------------------------------------

DROP TABLE IF EXISTS audit_logs CASCADE;
CREATE TABLE audit_logs (
    id BIGSERIAL PRIMARY KEY,
    user_id INT REFERENCES users(id) ON DELETE SET NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(50),
    entity_id VARCHAR(50),
    context JSONB,
    ip_address INET NOT NULL,
    user_agent VARCHAR(255),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP()
);
CREATE INDEX idx_audit_action_time ON audit_logs(action, created_at);
CREATE INDEX idx_audit_user_time ON audit_logs(user_id, created_at);

DROP TABLE IF EXISTS system_settings CASCADE;
CREATE TABLE system_settings (
    key VARCHAR(100) PRIMARY KEY,
    value JSONB NOT NULL,
    description TEXT,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP()
);

DROP TABLE IF EXISTS data_retention_jobs CASCADE;
CREATE TABLE data_retention_jobs (
    id SERIAL PRIMARY KEY,
    job_type VARCHAR(50) NOT NULL,
    partition_name VARCHAR(100),
    records_affected BIGINT NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL,
    executed_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP(),
    duration_ms INT NOT NULL
);

DROP TABLE IF EXISTS sync_audit_logs CASCADE;
CREATE TABLE sync_audit_logs (
    id BIGSERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    idempotency_key UUID NOT NULL,
    batch_size INT NOT NULL,
    accepted_records INT NOT NULL,
    duplicate_records INT NOT NULL,
    rejected_records INT NOT NULL,
    sync_source VARCHAR(20) NOT NULL CHECK (sync_source IN ('INTERNET', 'LOCAL_WIFI', 'OFFLINE', 'BATCH_OFFLINE', 'MANUAL')),
    sync_duration_ms INT NOT NULL,
    synced_at TIMESTAMPTZ NOT NULL DEFAULT CLOCK_TIMESTAMP()
);
CREATE INDEX idx_sync_audit_user ON sync_audit_logs(user_id, synced_at);

-- -----------------------------------------------------------------------------
-- SEED ESSENTIAL ROLES & ROOT ADMINISTRATOR
-- -----------------------------------------------------------------------------
INSERT INTO roles (id, role_name, description) VALUES
(1, 'SUPER_ADMIN', 'ผู้ดูแลระบบสูงสุด'),
(2, 'COMMANDER', 'ผู้บังคับบัญชาการฝึก'),
(3, 'OFFICER', 'นายทหารควบคุมการฝึกและ Geofence'),
(4, 'TRAINEE', 'กำลังพลผู้รับการฝึก')
ON CONFLICT (id) DO UPDATE SET description = EXCLUDED.description;

INSERT INTO units (id, unit_code, unit_name, description, status) VALUES
(1, 'HQ-001', 'กองบัญชาการศูนย์ฝึก (HQ)', 'หน่วยงานหลัก', 'ACTIVE')
ON CONFLICT (id) DO UPDATE SET unit_name = EXCLUDED.unit_name;

-- Default password: Admin@GPSTracker2026!
INSERT INTO users (id, username, password_hash, personnel_id, full_name, unit_id, role_id, status) VALUES
(1, 'cangsalak', '$2y$12$LNMeWXQ2GEnuyC7jJ/nTs.q5P3N9/d9gVOsRGXckGQc0B7ICZxSZ2', 'ADM-001', 'System Administrator', 1, 1, 'ACTIVE')
ON CONFLICT (id) DO UPDATE SET password_hash = EXCLUDED.password_hash;

-- Default Training Session & Membership for admin
INSERT INTO training_sessions (id, session_name, start_datetime, end_datetime, status, created_by) VALUES
(1, 'การฝึกยุทธวิธีร่วม 2026 (Tactical Exercise 2026)', CLOCK_TIMESTAMP() - INTERVAL '1 day', CLOCK_TIMESTAMP() + INTERVAL '7 days', 'ACTIVE', 1)
ON CONFLICT (id) DO NOTHING;

INSERT INTO training_session_members (training_session_id, user_id, participation_status) VALUES
(1, 1, 'ASSIGNED')
ON CONFLICT (training_session_id, user_id) DO NOTHING;
