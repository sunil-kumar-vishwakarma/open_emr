-- Table to map batch file names to encounter IDs
-- This allows querying which encounters were included in a particular batch file

CREATE TABLE IF NOT EXISTS batch_file_encounter_mapping (
    id BIGINT(20) NOT NULL AUTO_INCREMENT,
    batch_file_name VARCHAR(255) NOT NULL COMMENT 'Name of the batch file (e.g., x12_837_20240101_123456.txt)',
    encounter BIGINT(20) NOT NULL COMMENT 'Encounter ID from form_encounter',
    pid BIGINT(20) NOT NULL COMMENT 'Patient ID',
    eid BIGINT(20) NULL COMMENT 'Event ID from openemr_postcalendar_events (NULL if not from event)',
    x12_partner_id INT(11) NULL COMMENT 'X12 partner ID',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_batch_file_name (batch_file_name),
    KEY idx_encounter (encounter),
    KEY idx_pid (pid),
    KEY idx_eid (eid),
    KEY idx_x12_partner_id (x12_partner_id),
    KEY idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
