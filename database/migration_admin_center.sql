-- ============================================================================
-- MIGRATION: ADMIN MANAGEMENT CENTER & RBAC ARCHITECTURE
-- Personnel Live GPS Tracking System
-- Hybrid Offline-First Production Database (PostgreSQL + PostGIS)
-- ============================================================================

BEGIN;

-- 1. Extend Units Table with Hierarchical Structure
ALTER TABLE units ADD COLUMN IF NOT EXISTS parent_unit_id INT REFERENCES units(id) ON DELETE SET NULL;
ALTER TABLE units ADD COLUMN IF NOT EXISTS commander_id INT REFERENCES users(id) ON DELETE SET NULL;
CREATE INDEX IF NOT EXISTS idx_units_parent ON units(parent_unit_id);

-- 2. Personnel Profiles Table (Separated from Login Account)
CREATE TABLE IF NOT EXISTS personnel_profiles (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
    rank VARCHAR(50) DEFAULT 'พลทหาร',
    service_number VARCHAR(50),
    position VARCHAR(100) DEFAULT 'พลลาดตระเวน',
    blood_type VARCHAR(10) DEFAULT 'O',
    address TEXT,
    profile_photo_path TEXT,
    allergies TEXT DEFAULT 'ไม่มี',
    emergency_contact_name VARCHAR(150),
    emergency_contact_phone VARCHAR(50),
    medical_notes TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp()
);
CREATE INDEX IF NOT EXISTS idx_personnel_profiles_user ON personnel_profiles(user_id);
CREATE INDEX IF NOT EXISTS idx_personnel_profiles_service_no ON personnel_profiles(service_number);

-- 3. Unit Transfers History
CREATE TABLE IF NOT EXISTS unit_transfers (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    from_unit_id INT REFERENCES units(id) ON DELETE SET NULL,
    to_unit_id INT NOT NULL REFERENCES units(id) ON DELETE CASCADE,
    transferred_by INT REFERENCES users(id) ON DELETE SET NULL,
    reason TEXT,
    transferred_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp()
);
CREATE INDEX IF NOT EXISTS idx_unit_transfers_user ON unit_transfers(user_id, transferred_at DESC);

-- 4. Tactical Training Areas (PostGIS Polygons)
CREATE TABLE IF NOT EXISTS training_areas (
    id SERIAL PRIMARY KEY,
    area_name VARCHAR(150) NOT NULL,
    area_code VARCHAR(50) UNIQUE NOT NULL,
    area_type VARCHAR(50) NOT NULL DEFAULT 'TRAINING_GROUND', -- 'TRAINING_GROUND', 'NO_GO_ZONE', 'FIRING_RANGE', 'HQ_SAFE_ZONE'
    geom geometry(Geometry, 4326) NOT NULL,
    min_elevation DOUBLE PRECISION,
    max_elevation DOUBLE PRECISION,
    description TEXT,
    status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
    created_by INT REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp()
);
CREATE INDEX IF NOT EXISTS idx_training_areas_geom ON training_areas USING GIST(geom);
CREATE INDEX IF NOT EXISTS idx_training_areas_status ON training_areas(status, area_type);

-- 5. Alert Rules Configuration
CREATE TABLE IF NOT EXISTS alert_rules (
    id SERIAL PRIMARY KEY,
    rule_name VARCHAR(150) NOT NULL,
    rule_type VARCHAR(50) NOT NULL, -- 'GEOFENCE_EXIT', 'GEOFENCE_ENTER', 'SPEED_EXCEEDED', 'NO_SIGNAL', 'DWELL_TIMEOUT', 'SOS_EMERGENCY'
    severity VARCHAR(20) NOT NULL DEFAULT 'MEDIUM', -- 'CRITICAL', 'HIGH', 'MEDIUM', 'LOW'
    training_session_id INT REFERENCES training_sessions(id) ON DELETE CASCADE,
    geofence_id INT REFERENCES geofences(id) ON DELETE CASCADE,
    area_id INT REFERENCES training_areas(id) ON DELETE CASCADE,
    threshold_value DOUBLE PRECISION, -- e.g. speed km/h (40.0) or timeout seconds (120)
    debounce_seconds INT NOT NULL DEFAULT 30,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by INT REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp()
);
CREATE INDEX IF NOT EXISTS idx_alert_rules_session ON alert_rules(training_session_id, is_active);

