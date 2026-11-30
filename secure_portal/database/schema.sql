CREATE DATABASE IF NOT EXISTS it107_secure_system
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE it107_secure_system;

CREATE TABLE IF NOT EXISTS users (
    id_number_hash BINARY(32) PRIMARY KEY,
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_number_encrypted VARBINARY(256) NOT NULL,
    first_name VARCHAR(27) NOT NULL,
    middle_name VARCHAR(27) NULL,
    family_name VARCHAR(27) NOT NULL,
    name_extension VARCHAR(27) NULL,
    birthdate DATE NOT NULL,
    house_street VARCHAR(120) NOT NULL,
    barangay VARCHAR(50) NOT NULL,
    city VARCHAR(50) NOT NULL,
    province VARCHAR(50) NOT NULL,
    country VARCHAR(50) NOT NULL,
    zip_code CHAR(4) NOT NULL,
    username VARCHAR(18) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    user_type ENUM('Farmer','Agricultural Worker','Community Member') NOT NULL,
    location VARCHAR(160) NOT NULL,
    farm_area_ha DECIMAL(10,4) NOT NULL,
    rice_variety VARCHAR(80) NOT NULL,
    rice_growth_stage VARCHAR(40) NOT NULL,
    primary_pest_concern VARCHAR(80) NULL,
    privacy_consent_at DATETIME NOT NULL,
    email_verified TINYINT(1) NOT NULL DEFAULT 0,
    role ENUM('user','admin') NOT NULL DEFAULT 'user',
    failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at DATETIME NULL,
    UNIQUE KEY uq_users_numeric_id (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_lockout (locked_until)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS security_answers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    question_id CHAR(2) NOT NULL,
    answer_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_security_answer (user_id, question_id),
    CONSTRAINT fk_answers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS password_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_password_history (user_id, created_at),
    CONSTRAINT fk_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_otps (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    purpose ENUM('register','login','reset') NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_otp_lookup (user_id, purpose, created_at),
    CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS security_activity_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    event_type VARCHAR(80) NOT NULL,
    username_typed VARCHAR(150) NULL,
    ip_address VARCHAR(64) NOT NULL,
    user_agent VARCHAR(500) NOT NULL,
    details VARCHAR(2000) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_activity_created (created_at),
    KEY idx_activity_ip_event (ip_address, event_type, created_at),
    KEY idx_activity_user (user_id, created_at),
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ip_blocks (
    ip_address VARCHAR(64) PRIMARY KEY,
    blocked_until DATETIME NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS security_flags (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    flag_type VARCHAR(80) NOT NULL,
    target VARCHAR(150) NOT NULL,
    details VARCHAR(2000) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_security_flag (flag_type, target, created_at),
    KEY idx_flags_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pests (
    slug VARCHAR(80) PRIMARY KEY,
    common_name VARCHAR(120) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

INSERT IGNORE INTO pests (slug, common_name) VALUES
('brown-planthopper','Brown Planthopper'),
('green-leafhopper','Green Leafhopper'),
('leaf-folder','Leaf Folder'),
('rice-bug','Rice Bug'),
('stem-borer','Stem Borer'),
('whorl-maggot','Whorl Maggot');

DELIMITER //
CREATE TRIGGER security_activity_log_no_update
BEFORE UPDATE ON security_activity_log FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Security activity logs are append-only';
END//
CREATE TRIGGER security_activity_log_no_delete
BEFORE DELETE ON security_activity_log FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Security activity logs are append-only';
END//
DELIMITER ;
