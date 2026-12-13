CREATE TABLE IF NOT EXISTS erp_app_settings (
    id TINYINT UNSIGNED NOT NULL,
    primary_color CHAR(7) NOT NULL DEFAULT '#714B67',
    accent_color CHAR(7) NOT NULL DEFAULT '#087F83',
    font_family VARCHAR(24) NOT NULL DEFAULT 'inter',
    font_size TINYINT UNSIGNED NOT NULL DEFAULT 15,
    logo_size VARCHAR(12) NOT NULL DEFAULT 'medium',
    timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Dhaka',
    number_format VARCHAR(12) NOT NULL DEFAULT 'en-BD',
    fiscal_year_start CHAR(5) NOT NULL DEFAULT '07-01',
    working_days_mask TINYINT UNSIGNED NOT NULL DEFAULT 31,
    multi_warehouse_enabled TINYINT(1) NOT NULL DEFAULT 1,
    bin_tracking_enabled TINYINT(1) NOT NULL DEFAULT 0,
    lot_tracking_enabled TINYINT(1) NOT NULL DEFAULT 0,
    low_stock_alerts_enabled TINYINT(1) NOT NULL DEFAULT 1,
    taxes_enabled TINYINT(1) NOT NULL DEFAULT 1,
    invoice_auto_numbering_enabled TINYINT(1) NOT NULL DEFAULT 1,
    sales_approval_enabled TINYINT(1) NOT NULL DEFAULT 0,
    purchase_approval_enabled TINYINT(1) NOT NULL DEFAULT 0,
    email_notifications_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT chk_erp_app_settings_singleton CHECK (id = 1),
    CONSTRAINT chk_erp_app_settings_font_size CHECK (font_size IN (13,14,15,16)),
    CONSTRAINT fk_erp_app_settings_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO erp_app_settings (id) VALUES (1)
ON DUPLICATE KEY UPDATE id = VALUES(id);
