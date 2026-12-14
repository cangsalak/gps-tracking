-- =============================================================================
-- PERSONNEL LIVE GPS TRACKING SYSTEM (SQLITE PRODUCTION EDITION)
-- Target DBMS: SQLite 3.35+
-- Storage Architecture: Single-file database with WAL (Write-Ahead Logging)
-- File Target: database/personnel_tracking.sqlite (Stored OUTSIDE Web Root)
-- Foreign Key Constraints: Enforced via PRAGMA foreign_keys = ON
-- =============================================================================

PRAGMA foreign_keys = ON;
PRAGMA journal_mode = WAL;
PRAGMA busy_timeout = 5000;
PRAGMA synchronous = NORMAL;

-- -----------------------------------------------------------------------------
-- 1. Table: roles
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS roles;
CREATE TABLE roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role_name TEXT NOT NULL UNIQUE,
    description TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- -----------------------------------------------------------------------------
-- 2. Table: units
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS units;
CREATE TABLE units (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    unit_code TEXT NOT NULL UNIQUE,
    unit_name TEXT NOT NULL,
    parent_unit_id INTEGER REFERENCES units(id) ON DELETE SET NULL,
    commander_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    description TEXT,
    status TEXT NOT NULL DEFAULT 'ACTIVE' CHECK(status IN ('ACTIVE', 'INACTIVE')),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_units_status ON units(status);

-- -----------------------------------------------------------------------------
-- 3. Table: users
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS users;
CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    personnel_id TEXT NOT NULL UNIQUE,
    full_name TEXT NOT NULL,
    unit_id INTEGER NOT NULL REFERENCES units(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    role_id INTEGER NOT NULL REFERENCES roles(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    status TEXT NOT NULL DEFAULT 'ACTIVE' CHECK(status IN ('ACTIVE', 'SUSPENDED', 'INACTIVE')),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    last_login_at TEXT
);
CREATE INDEX idx_users_role_status ON users(role_id, status);
CREATE INDEX idx_users_unit_status ON users(unit_id, status);

-- -----------------------------------------------------------------------------
-- 4. Table: training_sessions
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS training_sessions;
CREATE TABLE training_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    session_name TEXT NOT NULL,
    prefix_code TEXT,
    secret_code TEXT UNIQUE,
    start_datetime TEXT NOT NULL,
    end_datetime TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'SCHEDULED' CHECK(status IN ('SCHEDULED', 'ACTIVE', 'PAUSED', 'COMPLETED', 'CANCELLED')),
    created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_training_status_date ON training_sessions(status, start_datetime, end_datetime);

-- -----------------------------------------------------------------------------
-- 5. Table: training_session_members
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS training_session_members;
CREATE TABLE training_session_members (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    training_session_id INTEGER NOT NULL REFERENCES training_sessions(id) ON DELETE CASCADE ON UPDATE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    participation_status TEXT NOT NULL DEFAULT 'ASSIGNED' CHECK(participation_status IN ('ASSIGNED', 'CHECKED_IN', 'ACTIVE', 'EXCUSED', 'COMPLETED')),
    assigned_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE(training_session_id, user_id)
);
CREATE INDEX idx_tsm_status ON training_session_members(participation_status);

-- -----------------------------------------------------------------------------
-- 6. Table: tracking_sessions
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS tracking_sessions;
CREATE TABLE tracking_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    training_session_id INTEGER NOT NULL REFERENCES training_sessions(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    started_at TEXT NOT NULL DEFAULT (datetime('now')),
    ended_at TEXT,
    tracking_status TEXT NOT NULL DEFAULT 'ACTIVE' CHECK(tracking_status IN ('ACTIVE', 'PAUSED', 'STOPPED', 'TIMEOUT')),
    device_info TEXT
);
CREATE INDEX idx_tracking_user_status ON tracking_sessions(user_id, tracking_status);
CREATE INDEX idx_tracking_session_time ON tracking_sessions(training_session_id, started_at, ended_at);

-- -----------------------------------------------------------------------------
-- 7. Table: locations (High-Volume Historical Log)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS locations;
CREATE TABLE locations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    tracking_session_id INTEGER NOT NULL REFERENCES tracking_sessions(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    sequence_no BIGINT NOT NULL DEFAULT 0,
    latitude REAL NOT NULL,
    longitude REAL NOT NULL,
    accuracy REAL NOT NULL,
    altitude REAL,
    speed REAL,
    heading REAL,
    recorded_at TEXT NOT NULL,
    received_at TEXT NOT NULL DEFAULT (datetime('now')),
    sync_mode TEXT NOT NULL DEFAULT 'ONLINE' CHECK (sync_mode IN ('ONLINE', 'LOCAL_WIFI', 'BATCH_OFFLINE'))
);
CREATE INDEX idx_loc_session_recorded ON locations(tracking_session_id, recorded_at);
CREATE INDEX idx_loc_user_recorded ON locations(user_id, recorded_at);
CREATE INDEX idx_loc_received ON locations(received_at);

-- -----------------------------------------------------------------------------
-- 8. Table: live_locations (Fast O(1) Real-Time Personnel State)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS live_locations;
CREATE TABLE live_locations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
    tracking_session_id INTEGER NOT NULL REFERENCES tracking_sessions(id) ON DELETE CASCADE ON UPDATE CASCADE,
    latitude REAL NOT NULL,
    longitude REAL NOT NULL,
    accuracy REAL NOT NULL,
    speed REAL,
    heading REAL,
    recorded_at TEXT NOT NULL,
    received_at TEXT NOT NULL DEFAULT (datetime('now')),
    heartbeat_at TEXT,
    logout_at TEXT,
    logout_reason TEXT,
    connection_status TEXT NOT NULL DEFAULT 'ONLINE' CHECK(connection_status IN ('ONLINE', 'LIVE', 'STALE', 'OFFLINE', 'GPS_ERROR', 'SYNC_PENDING', 'SYNC_ERROR', 'LOGOUT'))
);
CREATE INDEX idx_live_status_received ON live_locations(connection_status, received_at);

-- -----------------------------------------------------------------------------
-- 9. Table: geofences
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS geofences;
CREATE TABLE geofences (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    training_session_id INTEGER NOT NULL REFERENCES training_sessions(id) ON DELETE CASCADE ON UPDATE CASCADE,
    name TEXT NOT NULL,
    geometry_type TEXT NOT NULL CHECK(geometry_type IN ('CIRCLE', 'POLYGON')),
    geometry_data TEXT NOT NULL, -- JSON formatted coordinates
    radius REAL,                -- Radius in meters for CIRCLE only
    status TEXT NOT NULL DEFAULT 'ACTIVE' CHECK(status IN ('ACTIVE', 'INACTIVE')),
    created_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_geofence_session_status ON geofences(training_session_id, status);

-- -----------------------------------------------------------------------------
-- 10. Table: geofence_events
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS geofence_events;
CREATE TABLE geofence_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    geofence_id INTEGER NOT NULL REFERENCES geofences(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    tracking_session_id INTEGER NOT NULL REFERENCES tracking_sessions(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    event_type TEXT NOT NULL CHECK(event_type IN ('ENTER', 'EXIT')),
    latitude REAL NOT NULL,
    longitude REAL NOT NULL,
    occurred_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_gfevent_session_user ON geofence_events(tracking_session_id, user_id, occurred_at);
CREATE INDEX idx_gfevent_geofence_type ON geofence_events(geofence_id, event_type, occurred_at);
CREATE INDEX idx_gfevent_transition_state
    ON geofence_events(tracking_session_id, user_id, geofence_id, occurred_at DESC, id DESC);
CREATE INDEX idx_gfevent_occurred_geofence ON geofence_events(occurred_at, geofence_id);

-- -----------------------------------------------------------------------------
-- 11. Table: audit_logs (Immutable Regulatory Trail)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS audit_logs;
CREATE TABLE audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    action TEXT NOT NULL,
    entity_type TEXT,
    entity_id TEXT,
    context TEXT,
    ip_address TEXT NOT NULL,
    user_agent TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_audit_action_created ON audit_logs(action, created_at);
CREATE INDEX idx_audit_user_created ON audit_logs(user_id, created_at);

-- -----------------------------------------------------------------------------
-- TRIGGERS: Automated updated_at maintenance in SQLite
-- -----------------------------------------------------------------------------
CREATE TRIGGER trg_units_updated_at AFTER UPDATE ON units
BEGIN
    UPDATE units SET updated_at = datetime('now') WHERE id = NEW.id;
END;

CREATE TRIGGER trg_users_updated_at AFTER UPDATE ON users
BEGIN
    UPDATE users SET updated_at = datetime('now') WHERE id = NEW.id;
END;

CREATE TRIGGER trg_training_updated_at AFTER UPDATE ON training_sessions
BEGIN
    UPDATE training_sessions SET updated_at = datetime('now') WHERE id = NEW.id;
END;

CREATE TRIGGER trg_geofences_updated_at AFTER UPDATE ON geofences
BEGIN
    UPDATE geofences SET updated_at = datetime('now') WHERE id = NEW.id;
END;

-- =============================================================================
-- SEED DATA (INITIAL ESSENTIALS)
-- =============================================================================

INSERT INTO roles (id, role_name, description) VALUES
(1, 'SUPER_ADMIN', 'ผู้ดูแลระบบสูงสุด มีสิทธิ์จัดการระบบทั้งหมด'),
(2, 'COMMANDER', 'ผู้บังคับบัญชา สามารถดูภาพรวมและรายงานการฝึกทั้งหมด'),
(3, 'OFFICER', 'นายทหารควบคุมการฝึก ดู Live Map และจัดการ Geofence'),
(4, 'TRAINEE', 'กำลังพลผู้รับการฝึก (ผู้ส่งพิกัด GPS ผ่านอุปกรณ์เคลื่อนที่)')
ON CONFLICT(id) DO UPDATE SET description = excluded.description;

INSERT INTO units (id, unit_code, unit_name, description, status) VALUES
(1, 'HQ-001', 'กองบัญชาการศูนย์ฝึก (HQ)', 'หน่วยงานหลักสำหรับผู้ดูแลระบบและควบคุมการฝึก', 'ACTIVE')
ON CONFLICT(id) DO UPDATE SET unit_name = excluded.unit_name;

-- Default password: Admin@GPSTracker2026!
-- Hash: Bcrypt Cost 12
INSERT INTO users (id, username, password_hash, personnel_id, full_name, unit_id, role_id, status) VALUES
(1, 'cangsalak', '$2y$12$LNMeWXQ2GEnuyC7jJ/nTs.q5P3N9/d9gVOsRGXckGQc0B7ICZxSZ2', 'ADM-001', 'System Administrator', 1, 1, 'ACTIVE')
ON CONFLICT(id) DO UPDATE SET username = excluded.username, password_hash = excluded.password_hash;
