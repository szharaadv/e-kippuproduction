<?php
// Local XAMPP settings. Do not commit.
return [
    'DB_HOST'    => '127.0.0.1',
    'DB_PORT'    => 3306,
    'DB_NAME'    => 'e_moriawase',
    'DB_USER'    => 'root',
    'DB_PASS'    => '',
    'DB_CHARSET' => 'utf8mb4',
    'APP_TZ'     => 'Asia/Jakarta',

    // Where card data comes from: 'barcode' = Model + S/N barcode only (no master),
    // 'master' = production plan / assembly_cards (adds Sebango, Plan Date, Seq)
    'CARD_SOURCE' => 'barcode',
    // Barcode mode: only the Assembly Card barcode starting with this is accepted (".TF105N-L G1618K"); '' = any
    'BARCODE_PREFIX' => '.',

    // PIN for /admin (feature switches). Local test PIN — use your own on the server.
    'ADMIN_PIN' => '070998',

    // Production plan (only used when CARD_SOURCE = 'master')
    'PLAN_ENABLED' => true,
    'PLAN_DB_HOST' => '',
    'PLAN_DB_PORT' => 3306,
    'PLAN_DB_NAME' => 'engine_master',
    'PLAN_DB_USER' => '',
    'PLAN_DB_PASS' => '',
    'PLAN_TABLE'   => 'production_plan',
];