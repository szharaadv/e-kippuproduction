-- Admin settings (/admin): feature switches stored in the database, changed with the ADMIN_PIN from config/.env.php.
--  leak_requires_op1 = '1' → Leak Test only accepts a S/N that was already scanned at OP1 (order OP1 → Leak Test)
--                      '0' → Leak Test and OP1 are independent (default, while OP1 is not scanning yet)
-- Also lets request_logs record setting changes (location 'admin').
-- Safe to run on an existing database; run once.
USE e_moriawase;

CREATE TABLE IF NOT EXISTS app_settings (
  name        VARCHAR(50)  NOT NULL PRIMARY KEY,
  value       VARCHAR(255) NOT NULL,
  updated_at  DATETIME     NULL,
  updated_by  VARCHAR(50)  NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO app_settings (name, value) VALUES ('leak_requires_op1', '0');

ALTER TABLE request_logs
  MODIFY location ENUM('leak','op1','fab','picking-yard','moriawase','sub-assy','packing','fabrikasi','admin') NOT NULL;
