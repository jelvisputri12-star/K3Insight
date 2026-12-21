-- Idempotently allow a corrective action to reference an inspection finding.
SET @k3_capa_inspection_column = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'capa_actions' AND column_name = 'inspection_finding_id') = 0,
    'ALTER TABLE capa_actions ADD COLUMN inspection_finding_id INT UNSIGNED NULL AFTER risk_assessment_id',
    'SET @k3_migration_noop = 1'
);
PREPARE k3_capa_inspection_column_stmt FROM @k3_capa_inspection_column;
EXECUTE k3_capa_inspection_column_stmt;
DEALLOCATE PREPARE k3_capa_inspection_column_stmt;

SET @k3_capa_inspection_index = IF(
    (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'capa_actions' AND index_name = 'idx_capa_inspection_finding') = 0,
    'ALTER TABLE capa_actions ADD KEY idx_capa_inspection_finding (inspection_finding_id)',
    'SET @k3_migration_noop = 1'
);
PREPARE k3_capa_inspection_index_stmt FROM @k3_capa_inspection_index;
EXECUTE k3_capa_inspection_index_stmt;
DEALLOCATE PREPARE k3_capa_inspection_index_stmt;

SET @k3_capa_inspection_fk = IF(
    (SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema = DATABASE() AND table_name = 'capa_actions' AND constraint_name = 'fk_capa_inspection_finding') = 0,
    'ALTER TABLE capa_actions ADD CONSTRAINT fk_capa_inspection_finding FOREIGN KEY (inspection_finding_id) REFERENCES inspection_findings (id) ON UPDATE CASCADE ON DELETE SET NULL',
    'SET @k3_migration_noop = 1'
);
PREPARE k3_capa_inspection_fk_stmt FROM @k3_capa_inspection_fk;
EXECUTE k3_capa_inspection_fk_stmt;
DEALLOCATE PREPARE k3_capa_inspection_fk_stmt;
