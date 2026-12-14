BEGIN;

ALTER TABLE personnel_profiles
    ADD COLUMN IF NOT EXISTS address TEXT;

COMMIT;
