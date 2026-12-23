# E-Moriawase — Spesifikasi

## 1. Tujuan
Operator scan barcode Assembly Card untuk minta part ke **Picking Yard**. Tiap perpindahan barang dikonfirmasi di station tujuan, sehingga posisi setiap engine (model + S/N) selalu terlacak.

## 2. Alur

```
Leak Test ──scan──► Picking Yard ──Send──► Moriawase Packing ──Receive──► (di Moriawase) ──Send to Packing──► Packing (scan = terima + pakai)
          └─────────── request juga masuk ke Moriawase Packing ───┘

OP1 ──scan──► Picking Yard ──Send──► Sub Assy (konfirmasi)

Fabrikasi ──scan──► Moriawase Packing ──Mark as Prepared──► ──Send to Fabrikasi──► Fabrikasi (scan lagi = terima)
```

- **Leak Test**: satu scan membuat request yang muncul di **Picking Yard** dan **Moriawase Packing** sekaligus.
- **OP1**: request hanya ke **Picking Yard**; tujuan part = **Sub Assy**.
- Picking Yard (Desember 2026): request **Leak Test** harus lewat **picking list** — semua part BOM dicentang dulu, baru **Confirm Send**. Request OP1 tetap langsung **Send** (belum ada BOM).
- Moriawase Packing (Oktober 2026): untuk setiap request Leak Test ada **dua tugas paralel** — **Mark as Prepared** (menyiapkan part milik Moriawase sendiri) dan **Receive** (part dari Picking Yard sudah sampai) — urutannya bebas. Setelah keduanya selesai baru bisa **Send to Packing**. Packing baru bisa konfirmasi setelah Moriawase mengirim.
- Sub Assy & Packing: **Confirm Received**. Di Packing, scan = barang diterima sekaligus dipakai (tidak ada tahap "pakai" terpisah).
- **Fabrikasi** (November 2026, station `fab`): scan langsung ke **Moriawase Packing** — tidak lewat Picking Yard. Tidak ada barang yang datang ke Moriawase, jadi tidak ada Receive: Moriawase **Mark as Prepared** (menyiapkan part), lalu **Send to Fabrikasi**; Fabrikasi konfirmasi terima dengan scan ulang di `/fabrikasi` (atau `/fabrikasi/receive`). Request Fabrikasi tampil di layar Moriawase bersama Leak Test (label sumber "Fabrikasi") dan ikut multiple select.

**Status serah-terima yang ditampilkan** (dihitung server, field `py_stage` / `mp_stage` / `dest_stage` di API):

| Serah-terima | Waiting | Delivery | Delivered |
|---|---|---|---|
| Picking Yard → Moriawase (Leak Test) | belum dikirim PY | PY sudah Send | Moriawase sudah Receive |
| Picking Yard → Sub Assy (OP1) | belum dikirim PY | PY sudah Send | Sub Assy sudah Confirm |
| Moriawase → Packing (Leak Test) | (In progress / Ready to send) | Moriawase sudah Send to Packing | Packing sudah scan/Confirm |
| Moriawase → Fabrikasi (Fabrikasi) | (In progress: belum Prepared / sudah Prepared) | Moriawase sudah Send to Fabrikasi | Fabrikasi sudah scan/Confirm |

## 3. Barcode Assembly Card
Contoh kartu: Process Division `WE-200-01`, Plan Date `16-Jul-2026`, Seq `1`, Sales Order `11914432`, Item Code `TF150NL-PRFM2`, Sebango `015D`, S/N `G1422G`.

Barcode di kartu:
| Barcode | Isi contoh |
|---|---|
| Process division (panjang) | belum diketahui isinya — **perlu dicek** |
| Sales Order | `11914432` |
| Serial | `G1422G` |
| Model + Serial | `TF150NL-PR2 G1422G` |

Hasil scan nyata (Oktober 2026): `.TF85MR G1643J`, `TF85 G1643J`, `.TF105N-L G1619K` — hanya Model + S/N, kadang dengan simbol prefix dari scanner. Tidak ada Sebango/Plan Date di barcode.

**Sumber data kartu** diatur di `config/.env.php` → `CARD_SOURCE`:

**`barcode` (default, keputusan user Oktober 2026 — tanpa master):** kartu dibuat dari barcode Model + S/N saja. **Hanya barcode yang diawali `.` yang diterima** (contoh `.TF105N-L G1618K`; diatur di `BARCODE_PREFIX`, kosong = semua). Barcode lain di kartu (`TF85 G1643J`, S/N saja, Sales Order) ditolak: "Wrong barcode. Scan the Model + S/N barcode that starts with ".". Aturan ini berlaku di semua scan (Leak Test, OP1, Sub Assy, Packing). Simbol di awal/akhir tiap bagian lalu dibuang. Harus tepat 2 bagian: Model (huruf di depan, contoh `TF105N-L`) + S/N (4–20 huruf/angka, minimal satu angka). Barcode S/N saja atau Sales Order ditolak: "Scan the Model + S/N barcode". Item Code = model dari barcode; **Sebango, Plan Date, Seq, Process Division, Sales Order kosong** dan disembunyikan di layar (Picking Yard menyiapkan part berdasarkan model + S/N).

