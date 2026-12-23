-- TV screens (/tv/rack, /tv/center): how long one engine may take in the rack area.
--   prep_target_min = countdown shown as "Preparing Time" on the 43" TV, from the request time.
--   prep_warn_min   = the countdown turns yellow when less than this is left; red once it passes 0:00.
-- No other table is needed: the racks and the U#T# codes come from bom_parts.locator_mp
-- (P04-R28/U3/T1/B) and the progress from request_picks.
-- Safe to run on an existing database; run once. Change the numbers later with:
--   UPDATE app_settings SET value = '7' WHERE name = 'prep_target_min';
USE e_moriawase;

INSERT INTO app_settings (name, value) VALUES
  ('prep_target_min', '5'),
  ('prep_warn_min',   '2')
ON DUPLICATE KEY UPDATE name = name;
