-- SagipAlert database schema (MySQL 5.7+ / MariaDB 10.3+)
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(30) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('resident','dispatcher','responder','admin') NOT NULL DEFAULT 'resident',
    responder_unit VARCHAR(80) NULL,
    responder_latitude DECIMAL(10,7) NULL,
    responder_longitude DECIMAL(10,7) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    failed_logins INT NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    agency_id INT NULL,
    barangay_id INT NULL,
    CONSTRAINT fk_users_agency FOREIGN KEY (agency_id) REFERENCES agencies(id) ON DELETE SET NULL,
    CONSTRAINT fk_users_barangay FOREIGN KEY (barangay_id) REFERENCES barangays(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS incidents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reference_no VARCHAR(30) NOT NULL UNIQUE,
    reporter_id INT NULL,
    reporter_name VARCHAR(120) NULL,
    reporter_phone VARCHAR(30) NULL,
    tracking_token VARCHAR(64) NULL UNIQUE,
    incident_type VARCHAR(60) NOT NULL,
    description TEXT NOT NULL,
    barangay VARCHAR(80) NOT NULL,
    address VARCHAR(255) NOT NULL,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    incident_datetime DATETIME NOT NULL,
    status ENUM('Reported','Verified','Assigned','Responding','Resolved','Archived','Rejected') NOT NULL DEFAULT 'Reported',
    priority ENUM('Low','Medium','High','Critical') NULL,
    severity ENUM('Minor','Moderate','Major','Catastrophic') NULL,
    verified_by INT NULL,
    verified_at DATETIME NULL,
    verification_notes TEXT NULL,
    outcome TEXT NULL,
    resolved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (reporter_id) REFERENCES users(id),
    FOREIGN KEY (verified_by) REFERENCES users(id),
    INDEX idx_status (status),
    INDEX idx_reporter (reporter_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    incident_id INT NOT NULL,
    responder_id INT NOT NULL,
    assigned_by INT NOT NULL,
    instructions TEXT NULL,
    agency_id INT NULL,
    responsibility VARCHAR(255) NULL,
    assignment_status ENUM('Pending','Notified','Acknowledged','Accepted','En Route','On Scene','Responding','Operation Ongoing','Completed','Declined','Cancelled') NOT NULL DEFAULT 'Pending',
    priority ENUM('Low','Medium','High','Critical') NOT NULL DEFAULT 'Medium',
    notified_at DATETIME NULL,
    acknowledged_at DATETIME NULL,
    declined_reason TEXT NULL,
    arrived_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    completed_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (incident_id) REFERENCES incidents(id) ON DELETE CASCADE,
    FOREIGN KEY (responder_id) REFERENCES users(id),
    FOREIGN KEY (assigned_by) REFERENCES users(id),
    FOREIGN KEY (agency_id) REFERENCES agencies(id) ON DELETE SET NULL,
    UNIQUE KEY uq_incident_responder (incident_id, responder_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS response_updates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    incident_id INT NOT NULL,
    user_id INT NOT NULL,
    note TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (incident_id) REFERENCES incidents(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS status_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    incident_id INT NOT NULL,
    old_status VARCHAR(20) NULL,
    new_status VARCHAR(20) NOT NULL,
    changed_by INT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (incident_id) REFERENCES incidents(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    incident_id INT NOT NULL,
    uploaded_by INT NOT NULL,
    doc_type ENUM('Evidence','Official Document') NOT NULL DEFAULT 'Evidence',
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(100) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    size_bytes INT NOT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (incident_id) REFERENCES incidents(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    incident_id INT NULL,
    message VARCHAR(255) NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_read (user_id, is_read)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(60) NOT NULL,
    details VARCHAR(500) NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

-- Guest reporting fields
CREATE TABLE IF NOT EXISTS responder_locations (
    responder_id INT NOT NULL,
    incident_id INT NOT NULL,
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    accuracy_meters DECIMAL(8,2) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (responder_id, incident_id),
    FOREIGN KEY (responder_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (incident_id) REFERENCES incidents(id) ON DELETE CASCADE,
    INDEX idx_location_updated (updated_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS barangays (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    hall_address VARCHAR(255) NULL,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    contact_number VARCHAR(30) NULL,
    contact_email VARCHAR(150) NULL,
    authorized_officials TEXT NULL,
    bdrrmc_info TEXT NULL,
    bert_info TEXT NULL,
    health_station TEXT NULL,
    emergency_personnel TEXT NULL,
    emergency_vehicles TEXT NULL,
    rescue_equipment TEXT NULL,
    nearest_police TEXT NULL,
    nearest_fire TEXT NULL,
    nearest_medical TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS agencies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    official_name VARCHAR(180) NOT NULL,
    category VARCHAR(100) NOT NULL,
    office_address VARCHAR(255) NULL,
    contact_number VARCHAR(30) NULL,
    contact_email VARCHAR(150) NULL,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    services TEXT NULL,
    supported_incidents TEXT NULL,
    operational_status ENUM('Available','Busy','Responding','Unavailable','Offline') NOT NULL DEFAULT 'Offline',
    verification_status ENUM('Verified','Pending Verification','Unverified','Inactive') NOT NULL DEFAULT 'Pending Verification',
    last_verified_at DATETIME NULL,
    last_verified_by INT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (last_verified_by) REFERENCES users(id),
    INDEX idx_agency_category (category),
    INDEX idx_agency_verification (verification_status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS agency_coverage (
    id INT AUTO_INCREMENT PRIMARY KEY,
    agency_id INT NOT NULL,
    barangay_id INT NOT NULL,
    coverage_type ENUM('Primary','Secondary','On Request') NOT NULL DEFAULT 'Primary',
    UNIQUE KEY uq_agency_barangay (agency_id, barangay_id),
    FOREIGN KEY (agency_id) REFERENCES agencies(id) ON DELETE CASCADE,
    FOREIGN KEY (barangay_id) REFERENCES barangays(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS agency_resources (
    id INT AUTO_INCREMENT PRIMARY KEY,
    agency_id INT NOT NULL,
    resource_type VARCHAR(80) NOT NULL,
    name VARCHAR(150) NOT NULL,
    identifier VARCHAR(100) NULL,
    status ENUM('Available','Assigned','Responding','Under Maintenance','Unavailable') NOT NULL DEFAULT 'Unavailable',
    assigned_incident_id INT NULL,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    notes TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (agency_id) REFERENCES agencies(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_incident_id) REFERENCES incidents(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS agency_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;