-- 6. Alert Events Table
CREATE TABLE IF NOT EXISTS alert_events (
    id SERIAL PRIMARY KEY,
    rule_id INT REFERENCES alert_rules(id) ON DELETE SET NULL,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    training_session_id INT REFERENCES training_sessions(id) ON DELETE CASCADE,
    event_type VARCHAR(50) NOT NULL,
    severity VARCHAR(20) NOT NULL DEFAULT 'MEDIUM',
    message TEXT NOT NULL,
    latitude DOUBLE PRECISION,
    longitude DOUBLE PRECISION,
    geom geometry(Point, 4326),
    status VARCHAR(20) NOT NULL DEFAULT 'TRIGGERED', -- 'TRIGGERED', 'ACKNOWLEDGED', 'RESOLVED', 'FALSE_ALARM'
    triggered_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp(),
    resolved_at TIMESTAMPTZ,
    resolved_by INT REFERENCES users(id) ON DELETE SET NULL,
    resolution_notes TEXT
);
CREATE INDEX IF NOT EXISTS idx_alert_events_status ON alert_events(status, severity, triggered_at DESC);
CREATE INDEX IF NOT EXISTS idx_alert_events_user ON alert_events(user_id, triggered_at DESC);
CREATE INDEX IF NOT EXISTS idx_alert_events_geom ON alert_events USING GIST(geom);

-- 7. Alert Acknowledgements
CREATE TABLE IF NOT EXISTS alert_acknowledgements (
    id SERIAL PRIMARY KEY,
    alert_event_id INT NOT NULL REFERENCES alert_events(id) ON DELETE CASCADE,
    acknowledged_by INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    notes TEXT,
    acknowledged_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp()
);
CREATE INDEX IF NOT EXISTS idx_alert_ack_event ON alert_acknowledgements(alert_event_id);

-- 8. Notification Channels & Deliveries
CREATE TABLE IF NOT EXISTS notification_channels (
    id SERIAL PRIMARY KEY,
    channel_name VARCHAR(100) NOT NULL,
    channel_type VARCHAR(50) NOT NULL, -- 'IN_APP', 'WEBHOOK', 'EMAIL'
    config JSONB DEFAULT '{}'::jsonb,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp()
);

CREATE TABLE IF NOT EXISTS notification_deliveries (
    id SERIAL PRIMARY KEY,
    alert_event_id INT NOT NULL REFERENCES alert_events(id) ON DELETE CASCADE,
    channel_id INT NOT NULL REFERENCES notification_channels(id) ON DELETE CASCADE,
    recipient VARCHAR(255),
    delivery_status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    delivered_at TIMESTAMPTZ,
    error_message TEXT
);
CREATE INDEX IF NOT EXISTS idx_notif_deliveries_event ON notification_deliveries(alert_event_id);

-- 9. Setup 7 RBAC Roles
INSERT INTO roles (id, role_name, description) VALUES
    (1, 'SUPER_ADMIN', 'ผู้ดูแลระบบสูงสุด (Super Administrator)')
    ON CONFLICT (id) DO UPDATE SET role_name = 'SUPER_ADMIN', description = 'ผู้ดูแลระบบสูงสุด (Super Administrator)';

INSERT INTO roles (id, role_name, description) VALUES
    (2, 'ADMINISTRATOR', 'ผู้ดูแลระบบทั่วไป (System Administrator)')
    ON CONFLICT (id) DO UPDATE SET role_name = 'ADMINISTRATOR', description = 'ผู้ดูแลระบบทั่วไป (System Administrator)';

