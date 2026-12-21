-- Track short-lived authentication attempts for per-IP throttling
-- Usernames are represented by a one-way digest, never stored in plain text
CREATE TABLE IF NOT EXISTS auth_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    attempt_type ENUM('login','register') NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    username_hash CHAR(64) NOT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_auth_attempt_ip_type_time (ip_address, attempt_type, attempted_at),
    KEY idx_auth_attempt_identity_time (ip_address, username_hash, attempt_type, attempted_at),
    KEY idx_auth_attempt_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
