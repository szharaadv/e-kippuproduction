-- Fabrikasi line: Fabrikasi scans → Moriawase Packing receives → Moriawase sends → Fabrikasi confirms.
-- No Picking Yard and no prepare step. Uses mp_status (menunggu → diterima → dikirim) and dest_status.
-- Safe to run on an existing database; no data changes.
USE e_moriawase;

ALTER TABLE requests
  MODIFY station ENUM('leak','op1','fab') NOT NULL;

ALTER TABLE request_logs
  MODIFY location ENUM('leak','op1','fab','picking-yard','moriawase','sub-assy','packing','fabrikasi') NOT NULL;