INSERT INTO roles (id, role_name, description) VALUES
    (3, 'TRAINING_COMMANDER', 'ผู้บังคับการฝึก (Training Commander)')
    ON CONFLICT (id) DO UPDATE SET role_name = 'TRAINING_COMMANDER', description = 'ผู้บังคับการฝึก (Training Commander)';

INSERT INTO roles (id, role_name, description) VALUES
    (4, 'UNIT_COMMANDER', 'ผู้บังคับหน่วยฝึก (Unit Commander)')
    ON CONFLICT (id) DO UPDATE SET role_name = 'UNIT_COMMANDER', description = 'ผู้บังคับหน่วยฝึก (Unit Commander)';

INSERT INTO roles (id, role_name, description) VALUES
    (5, 'MONITORING_OFFICER', 'เจ้าหน้าที่ติดตามสถานการณ์ (Monitoring Officer)')
    ON CONFLICT (id) DO UPDATE SET role_name = 'MONITORING_OFFICER', description = 'เจ้าหน้าที่ติดตามสถานการณ์ (Monitoring Officer)';

INSERT INTO roles (id, role_name, description) VALUES
    (6, 'PERSONNEL', 'กำลังพลผู้รับการฝึก (Field Personnel / Trainee)')
    ON CONFLICT (id) DO UPDATE SET role_name = 'PERSONNEL', description = 'กำลังพลผู้รับการฝึก (Field Personnel / Trainee)';

INSERT INTO roles (id, role_name, description) VALUES
    (7, 'AUDITOR', 'ผู้ตรวจสอบความปลอดภัยและบันทึก (System Auditor)')
    ON CONFLICT (id) DO UPDATE SET role_name = 'AUDITOR', description = 'ผู้ตรวจสอบความปลอดภัยและบันทึก (System Auditor)';

SELECT setval('roles_id_seq', 7);

-- 10. Seed Permissions
DELETE FROM permissions;
INSERT INTO permissions (permission_code, description) VALUES
    ('DASHBOARD_VIEW', 'เข้าถึงหน้าจอศูนย์ควบคุมและแผนที่สด'),
    ('PERSONNEL_VIEW', 'ดูข้อมูลกำลังพล'),
    ('PERSONNEL_CREATE', 'เพิ่มข้อมูลกำลังพล'),
    ('PERSONNEL_EDIT', 'แก้ไขข้อมูลกำลังพล'),
    ('PERSONNEL_DELETE', 'ลบข้อมูลกำลังพล'),
    ('PERSONNEL_IMPORT', 'นำเข้าข้อมูลกำลังพลผ่าน CSV'),
    ('PERSONNEL_EXPORT', 'ส่งออกข้อมูลกำลังพลเป็น CSV'),
    ('UNIT_VIEW', 'ดูข้อมูลหน่วยและสังกัด'),
    ('UNIT_MANAGE', 'เพิ่ม แก้ไข ลบหน่วยฝึก'),
    ('UNIT_TRANSFER', 'โอนย้ายกำลังพลข้ามหน่วย'),
    ('SESSION_VIEW', 'ดูรอบการฝึก'),
    ('SESSION_MANAGE', 'สร้าง แก้ไข ควบคุมรอบการฝึก'),
    ('SESSION_ASSIGN', 'มอบหมายกำลังพลเข้ารอบฝึก'),
    ('AREA_VIEW', 'ดูพื้นที่การฝึกและพิกัดภูมิประเทศ'),
    ('AREA_MANAGE', 'วาด แก้ไข ลบขอบเขตพื้นที่ฝึก'),
    ('GEOFENCE_VIEW', 'ดูขอบเขต Geofence'),
    ('GEOFENCE_MANAGE', 'สร้าง แก้ไข จัดการ Geofence'),
    ('ALERT_VIEW', 'ดูรายการแจ้งเตือน'),
    ('ALERT_ACKNOWLEDGE', 'ลงนามรับทราบเหตุแจ้งเตือน'),
    ('ALERT_RULE_MANAGE', 'สร้างและแก้ไขกฎการแจ้งเตือน'),
    ('USER_VIEW', 'ดูบัญชีผู้ใช้งานระบบ'),
    ('USER_MANAGE', 'จัดการบัญชีและรีเซ็ตรหัสผ่าน'),
    ('USER_REVOKE_SESSION', 'เพิกถอนเซสชันผู้ใช้งาน'),
    ('ROLE_VIEW', 'ดูบทบาทและสิทธิ์ในระบบ'),
    ('ROLE_MANAGE', 'ปรับเปลี่ยนสิทธิ์ของแต่ละบทบาท'),
    ('SETTINGS_VIEW', 'ดูการตั้งค่าระบบและแผนที่'),
    ('SETTINGS_MANAGE', 'บันทึกการตั้งค่าระบบ'),
    ('AUDIT_VIEW', 'ดูบันทึก Audit Logs'),
    ('AUDIT_EXPORT', 'ส่งออกบันทึก Audit Logs'),
    ('SYSTEM_BACKUP', 'สั่งสำรองข้อมูลฐานข้อมูล'),
    ('SYSTEM_MAINTENANCE', 'จัดการ Partition และบำรุงรักษาระบบ');

