-- Picking list (Picking Yard, Leak Test requests): BOM per model + parts ticked per request.
-- Safe to run on an existing database. Then import the BOM: php -d extension=zip tools/import-bom.php file.xlsx
USE e_moriawase;

CREATE TABLE IF NOT EXISTS bom_parts (
  item_code    VARCHAR(40)  NOT NULL,          -- model, exactly as in the barcode (TF70H, TF70L-IV)
  parts_code   VARCHAR(40)  NOT NULL,          -- 105300-44451
  description  VARCHAR(120) NOT NULL,
  locator      VARCHAR(40)  NULL,              -- SY1-FA-41
  locator_mp   VARCHAR(40)  NULL,              -- "Locator Moriawase": P03-R11/U3/T1/C
  pic          VARCHAR(40)  NULL,
  op_assy      VARCHAR(40)  NULL,
  qty          INT UNSIGNED NOT NULL,          -- per unit
  PRIMARY KEY (item_code, parts_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row = this part has been picked for this request (unticking deletes the row)
CREATE TABLE IF NOT EXISTS request_picks (
  request_id   BIGINT UNSIGNED NOT NULL,
  parts_code   VARCHAR(40)  NOT NULL,
  picked_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  picked_by    VARCHAR(50)  NULL,
  PRIMARY KEY (request_id, parts_code),
  CONSTRAINT fk_picks_request FOREIGN KEY (request_id) REFERENCES requests (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
