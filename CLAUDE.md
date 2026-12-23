# E-Moriawase — instruksi untuk Claude Code

Project ini adalah sistem **E-Moriawase** (PT Yanmar Diesel Indonesia): scan barcode Assembly Card untuk minta barang ke Picking Yard, lalu konfirmasi terima di Moriawase Packing, Sub Assy dan Packing.

## Baca dulu
1. `docs/SPEC.md` — alur, status, aturan validasi, layar, API. **Ini sumber kebenaran.**
2. `docs/schema.sql` — struktur tabel MySQL.
3. `docs/tv-screens.md` — spesifikasi dua layar TV di area rak (`/tv/rack`, `/tv/center`) berikut keputusan yang sudah diambil.
4. `design/E-Moriawase.prototype.dc.html` — prototype desain (format Design Component). Pakai sebagai acuan **tampilan** (warna, font, spacing, layout, teks UI) dan **logika status** (lihat class `Component` di bagian `<script>`). Jangan dipakai langsung sebagai halaman production: sintaks `{{ }}`, `<sc-if>`, `<sc-for>` adalah template prototype, bukan PHP.

## Stack
- PHP 8 + MySQL (PDO, prepared statements), tanpa framework.
- Frontend: HTML + CSS + vanilla JS (fetch API). Tanpa build step.
- Local: Windows XAMPP (`C:\xampp\htdocs\e-kippuproduction`). Production: Linux LAMPP.
- Font: Inter + JetBrains Mono (Google Fonts).

## Struktur yang diharapkan
```
config/db.php           koneksi PDO (baca dari config/.env.php, jangan commit kredensial)
api/                    endpoint JSON (lihat SPEC §6)
pages/                  home.php (/ = pilih lokasi), leaktest.php, op1.php, fabrikasi.php (shared _scan.php), picking-yard.php (?station=leak|op1),
                        pick-list.php (picking list BOM: /leaktest/py/pick, /moriawase-pack/parts),
                        moriawase.php, sub-assy.php, packing.php, fabrikasi-receive.php (shared _receive.php), log.php, admin.php,
                        bom.php (/bom: Master BOM, isi Locator Moriawase / qty yang kosong),
                        tv-rack.php (/tv/rack, TV 43"), tv-center.php (/tv/center, TV 32") — layar TV read-only, shell hitam sendiri
assets/css/app.css      design tokens + komponen (SPEC §7)
assets/css/tv.css       khusus layar TV: hitam, Noto Sans, tanpa rounded/shadow (docs/tv-screens.md)
assets/js/              satu file per layar + common.js (fetch, polling, toast); tv.js = helper bersama dua layar TV
.htaccess               rewrite / (home); /leaktest → /leaktest/py → /moriawase-pack → /packing; /op1 → /op1/py → /subassy;
                        /fabrikasi → /moriawase-pack → /fabrikasi/receive; /log; /bom; /admin; /tv/rack; /tv/center
                        (old /scan, /picking-yard, /moriawase, /sub-assy redirect)
manifest.php, sw.js     install station sebagai app layar penuh di tablet (manifest per station, SW tanpa cache)
assets/icons/           ikon app per warna line (dibuat: php tools/make-icons.php)
docs/, design/          spesifikasi (jangan dihapus)
```

## Aturan kerja
- Kerjakan bertahap per fase di SPEC §9 dan minta review user setelah tiap fase.
- Semua aturan "terkunci" (SPEC §4) WAJIB dicek di server (API), bukan hanya di UI.
- Bahasa UI: Inggris; istilah dari Assembly Card (Item Code, Sebango, Plan Date, S/N) tetap.
- Tampilkan kode lengkap siap copy-paste saat menjelaskan perubahan.
