-- Backup the ERP database before applying schema migrations.
-- Adds legal identifiers to the existing shared company record; no data is dropped.
ALTER TABLE companies
    ADD COLUMN lei VARCHAR(20) NULL AFTER tax_id,
    ADD COLUMN company_registry VARCHAR(100) NULL AFTER lei;
