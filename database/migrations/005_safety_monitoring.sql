-- Add reusable inspection checks, inspection findings, and training records.
CREATE TABLE IF NOT EXISTS inspection_checklists (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_name VARCHAR(180) NOT NULL,
    category VARCHAR(100) NOT NULL,
    guidance TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_checklist_active_category (is_active, category),
    CONSTRAINT fk_checklist_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_checklist_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inspections (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    location VARCHAR(180) NOT NULL,
    inspector_name VARCHAR(120) NOT NULL,
    inspection_datetime DATETIME NOT NULL,
    status ENUM('Terjadwal','Dalam proses','Selesai','Dibatalkan') NOT NULL DEFAULT 'Terjadwal',
    summary TEXT NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_inspection_date_status (inspection_datetime, status),
    KEY idx_inspection_location (location),
    CONSTRAINT fk_inspection_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_inspection_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inspection_findings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    inspection_id INT UNSIGNED NOT NULL,
    checklist_item_id INT UNSIGNED NULL,
    checklist_label VARCHAR(180) NOT NULL,
    condition_status ENUM('Aman','Tidak aman') NOT NULL,
    finding_description TEXT NULL,
    priority ENUM('Rendah','Sedang','Tinggi') NOT NULL DEFAULT 'Rendah',
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_finding_inspection (inspection_id, condition_status),
    KEY idx_finding_priority (priority),
    KEY idx_finding_checklist (checklist_item_id),
    CONSTRAINT fk_finding_inspection FOREIGN KEY (inspection_id) REFERENCES inspections (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_finding_checklist FOREIGN KEY (checklist_item_id) REFERENCES inspection_checklists (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_finding_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_finding_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trainings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    training_name VARCHAR(180) NOT NULL,
    description TEXT NULL,
    scheduled_at DATETIME NOT NULL,
    location VARCHAR(180) NULL,
    status ENUM('Terjadwal','Berlangsung','Selesai','Dibatalkan') NOT NULL DEFAULT 'Terjadwal',
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_training_schedule_status (scheduled_at, status),
    KEY idx_training_name (training_name),
    CONSTRAINT fk_training_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_training_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_participants (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    training_id INT UNSIGNED NOT NULL,
    participant_name VARCHAR(120) NOT NULL,
    participant_role VARCHAR(120) NULL,
    attendance_status ENUM('Terdaftar','Hadir','Tidak hadir') NOT NULL DEFAULT 'Terdaftar',
    completion_status ENUM('Belum selesai','Selesai') NOT NULL DEFAULT 'Belum selesai',
    result_note TEXT NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_training_participant (training_id, participant_name),
    KEY idx_training_participant_status (attendance_status, completion_status),
    CONSTRAINT fk_participant_training FOREIGN KEY (training_id) REFERENCES trainings (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_participant_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_participant_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_participant_updates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    participant_id INT UNSIGNED NOT NULL,
    old_attendance_status ENUM('Terdaftar','Hadir','Tidak hadir') NULL,
    new_attendance_status ENUM('Terdaftar','Hadir','Tidak hadir') NOT NULL,
    old_completion_status ENUM('Belum selesai','Selesai') NULL,
    new_completion_status ENUM('Belum selesai','Selesai') NOT NULL,
    result_note TEXT NULL,
    changed_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_participant_history (participant_id, created_at),
    CONSTRAINT fk_participant_update FOREIGN KEY (participant_id) REFERENCES training_participants (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_participant_update_user FOREIGN KEY (changed_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
