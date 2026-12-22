-- E-Moriawase schema (MySQL 8 / MariaDB 10.4+)
CREATE DATABASE IF NOT EXISTS e_moriawase CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE e_moriawase;

-- Master data dari Assembly Card (sumber data: TBD, sementara import)
CREATE TABLE assembly_cards (
  serial_no         VARCHAR(20)  NOT NULL PRIMARY KEY,
  item_code         VARCHAR(40)  NOT NULL,          -- TF150NL-PRFM2
  model_short       VARCHAR(40)  NULL,              -- TF150NL-PR2 (di barcode)
  sebango           VARCHAR(10)  NOT NULL,          -- 015D
  plan_date         DATE         NOT NULL,
  process_division  VARCHAR(20)  NULL,              -- WE-200-01
  seq               INT          NULL,
  sales_order       VARCHAR(20)  NULL,
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sales_order (sales_order),
  KEY idx_plan_date (plan_date)
) ENGINE=InnoDB;

CREATE TABLE requests (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  station           ENUM('leak','op1','fab') NOT NULL,  -- asal (fab = Fabrikasi: no Picking Yard, via Moriawase)
  serial_no         VARCHAR(20)  NOT NULL,
  item_code         VARCHAR(40)  NOT NULL,          -- barcode mode: model from the barcode (TF85MR)
  sebango           VARCHAR(10)  NULL,              -- NULL in barcode mode (no master)
  plan_date         DATE         NULL,              -- NULL in barcode mode (no master)
  barcode_raw       VARCHAR(100) NULL,
  requested_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  requested_by      VARCHAR(50)  NULL,

  py_status         ENUM('menunggu','dikirim') NOT NULL DEFAULT 'menunggu',
  py_sent_at        DATETIME     NULL,
  py_sent_by        VARCHAR(50)  NULL,

  mp_status         ENUM('menunggu','diterima','dikirim') NULL,  -- hanya untuk station = leak:
                                                        -- menunggu → diterima (Moriawase receive) → dikirim (sent to Packing)
  mp_prep_status    ENUM('belum','siap') NULL,          -- leak only: Moriawase's own parts prepared (parallel task)
  mp_prepared_at    DATETIME     NULL,
  mp_prepared_by    VARCHAR(50)  NULL,
  mp_received_at    DATETIME     NULL,
  mp_received_by    VARCHAR(50)  NULL,
  mp_sent_at        DATETIME     NULL,                  -- Moriawase → Packing
  mp_sent_by        VARCHAR(50)  NULL,

  dest_status       ENUM('belum','diterima') NOT NULL DEFAULT 'belum', -- Sub Assy (op1) / Packing (leak)
  dest_confirmed_at DATETIME     NULL,
  dest_confirmed_by VARCHAR(50)  NULL,

  UNIQUE KEY uq_station_serial (station, serial_no),
  KEY idx_py (py_status, requested_at),
  KEY idx_item_serial (item_code, serial_no)
) ENGINE=InnoDB;

CREATE TABLE request_logs (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id  BIGINT UNSIGNED NULL,
  location    ENUM('leak','op1','fab','picking-yard','moriawase','sub-assy','packing','fabrikasi','admin') NOT NULL,
  action      VARCHAR(30)  NOT NULL,      -- scan, create, send, receive, confirm
  result      ENUM('ok','rejected') NOT NULL,
  message     VARCHAR(255) NULL,
  barcode_raw VARCHAR(100) NULL,
  operator    VARCHAR(50)  NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_request (request_id),
  KEY idx_created (created_at)
) ENGINE=InnoDB;

-- Picking list: BOM per model (tools/import-bom.php) + parts ticked per request
CREATE TABLE bom_parts (
  item_code    VARCHAR(40)  NOT NULL,          -- model, exactly as in the barcode (TF70H, TF70L-IV)
  parts_code   VARCHAR(40)  NOT NULL,          -- 105300-44451
  description  VARCHAR(120) NOT NULL,
  locator      VARCHAR(40)  NULL,              -- SY1-FA-41
  locator_mp   VARCHAR(40)  NULL,              -- "Locator Moriawase": P03-R11/U3/T1/C
  pic          VARCHAR(40)  NULL,
  op_assy      VARCHAR(40)  NULL,
  qty          INT UNSIGNED NULL,              -- per unit; empty = still to be filled in at /bom (blocks sending)
  updated_at   DATETIME     NULL,              -- last edit on /bom (empty = as imported)
  updated_by   VARCHAR(50)  NULL,
  PRIMARY KEY (item_code, parts_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row = this part has been picked for this request (unticking deletes the row)
CREATE TABLE request_picks (
  request_id   BIGINT UNSIGNED NOT NULL,
  parts_code   VARCHAR(40)  NOT NULL,
  picked_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  picked_by    VARCHAR(50)  NULL,
  PRIMARY KEY (request_id, parts_code),
  CONSTRAINT fk_picks_request FOREIGN KEY (request_id) REFERENCES requests (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Saklar fitur untuk /admin (lihat docs/migrations/2026-12-07-settings.sql)
CREATE TABLE app_settings (
  name        VARCHAR(50)  NOT NULL PRIMARY KEY,
  value       VARCHAR(255) NOT NULL,
  updated_at  DATETIME     NULL,
  updated_by  VARCHAR(50)  NULL
) ENGINE=InnoDB;
INSERT INTO app_settings (name, value) VALUES ('leak_requires_op1', '0');

-- Contoh data dari kartu yang dilampirkan
INSERT INTO assembly_cards (serial_no, item_code, model_short, sebango, plan_date, process_division, seq, sales_order)
VALUES ('G1422G', 'TF150NL-PRFM2', 'TF150NL-PR2', '015D', '2026-07-16', 'WE-200-01', 1, '11914432');
