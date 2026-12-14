-- =============================================================================
-- PERSONNEL LIVE GPS TRACKING SYSTEM (ADVANCED PRODUCTION EDITION)
-- Target DBMS: MySQL 8.0+ / MariaDB 10.5+
-- Storage Engine: InnoDB
-- Character Set: utf8mb4 / Collation: utf8mb4_unicode_ci
-- Timezone Handling: All timestamps stored in UTC (DATETIME or TIMESTAMP)
-- =============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- -----------------------------------------------------------------------------
-- 1. Table: roles
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `role_name` VARCHAR(50) NOT NULL UNIQUE,
    `description` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. Table: units
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `units`;
CREATE TABLE `units` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `unit_code` VARCHAR(50) NOT NULL UNIQUE,
    `unit_name` VARCHAR(150) NOT NULL,
    `description` TEXT NULL,
    `status` ENUM('ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_units_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. Table: users
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(60) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `personnel_id` VARCHAR(50) NOT NULL UNIQUE,
    `full_name` VARCHAR(150) NOT NULL,
    `unit_id` INT UNSIGNED NOT NULL,
    `role_id` INT UNSIGNED NOT NULL,
    `status` ENUM('ACTIVE', 'SUSPENDED', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `last_login_at` DATETIME NULL,
    CONSTRAINT `fk_users_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX `idx_users_role_status` (`role_id`, `status`),
    INDEX `idx_users_unit_status` (`unit_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. Table: training_sessions
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `training_sessions`;
CREATE TABLE `training_sessions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `session_name` VARCHAR(150) NOT NULL,
    `start_datetime` DATETIME NOT NULL,
    `end_datetime` DATETIME NOT NULL,
    `status` ENUM('SCHEDULED', 'ACTIVE', 'PAUSED', 'COMPLETED', 'CANCELLED') NOT NULL DEFAULT 'SCHEDULED',
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_training_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX `idx_training_status_date` (`status`, `start_datetime`, `end_datetime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. Table: training_session_members
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `training_session_members`;
CREATE TABLE `training_session_members` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `training_session_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `participation_status` ENUM('ASSIGNED', 'CHECKED_IN', 'ACTIVE', 'EXCUSED', 'COMPLETED') NOT NULL DEFAULT 'ASSIGNED',
    `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_tsm_session` FOREIGN KEY (`training_session_id`) REFERENCES `training_sessions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_tsm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    UNIQUE KEY `uq_session_user` (`training_session_id`, `user_id`),
    INDEX `idx_tsm_status` (`participation_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. Table: tracking_sessions
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `tracking_sessions`;
CREATE TABLE `tracking_sessions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `training_session_id` INT UNSIGNED NOT NULL,
    `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ended_at` DATETIME NULL,
    `tracking_status` ENUM('ACTIVE', 'PAUSED', 'STOPPED', 'TIMEOUT') NOT NULL DEFAULT 'ACTIVE',
    `device_info` VARCHAR(255) NULL COMMENT 'OS, Browser, Device Model details',
    CONSTRAINT `fk_tracking_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_tracking_training` FOREIGN KEY (`training_session_id`) REFERENCES `training_sessions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX `idx_tracking_user_status` (`user_id`, `tracking_status`),
    INDEX `idx_tracking_session_time` (`training_session_id`, `started_at`, `ended_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 7. Table: locations (High-Volume Historical Log)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `locations`;
CREATE TABLE `locations` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `tracking_session_id` BIGINT UNSIGNED NOT NULL,
    `latitude` DECIMAL(10, 8) NOT NULL,
    `longitude` DECIMAL(11, 8) NOT NULL,
    `accuracy` DECIMAL(8, 2) NOT NULL COMMENT 'Accuracy in meters',
    `altitude` DECIMAL(8, 2) NULL COMMENT 'Altitude in meters',
    `speed` DECIMAL(6, 2) NULL COMMENT 'Speed in m/s',
    `heading` DECIMAL(5, 2) NULL COMMENT 'Heading in degrees (0-360)',
    `recorded_at` DATETIME NOT NULL COMMENT 'Timestamp recorded by client GPS',
    `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Timestamp received by server',
    CONSTRAINT `fk_locations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_locations_tracking` FOREIGN KEY (`tracking_session_id`) REFERENCES `tracking_sessions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX `idx_loc_session_recorded` (`tracking_session_id`, `recorded_at`),
    INDEX `idx_loc_user_recorded` (`user_id`, `recorded_at`),
    INDEX `idx_loc_received` (`received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. Table: live_locations (Fast O(1) Real-Time Personnel State)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `live_locations`;
CREATE TABLE `live_locations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL UNIQUE,
    `tracking_session_id` BIGINT UNSIGNED NOT NULL,
    `latitude` DECIMAL(10, 8) NOT NULL,
    `longitude` DECIMAL(11, 8) NOT NULL,
    `accuracy` DECIMAL(8, 2) NOT NULL,
    `speed` DECIMAL(6, 2) NULL,
    `heading` DECIMAL(5, 2) NULL,
    `recorded_at` DATETIME NOT NULL,
    `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `connection_status` ENUM('ONLINE', 'STALE', 'OFFLINE', 'GPS_ERROR') NOT NULL DEFAULT 'ONLINE',
    CONSTRAINT `fk_live_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_live_tracking` FOREIGN KEY (`tracking_session_id`) REFERENCES `tracking_sessions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_live_status_received` (`connection_status`, `received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 9. Table: geofences
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `geofences`;
CREATE TABLE `geofences` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `training_session_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `geometry_type` ENUM('CIRCLE', 'POLYGON') NOT NULL,
    `geometry_data` JSON NOT NULL COMMENT 'Coordinates array for Polygon or Center [lat, lng] for Circle',
    `radius` DECIMAL(10, 2) NULL COMMENT 'Radius in meters (for CIRCLE only)',
    `status` ENUM('ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_geofence_session` FOREIGN KEY (`training_session_id`) REFERENCES `training_sessions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_geofence_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX `idx_geofence_session_status` (`training_session_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 10. Table: geofence_events
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `geofence_events`;
CREATE TABLE `geofence_events` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `geofence_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `tracking_session_id` BIGINT UNSIGNED NOT NULL,
    `event_type` ENUM('ENTER', 'EXIT') NOT NULL,
    `latitude` DECIMAL(10, 8) NOT NULL,
    `longitude` DECIMAL(11, 8) NOT NULL,
    `occurred_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_gfevent_geofence` FOREIGN KEY (`geofence_id`) REFERENCES `geofences` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_gfevent_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_gfevent_tracking` FOREIGN KEY (`tracking_session_id`) REFERENCES `tracking_sessions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX `idx_gfevent_session_user` (`tracking_session_id`, `user_id`, `occurred_at`),
    INDEX `idx_gfevent_geofence_type` (`geofence_id`, `event_type`, `occurred_at`),
    INDEX `idx_gfevent_transition_state` (`tracking_session_id`, `user_id`, `geofence_id`, `occurred_at`, `id`),
    INDEX `idx_gfevent_occurred_geofence` (`occurred_at`, `geofence_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 11. Table: audit_logs (Immutable Regulatory Trail)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS `audit_logs`;
CREATE TABLE `audit_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL COMMENT 'Null indicates system/unauthenticated event',
    `action` VARCHAR(80) NOT NULL COMMENT 'e.g. AUTH_LOGIN, TRACKING_START, GEOFENCE_VIOLATION',
    `entity_type` VARCHAR(50) NULL COMMENT 'e.g. USER, GEOFENCE, SESSION',
    `entity_id` VARCHAR(50) NULL,
    `context` JSON NULL,
    `ip_address` VARCHAR(45) NOT NULL COMMENT 'IPv4 or IPv6',
    `user_agent` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX `idx_audit_action_created` (`action`, `created_at`),
    INDEX `idx_audit_user_created` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================================
-- SEED DATA (INITIAL ESSENTIALS ONLY)
-- =============================================================================

-- 1. Essential Roles
INSERT INTO `roles` (`id`, `role_name`, `description`) VALUES
(1, 'SUPER_ADMIN', 'ผู้ดูแลระบบสูงสุด มีสิทธิ์จัดการระบบทั้งหมด'),
(2, 'COMMANDER', 'ผู้บังคับบัญชา สามารถดูภาพรวมและรายงานการฝึกทั้งหมด'),
(3, 'OFFICER', 'นายทหารควบคุมการฝึก ดู Live Map และจัดการ Geofence'),
(4, 'TRAINEE', 'กำลังพลผู้รับการฝึก (ผู้ส่งพิกัด GPS ผ่านอุปกรณ์เคลื่อนที่)')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- 2. Default Root Unit
INSERT INTO `units` (`id`, `unit_code`, `unit_name`, `description`, `status`) VALUES
(1, 'HQ-001', 'กองบัญชาการศูนย์ฝึก (HQ)', 'หน่วยงานหลักสำหรับผู้ดูแลระบบและควบคุมการฝึก', 'ACTIVE')
ON DUPLICATE KEY UPDATE `unit_name` = VALUES(`unit_name`);

-- 3. Initial System Administrator User
-- Default password: Admin@GPSTracker2026!
-- Hash generated via password_hash('Admin@GPSTracker2026!', PASSWORD_BCRYPT, ['cost' => 12])
INSERT INTO `users` (`id`, `username`, `password_hash`, `personnel_id`, `full_name`, `unit_id`, `role_id`, `status`) VALUES
(1, 'cangsalak', '$2y$12$LNMeWXQ2GEnuyC7jJ/nTs.q5P3N9/d9gVOsRGXckGQc0B7ICZxSZ2', 'ADM-001', 'System Administrator', 1, 1, 'ACTIVE')
ON DUPLICATE KEY UPDATE `password_hash` = VALUES(`password_hash`);
