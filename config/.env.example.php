<?php
// Copy this file to config/.env.php and fill in the real values.
// config/.env.php must NOT be committed.
return [
    'DB_HOST'    => '127.0.0.1',
    'DB_PORT'    => 3306,
    'DB_NAME'    => 'e_moriawase',
    'DB_USER'    => 'root',
    'DB_PASS'    => '',
    'DB_CHARSET' => 'utf8mb4',
    'APP_TZ'     => 'Asia/Jakarta',

    // Where card data comes from:
    //  'barcode' = read Model + S/N from the barcode only, no master data (Sebango/Plan Date shown as "–")
    //  'master'  = look up the S/N in the production plan, then assembly_cards (adds Sebango, Plan Date, Seq)
    'CARD_SOURCE' => 'barcode',
    // Barcode mode: only the Assembly Card barcode that starts with this prefix is accepted
    // (".TF105N-L G1618K"). The card's other barcodes are rejected. '' = accept any Model + S/N barcode.
    'BARCODE_PREFIX' => '.',

    // PIN for /admin (feature switches, e.g. "Leak Test needs OP1 scan first") and to open the Master BOM (/bom).
    // '' = switches can't be changed and /bom stays locked.
    'ADMIN_PIN' => '',

    // Production plan (only used when CARD_SOURCE = 'master'): Item Code, Sebango, Plan Date, Seq.
    // Leave PLAN_DB_HOST/USER/PASS empty to use the same server and login as above.
    // Set PLAN_ENABLED => false to use only the assembly_cards table (CSV import).
    'PLAN_ENABLED' => true,
    'PLAN_DB_HOST' => '',
    'PLAN_DB_PORT' => 3306,
    'PLAN_DB_NAME' => 'engine_master',
    'PLAN_DB_USER' => '',
    'PLAN_DB_PASS' => '',
    'PLAN_TABLE'   => 'production_plan',

];
