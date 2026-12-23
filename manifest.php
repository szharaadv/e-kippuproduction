<?php
declare(strict_types=1);

/**
 * GET manifest.php?p=leaktest|op1|fabrikasi|leaktest/py|op1/py|moriawase-pack|packing|subassy|fabrikasi/receive|log|bom
 * Web app manifest for ONE station, so a tablet can "install" that station to its home screen:
 * it then opens full screen (no browser bar) straight on its own page, with an icon in the line colour.
 * Each station has its own manifest id, so several stations can be installed side by side.
 */

// route => [app name, short name, line colour key, theme colour]
const APPS = [
    ''                  => ['All stations',            'E-Moriawase', 'neutral', '#18181B'],   // home: location picker
    'leaktest'          => ['Leak Test',               'Leak Test',  'leak', '#C8102E'],
    'op1'               => ['OP1',                     'OP1',        'op1',  '#1D4ED8'],
    'fabrikasi'         => ['Fabrikasi',               'Fabrikasi',  'fab',  '#6D28D9'],
    'leaktest/py'       => ['Picking Yard (Leak Test)', 'PY Leak',   'leak', '#C8102E'],
    'op1/py'            => ['Picking Yard (OP1)',      'PY OP1',     'op1',  '#1D4ED8'],
    'moriawase-pack'    => ['Moriawase Packing',       'Moriawase',  'mp',   '#0F766E'],
    'packing'           => ['Packing',                 'Packing',    'leak', '#C8102E'],
    'subassy'           => ['Sub Assy',                'Sub Assy',   'op1',  '#1D4ED8'],
    'fabrikasi/receive' => ['Fabrikasi · Receive',     'Fab Receive', 'fab', '#6D28D9'],
    'log'               => ['Activity Log',            'Log',        'neutral', '#18181B'],
    'bom'               => ['Master BOM',              'BOM',        'neutral', '#18181B'],
    'admin'             => ['Admin Settings',          'Admin',      'neutral', '#18181B'],
];

$p = (string)($_GET['p'] ?? '');
if (!isset(APPS[$p])) {
    http_response_code(404);
    exit;
}
[$name, $short, $line, $theme] = APPS[$p];

// App root URL path: "" on emoriawase.yadin.com, "/e-kippuproduction" on local XAMPP.
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');

echo json_encode([
    'id'               => "$base/$p",
    'name'             => "E-Moriawase · $name",
    'short_name'       => $short,
    'start_url'        => "$base/$p",
    'scope'            => "$base/",
    'display'          => 'fullscreen',
    'display_override' => ['fullscreen', 'standalone'],
    'orientation'      => 'any',          // follow the tablet: portrait or landscape
    'background_color' => '#0B0B0D',
    'theme_color'      => $theme,
    'icons'            => [
        ['src' => "$base/assets/icons/$line-192.png", 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => "$base/assets/icons/$line-512.png", 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => "$base/assets/icons/$line-512.png", 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
