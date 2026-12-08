-- SagipAlert Reports page additions
-- Apply once after the base schema and master additions.
-- Uses information_schema checks so rerunning the migration does not duplicate columns or indexes.

DELIMITER $$
DROP PROCEDURE IF EXISTS add_sagipalert_report_migrations$$
CREATE PROCEDURE add_sagipalert_report_migrations()
BEGIN
    DECLARE incidents_schema VARCHAR(64) DEFAULT DATABASE();

    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=incidents_schema AND TABLE_NAME='incidents' AND COLUMN_NAME='is_panic') THEN
        SET @sql='ALTER TABLE incidents ADD COLUMN is_panic TINYINT(1) NOT NULL DEFAULT 0'; PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=incidents_schema AND TABLE_NAME='incidents' AND COLUMN_NAME='phone_verified') THEN
        SET @sql='ALTER TABLE incidents ADD COLUMN phone_verified TINYINT(1) NOT NULL DEFAULT 0'; PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=incidents_schema AND TABLE_NAME='assignments' AND COLUMN_NAME='assigned_at') THEN
        SET @sql='ALTER TABLE assignments ADD COLUMN assigned_at DATETIME NULL AFTER assigned_by'; PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=incidents_schema AND TABLE_NAME='assignments' AND COLUMN_NAME='accepted_at') THEN
        SET @sql='ALTER TABLE assignments ADD COLUMN accepted_at DATETIME NULL AFTER acknowledged_at'; PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=incidents_schema AND TABLE_NAME='assignments' AND COLUMN_NAME='completed_at') THEN
        SET @sql='ALTER TABLE assignments ADD COLUMN completed_at DATETIME NULL AFTER arrived_at'; PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=incidents_schema AND TABLE_NAME='incidents' AND INDEX_NAME='idx_incidents_created_at') THEN
        SET @sql='ALTER TABLE incidents ADD INDEX idx_incidents_created_at (created_at)'; PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=incidents_schema AND TABLE_NAME='incidents' AND INDEX_NAME='idx_incidents_status_created') THEN
        SET @sql='ALTER TABLE incidents ADD INDEX idx_incidents_status_created (status, created_at)'; PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=incidents_schema AND TABLE_NAME='incidents' AND INDEX_NAME='idx_incidents_barangay_created') THEN
        SET @sql='ALTER TABLE incidents ADD INDEX idx_incidents_barangay_created (barangay, created_at)'; PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=incidents_schema AND TABLE_NAME='incidents' AND INDEX_NAME='idx_incidents_type_created') THEN
        SET @sql='ALTER TABLE incidents ADD INDEX idx_incidents_type_created (incident_type, created_at)'; PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=incidents_schema AND TABLE_NAME='incidents' AND INDEX_NAME='idx_incidents_priority_created') THEN
        SET @sql='ALTER TABLE incidents ADD INDEX idx_incidents_priority_created (priority, created_at)'; PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=incidents_schema AND TABLE_NAME='assignments' AND INDEX_NAME='idx_assignments_incident_status') THEN
        SET @sql='ALTER TABLE assignments ADD INDEX idx_assignments_incident_status (incident_id, assignment_status, responder_id)'; PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;
END$$
DELIMITER ;

CALL add_sagipalert_report_migrations();
DROP PROCEDURE add_sagipalert_report_migrations;