**`master` (opsional):** buang simbol, ambil token yang cocok dengan S/N (atau Sales Order utuh), lalu cari data lengkap:
1. **`engine_master.production_plan`** (sumber utama; kolom `serial_number`, `item_code`, `sebango`, `plan_date`, `seq`). Jika S/N ada di beberapa plan date, pakai yang terbaru. Koneksi diatur di `config/.env.php` (`PLAN_*`).
2. **`assembly_cards`** (cadangan, import CSV manual; satu-satunya sumber Sales Order, Process Division, model singkat).

**Model kompatibel** (dipakai di kedua mode): satu kartu bisa punya model panjang/pendek di barcode (`TF85` / `TF85MR`, `TF150NL-PR2` / `TF150NL-PRFM2`). Dua model dianggap cocok jika bagian sebelum `-` yang satu diawali yang lain (min. 3 karakter). Model yang tidak cocok ditolak. Mode master: jika database plan tidak bisa dibaca, scan ditolak dengan pesan "Cannot read the production plan database".

**Masih perlu dicek**: isi barcode Process Division (panjang).

## 4. Status & aturan

Satu baris `requests` per (station asal, S/N).

| Field | Nilai | Diubah oleh |
|---|---|---|
| `py_status` | `menunggu` → `dikirim` | Picking Yard (Send) |
| `mp_status` (Leak Test saja) | `menunggu` → `diterima` → `dikirim` | Moriawase (Receive Part → Send to Packing) |
| `mp_prep_status` (Leak Test saja) | `belum` → `siap` | Moriawase (Mark as Prepared, paralel dengan Receive) |
| `dest_status` | `belum` → `diterima` | Sub Assy (OP1) / Packing (Leak Test) |

**Lokasi barang** (dipakai untuk mengunci konfirmasi):
```
if station == 'fab':                               "Moriawase Packing" sampai mp_status = 'dikirim', lalu ""
elif py_status != 'dikirim'                         → "Picking Yard"
elif station == 'leak' and mp_status != 'dikirim'   → "Moriawase Packing"
else                                                → "" (sudah dikirim ke tujuan)
```

**Aturan validasi (wajib di API):**
1. Scan di Leak Test/OP1/Fabrikasi: tolak jika barcode tidak dikenali, atau S/N yang sama sudah pernah di-request dari station yang sama. **Fabrikasi hanya menerima model yang diawali `YTG`** (konstanta `STATION_MODEL_PREFIX` di `api/_lib.php`); model lain ditolak "Fabrikasi only accepts YTG models". Leak Test/OP1 tidak dibatasi model. **Urutan OP1 → Leak Test (saklar admin, default OFF):** kalau saklar `leak_requires_op1` di `/admin` ON, Leak Test hanya menerima S/N yang sudah pernah di-scan (request) di OP1 (konstanta `STATION_REQUIRES` di `api/_lib.php`); kalau belum, ditolak "has not been scanned at OP1 yet — scan it at OP1 first, then at Leak Test". Selama ON, halaman Leak Test menampilkan chip biru "Only S/Ns already scanned at OP1". Kalau OFF, Leak Test dan OP1 berjalan terpisah seperti biasa. OP1 dan Fabrikasi tidak pernah dikunci urutan.
2. Picking Yard Send: hanya jika `py_status = menunggu` (dan request dari station halaman Picking Yard itu, jika `station` dikirim).
2a. Picking list (hanya `leak`): Send ditolak jika model tidak punya BOM ("BOM not found for model …"), ada part BOM dengan qty kosong ("BOM of … has no qty for … — fill it in at Master BOM"), atau masih ada part yang belum dicentang ("N of M parts not picked yet"). Centang/batal centang hanya selama `py_status = menunggu`, dan part harus ada di BOM model itu. Model harus **sama persis** dengan kolom Model di BOM (`TF70-IV` ≠ `TF70L-IV`). Centang disimpan di `request_picks` (siapa, kapan); hanya penolakan yang masuk `request_logs`.
3. Moriawase Receive (part dari Picking Yard): hanya jika `station = leak`, `py_status = dikirim`, `mp_status = menunggu`. Request `fab` ditolak ("no parts to receive; mark it as prepared instead"). Picking Yard menolak request `fab`.
3a. Moriawase Mark as Prepared: hanya jika station `leak` atau `fab`, belum dikirim, dan `mp_prep_status = belum` (Leak Test: boleh sebelum/sesudah Receive).
3b. Moriawase Send: belum dikirim dan `mp_prep_status = siap`; untuk `leak` juga `mp_status = diterima`. Tujuan: `leak` → Packing, `fab` → Fabrikasi (Leak Test belum receive → tolak "receive it first"; belum prepare → tolak "prepare them first"; sudah dikirim → tolak "already sent to {tujuan} ({jam})").
4. Konfirmasi Sub Assy / Packing / Fabrikasi (scan Assembly Card atau tombol):
   - cari request dengan **S/N** yang sama dan station asal yang sesuai (Sub Assy ← `op1`, Packing ← `leak`, Fabrikasi ← `fab`);
   - tidak ada → tolak "belum ada request dari {station}";
   - model di barcode tidak **kompatibel** dengan Item Code request (lihat §3) → tolak "tidak cocok dengan request";
   - lokasi ≠ "" → tolak **"Model X S/N Y masih di {lokasi} — belum bisa dikonfirmasi di {tujuan}"**;
   - `dest_status = diterima` → tolak "sudah dikonfirmasi ({jam})".
5. Setiap aksi dicatat di `request_logs` (siapa, kapan, aksi, hasil, pesan tolak).

## 5. Layar (satu URL per device, tanpa menu ke station lain)

