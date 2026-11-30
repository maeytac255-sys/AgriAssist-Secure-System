-- Add profile fields without rewriting or deleting existing user records.
ALTER TABLE users ADD COLUMN IF NOT EXISTS farm_area_ha NUMERIC(10,4);
ALTER TABLE users ADD COLUMN IF NOT EXISTS rice_variety VARCHAR(80);
ALTER TABLE users ADD COLUMN IF NOT EXISTS rice_growth_stage VARCHAR(40);
ALTER TABLE users ADD COLUMN IF NOT EXISTS primary_pest_concern VARCHAR(80);

ALTER TABLE users
    ADD CONSTRAINT users_farm_area_ha_positive
    CHECK (farm_area_ha IS NULL OR farm_area_ha > 0);
