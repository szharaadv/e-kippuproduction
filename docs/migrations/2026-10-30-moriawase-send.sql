-- Moriawase Packing gets its own "Send to Packing" step (Leak Test line):
--   mp_status: menunggu (part on its way from Picking Yard) → diterima (received at Moriawase)
--              → dikirim (sent to Packing). Packing can only confirm after 'dikirim'.
-- Safe to run on an existing database.
USE e_moriawase;

ALTER TABLE requests
  MODIFY mp_status ENUM('menunggu','diterima','dikirim') NULL,
  ADD COLUMN mp_sent_at DATETIME    NULL AFTER mp_received_by,
  ADD COLUMN mp_sent_by VARCHAR(50) NULL AFTER mp_sent_at;

-- Requests already confirmed at Packing under the old flow: mark them as sent by Moriawase too.
UPDATE requests
   SET mp_status = 'dikirim', mp_sent_at = mp_received_at, mp_sent_by = mp_received_by
 WHERE station = 'leak' AND mp_status = 'diterima' AND dest_status = 'diterima';
