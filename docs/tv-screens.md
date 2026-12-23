# Spesifikasi Layar TV – Request from Packing

Dokumen ini menjelaskan dua layar TV untuk sistem *Request from Packing* di area rak part:

1. **TV 43" – Layar Rak (dengan Lokasi)**: dipasang di area rak dan menampilkan daftar part per rak beserta lokasinya.
2. **TV 32" – Monitor Tengah**: dipasang di tengah area dan dilihat semua orang. Isinya ringkasan per rak, antrian outstanding, dan engine yang sudah dikirim.

> **Bagian 3 (TV 32") sudah direvisi dua kali — yang berlaku adalah `docs/tv-screens-32-revisi.md` (revisi 23 Des 2026).** Model dan S/N jadi satu bar di atas ketiga rak; angka besar di kotak rak adalah **sisa yang harus di-pick** (hitung mundur), seluruh kotak ikut warna status; "Total di semua rak" dihapus; **Sudah Dikirim** pindah ke bawah kotak rak dengan kolom Dikirim / Moriawase / Packing, dan **Antrian Outstanding** mengisi seluruh kolom kanan. Bagian 3 di bawah disimpan sebagai riwayat.

Kedua layar **hanya untuk dilihat** (tidak ada interaksi). Input dilakukan oleh picker lewat tablet.

> Semua data di desain (model, serial, part number, qty, jam) adalah **dummy** dan perlu diganti dengan data dari sistem.

---

## 1. Gaya Umum (berlaku untuk kedua layar)

### Warna

| Token | Hex | Dipakai untuk |
|---|---|---|
| Background | `#000000` | Latar layar |
| Teks utama | `#FFFFFF` | Teks umum |
| Teks sekunder | `#DDDDDD` | Tanggal, keterangan |
| Teks redup | `#BBBBBB` | Serial number, jam di list |
| Garis luar | `#A0A0A0` | Bingkai header, kotak rak, panel |
| Garis dalam | `#707070` | Pemisah baris/kolom di tabel (TV 43") |
| Garis list | `#3A3A3A` | Pemisah baris di list (TV 32") |
| Biru rak | `#1F4E8C` | Bar judul rak |
| Biru judul kolom | `#1B2A3D` | Baris judul kolom, footer total |
| Kuning qty | `#FFD54A` | Angka qty / pcs |
| Hijau lokasi (latar) | `#10261A` | Sel kolom Lokasi |
| Hijau lokasi (teks) | `#7FD4A0` | Teks kode lokasi |

### Warna status

| Status | Latar | Teks | Arti |
|---|---|---|---|
| Normal / OK | `#1E8A44` | `#FFFFFF` | Tepat waktu / rak selesai |
| Warning / PROSES | `#FFC21A` | `#1A1A1A` | Waktu mepet / rak sedang dikerjakan |
| Late | `#D92B2B` | `#FFFFFF` | Terlambat |
| BELUM | `#2A2A2A` | `#DDDDDD` | Rak belum mulai dikerjakan |

### Tipografi

- Font: **Noto Sans** (Google Fonts, berat 400 / 500 / 700), cadangan `Arial, sans-serif`.
  Noto Sans dipilih karena juga mendukung huruf Jepang kalau nanti dibutuhkan.
- Angka memakai `font-variant-numeric: tabular-nums` supaya lebar angka seragam dan tidak "goyang" saat jam berdetak.
- Tidak ada sudut membulat, bayangan, gradien, atau animasi. Semua kotak bersudut tegas dengan garis solid.

### Format tanggal & jam

- Tanggal: `Hari, D Bulan YYYY` dalam Bahasa Indonesia, contoh **Selasa, 22 Desember 2026**.
- Jam: `HH:MM` format 24 jam (tanpa detik, lihat 5.0), tetap dihitung ulang setiap detik supaya menitnya berganti tepat waktu, mengikuti jam perangkat yang menampilkan layar.

```js
const hari  = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
const bulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli',
               'Agustus','September','Oktober','November','Desember'];
const pad = n => String(n).padStart(2, '0');
const dateText  = `${hari[d.getDay()]}, ${d.getDate()} ${bulan[d.getMonth()]} ${d.getFullYear()}`;
const clockText = `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
```

---

## 2. TV 43" – Layar Rak (dengan Lokasi)

**Resolusi:** 1920 × 1080 px (Full HD, 16:9)
**Padding layar:** 24 px · **Jarak antar blok:** 20 px

### 2.1 Struktur

```
┌──────────────────────────────────────────────────────────────────┐
│ TF85MLY      │      REQUEST FROM PACKING       │ Preparing Time  │
│ 3RN58S2      │  Selasa, 22 Desember 2026 09:26 │      5:00       │
├──────────────┴────────────┬────────────────────┴─────────────────┤
│ RAK 27         │ RAK 28          │ RAK 29                         │
│ Lok│Part No│Name│Qty│ Lok│Part No│Name│Qty │ Lok│Part No│Name│Qty │
│ U1T1│...   │... │ 2 │ ...                                         │
│ (5 baris)      │ (5 baris)       │ (5 baris)                      │
└──────────────────────────────────────────────────────────────────┘
```

### 2.2 Header (tinggi 190 px, bingkai 3 px `#A0A0A0`)

Grid 3 kolom: `460px | 1fr | 420px`, dipisah garis 3 px `#A0A0A0`.

| Bagian | Isi | Ukuran font |
|---|---|---|
| Kiri | Model engine (mis. `TF85MLY`) | 64 px, bold |
| | Serial (mis. `3RN58S2`) | 36 px, 500, `#BBBBBB` |
| Tengah | `REQUEST FROM PACKING` | 68 px, bold, rata tengah |
| | Tanggal + jam (live) | 34 px; tanggal 500 `#DDDDDD`, jam bold putih |
| Kanan | Label `Preparing Time` | 30 px, 500 |
| | Sisa waktu (mis. `5:00`) | 104 px, bold |

Latar kotak kanan (timer) **berubah sesuai status waktu**:

| Status | Latar | Teks | Contoh |
|---|---|---|---|
| normal | `#1E8A44` | putih | `5:00` |
| warning | `#FFC21A` | `#1A1A1A` | `1:45` |
| late | `#D92B2B` | putih | `-0:32` |

> Batas waktu kapan status berubah dari normal ke warning (misalnya sisa < 2 menit) belum ditentukan dan perlu diputuskan.

### 2.3 Kotak Rak (3 kolom sama lebar, jarak 20 px)

Setiap kotak: bingkai 3 px `#A0A0A0`.

1. **Judul rak**: tinggi 80 px, latar `#1F4E8C`, teks `RAK 27` 48 px bold, rata tengah.
2. **Judul kolom**: tinggi 52 px, latar `#1B2A3D`, teks 24 px bold, garis bawah 2 px.
3. **Baris part**: 5 baris, tinggi dibagi rata dengan sisa ruang, garis pemisah 2 px `#707070`.

Kolom tabel: `116px | 212px | 1fr | 96px`

| Kolom | Isi | Gaya |
|---|---|---|
| Lokasi | Kode `U#T#` (mis. `U1T2`) | 34 px bold, teks `#7FD4A0`, latar `#10261A`, rata tengah |
| Part Number | mis. `TF-27101-0110` | 25 px, 500, tidak boleh turun baris |
| Part Name | mis. `Cylinder Head Gasket` | 24 px, line-height 1.25, boleh 2–3 baris |
| Qty | Jumlah yang harus diambil | 56 px bold, `#FFD54A`, rata tengah |

### 2.4 Kode Lokasi

Format: **`U{urutan}T{tinggi}`**

- **U** = urutan (kolom rak), nilai **1–5**.
- **T** = tinggi (level rak), nilai **1–4**; T1 paling bawah, T4 paling atas.
- Catatan: di **RAK 28**, posisi U5 berada di **depan** (urutan fisik dibalik: U5 → U1). Ini mempengaruhi tampilan grid di tablet, tidak mempengaruhi isi kode lokasi di TV.

### 2.5 Data yang dibutuhkan

```json
{
  "model": "TF85MLY",
  "serial": "3RN58S2",
  "timer": { "remaining": "5:00", "status": "normal" },
  "racks": [
    {
      "no": "27",
      "items": [
        { "loc": "U1T1", "partNo": "TF-27101-0110", "partName": "Cylinder Head Gasket", "qty": 2 }
      ]
    }
  ]
}
```

---

## 3. TV 32" – Monitor Tengah *(digantikan oleh `docs/tv-screens-32-revisi.md`)*

**Resolusi:** 1366 × 768 px (HD, 16:9, umum untuk TV 32")
**Padding layar:** 18 px · **Jarak antar blok:** 14 px

> Jika TV 32" yang dipakai ternyata Full HD (1920 × 1080), layout bisa diskalakan proporsional (± ×1.4).

### 3.1 Struktur

```
┌──────────────────────────────────────────────────────────────────┐
│ REQUEST FROM PACKING              Selasa, 22 Desember 2026 09:26 │
├───────────┬───────────┬───────────┬──────────────────────────────┤
│ RAK 27    │ RAK 28    │ RAK 29    │ Antrian Outstanding   4 unit │
│ TF85MLY   │ TF85MLY   │ TF75MLY   │ No│Model  │Serial  │Jam      │
│ 3RN58S2   │ 3RN58S2   │ 3RN58S3   │ 1 │TF105ML│2KD31F5 │08:40    │
│           │           │           │ ...                          │
│   12 pcs  │   16 pcs  │    7 pcs  ├──────────────────────────────┤
│  5 part   │  5 part   │  5 part   │ Sudah Dikirim  8 unit hr ini │
│ 5/5 │ OK  │ 2/5│PROSES│ 0/5│BELUM │ Jam │Model  │Serial          │
├───────────┴───────────┴───────────┤ 08:21│TF75MLY│3RN58R9        │
│ Total di semua rak  15 part · 35 pcs · 1 rak OK  │ ...           │
└──────────────────────────────────────────────────────────────────┘
```

Area isi dibagi grid 2 kolom: `1fr | 340px` (kiri: rak + total, kanan: dua panel list).

### 3.2 Header (tinggi 88 px, bingkai 3 px `#A0A0A0`)

- Kiri: `REQUEST FROM PACKING`, 46 px bold.
- Kanan: tanggal (28 px, 500, `#DDDDDD`) + jam live (28 px, bold).
- **Tidak ada** Preparing Time di layar ini.

### 3.3 Kotak Rak (3 kolom sama lebar)

Bingkai 3 px `#A0A0A0`. Dari atas ke bawah:

| Blok | Tinggi | Isi |
|---|---|---|
| Judul rak | 56 px | `RAK 27`, 36 px bold, latar `#1F4E8C` |
| Engine | otomatis | Label `Engine dari tablet` (18 px, `#BBBBBB`), **model** (40 px bold), serial (22 px, `#DDDDDD`). Latar `#111111`, garis bawah 2 px `#707070` |
| Qty | sisa ruang | Label `Qty di rak ini` (20 px), angka pcs **116 px bold `#FFD54A`** + kata `pcs` (32 px), jumlah part (22 px) |
| Status | 58 px | Kiri: `Diambil x/y part` (21 px). Kanan (124 px): label status (24 px bold) dengan warna status |

**Model & serial di tiap rak berasal dari engine yang dipilih picker di tablet rak tersebut**, jadi tiap rak bisa menampilkan engine yang berbeda.

Logika status rak:

| Kondisi | Status |
|---|---|
| Tombol OK rak di tablet sudah ditekan | **OK** (hijau) |
| Sudah ada part yang dicentang, belum OK | **PROSES** (kuning) |
| Belum ada part yang dicentang | **BELUM** (abu-abu) |

`pcs` = jumlah qty semua part di rak itu untuk engine yang dipilih.

### 3.4 Footer Total (tinggi 54 px)

Latar `#1B2A3D`, bingkai 3 px `#A0A0A0`, teks 24 px.

- Kiri: `Total di semua rak` (bold).
- Kanan: `{jumlah part} part · {jumlah pcs} pcs · {jumlah rak OK} rak OK`.

### 3.5 Panel Antrian Outstanding (kanan atas)

Engine yang sudah di-request tapi **belum mulai** disiapkan, urut dari yang **paling lama**.

- Header 50 px, latar **`#FFC21A`**, teks `#1A1A1A`: `Antrian Outstanding` (22 px bold) + jumlah unit (20 px bold).
- Judul kolom 32 px, latar `#1B2A3D`, 16 px bold.
- Kolom: `40px | 1fr | 104px | 64px` → **No · Model · Serial · Jam request**.
- Baris: 20 px; No bold `#FFD54A`, Model bold, Serial `#DDDDDD`, Jam `#BBBBBB`.
- Menampilkan 4 baris. Perilaku jika lebih dari 4 (scroll / halaman bergantian / hanya 4 teratas) belum ditentukan.

### 3.6 Panel Sudah Dikirim (kanan bawah)

Engine yang sudah selesai dan dikirim ke packing **hari ini**, urut dari yang **paling baru**.

- Header 50 px, latar **`#1E8A44`**: `Sudah Dikirim` (24 px bold) + `{n} unit hari ini` (18 px).
- Judul kolom 32 px, latar `#1B2A3D`: `64px | 1fr | 104px` → **Jam · Model · Serial**.
- Menampilkan **4 kiriman terakhir**; angka di header adalah total hari ini.

### 3.7 Data yang dibutuhkan

```json
{
  "racks": [
    {
      "no": "27",
      "model": "TF85MLY",
      "serial": "3RN58S2",
      "qtys": [2, 4, 1, 1, 4],
      "picked": 5,
      "ok": true
    }
  ],
  "queue": [
    { "model": "TF105ML", "serial": "2KD31F5", "time": "08:40" }
  ],
  "sentToday": [
    { "time": "08:21", "model": "TF75MLY", "serial": "3RN58R9" }
  ]
}
```

---

## 4. Catatan untuk Implementasi

- Kedua layar dirancang di ukuran tetap (fixed). Untuk ditampilkan di TV, jalankan browser **fullscreen / kiosk mode**, lalu skalakan seluruh layar ke resolusi TV jika berbeda.
- Data sebaiknya diperbarui otomatis (polling atau WebSocket). Jam berjalan sendiri di sisi klien.
- Teks part name di TV 43" boleh turun 2–3 baris. Part number, model, dan serial jangan turun baris.
- Hal yang semula belum diputuskan: sudah diputuskan, lihat §5.

---

## 5. Keputusan (Desember 2026) dan cara dibangunnya

Semua pertanyaan terbuka di atas sudah dijawab, dan desain ini sudah menjadi halaman nyata: `/tv/rack` dan `/tv/center`.

### 5.0 Dua penyimpangan yang disengaja dari `docs/tv-screens-32-revisi.md`

Keduanya diputuskan user setelah melihat layar jadi, jadi **kode yang berlaku, bukan tulisan di dokumen revisi**:

> Dua penyimpangan yang dulu tercatat di sini sudah **masuk ke dokumen revisi 23 Des 2026**, jadi bukan penyimpangan lagi: angka besar di kotak rak yang bergerak selama picker bekerja (sekarang resmi **sisa pcs yang harus di-pick**, hitung mundur, dengan `dari {total} pcs` di bawahnya), dan status yang mewarnai **seluruh kartu**, bukan chip kecil. Satu hal dari catatan lama tidak ikut: judul rak sekarang **ikut berganti warna** mengikuti status, sesuai tabel warna di dokumen revisi. **BELUM tetap netral** (hitam, judul biru), bukan merah — setiap engine dimulai dengan ketiga rak BELUM, jadi itu kondisi istirahat, bukan alarm, dan merah sudah dipakai untuk Preparing Time habis di TV 43" yang memang perlu ditindak.

1. **Jam di header tanpa detik** (`14:00`, bukan `14:00:27`), di kedua TV. Angka detik yang berkedip terus di TV dinding menarik mata menjauh dari isi layar. Hitungan mundur Preparing Time di TV 43" **tetap `m:ss`** — itu durasi, bukan jam, dan tanpa detik angkanya akan diam satu menit penuh.

2. **Preparing Time mulai saat picker membuka picking list, bukan saat request dibuat.** Bagian 2 menghitungnya dari jam request; di lapangan engine bisa menunggu belasan menit di antrian sebelum ada yang mengerjakannya, sehingga picker mewarisi hitungan yang sudah habis dan angka merah berhenti berarti apa-apa. Sekarang jamnya mulai nol persis saat tombol **Send to Moriawase Packing** di `/leaktest/py` ditekan dan daftar grid terbuka — yaitu saat yang sama TV pindah ke engine itu. Angka yang sama juga tampil di tablet picker, jadi dia tidak perlu mendongak ke TV. Lihat 5.1b.

Pilihan-pilihan kecil yang tidak disebut dokumen revisi tercatat di bagian 8 dokumen itu: rak yang tidak dipakai engine ini (`–`, bukan `0 pcs` hijau), jam Moriawase/Packing yang belum ada (`–`, bukan sel kosong), dan cara bergulirnya list.

### 5.1 Keputusan

| Pertanyaan | Keputusan |
|---|---|
| Ambang timer TV 43" | Target **5 menit** dihitung sejak picker membuka picking list engine itu (lihat 5.0 nomor 4). Hijau sampai sisa 2 menit, **kuning** saat sisa < 2 menit, **merah** setelah lewat 0:00 (tampil negatif). Keduanya di `app_settings`: `prep_target_min`, `prep_warn_min` |
| Baris melebihi ruang | **Bergulir otomatis** dan menyambung mulus: kotak rak TV 43" 3 detik/baris, list TV 32" 4 detik/baris. Yang muat tanpa bergulir: **10 baris** Antrian Outstanding, **5 baris** Sudah Dikirim. Di TV 43" part yang **sudah dicentang picker langsung hilang** dari daftar |
| Resolusi & bentuk jendela | Lihat 5.1c. Halaman digambar dalam "design pixel" lalu diskalakan; **bentuk panggungnya mengikuti bentuk jendela**, jadi satu halaman yang sama pas di HD, Full HD, dan di jendela kecil yang ditata berdampingan di satu TV |
| Satu engine atau satu per rak | **Satu engine** untuk RAK 27–29 sekaligus; tidak mungkin tiap rak model berbeda. Karena itu tidak perlu tabel baru maupun perubahan di tablet |
| Part di luar RAK 27/28/29 | **Tidak ditampilkan** di TV. Part di R8/R10/R11/R15 dan yang belum punya Locator Moriawase tetap terlihat lengkap oleh picker di `/leaktest/py/pick` |
| Arti "Sudah Dikirim" | **Picking Yard Send** (`py_sent_at`), yaitu saat picker menekan Confirm Send dan part berangkat ke Moriawase Packing |
| Isi kolom panel Sudah Dikirim (23 Des 2026) | Satu baris = perjalanan satu engine setelah meninggalkan area rak: **Dikirim** `py_sent_at`, **Moriawase** `mp_received_at`, **Packing** `dest_confirmed_at`. Jadi baris yang punya jam Dikirim tapi belum punya jam Moriawase terlihat dari lantai — itu engine yang belum diterima siapa pun |
| Angka besar di kotak rak (23 Des 2026) | **Sisa qty yang belum dicentang** di rak itu, hitung mundur tiap centang; `dari {total} pcs` di bawahnya. Hijau `#3DDC84` begitu sisanya 0. Dihitung dari `qty` BOM, jadi part yang qty-nya masih kosong di `/bom` ikut sebagai 0 |

### 5.1b Engine mana yang tampil (Desember 2026)

TV **tidak menebak** engine dari antrian. Yang tampil adalah engine yang picker pilih sendiri, yaitu request yang picking list-nya dibuka di `/leaktest/py/pick?id=…`. Saat itu `api/pick_list.php` menyimpan id-nya di `app_settings.tv_engine_id` dan jam bukanya di `tv_engine_at`. Tidak ada kolom baru di `requests`, jadi tidak ada migrasi.

`tv_engine_at` adalah titik nol **Preparing Time**: hitung mundur yang sama dipakai TV 43" dan tablet picker (`prep_timer()` di `api/_lib.php`), jadi dua layar itu tidak mungkin menunjukkan angka berbeda. Keduanya menghitung detiknya sendiri di antara polling, supaya angkanya bergerak tiap detik, bukan melompat tiap dua detik.

Dua barisnya hanya ditulis **kalau enginenya memang berganti**. Tablet memuat ulang picking list yang sama berkali-kali selama picker bekerja; kalau setiap muat ulang ikut menulis, hitung mundurnya akan terus dikembalikan ke 5:00 dan tidak pernah bergerak. Konsekuensinya satu: picker yang pindah ke engine lain lalu kembali lagi memulai hitungannya dari awal — konsisten dengan aturan "yang terakhir dibuka menang", dan memang satu engine saja yang disiapkan dalam satu waktu di depan RAK 27–29.

| Keadaan | TV 43" | TV 32" |
|---|---|---|
| Picker sudah membuka satu picking list | Part rak engine itu | Rak + bar engine |
| Ada request menunggu, belum ada yang dibuka | `BELUM DIKERJAKAN` + jumlah menunggu | panel yang sama, antrian tetap terisi |
| Tidak ada request sama sekali | `BELUM ADA REQUEST` | `TIDAK ADA PERMINTAAN` |

Aturannya: **yang terakhir dibuka menang**, sehingga picker yang berpindah engine membawa TV ikut pindah. Membuka daftar yang sama dari Moriawase Packing (`/moriawase-pack/parts`, `from=mp`) tidak mengubah apa pun, dan request yang sudah `dikirim` tidak bisa menarik TV kembali walaupun daftarnya dibuka lagi. Begitu picker menekan Confirm Send, `py_status` berubah dan TV otomatis diam sampai engine berikutnya dipilih.

Ini sekaligus menjawab baris yang masih terbuka di bagian 5 `docs/tv-screens-32-revisi.md` ("tidak ada engine aktif tapi antrian > 0"): keadaan itu nyata dan sering, dan yang tampil adalah panel diam dengan antrian tetap terisi — bukan mengambil antrian nomor 1 secara otomatis.

### 5.1c Mengikuti bentuk jendela (Des 2026)

Dulu kedua layar digambar di satu kotak tetap (43" 1920×1080, 32" 1366×768) lalu diperkecil/diperbesar utuh. Itu cukup selama satu halaman memenuhi satu TV. Sekarang ada mini PC yang membuka **beberapa jendela di satu TV**, dan ukurannya diatur sendiri-sendiri, sehingga jendelanya bisa tinggi, hampir persegi, atau sangat lebar. Kotak tetap menjawab itu dengan garis hitam di atas-bawah dan gambar yang jauh lebih kecil dari yang sebenarnya muat.

**Yang berlaku sekarang** (`fitStage()` di `assets/js/tv.js`):

- Panggung **mengambil bentuk jendela** dan mempertahankan **luas** yang kira-kira sama dengan desain (`data-w × data-h`). Jadi banyaknya isi yang muat tetap sama apa pun bentuknya, dan hurufnya tidak ikut mengecil hanya karena jendelanya tinggi.
- Rasio dibatasi **0,5 sampai 3,4**. Di luar itu jendelanya lebih mirip celah daripada layar, dan jujur saja lebih baik diberi garis hitam daripada kolomnya dipaksa sampai nomor part tidak terbaca.
- `data-shape` di elemen panggung bernilai `tall` (< 1,15), `normal`, atau `wide` (> 2,05). Stylesheet memakai itu untuk menata ulang: di `tall` **TV 32"** menumpuk Antrian di bawah kolom kiri, dan **TV 43"** menumpuk ketiga rak ke bawah (kolom selebar < ~420 px tidak muat Lokasi + Part Number + Part Name + Qty) serta memindahkan judul ke barisnya sendiri di header.
- Semua tinggi blok sekarang **porsi atau persen**, bukan angka piksel tetap. Ukuran huruf yang harus ikut kotaknya memakai `cqw`/`cqh` (container query) atau dihitung JS lewat `fitText` / `fitBig`.
- **Berapa baris yang muat tidak lagi dihitung manual.** `fillRolling()` mengisi panel lalu mengukur: kalau barisnya melebihi tinggi panel, barisnya digambar dua kali dan digulirkan. Jadi "10 baris antrian / 5 baris history" di dokumen revisi adalah angka pada ukuran desain, bukan aturan mati.
- Setiap perubahan ukuran memicu `tv:fit`, dan kedua halaman menggambar ulang data terakhirnya. Kalaupun event itu terlewat, polling 2 detik menggambar ulang juga — ukuran panel ikut jadi bagian dari "apa yang berubah", jadi layar tidak pernah tertinggal lebih dari dua detik setelah jendelanya diubah.

### 5.2 Dari mana datanya

Tidak ada tabel baru. Rak dan kode `U#T#` berasal dari `bom_parts.locator_mp` (`P04-R28/U3/T1/B`) lewat `parse_locator()` di `api/_lib.php`; kemajuan pengambilan dari `request_picks`.

| Yang tampil | Sumber |
|---|---|
| Engine yang sedang disiapkan | request `station = leak` dengan `py_status = menunggu`, dipilih yang centangnya paling baru; kalau belum ada centang sama sekali, yang paling lama menunggu |
| Isi kotak rak 43" | `pick_parts()`, disaring ke rak 27/28/29, yang sudah dicentang dibuang |
| Qty / pcs | `bom_parts.qty` (masih kosong → tampil `?` di TV 43", dihitung 0 di TV 32") |
| Status rak di TV 32" | semua part rak itu dicentang = **OK**, sebagian = **PROSES**, belum ada = **BELUM**, rak tidak dipakai engine ini = **–** (tidak dihitung sebagai "rak OK") |
| Antrian Outstanding | request `leak` lain yang masih `menunggu`, terlama di atas — **tanpa saringan tanggal**, jadi request kemarin tetap di daftar; yang bukan dari hari ini diberi tanggal di bawah jamnya dan jamnya kuning (keputusan user 24 Des 2026) |
| Sudah Dikirim | `py_sent_at` hari ini, **urut jam kirim — yang pertama dikirim = nomor 1** di baris paling atas, sama seperti Antrian Outstanding (keputusan user 23 Des 2026) |
| Sudah Dikirim vs Selesai | Kiriman **dipecah dua card bersebelahan** (keputusan user 23 Des 2026): masuk **Selesai** kalau `mp_received_at` **dan** `dest_confirmed_at` dua-duanya terisi, selain itu tetap di **Sudah Dikirim**. Jadi card kiri = yang masih harus dikejar, card kanan = hasil hari ini. Angka di tiap header = jumlah baris card itu, bukan total kiriman |
| Periode dua card itu | **Sudah Dikirim lintas hari** (keputusan user 24 Des 2026): `py_status='dikirim'` dan (`mp_received_at` atau `dest_confirmed_at` masih `NULL`), tanpa filter tanggal — outstanding tidak hilang saat ganti hari. Baris dari hari sebelumnya diberi tanggal di sebelah jam Dikirim dan jamnya kuning, dan jam `Moriawase` / `Packing` yang jatuh di hari berbeda dari jam kirim juga diberi tanggal (kalau sehari, jamnya saja). **Selesai** disaring `DATE(dest_confirmed_at) = CURDATE()`, jadi engine yang dikirim kemarin lalu selesai pagi ini pindah card, bukan hilang |

### 5.3 File

```
pages/tv-rack.php        /tv/rack    digambar 1920×1080, lalu ikut bentuk jendela (5.1c)
pages/tv-center.php      /tv/center  digambar 1366×768, lalu ikut bentuk jendela (5.1c)
api/tv.php               ?view=rack|center[&demo=1]
assets/css/tv.css        gaya kedua layar
assets/js/tv.js          helper bersama: skala layar, jam Bahasa Indonesia, polling, pengecil teks
assets/js/tv-rack.js     assets/js/tv-center.js
docs/migrations/2026-12-22-tv-screens.sql
```

### 5.4 Catatan teknis

- **Polling langsung ke `api/tv.php` tiap 2 detik**, bukan lewat `api/changes.php` seperti layar tablet. Mencentang part tidak menulis `request_logs` (SPEC §4 aturan 2a), jadi token perubahan tidak bergerak dan part yang sudah diambil akan tertinggal di layar.
- **Teks tidak pernah dipotong.** Model engine di project ini berkisar dari `TF85MLY` sampai `TF105WL-PRFMTH2`, dan ukuran font tetap dari desain tidak muat untuk yang panjang. Model, serial, dan sel daftar mengecil otomatis sampai muat; nama part boleh patah kata dan turun sampai 4 baris; part number lebih dari 12 karakter turun ke 21px.
- Lebar kolom panel kanan digeser sedikit dari desain (`30 | 1fr | 100 | 64` dan `64 | 1fr | 100`) karena angka asli belum memperhitungkan padding sel, sehingga `08:40` terpotong.
- **`?demo=1`** mengembalikan data dummy di dokumen ini tanpa menyentuh database, dan layar menampilkan penanda **DATA DUMMY**. Dipakai saat memasang dan mengarahkan TV. **`?demo=empty`** menampilkan kondisi "tidak ada permintaan" (TV 32": panel TIDAK ADA PERMINTAAN; TV 43": BELUM ADA REQUEST).
- Kalau server tidak terjangkau, gambar terakhir tetap di layar dan muncul penanda **TERPUTUS** di pojok kanan bawah.
- Pasang dengan browser mode kiosk / layar penuh, misalnya `firefox --kiosk "http://e-moriawase.yadin.com/tv/rack"`.
