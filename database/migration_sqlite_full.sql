-- Full SQLite Migration for Personnel Live GPS Tracking System
PRAGMA foreign_keys = ON;

-- Extend existing tables with new columns (ignore if already present via separate script)
CREATE TABLE IF NOT EXISTS personnel_profiles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER UNIQUE NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    rank VARCHAR(50) DEFAULT 'พลทหาร',
    position VARCHAR(100) DEFAULT 'พลลาดตระเวน',
    service_number VARCHAR(50),
    blood_type VARCHAR(10) DEFAULT 'O',
    allergies TEXT DEFAULT 'ไม่มี',
    emergency_contact_name VARCHAR(150),
    emergency_contact_phone VARCHAR(50),
    medical_notes TEXT,
    address TEXT,
    profile_photo_path TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS unit_transfers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    from_unit_id INTEGER REFERENCES units(id) ON DELETE SET NULL,
    to_unit_id INTEGER NOT NULL REFERENCES units(id) ON DELETE RESTRICT,
    reason TEXT,
    transferred_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    transferred_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS permissions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code VARCHAR(100) UNIQUE NOT NULL,
    name VARCHAR(150) NOT NULL,
    module VARCHAR(50) NOT NULL,
    description TEXT
);

CREATE TABLE IF NOT EXISTS role_permissions (
    role_id INTEGER NOT NULL REFERENCES roles(id) ON DELETE CASCADE,
    permission_id INTEGER NOT NULL REFERENCES permissions(id) ON DELETE CASCADE,
    PRIMARY KEY (role_id, permission_id)
);

CREATE TABLE IF NOT EXISTS training_areas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    area_name VARCHAR(150) NOT NULL,
    area_code VARCHAR(50) UNIQUE NOT NULL,
    area_type VARCHAR(50) DEFAULT 'TRAINING_GROUND',
    geojson_text TEXT NOT NULL,
    min_elevation REAL,
    max_elevation REAL,
    description TEXT,
    status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
    created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS alert_rules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    rule_name VARCHAR(150) NOT NULL,
    rule_type VARCHAR(50) NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'MEDIUM',
    training_session_id INTEGER REFERENCES training_sessions(id) ON DELETE CASCADE,
    geofence_id INTEGER REFERENCES geofences(id) ON DELETE CASCADE,
    area_id INTEGER REFERENCES training_areas(id) ON DELETE CASCADE,
    threshold_value REAL,
    debounce_seconds INTEGER NOT NULL DEFAULT 30,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS alert_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    rule_id INTEGER REFERENCES alert_rules(id) ON DELETE SET NULL,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    training_session_id INTEGER REFERENCES training_sessions(id) ON DELETE CASCADE,
    event_type VARCHAR(50) NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'MEDIUM',
    message TEXT NOT NULL,
    latitude REAL,
    longitude REAL,
    status VARCHAR(20) NOT NULL DEFAULT 'TRIGGERED',
    triggered_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at TEXT,
    resolved_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    resolution_notes TEXT
);

