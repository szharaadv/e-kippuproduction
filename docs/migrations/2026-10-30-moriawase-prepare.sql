-- Moriawase Packing prepares its own parts for each Leak Test request (parallel to receiving the
-- Picking Yard parts). Send to Packing needs both: mp_prep_status = 'siap' AND mp_status = 'diterima'.
-- Safe to run on an existing database.
USE e_moriawase;

ALTER TABLE requests
  ADD COLUMN mp_prep_status ENUM('belum','siap') NULL AFTER mp_status,
  ADD COLUMN mp_prepared_at DATETIME    NULL AFTER mp_prep_status,
  ADD COLUMN mp_prepared_by VARCHAR(50) NULL AFTER mp_prepared_at;

-- Existing Leak Test requests: not prepared yet, except those already sent to Packing.
UPDATE requests SET mp_prep_status = 'belum' WHERE station = 'leak' AND mp_prep_status IS NULL;
UPDATE requests SET mp_prep_status = 'siap', mp_prepared_at = mp_sent_at
 WHERE station = 'leak' AND mp_status = 'dikirim';
