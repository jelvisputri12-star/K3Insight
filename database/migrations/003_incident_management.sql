-- Additive investigation and corrective/preventive action records.
CREATE TABLE IF NOT EXISTS investigations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    accident_record_id INT(11) NOT NULL,
    chronology TEXT NOT NULL,
    direct_cause TEXT NOT NULL,
    indirect_cause TEXT NULL,
    root_cause TEXT NOT NULL,
    cause_category ENUM('Faktor manusia','Mesin/peralatan','Metode kerja','Lingkungan','Manajemen') NOT NULL,
    conclusion TEXT NOT NULL,
    status ENUM('Belum dimulai','Dalam proses','Selesai') NOT NULL DEFAULT 'Belum dimulai',
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_investigation_accident (accident_record_id),
    KEY idx_investigation_status (status),
    KEY idx_investigation_cause (cause_category),
    CONSTRAINT fk_investigation_accident FOREIGN KEY (accident_record_id) REFERENCES accident_records (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_investigation_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_investigation_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS investigation_whys (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    investigation_id INT UNSIGNED NOT NULL,
    why_number TINYINT UNSIGNED NOT NULL,
    answer TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_investigation_why (investigation_id, why_number),
    CONSTRAINT fk_why_investigation FOREIGN KEY (investigation_id) REFERENCES investigations (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS capa_actions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    investigation_id INT UNSIGNED NULL,
    risk_assessment_id INT UNSIGNED NULL,
    action_description TEXT NOT NULL,
    responsible_person VARCHAR(120) NOT NULL,
    start_date DATE NOT NULL,
    due_date DATE NOT NULL,
    priority ENUM('Rendah','Sedang','Tinggi') NOT NULL DEFAULT 'Sedang',
    status ENUM('Belum dikerjakan','Dalam proses','Selesai') NOT NULL DEFAULT 'Belum dikerjakan',
    progress_note TEXT NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_capa_status_due (status, due_date),
    KEY idx_capa_priority (priority),
    KEY idx_capa_investigation (investigation_id),
    KEY idx_capa_risk_assessment (risk_assessment_id),
    CONSTRAINT fk_capa_investigation FOREIGN KEY (investigation_id) REFERENCES investigations (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_capa_risk_assessment FOREIGN KEY (risk_assessment_id) REFERENCES risk_assessments (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_capa_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_capa_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS capa_updates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    capa_action_id INT UNSIGNED NOT NULL,
    old_status ENUM('Belum dikerjakan','Dalam proses','Selesai') NULL,
    new_status ENUM('Belum dikerjakan','Dalam proses','Selesai') NOT NULL,
    progress_note TEXT NULL,
    changed_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_capa_updates_history (capa_action_id, created_at),
    CONSTRAINT fk_capa_update_action FOREIGN KEY (capa_action_id) REFERENCES capa_actions (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_capa_update_user FOREIGN KEY (changed_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
