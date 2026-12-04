-- Additive SagipAlert master-prompt tables.
-- Apply after schema.sql/setup.php.

CREATE TABLE IF NOT EXISTS phone_verifications (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  phone VARCHAR(30) NOT NULL,
  phone_hash CHAR(64) NOT NULL,
  device_id VARCHAR(100) NOT NULL,
  otp_hash CHAR(64) NOT NULL,
  attempts INT NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  verified_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_phone_device (phone_hash, device_id),
  INDEX idx_expiry (expires_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS verified_devices (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  device_id VARCHAR(100) NOT NULL,
  phone_hash CHAR(64) NOT NULL,
  verified_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  revoked TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_verified_device (device_id),
  INDEX idx_verified_phone (phone_hash)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS guest_submission_limits (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  identifier_hash CHAR(64) NOT NULL,
  identifier_type ENUM('phone','device','ip') NOT NULL,
  action VARCHAR(40) NOT NULL,
  request_count INT NOT NULL DEFAULT 0,
  window_started_at DATETIME NOT NULL,
  blocked_until DATETIME NULL,
  UNIQUE KEY uq_guest_limit (identifier_hash, identifier_type, action)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS blacklisted_numbers (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  phone VARCHAR(30) NOT NULL,
  phone_hash CHAR(64) NOT NULL UNIQUE,
  reason VARCHAR(255) NOT NULL,
  added_by INT NULL,
  expires_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS incident_links (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  incident_id INT NOT NULL,
  linked_incident_id INT NOT NULL,
  link_status ENUM('possible_duplicate','confirmed','dismissed','merged') NOT NULL DEFAULT 'possible_duplicate',
  distance_meters DECIMAL(10,2) NULL,
  minutes_apart INT NULL,
  confirmed_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_incident_link (incident_id, linked_incident_id),
  FOREIGN KEY (incident_id) REFERENCES incidents(id) ON DELETE CASCADE,
  FOREIGN KEY (linked_incident_id) REFERENCES incidents(id) ON DELETE CASCADE,
  FOREIGN KEY (confirmed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS feedback (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  incident_id INT NOT NULL,
  reporter_id INT NULL,
  report_tracking_token VARCHAR(64) NULL,
  rating TINYINT UNSIGNED NOT NULL,
  comment TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_feedback_incident_reporter (incident_id, reporter_id),
  FOREIGN KEY (incident_id) REFERENCES incidents(id) ON DELETE CASCADE,
  FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_feedback_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sms_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  incident_id INT NULL,
  phone VARCHAR(30) NOT NULL,
  phone_hash CHAR(64) NOT NULL,
  template VARCHAR(80) NOT NULL,
  language VARCHAR(5) NOT NULL DEFAULT 'en',
  message TEXT NOT NULL,
  provider VARCHAR(40) NOT NULL DEFAULT 'mock',
  status ENUM('queued','sent','delivered','failed') NOT NULL DEFAULT 'queued',
  provider_ref VARCHAR(150) NULL,
  error TEXT NULL,
  attempts INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (incident_id) REFERENCES incidents(id) ON DELETE SET NULL,
  INDEX idx_sms_phone (phone_hash, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS escalation_alerts (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  incident_id INT NOT NULL,
  reason ENUM('no_accept','declined','timeout','unattended') NOT NULL,
  raised_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  acknowledged_by INT NULL,
  acknowledged_at DATETIME NULL,
  FOREIGN KEY (incident_id) REFERENCES incidents(id) ON DELETE CASCADE,
  FOREIGN KEY (acknowledged_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_open_alert (acknowledged_at, raised_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS retention_settings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  setting_key VARCHAR(80) NOT NULL UNIQUE,
  setting_value INT NOT NULL,
  description VARCHAR(255) NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO retention_settings (setting_key, setting_value, description) VALUES
('phone_mask_days',90,'Days before reporter phone numbers are masked'),
('location_purge_days',30,'Days to retain responder location history'),
('assignment_timeout_minutes',2,'Minutes before an assignment timeout alert'),
('escalation_minutes',5,'Minutes before High/Critical escalation'),
('duplicate_window_minutes',30,'Duplicate detection time window'),
('duplicate_radius_meters',150,'Duplicate detection radius'),
('otp_ttl_minutes',5,'OTP validity in minutes'),
('otp_max_attempts',5,'Maximum OTP attempts'),
('sms_body_purge_days',7,'SMS message body retention');
