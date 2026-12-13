CREATE TABLE IF NOT EXISTS user_login_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    login_hash CHAR(64) NOT NULL,
    ip_address VARBINARY(16) NULL,
    user_agent VARCHAR(255) NOT NULL DEFAULT '',
    session_hash CHAR(64) NULL,
    succeeded TINYINT(1) NOT NULL DEFAULT 0,
    attempted_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_user_login_history_user_time (user_id, attempted_at, id),
    KEY idx_user_login_history_time (attempted_at, id),
    CONSTRAINT fk_user_login_history_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
