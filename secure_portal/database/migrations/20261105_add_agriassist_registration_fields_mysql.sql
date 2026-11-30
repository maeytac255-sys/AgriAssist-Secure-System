-- Optional additive migration for an existing MySQL users table.
-- Inspect the target schema first and run only if these columns are missing.
-- All new columns remain nullable so existing rows and records are preserved.
ALTER TABLE users
    ADD COLUMN farm_area_ha DECIMAL(10,4) NULL,
    ADD COLUMN rice_variety VARCHAR(80) NULL,
    ADD COLUMN rice_growth_stage VARCHAR(40) NULL,
    ADD COLUMN primary_pest_concern VARCHAR(80) NULL;