-- 11. Role Permissions Mapping
DELETE FROM role_permissions;

-- SUPER_ADMIN: All Permissions
INSERT INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions;

-- ADMINISTRATOR: Almost all except Role Manage and System Maintenance
INSERT INTO role_permissions (role_id, permission_id)
SELECT 2, id FROM permissions 
WHERE permission_code NOT IN ('ROLE_MANAGE', 'SYSTEM_MAINTENANCE');

-- TRAINING_COMMANDER: Dashboard, Sessions, Geofence, Areas, Alerts, Personnel View
INSERT INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions 
WHERE permission_code IN (
    'DASHBOARD_VIEW', 'PERSONNEL_VIEW', 'UNIT_VIEW',
    'SESSION_VIEW', 'SESSION_MANAGE', 'SESSION_ASSIGN',
    'AREA_VIEW', 'AREA_MANAGE', 'GEOFENCE_VIEW', 'GEOFENCE_MANAGE',
    'ALERT_VIEW', 'ALERT_ACKNOWLEDGE', 'ALERT_RULE_MANAGE', 'SETTINGS_VIEW'
);

-- UNIT_COMMANDER: Dashboard, Personnel of unit, Alerts of unit
INSERT INTO role_permissions (role_id, permission_id)
SELECT 4, id FROM permissions 
WHERE permission_code IN (
    'DASHBOARD_VIEW', 'PERSONNEL_VIEW', 'UNIT_VIEW',
    'SESSION_VIEW', 'AREA_VIEW', 'GEOFENCE_VIEW',
    'ALERT_VIEW', 'ALERT_ACKNOWLEDGE'
);

-- MONITORING_OFFICER: Dashboard, View Alerts, Acknowledge
INSERT INTO role_permissions (role_id, permission_id)
SELECT 5, id FROM permissions 
WHERE permission_code IN (
    'DASHBOARD_VIEW', 'PERSONNEL_VIEW', 'SESSION_VIEW', 'AREA_VIEW',
    'GEOFENCE_VIEW', 'ALERT_VIEW', 'ALERT_ACKNOWLEDGE'
);

-- PERSONNEL: Can send GPS and access tracker
INSERT INTO role_permissions (role_id, permission_id)
SELECT 6, id FROM permissions 
WHERE permission_code IN ('DASHBOARD_VIEW');

