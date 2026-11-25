-- Barcode-only mode (CARD_SOURCE = 'barcode'): requests can be created without master data,
-- so Sebango and Plan Date may be empty. Safe to run on an existing database; no data changes.
USE e_moriawase;

ALTER TABLE requests
  MODIFY sebango   VARCHAR(10) NULL,
  MODIFY plan_date DATE        NULL;
