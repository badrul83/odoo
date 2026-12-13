ALTER TABLE erp_app_settings
    ADD COLUMN inventory_settings_json LONGTEXT NULL AFTER low_stock_alerts_enabled;