-- AUDITOR: View Audit Logs, Export, View All
INSERT INTO role_permissions (role_id, permission_id)
SELECT 7, id FROM permissions 
WHERE permission_code IN (
    'DASHBOARD_VIEW', 'AUDIT_VIEW', 'AUDIT_EXPORT',
    'PERSONNEL_VIEW', 'UNIT_VIEW', 'SESSION_VIEW', 'ALERT_VIEW'
);

-- 12. Seed Default System Settings
INSERT INTO system_settings (key, value, description) VALUES
    ('gps_tracking_interval_seconds', '5'::jsonb, 'ความถี่ในการส่งพิกัด GPS อัตโนมัติ (วินาที)'),
    ('gps_min_accuracy_meters', '30'::jsonb, 'ค่าความคลาดเคลื่อน GPS สูงสุดที่ยอมรับได้ (เมตร)'),
    ('offline_sync_batch_size', '50'::jsonb, 'จำนวนพิกัดสูงสุดที่ส่งต่อรอบเมื่อเชื่อมต่อเครือข่ายสำเร็จ'),
    ('stale_location_timeout_seconds', '60'::jsonb, 'ระยะเวลาที่ถือว่าพิกัดขาดหาย / Stale (วินาที)'),
    ('offline_timeout_seconds', '300'::jsonb, 'ระยะเวลาที่ถือว่าอุปกรณ์ออฟไลน์สมบูรณ์ (วินาที)'),
    ('default_map_provider', '"google_terrain"'::jsonb, 'แผนที่ฐานเริ่มต้น: google_terrain, google_satellite, google_streets, osm'),
    ('geofence_debounce_seconds', '30'::jsonb, 'ระยะเวลาหน่วงก่อนยืนยันเหตุการณ์ Geofence ซ้ำ (วินาที)'),
    ('retention_gps_days', '90'::jsonb, 'ระยะเวลาเก็บข้อมูลพิกัด GPS ประวัติศาสตร์ (วัน)'),
    ('retention_audit_days', '365'::jsonb, 'ระยะเวลาเก็บบันทึก Audit Logs (วัน)')
ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value, description = EXCLUDED.description;

-- 13. Populate Personnel Profiles for Existing Users
INSERT INTO personnel_profiles (user_id, rank, service_number, position, blood_type, emergency_contact_name, emergency_contact_phone)
SELECT 
    u.id,
    CASE 
        WHEN u.id = 1 THEN 'พันเอก'
        WHEN u.id <= 10 THEN 'ร้อยโท'
        WHEN u.id <= 30 THEN 'จ่าสิบเอก'
        WHEN u.id <= 60 THEN 'สิบเอก'
        ELSE 'พลทหาร'
    END AS rank,
    'SN-2026-' || LPAD(u.id::text, 4, '0') AS service_number,
    CASE 
        WHEN u.id = 1 THEN 'หัวหน้าส่วนเทคโนโลยีสารสนเทศ'
        WHEN u.id <= 10 THEN 'ผู้บังคับหมวด'
        WHEN u.id <= 30 THEN 'ผู้บังคับหมู่'
        ELSE 'พลยิง / พลลาดตระเวน'
    END AS position,
    CASE (u.id % 4)
        WHEN 0 THEN 'O'
        WHEN 1 THEN 'A'
        WHEN 2 THEN 'B'
        ELSE 'AB'
    END AS blood_type,
    'ผู้ติดต่อกรณีฉุกเฉิน กำลังพล ' || u.id,
    '08' || LPAD((10000000 + u.id)::text, 8, '0')
FROM users u
ON CONFLICT (user_id) DO NOTHING;

-- 14. Seed Default Notification Channel (In-App)
INSERT INTO notification_channels (channel_name, channel_type, config, is_active)
VALUES ('In-App Realtime Notification', 'IN_APP', '{"sound": true, "banner": true}'::jsonb, true)
ON CONFLICT DO NOTHING;

COMMIT;
