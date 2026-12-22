BEGIN;
SET search_path TO restaurant_lab8, public;
ALTER TABLE events DROP CONSTRAINT IF EXISTS events_category_check;
ALTER TABLE events ADD CONSTRAINT events_category_check CHECK (category IN ('auth','data','system','search'));
COMMIT;