**Halaman depan `/` (November 2026) — "Choose location":** satu kartu per lokasi, masing-masing **sekali**, urutan: Leak Test · Picking Yard · Moriawase Packing · Packing · OP1 · Sub Assy · Fabrikasi (desktop 4 kolom, tablet portrait 2, HP 1). Kartu berwarna sesuai line (Picking Yard oranye karena melayani dua line). **Picking Yard** punya dua tombol: *Leak Test requests* (`/leaktest/py`) dan *OP1 requests* (`/op1/py`). Tiap kartu/tombol menampilkan angka live dari `api/overview.php` (mis. "2 waiting", "3 to do", "1 incoming"; pill berwarna jika ada yang perlu dikerjakan). Lokasi yang terakhir dibuka di perangkat itu ditandai "Last used here". Tombol Activity Log di kanan atas. Logo **E-Moriawase** di header setiap station kembali ke halaman ini.

Urutan URL per line (Oktober 2026):
```
Leak Test: /leaktest  → /leaktest/py → /moriawase-pack → /packing
OP1:       /op1       → /op1/py      → /subassy
Fabrikasi: /fabrikasi → /moriawase-pack → /fabrikasi (scan lagi = terima; /fabrikasi/receive opsional)
```
URL lama dialihkan otomatis (302): `/scan` → `/leaktest` (atau `/op1` jika `?station=op1`), `/picking-yard` → `/leaktest/py`, `/moriawase` → `/moriawase-pack`, `/sub-assy` → `/subassy`.

