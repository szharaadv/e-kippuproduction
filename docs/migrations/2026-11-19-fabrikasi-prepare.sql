-- Fabrikasi line: Moriawase Packing PREPARES the parts (Mark as Prepared) instead of "receiving" the request —
-- no parts arrive at Moriawase on this line. Send to Fabrikasi needs mp_prep_status = 'siap'.
-- mp_status for Fabrikasi stays 'menunggu' until sent ('dikirim').
-- Safe to run on an existing database.
USE e_moriawase;

-- Requests Moriawase had already "received" (or sent) under the previous rule count as prepared.
UPDATE requests
   SET mp_prep_status = 'siap', mp_prepared_at = mp_received_at, mp_prepared_by = mp_received_by
 WHERE station = 'fab' AND mp_status IN ('diterima', 'dikirim') AND mp_prep_status IS NULL;

UPDATE requests SET mp_prep_status = 'belum' WHERE station = 'fab' AND mp_prep_status IS NULL;
