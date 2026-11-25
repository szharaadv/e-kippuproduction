<?php
declare(strict_types=1);

/**
 * Generates the home-screen app icons (PNG) for each production line colour, without the GD extension.
 * Design: line colour background (full bleed, so it also works as a "maskable" icon) with the white
 * E-Moriawase mark (rounded square) in the middle.
 * CLI only:  php tools/make-icons.php   → assets/icons/{line}-{size}.png
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const LINES = [
    'leak'    => [0xC8, 0x10, 0x2E],
    'op1'     => [0x1D, 0x4E, 0xD8],
    'fab'     => [0x6D, 0x28, 0xD9],
    'mp'      => [0x0F, 0x76, 0x6E],
    'neutral' => [0x18, 0x18, 0x1B],
];
const SIZES = [180, 192, 512];

/** Coverage (0..1) of pixel (x, y) by a rounded square centred in the canvas — 4×4 supersampling for smooth edges. */
function mark_coverage(int $x, int $y, int $size): float
{
    $half = $size * 0.19;          // mark = 38% of the icon (inside the maskable safe zone)
    $r = $size * 0.07;             // corner radius
    $c = $size / 2;
    $hit = 0;
    for ($sy = 0; $sy < 4; $sy++) {
        for ($sx = 0; $sx < 4; $sx++) {
            $px = abs($x + ($sx + 0.5) / 4 - $c);
            $py = abs($y + ($sy + 0.5) / 4 - $c);
            if ($px > $half || $py > $half) {
                continue;
            }
            $dx = $px - ($half - $r);
            $dy = $py - ($half - $r);
            if ($dx > 0 && $dy > 0 && $dx * $dx + $dy * $dy > $r * $r) {
                continue;
            }
            $hit++;
        }
    }
    return $hit / 16;
}

function png(int $size, array $rgb): string
{
    $raw = '';
    for ($y = 0; $y < $size; $y++) {
        $raw .= "\0";   // filter: none
        for ($x = 0; $x < $size; $x++) {
            $a = mark_coverage($x, $y, $size);
            foreach ($rgb as $ch) {
                $raw .= chr((int)round($ch + (255 - $ch) * $a));   // blend line colour → white
            }
        }
    }
    $chunk = fn(string $type, string $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $size, $size, 8, 2, 0, 0, 0))   // 8-bit RGB
        . $chunk('IDAT', gzcompress($raw, 9))
        . $chunk('IEND', '');
}

$dir = __DIR__ . '/../assets/icons';
if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}
foreach (LINES as $line => $rgb) {
    foreach (SIZES as $size) {
        file_put_contents("$dir/$line-$size.png", png($size, $rgb));
        echo "assets/icons/$line-$size.png\n";
    }
}