| URL | Device | Isi |
|---|---|---|
| `/leaktest` | tablet Leak Test | atas: input scan (kiri) + kartu "Last request" (kanan: Item Code, Sebango jika ada, S/N, jam). **Scan langsung mengirim request** (Enter dari scanner) — tanpa tombol Send/konfirmasi; sukses → popup hijau "Successful" di tengah layar yang memudar, ditolak → pesan merah + bunyi error. Bawah: "Today's requests" lebar penuh, **hanya dari Leak Test**, status per tahap (titik warna + teks) |
| `/op1` | tablet OP1 | sama seperti `/leaktest`, station tetap OP1, request ke Picking Yard (tujuan Sub Assy). Tidak ada pilihan station: tiap tablet buka URL-nya sendiri |
| `/leaktest/py` | Picking Yard (request Leak Test) | **hanya request Leak Test**, tanpa filter asal. Tab **Waiting / Delivery / Delivered** (dengan angka); grid kartu (asal → tujuan, status, Item Code, Sebango jika ada, S/N, Plan jika ada, jam request), tombol **Send to Moriawase Packing**. Delivery = sudah dikirim, belum diterima Moriawase; Delivered = sudah diterima. Waiting/Delivery: paling lama di atas; Delivered: paling baru di atas. Server menolak kirim request dari station lain |
| `/leaktest/py/pick?id=` | Picking Yard (picking list) | dibuka dari tombol **Send to Moriawase Packing** — membuka halaman ini = menyatakan engine ini yang sedang dikerjakan, jadi TV ikut pindah ke sini dan **Preparing Time mulai jalan dari 0 detik**. Atas: Item Code, S/N, tujuan, **Preparing Time** (hitung mundur `m:ss`, sama persis dengan TV 43", sebagai **pil berwarna penuh** supaya terbaca sambil berjalan: hijau → kuning saat sisa < `prep_warn_min` → merah berkedip pelan setelah lewat 0:00; tidak tampil kalau daftar sudah dikirim atau engine ini bukan yang sedang disiapkan), progress "5 / 19 picked". **Peta rak**, satu rak per layar, mengikuti **Locator Moriawase** `P04-R28/U3/T1/B`: R = nomor rak, U = urutan kotak dalam baris rak (kolom), T = tingkat (baris; 4 paling atas, 1 paling bawah), huruf = posisi tempat. Beberapa part di kotak yang sama ditumpuk dalam satu sel. Arah mengikuti posisi orang di lorong: rak 11, 15, 27 di sisi kiri dan 29 (rak tunggal, dianggap kiri) digambar U1 → U5, rak 28 di sisi kanan digambar U5 → U1; judul rak menampilkan "← Left side" / "Right side →". Nomor kotak (U) ada di atas peta. Header, info engine, judul rak, baris U dan tombol bawah tetap di tempat, hanya peta rak yang di-scroll (HP / layar pendek: strip alur disembunyikan). Sisi dan jumlah kotak per rak diatur di `RACKS` dan arah tingkat di `TOP_LEVEL_FIRST` (`assets/js/pick-list.js`). Ketuk part untuk centang. **Tidak ada panah pindah rak** (Desember 2026): rak harus dikosongkan dulu sebelum rak berikutnya terbuka, dan satu-satunya jalan maju adalah tombol bawah — yang berubah menjadi "Rack 28 done — go to Rack 29" begitu rak itu selesai. Melompat ke rak lain adalah cara part tertinggal di rak yang sudah dilewati. (Di `/moriawase-pack/parts` panahnya tetap ada: layar itu hanya melihat, tidak ada yang harus diselesaikan.) Part tanpa Locator Moriawase ada di layar terakhir "No rack" (daftar biasa). **Confirm Send** aktif setelah semua dicentang; **Back** kembali tanpa mengirim, centang tetap tersimpan |
| `/moriawase-pack/parts?id=` | Moriawase Packing | daftar part yang sama, hanya lihat; dibuka dari link **View parts list** di kartu Leak Test |
| `/op1/py` | Picking Yard (request OP1) | sama seperti `/leaktest/py`, hanya request OP1, tombol **Send to Sub Assy** |
| `/fabrikasi` | tablet Fabrikasi | **satu kolom scan untuk minta dan terima** (`api/fab_scan.php`): scan pertama sebuah S/N = request ke Moriawase Packing (popup "Successful"); scan berikutnya setelah Moriawase **Send to Fabrikasi** = konfirmasi terima (popup "Received"); scan sebelum Moriawase kirim → ditolak "still at Moriawase Packing". Di "Today's requests", kiriman yang sedang datang (Delivery) tampil paling atas, kuning, dengan tombol **Confirm Received**. Kartu kanan: "Last request" / "Last received" |
| `/fabrikasi/receive` | Fabrikasi (terima, opsional) | sama seperti Packing: tab Delivery / Delivered, scan konfirmasi. Tidak wajib dipakai — `/fabrikasi` sudah bisa konfirmasi terima |
| `/moriawase-pack` | Moriawase Packing | request **Leak Test dan Fabrikasi**. Pembeda sumber: garis kiri tebal di tiap kartu (merah = Leak Test, ungu = Fabrikasi, di semua tab/status) + label solid "LEAK TEST → PACKING" / "FABRIKASI → FABRIKASI"; filter **All / Leak Test / Fabrikasi** dengan jumlah per tab (diingat per perangkat). Kartu Fabrikasi: satu kotak tugas **Moriawase parts** (Not prepared + tombol **Mark as Prepared** → ✓ Prepared), lalu tombol **Send to Fabrikasi**. Tab **In progress / Sent** (default In progress; di bawah angka In progress: "N to receive · N to prepare · N from Fabrikasi · N ready to send"). Untuk kartu Leak Test: Tiap kartu punya 2 kotak tugas: kiri **Picking Yard parts** (Waiting for Picking Yard → Delivery + tombol **Receive** (kuning) → ✓ Received (hijau)), kanan **Moriawase parts** (Not prepared → tombol **Mark as Prepared** → ✓ Prepared). Begitu keduanya selesai, tombol **Send to Packing** langsung muncul di kartu itu (tanpa tab terpisah) dan kartu naik ke paling atas. **Select multiple** (tombol di samping tab, muncul jika ada kartu siap kirim): kartu siap kirim mendapat kotak centang (ketuk kartu untuk pilih/batal), kartu lain diredupkan, tombol Send per kartu disembunyikan; bar bawah menampilkan "N selected · max 8", **Select all ready** (maks. 8) dan satu tombol **Send N to …** (tujuan campuran: "Send N (Packing / Fabrikasi)"). Pilihan ke-9 ditolak. Esc / Cancel selection keluar dari mode pilih. Tab Sent: "Delivery to Packing/Fabrikasi" (kuning) / "Delivered to …" (hijau). Bunyi notifikasi saat ada request Leak Test baru untuk disiapkan, part datang dari Picking Yard, atau request Fabrikasi baru |
| `/subassy` | Sub Assy | input scan konfirmasi + pesan tolak (ikon gembok), tab **Delivery / Delivered** (request yang belum dikirim dari hulu tidak ditampilkan di layar tujuan), daftar kiriman dari Picking Yard; kartu Delivery punya tombol **Confirm Received**. Scan kartu yang belum dikirim tetap ditolak dengan pesan gembok |
| `/packing` | Packing | sama seperti Sub Assy, sumber = request Leak Test, kiriman dari Moriawase Packing (muncul setelah **Send to Packing**). Scan = diterima sekaligus dipakai |
| `/admin` | admin (PC) | (saklar yang sama juga ada di header halaman depan `/`: "OP1 → Leak Test", terkunci sampai PIN diisi) saklar fitur (tabel `app_settings`): saat ini "Leak Test needs OP1 scan first". PIN dikosongkan lagi setelah setiap klik, jadi setiap perubahan harus memasukkan PIN lagi. Mengubah saklar butuh **admin PIN** (sama dengan PIN `/bom`; belum diset = tidak bisa diubah); setiap perubahan dan PIN salah tercatat di `/log` (lokasi Admin) dan tampil di semua tablet dalam ±1 detik |
| `/log` | supervisor (PC) | log aktivitas read-only dari `request_logs`: filter tanggal, lokasi, hasil (OK/Rejected), cari S/N/barcode/pesan; filter tersimpan di URL |
| `/bom` | admin (PC) | **Master BOM**: isi yang kosong dari import Excel, kapan saja. **By part** = satu baris per parts code, isi **Locator Moriawase** (berlaku untuk semua model yang memakai part itu — locator adalah tempat fisik part). **By model** = part satu model: isi **qty** (per model), ubah locator, tambah / hapus part. Filter *Empty only* / *All* + cari; filter tersimpan di URL. Format locator divalidasi (`P04-R28/U3/T1/B`). Halaman **terkunci**: saat masuk muncul layar PIN, baru terbuka setelah **admin PIN** benar. **Admin PIN diset sekali dari layar ini**: selama belum ada PIN, layar masuk menjadi "Set the admin PIN" (4–8 digit, diketik dua kali); setelah diset, pilihan itu hilang dan server menolak set ulang. PIN disimpan sebagai hash di `app_settings` (`admin_pin_hash`) dan dipakai juga untuk saklar admin. Ganti PIN hanya lewat database: `DELETE FROM app_settings WHERE name = 'admin_pin_hash';` lalu buka `/bom` dan set lagi. PIN diingat selama tab browser terbuka, dikirim sebagai header `X-Admin-Pin` di setiap panggilan dan dicek server ; PIN salah = 403 (diperlambat 0,8 detik) dan halaman terkunci lagi. Link dari Home di samping Activity Log |
| `/tv/rack` | TV 43" di area rak | **read-only, tanpa interaksi** (desain penuh: `docs/tv-screens.md`). **Engine yang dipilih picker** — yaitu request yang picking list-nya dibuka di `/leaktest/py/pick`, bukan tebakan dari antrian — berikut part yang **belum** dicentang di RAK 27/28/29, kolom Lokasi `U#T#` dari `bom_parts.locator_mp`. Header: model + S/N, judul, tanggal & jam Bahasa Indonesia (jam perangkat), dan **Preparing Time** — hitung mundur **sejak picker membuka picking list** engine itu (bukan sejak request dibuat: menunggu di antrian bukan menyiapkan), hijau → kuning saat sisa < `prep_warn_min` → merah setelah lewat 0:00, lalu jalan terus negatif. Angka yang sama tampil di tablet picker. Rak dengan lebih dari 5 part bergulir sendiri (3 detik/baris). Belum ada yang dipilih: "BELUM DIKERJAKAN" + jumlah engine yang menunggu, atau "BELUM ADA REQUEST" kalau antrian kosong. Digambar 1920×1080 lalu **mengikuti bentuk jendela** (lihat `docs/tv-screens.md` 5.1c): di jendela tinggi/persegi ketiga rak menumpuk ke bawah dan judul pindah ke barisnya sendiri; berapa baris part yang tampil diukur dari tinggi kotaknya. `?demo=1` = data dummy, `?demo=empty` = kondisi diam; keduanya ditandai "DATA DUMMY" |
| `/tv/center` | TV 32" di tengah area | **read-only**, dua kondisi (desain: `docs/tv-screens-32-revisi.md`, revisi 23 Des 2026). **Ada permintaan** (picker sudah memilih engine di `/leaktest/py`)**:** satu bar model + S/N di atas ketiga kotak rak (hanya satu engine disiapkan dalam satu waktu); tiap kotak rak menampilkan **sisa yang harus di-pick** sebagai angka besar (`4 pcs`, hijau begitu jadi `0`, `–` kalau rak itu tidak dipakai engine ini) dengan `dari 16 pcs` di bawahnya, lalu footer `Diambil 2/5 part` + label status. **Seluruh kotak ikut warna status**: **OK** semua dicentang (bingkai hijau `#3DDC84`, badan `#0F2A18`, judul hijau) / **PROSES** sebagian (bingkai + judul kuning, badan `#2A2108`) / **BELUM** belum ada (hitam, judul biru — sengaja bukan merah). Di bawah ketiga rak, selebar area kiri: dua card bersebelahan dengan lebar sama dan enam kolom yang sama — No · Model · S/N · **Dikirim** (`py_sent_at`) · **Moriawase** (`mp_received_at`) · **Packing** (`dest_confirmed_at`) — urut jam kirim (yang pertama dikirim = No 1, sama seperti Antrian): **Sudah Dikirim** (header biru) untuk kiriman yang jam Moriawase atau Packing-nya masih kosong (tampil `–`) — **lintas hari**, baris bertahan sampai dua-duanya terima, kiriman dari hari sebelumnya diberi tanggal di sebelah jam Dikirim, dan jam Moriawase / Packing yang jatuh di hari berbeda dari jam kirim ikut diberi tanggal (kalau sehari, jamnya saja) — dan **Selesai** (header hijau) untuk yang selesai **hari ini** (`DATE(dest_confirmed_at) = CURDATE()`). **Diam** (belum ada engine yang dipilih): bar engine + kotak rak diganti satu panel — "BELUM DIKERJAKAN" + jumlah engine yang menunggu kalau antrian terisi, atau "TIDAK ADA PERMINTAAN" kalau memang tidak ada request; panel Sudah Dikirim tetap di tempatnya. Kolom kanan seluruhnya **Antrian Outstanding** (kepala kuning, abu-abu kalau 0), 10 baris, tanpa saringan tanggal — request dari hari sebelumnya tetap tampil dan diberi tanggal di bawah jamnya. List yang lebih panjang bergulir sendiri. Tidak ada lagi footer "Total di semua rak". Digambar 1366×768 lalu **mengikuti bentuk jendela** (lihat `docs/tv-screens.md` 5.1c): di jendela tinggi/persegi Antrian pindah ke bawah, dan berapa baris yang tampil diukur dari tinggi panel, bukan angka tetap |

Header semua layar: logo kecil (kotak aksen) + "E-Moriawase", kanan: tombol **terang/gelap** (ikon menunjukkan tema yang sedang aktif; pilihan disimpan per tablet, bawaannya ikut setelan tablet), status koneksi (Live / Offline — retrying) + jam server realtime "Thu, 29-Oct-2026 · 11:02" (jam:menit, tanpa detik) (mengikuti waktu server, bukan jam tablet). Shift · Nama operator dihapus dari header (permintaan user, Oktober 2026). Lalu judul besar nama station + breadcrumb alur kecil. Pesan sukses = banner putih dengan titik hijau.

**Dua layar TV di area rak (Desember 2026)** — satu engine dikerjakan di RAK 27–29 sekaligus, jadi kedua TV selalu menampilkan engine yang sama: request Leak Test yang `py_status = menunggu` dengan centang terbaru (kalau belum ada centang sama sekali, yang paling lama menunggu). **Tidak ada tabel baru**: rak dan kode `U#T#` dibaca dari `bom_parts.locator_mp` (`P04-R28/U3/T1/B`) lewat `parse_locator()`, kemajuan dari `request_picks`. Part di rak lain (R8/R10/R11/R15) dan part tanpa Locator Moriawase **sengaja tidak ditampilkan** di TV — picker tetap melihat semuanya di `/leaktest/py/pick`. Kedua halaman punya shell hitam sendiri (Noto Sans, tanpa rounded/shadow, `assets/css/tv.css`) dan **tidak** memakai `page_start()`; keduanya tetap memuat `common.js` sehingga ikut reload sendiri saat aplikasi di-update. Datanya diambil langsung dari `api/tv.php` tiap 2 detik, **bukan** lewat `api/changes.php`: centang part tidak menulis `request_logs` (aturan 2a) sehingga token perubahan tidak bergerak.

**Pindah tab otomatis saat ada pekerjaan baru:** Moriawase Packing → *In progress* (request Leak Test baru, part datang dari Picking Yard, request Fabrikasi baru); Picking Yard → *Waiting* (request baru); Packing / Sub Assy / Fabrikasi Receive → *Delivery* (part baru dikirim ke sini, disertai bunyi notifikasi). Berlaku walaupun operator sedang membuka tab Sent/Delivered. **Search** di tab Sent Moriawase: cari S/N, model (Item Code) atau Sebango, langsung tersaring saat mengetik (data hari ini + yang masih berjalan; riwayat lama lewat Activity Log).

Update data (November 2026): setiap layar memanggil `api/changes.php` **tiap 1 detik** — respons kecil berisi token perubahan (id log terbaru + tanggal). Daftar lengkap (`api/list.php` / `api/logs.php`) hanya dimuat ulang saat token berubah, saat tab kembali terlihat, setelah aksi sendiri, dan minimal tiap 30 detik sebagai cadangan. Perubahan dari station lain tampil dalam ±1 detik (diukur 0,4–1,2 detik).

**Auto-reload setelah update aplikasi:** setiap respons API mengirim header `X-App-Version` (waktu modifikasi terbaru file pages/api/js/css). Jika berbeda dari versi saat halaman dibuka, halaman reload sendiri — tapi tidak selama kolom scan berisi teks atau ada aksi yang sedang berjalan. Jadi tablet yang dibiarkan terbuka seharian otomatis memakai tampilan terbaru tanpa perlu F5.

**Scanner Bluetooth (Leak Test, OP1, Fabrikasi, Packing, Sub Assy, Fabrikasi receive):** scanner dipakai dalam mode keyboard (HID) dengan suffix Enter; di-pair lewat Settings → Bluetooth di tablet (aplikasi web tidak bisa mencari/pair perangkat — Web Bluetooth memblokir perangkat keyboard). Browser tidak bisa membaca status koneksi Bluetooth, jadi di atas kolom scan ada chip (`App.scannerStatus` di `common.js`, HTML `scanner_chip()` di `_layout.php`) berdasarkan **kecepatan karakter masuk**: belum ada scan hari ini → abu-abu dengan titik berkedip "Waiting for scanner… scan any card"; rata-rata < 35 ms per karakter → hijau "Scanner connected · last scan HH:MM"; hijau tapi tidak ada scan ≥ 10 menit → oranye "No scan for N min (last HH:MM) — check the scanner"; lebih lambat / paste → oranye "Typed by hand · HH:MM — check the scanner is connected". Status disimpan per perangkat per halaman (localStorage `emw.scanner.<route>.*`) dan direset tiap hari. Hijau berarti scanner terakhir terbukti jalan, bukan jaminan masih tersambung.

**Tablet (November 2026):** layout responsif portrait/landscape (diuji 600, 768, 800 px lebar; rotasi tanpa reload). Tiap station bisa **dipasang ke home screen sebagai aplikasi layar penuh** (tanpa address bar):
- `manifest.php?p={route}` — manifest per station (nama, `start_url` = halaman station itu, ikon warna line, `display: fullscreen`, `orientation: any`); `id` berbeda per station sehingga beberapa station bisa dipasang di satu tablet.
- `sw.js` — service worker **tanpa cache** (data selalu live); hanya menampilkan halaman "No connection — retrying" bila server tidak terjangkau.
- Ikon: `assets/icons/{line}-{180|192|512}.png`, dibuat ulang dengan `php tools/make-icons.php`.
- Tombol **Install app** di header muncul otomatis jika browser mendukung (Chrome/Edge Android). iPad/iPhone: Safari → Share → *Add to Home Screen*.
- Selama layar terbuka, layar tidak meredup/terkunci (Screen Wake Lock).
- **Syarat:** instalasi, service worker dan wake lock hanya jalan di **HTTPS** (atau `localhost`). Di production `emoriawase.yadin.com` perlu sertifikat HTTPS; tanpa HTTPS, Chrome hanya membuat shortcut yang membuka tab browser biasa.

## 6. API (JSON)
| Method | Endpoint | Body / query | Keterangan |
|---|---|---|---|
| GET | `api/lookup.php` | `barcode` | baca barcode → data kartu |
| POST | `api/request_create.php` | `station`, `barcode` | aturan 1 |
| POST | `api/py_send.php` | `id`, `station` (opsional: halaman Picking Yard asal) | aturan 2 dan 2a; jika `station` diisi, request harus dari station itu |
| GET | `api/pick_list.php` | `id`, `from` | request + part BOM dengan status centang (`parts` kosong = tidak ada BOM) + `timer` (sisa Preparing Time, `null` kalau engine ini bukan yang sedang disiapkan). `from=py` (Picking Yard) **mencatat engine ini sebagai yang sedang dikerjakan** di `app_settings.tv_engine_id` dan jam mulainya di `tv_engine_at`, sumber layar TV dan hitung mundur; ditulis **hanya saat enginenya berganti**, supaya tablet yang memuat ulang daftar tidak mengulang hitungan dari awal. `from=mp` (Moriawase Packing) hanya melihat dan tidak mengubahnya. Hanya request `py_status = 'menunggu'` yang bisa jadi pilihan |
| POST | `api/pick.php` | `id`, `parts_code`, `picked` (`1`/`0`) | aturan 2a: centang / batal centang satu part |
| POST | `api/mp_receive.php` | `id` | aturan 3 |
| POST | `api/mp_prepare.php` | `id` | aturan 3a (part Moriawase disiapkan) |
| POST | `api/mp_send.php` | `id`, atau `ids` (array, maks. 8) | aturan 3b (Moriawase → Packing). `ids`: semua-atau-tidak-sama-sekali — jika satu gagal, tidak ada yang dikirim dan pesan menyebut S/N yang gagal; lebih dari 8 → 422 "You can send at most 8 at once." |
| POST | `api/confirm.php` | `dest` (`sub-assy`/`packing`/`fabrikasi`), `barcode` atau `id` | aturan 4 |
| POST | `api/fab_scan.php` | `barcode` (atau `id` dari tombol Confirm Received) | Fabrikasi: S/N belum pernah di-request → aturan 1 (buat request); sudah ada → aturan 4 (konfirmasi terima). `data.action` = `request` / `received` |
| GET | `api/list.php` | `view` (`scan`/`py`/`mp`/`sa`/`pk`), `station`, `date` | data + angka ringkasan untuk layar |
| GET | `api/changes.php` | — | `{token}` perubahan (id log terbaru + tanggal), dipanggil tiap 1 detik oleh semua layar |
| GET | `api/overview.php` | — | angka live per station untuk halaman depan: `{stations: {route: [jumlah, arti]}}` |
| GET | `api/bom.php` | header `X-Admin-Pin`; `view` (`parts`/`model`), `model`, `q`, `incomplete=1` | Master BOM: daftar model + jumlah kosong + baris (per part atau per model) |
| POST | `api/bom.php` | `action=locator` (`parts_code`, `locator_mp`) · `action=qty` (`item_code`, `parts_code`, `qty`) · `action=add` (`item_code`, `parts_code`, `description`, `qty`, opsional `locator`, `locator_mp`, `pic`, `op_assy`) · `action=delete` (`item_code`, `parts_code`) | wajib header `X-Admin-Pin` (= admin PIN); ubah master BOM; locator berlaku untuk semua model dengan part itu; setiap ubahan mencatat `updated_at` / `updated_by` |
| GET | `api/settings.php` | — | saklar admin `{settings: [{name, label, help, on, updated, updated_by}], pin_set}` |
| POST | `api/settings.php` | `name`, `value` (`1`/`0`), `pin` | ubah satu saklar; PIN salah → 403 |
| GET | `api/admin_pin.php` | — | `{pin_set}`: admin PIN sudah diset atau belum |
| POST | `api/admin_pin.php` | `pin`, `pin2` | set admin PIN (4–8 digit, dua kali sama) — **hanya sekali**, selama belum ada PIN; sudah ada → 403 |
| GET | `api/logs.php` | `date`, `location`, `result` (`ok`/`rejected`), `q` | isi `request_logs` untuk `/log` (maks. 500 baris terbaru) |
| GET | `api/tv.php` | `view` (`rack`/`center`), `demo=1` | data layar TV (read-only). `rack`: engine, timer, 3 rak berisi part yang belum dicentang. `center`: ringkasan per rak, total, antrian, kiriman hari ini. `demo=1` = data dummy tanpa menyentuh database, `demo=empty` = kondisi "tidak ada permintaan" |

Respons gagal: HTTP 422 `{ "ok": false, "message": "..." }`. Sukses: `{ "ok": true, "data": ... , "message": "..." }`.

## 7. Design tokens (industrial tegas — November 2026)
```
--bg: #F7F7F8;  --surface: #FFFFFF;  --border: #EAEAEC;  --border-strong: #D4D4D8;
--ink: #111113;  --muted: #6E6E76;  --soft: #3F3F46;  --accent: #C8102E (Sebango);
warna line (--line, dipasang lewat body.line-*; page_start(..., $line)):
  leak #C8102E (Leak Test, Picking Yard Leak Test, Packing) · op1 #1D4ED8 (OP1, Picking Yard OP1, Sub Assy)
  fab #6D28D9 (Fabrikasi) · mp #0F766E (Moriawase Packing) · neutral #18181B (Activity Log)
status: warn #F59E0B (Delivery, kuning), info #3B82F6, ok #22C55E (Delivered, hijau), idle #D4D4D8;  error #991B1B on #FEF2F2
tint status (dipakai komponen, ditukar semua di mode gelap): --ok-bg/-bg-2/-border/-ink/-ink-2/-solid, --warn-*, --err-bg-2, --info-*, --neutral-bg/-ink
radius: card 16px, button/input 12px, pill 999px
font: Inter 400–800 (UI), JetBrains Mono 500–800 (kode: Item Code, Sebango, S/N, Plan Date)
```
- **Header**: bar penuh warna line, nama station besar putih kapital, kapsul LIVE + jam server. Di bawahnya strip alur (chip; step aktif warna line).
- **Tile/tab**: kartu terpisah, ikon SVG dalam kotak berwarna (⏳ waiting, 🚚 delivery, ✅ delivered, 📋 in progress, ➤ sent), angka besar 36px tebal; tab aktif berbingkai warna line.
- **Kartu**: bar kiri 6px — abu-abu (biasa), kuning (Delivery), hijau (Delivered), warna line (siap kirim di Moriawase). Item Code 22–24px mono tebal, S/N tebal.
- **Tombol utama**: hitam, teks kapital tebal, min-height 52–56px. Kolom scan: border 2px, ikon & fokus warna line.
- Touch target ≥ 44px; layout max-width 1440px, padding 32px (HP 16px); responsif sampai lebar HP. Ikon: set SVG di `common.js` (`App.icon()`).
- **Mode gelap (Desember 2026).** Semua layar tablet punya dua tema. Yang berubah hanya nilai token di `:root`; tidak ada satu pun aturan komponen yang digandakan — `[data-theme="dark"]` di `assets/css/app.css` menimpa token yang sama (`--bg #0E0E10`, `--surface #17171A`, `--ink #F2F2F3`, tint status, dan `--line-soft` per line). Tiga token ada khusus untuk itu: `--on-ink` (teks di atas tombol solid, ikut membalik), `--on-line` (teks di atas bar header, selalu putih) dan `--bar-bg` / `--bar-ink` (bar pilih & sumbu rak, tetap gelap di kedua tema). Warna line (merah Leak Test dll.) tidak berubah — itu identitas, bukan dekorasi.
  **Pilihannya**: `emw.theme` di localStorage, `auto` (bawaan, ikut setelan tablet) / `light` / `dark`, diubah lewat tombol matahari/bulan di header. Tema dipasang di `<html data-theme>` oleh skrip kecil di `pages/_layout.php` **sebelum cat pertama**, jadi tablet gelap tidak pernah berkedip putih dulu. Tiap tablet punya pilihan sendiri.
- **Layar TV (`/tv/rack`, `/tv/center`) tidak memakai token di atas.** Dibaca dari jarak beberapa meter, jadi punya set sendiri di `assets/css/tv.css`: latar `#000`, font **Noto Sans**, `tabular-nums`, bingkai siku `#A0A0A0` 3px, tanpa radius / bayangan / gradien. Warna status: OK `#1E8A44`, warning `#FFC21A`, late `#D92B2B`, belum `#2A2A2A`; qty `#FFD54A`, lokasi `#7FD4A0` di `#10261A`. Teks yang bisa panjang (model, serial, part number, nama part) mengecil atau dipatahkan, tidak pernah dipotong. Daftar lengkap ada di `docs/tv-screens.md`.

## 8. Lain-lain
- **BOM** (tabel `bom_parts`): import dari Excel dengan `php -d extension=zip tools/import-bom.php file.xlsx` (kolom Model, Parts Code, Parts Description, Locator, Locator Moriawase, PIC, OP Assy, BOM Qty). Model yang ada di file diganti seluruhnya, model lain tidak disentuh. Sel **Locator Moriawase / BOM Qty yang kosong** di Excel tidak menghapus isian yang sudah diisi di `/bom`; yang masih kosong diisi di `/bom` (qty kosong memblokir Send). Part yang muncul dua kali di satu model dengan data sama kecuali Locator gudang digabung jadi satu baris (kedua locator disimpan). Database lama: jalankan dulu `docs/migrations/2026-12-21-bom-picking.sql`, lalu `docs/migrations/2026-12-22-bom-master.sql`.
- **Layar TV**: jalankan `docs/migrations/2026-12-22-tv-screens.sql` — hanya menambah dua baris `app_settings`, `prep_target_min` (default 5) dan `prep_warn_min` (default 2), yaitu target Preparing Time dan ambang kuning, dipakai TV 43\" dan tablet picker. (`tv_engine_id` dan `tv_engine_at` ditulis sendiri oleh aplikasi saat picker membuka picking list, tidak perlu disiapkan.) Ubah tanpa rilis: `UPDATE app_settings SET value = '7' WHERE name = 'prep_target_min';` (belum ada kolom isian di `/admin`, yang sekarang hanya menampilkan saklar ON/OFF).
- Auth/operator & shift: belum ditentukan (placeholder `[NAMA OPERATOR]`, `[SHIFT]`). Kandidat: integrasi Production Hub SSO.
- Domain target: `emoriawase.yadin.com` (folder lokal `e-kippuproduction`).

## 9. Fase pengerjaan
1. Database + `config/db.php` + import master `assembly_cards`.
2. API + aturan validasi (uji dengan curl/Postman).
3. Layar scan (sekarang `/leaktest` dan `/op1`).
4. Layar `/picking-yard` + `/moriawase`.
5. Layar `/sub-assy` + `/packing` (scan konfirmasi + kunci).
6. Polling, log, rapikan UI sesuai tokens.
