-- Master BOM (/bom): fill in the blanks of the imported BOM any time.
--  qty may be empty after an import (the Excel row had no BOM Qty) → Picking Yard cannot send that model
--  until the qty is filled in at /bom. updated_at / updated_by = last edit on /bom (empty = as imported).
-- Safe to run on an existing database; run once.
USE e_moriawase;

ALTER TABLE bom_parts
  MODIFY qty INT UNSIGNED NULL,
  ADD COLUMN updated_at DATETIME    NULL AFTER qty,
  ADD COLUMN updated_by VARCHAR(50) NULL AFTER updated_at;
