-- Idempotently link CAPA actions to existing risk assessments.
SET @k3_capa_risk_column = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'capa_actions' AND column_name = 'risk_assessment_id') = 0,
    'ALTER TABLE capa_actions ADD COLUMN risk_assessment_id INT UNSIGNED NULL AFTER investigation_id',
    'SET @k3_migration_noop = 1'
);
PREPARE k3_capa_risk_column_stmt FROM @k3_capa_risk_column;
EXECUTE k3_capa_risk_column_stmt;
DEALLOCATE PREPARE k3_capa_risk_column_stmt;

SET @k3_capa_risk_index = IF(
    (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'capa_actions' AND index_name = 'idx_capa_risk_assessment') = 0,
    'ALTER TABLE capa_actions ADD KEY idx_capa_risk_assessment (risk_assessment_id)',
    'SET @k3_migration_noop = 1'
);
PREPARE k3_capa_risk_index_stmt FROM @k3_capa_risk_index;
EXECUTE k3_capa_risk_index_stmt;
DEALLOCATE PREPARE k3_capa_risk_index_stmt;

SET @k3_capa_risk_fk = IF(
    (SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema = DATABASE() AND table_name = 'capa_actions' AND constraint_name = 'fk_capa_risk_assessment') = 0,
    'ALTER TABLE capa_actions ADD CONSTRAINT fk_capa_risk_assessment FOREIGN KEY (risk_assessment_id) REFERENCES risk_assessments (id) ON UPDATE CASCADE ON DELETE SET NULL',
    'SET @k3_migration_noop = 1'
);
PREPARE k3_capa_risk_fk_stmt FROM @k3_capa_risk_fk;
EXECUTE k3_capa_risk_fk_stmt;
DEALLOCATE PREPARE k3_capa_risk_fk_stmt;