CREATE TABLE IF NOT EXISTS alert_acknowledgements (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    alert_event_id INTEGER NOT NULL REFERENCES alert_events(id) ON DELETE CASCADE,
    acknowledged_by INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    notes TEXT,
    acknowledged_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS notification_channels (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    channel_name VARCHAR(100) NOT NULL,
    channel_type VARCHAR(30) NOT NULL,
    config TEXT NOT NULL DEFAULT '{}',
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS notification_deliveries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    alert_event_id INTEGER NOT NULL REFERENCES alert_events(id) ON DELETE CASCADE,
    channel_id INTEGER REFERENCES notification_channels(id) ON DELETE SET NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'SENT',
    response_text TEXT,
    sent_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS activity_logs_detail (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    tracking_session_id INTEGER REFERENCES tracking_sessions(id) ON DELETE SET NULL,
    event_type VARCHAR(50) NOT NULL,
    event_detail TEXT DEFAULT '{}',
    occurred_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    client_ip VARCHAR(64),
    device_info VARCHAR(255)
);

CREATE TABLE IF NOT EXISTS login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username VARCHAR(100),
    ip_address VARCHAR(64),
    success INTEGER NOT NULL DEFAULT 0,
    attempted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS user_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    session_token VARCHAR(255),
    ip_address VARCHAR(64),
    user_agent TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TEXT
);

CREATE TABLE IF NOT EXISTS location_ingestion_batches (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    tracking_session_id INTEGER NOT NULL REFERENCES tracking_sessions(id) ON DELETE RESTRICT,
    batch_idempotency_key VARCHAR(100) UNIQUE NOT NULL,
    record_count INTEGER NOT NULL DEFAULT 0,
    accepted_count INTEGER NOT NULL DEFAULT 0,
    duplicate_count INTEGER NOT NULL DEFAULT 0,
    rejected_count INTEGER NOT NULL DEFAULT 0,
    sync_source VARCHAR(30) DEFAULT 'INTERNET',
    client_ip VARCHAR(64),
    received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS sync_audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    batch_id INTEGER REFERENCES location_ingestion_batches(id) ON DELETE SET NULL,
    sync_source VARCHAR(30),
    records_submitted INTEGER NOT NULL DEFAULT 0,
    records_accepted INTEGER NOT NULL DEFAULT 0,
    records_duplicate INTEGER NOT NULL DEFAULT 0,
    records_rejected INTEGER NOT NULL DEFAULT 0,
    client_ip VARCHAR(64),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS geofence_states (
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    geofence_id INTEGER NOT NULL REFERENCES geofences(id) ON DELETE CASCADE,
    tracking_session_id INTEGER NOT NULL REFERENCES tracking_sessions(id) ON DELETE CASCADE,
    is_inside INTEGER NOT NULL DEFAULT 0,
    last_checked_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, geofence_id)
);

CREATE TABLE IF NOT EXISTS geofence_members (
    geofence_id INTEGER NOT NULL REFERENCES geofences(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    PRIMARY KEY (geofence_id, user_id)
);

CREATE TABLE IF NOT EXISTS system_settings (
    key VARCHAR(100) PRIMARY KEY,
    value TEXT NOT NULL,
    description TEXT,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Seed 7 Enterprise Roles (UPSERT without deleting existing rows)
INSERT INTO roles (id, role_name, description) VALUES
(1, 'SUPER_ADMIN', 'ผู้ดูแลระบบสูงสุด'),
(2, 'ADMINISTRATOR', 'ผู้ดูแลระบบ'),
(3, 'TRAINING_COMMANDER', 'ผู้บังคับบัญชาการฝึก'),
(4, 'UNIT_COMMANDER', 'ผู้บังคับหน่วย'),
(5, 'MONITORING_OFFICER', 'เจ้าหน้าที่เฝ้าตรวจ'),
(6, 'PERSONNEL', 'กำลังพลผู้รับการฝึก'),
(7, 'AUDITOR', 'ผู้ตรวจสอบระบบ')
ON CONFLICT(id) DO UPDATE SET role_name = excluded.role_name, description = excluded.description;

-- Seed Permissions
INSERT OR IGNORE INTO permissions (id, code, name, module) VALUES
(1, 'DASHBOARD_VIEW', 'View Dashboard', 'DASHBOARD'),
(2, 'USER_VIEW', 'View Personnel/Users', 'USER'),
(3, 'USER_MANAGE', 'Manage Personnel/Users', 'USER'),
(4, 'UNIT_VIEW', 'View Units', 'UNIT'),
(5, 'UNIT_MANAGE', 'Manage Units', 'UNIT'),
(6, 'SESSION_VIEW', 'View Training Sessions', 'SESSION'),
(7, 'SESSION_MANAGE', 'Manage Training Sessions', 'SESSION'),
(8, 'SESSION_ASSIGN', 'Assign Members to Session', 'SESSION'),
(9, 'AREA_VIEW', 'View Tactical Areas', 'AREA'),
(10, 'AREA_MANAGE', 'Manage Tactical Areas', 'AREA'),
(11, 'ALERT_VIEW', 'View Alerts', 'ALERT'),
(12, 'ALERT_MANAGE', 'Manage Alert Rules/Acknowledge', 'ALERT'),
(13, 'ROLE_VIEW', 'View Roles & Permissions', 'RBAC'),
(14, 'ROLE_MANAGE', 'Manage Roles & Permissions', 'RBAC'),
(15, 'SETTINGS_VIEW', 'View System Settings', 'SETTINGS'),
(16, 'SETTINGS_MANAGE', 'Manage System Settings', 'SETTINGS'),
(17, 'AUDIT_VIEW', 'View Audit Logs', 'AUDIT'),
(18, 'SYSTEM_MAINTENANCE', 'System Maintenance & Backup', 'SYSTEM');

-- Grant all permissions to SUPER_ADMIN (1) & ADMINISTRATOR (2)
INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions;
INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT 2, id FROM permissions;
INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions WHERE code IN ('DASHBOARD_VIEW','USER_VIEW','UNIT_VIEW','SESSION_VIEW','SESSION_MANAGE','SESSION_ASSIGN','AREA_VIEW','AREA_MANAGE','ALERT_VIEW','ALERT_MANAGE');
INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT 4, id FROM permissions WHERE code IN ('DASHBOARD_VIEW','USER_VIEW','UNIT_VIEW','SESSION_VIEW','AREA_VIEW','ALERT_VIEW');
INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT 5, id FROM permissions WHERE code IN ('DASHBOARD_VIEW','USER_VIEW','SESSION_VIEW','AREA_VIEW','ALERT_VIEW','ALERT_MANAGE');
INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT 7, id FROM permissions WHERE code IN ('DASHBOARD_VIEW','USER_VIEW','UNIT_VIEW','SESSION_VIEW','AUDIT_VIEW');

-- Seed System Settings
INSERT OR REPLACE INTO system_settings (key, value, description) VALUES
('default_map_provider', '"google_satellite"', 'Default map tile provider'),
('geofence_debounce_seconds', '30', 'Geofence alert debounce seconds'),
('gps_min_accuracy_meters', '30', 'Minimum GPS accuracy threshold'),
('gps_tracking_interval_seconds', '5', 'GPS capture interval seconds'),
('heartbeat_interval_seconds', '10', 'Heartbeat interval seconds'),
('offline_sync_batch_size', '50', 'Offline sync batch size'),
('offline_timeout_seconds', '300', 'Long-term offline timeout seconds'),
('online_timeout_seconds', '15', 'Online heartbeat timeout seconds'),
('retention_audit_days', '365', 'Audit log retention days'),
('retention_gps_days', '90', 'GPS history retention days'),
('stale_location_timeout_seconds', '60', 'Stale location timeout seconds');
