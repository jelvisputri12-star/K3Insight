-- Additive risk register and assessment history, preserving existing records.
CREATE TABLE IF NOT EXISTS risk_assessments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    activity_name VARCHAR(180) NOT NULL,
    hazard_source VARCHAR(180) NOT NULL,
    potential_consequence TEXT NULL,
    likelihood TINYINT UNSIGNED NOT NULL,
    impact TINYINT UNSIGNED NOT NULL,
    risk_score TINYINT UNSIGNED NOT NULL,
    risk_level ENUM('Rendah','Sedang','Tinggi','Ekstrem') NOT NULL,
    existing_controls TEXT NULL,
    mitigation_plan TEXT NOT NULL,
    responsible_person VARCHAR(120) NULL,
    mitigation_status ENUM('Belum dimulai','Dalam proses','Selesai') NOT NULL DEFAULT 'Belum dimulai',
    review_date DATE NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_risk_matrix (likelihood, impact),
    KEY idx_risk_level_status (risk_level, mitigation_status),
    KEY idx_risk_review_date (review_date),
    KEY idx_risk_creator (created_by),
    CONSTRAINT fk_risk_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_risk_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
