BEGIN;

ALTER TABLE personnel_profiles
    ADD COLUMN IF NOT EXISTS profile_photo_path TEXT;

COMMIT;
