# Spesifikasi TV 32" – Monitor Tengah (Revisi 23 Des 2026)

Dokumen ini menjelaskan dua kondisi layar **TV 32" Monitor Tengah**, yang dipasang di tengah area rak dan dilihat semua orang:

1. **Ada permintaan**: ada engine yang sedang disiapkan.
2. **Kosong**: tidak ada permintaan.

Layar ini **hanya untuk dilihat** (tanpa interaksi). Input dilakukan picker lewat tablet.

> Semua data di desain (model, SN, qty, jam) adalah **dummy**.

---

## 1. Ringkasan Revisi

| Bagian | Sekarang |
|---|---|
| Model & SN engine | Satu bar di atas ketiga rak, rata tengah (hanya 1 engine yang disiapkan dalam satu waktu) |
| Angka di kotak rak | **Sisa harus di-pick**: hitung mundur setiap part dicentang di tablet, dengan total awal di bawahnya ("dari 16 pcs") |
| Warna kotak rak | Seluruh kotak ikut warna status: **hijau = OK**, **kuning = PROSES**, netral = BELUM |
| Kotak rak | Lebih pendek dari versi sebelumnya; keterangan jumlah part di bawah angka dihapus |
| Total di semua rak | **Dihapus** |
| Sudah Dikirim | Pindah ke **bawah kotak rak**, selebar area kiri. Kolom: No · Model · SN · Dikirim · Moriawase · Packing. Tampil 5 baris, lebih dari itu scroll |
| Antrian Outstanding | Mengisi **seluruh kolom kanan**, tampil 10 baris, lebih dari itu scroll |
| Kondisi tanpa permintaan | Layar kosong (bagian 4) |

---

## 2. Gaya Umum

**Resolusi:** 1366 × 768 px (HD, 16:9) · **Padding layar:** 18 px · **Jarak antar blok:** 14 px
**Font:** Noto Sans (400 / 500 / 700), cadangan `Arial, sans-serif`, angka `tabular-nums`.
Sudut kotak tegas, tanpa bayangan, gradien, atau animasi.

### Warna

| Token | Hex | Dipakai untuk |
|---|---|---|
| Background | `#000000` | Latar layar |
| Teks utama | `#FFFFFF` | Teks umum |
| Teks sekunder | `#DDDDDD` | Tanggal, SN, keterangan |
| Teks redup | `#BBBBBB` | Jam di antrian, No di history, teks kondisi kosong |
| Sub-judul kolom | `#C8D3E0` | Tulisan kecil "Jam diterima" |
| Garis luar | `#A0A0A0` | Bingkai semua kotak (3 px) |
| Garis dalam | `#707070` | Pemisah status rak (2 px) |
| Garis list | `#3A3A3A` | Pemisah baris list (1 px) |
| Latar bar engine | `#111111` | Bar model & SN |
| Latar panel kosong | `#0A0A0A` | Panel "Tidak ada permintaan" |
| Biru rak | `#1F4E8C` | Judul rak (status BELUM) |
| Biru judul kolom | `#1B2A3D` | Judul kolom list |
| Kuning qty | `#FFD54A` | Angka sisa pcs, nomor antrian |
| Hijau terang | `#3DDC84` | Angka sisa 0, bingkai rak OK |
| Hijau teks | `#7FD4A0` | Jam dikirim |

### Warna status

| Status | Label (latar / teks) | Kotak rak |
|---|---|---|
| **OK** | `#1E8A44` / `#FFFFFF` | Bingkai 4 px `#3DDC84`, latar `#0F2A18`, judul `#1E8A44` teks putih |
| **PROSES** | `#FFC21A` / `#1A1A1A` | Bingkai 4 px `#FFC21A`, latar `#2A2108`, judul `#FFC21A` teks `#1A1A1A` |
| **BELUM** | `#2A2A2A` / `#DDDDDD` | Bingkai 3 px `#A0A0A0`, latar hitam, judul `#1F4E8C` teks putih |

### Header (sama di kedua kondisi)

Tinggi 88 px, bingkai 3 px `#A0A0A0`, padding kiri-kanan 26 px.

- Kiri: `REQUEST FROM PACKING`, 46 px bold.
- Kanan: tanggal (28 px, 500, `#DDDDDD`) + jam live (28 px, bold).
- Format: `Rabu, 23 Desember 2026` dan `HH:MM:SS` (24 jam), diperbarui setiap 1 detik dari jam perangkat.

### Tata letak isi

Di bawah header, grid 2 kolom: **`1fr | 340px`**.

- **Kolom kiri** (atas ke bawah): bar engine → 3 kotak rak → panel Sudah Dikirim. Pada kondisi kosong, bar engine dan kotak rak diganti panel kosong.
- **Kolom kanan**: panel Antrian Outstanding setinggi penuh.

---

## 3. Kondisi 1 – Ada Permintaan

```
┌──────────────────────────────────────────────────────────────────────┐
│ REQUEST FROM PACKING                  Rabu, 23 Desember 2026 08:20:00│
├─────────────────────────────────────────────┬────────────────────────┤
│             TF85MLY   3RN58S2               │ Antrian Outstanding 12 │
├──────────────┬──────────────┬───────────────┤ No│Model  │SN     │Jam │
│ RAK 27 (hijau)│ RAK 28 (kuning)│ RAK 29     │ 1 │TF105ML│2KD31F5│08:40│
│ Sisa di-pick │ Sisa di-pick │ Sisa di-pick  │ 2 │...                 │
│    0 pcs     │    4 pcs     │    6 pcs      │ ... (10 baris)         │
│ dari 12 pcs  │ dari 16 pcs  │ dari 6 pcs    │                        │
│ 5/5 part │ OK│ 2/5 │ PROSES │ 0/5 │ BELUM   │                        │
├──────────────┴──────────────┴───────────────┤                        │
│ Sudah Dikirim                8 unit hari ini│                        │
│ No│Model  │SN     │Dikirim│Moriawase│Packing│                        │
│ 1 │TF75MLY│3RN58R9│ 08:36 │  08:21  │ 08:29 │                        │
│ ... (5 baris)                               │                        │
└─────────────────────────────────────────────┴────────────────────────┘
```

### 3.1 Bar Engine

- Tinggi 76 px, bingkai 3 px `#A0A0A0`, latar `#111111`, selebar ketiga kotak rak.
- Isi rata tengah, berjajar dengan jarak 28 px:
  - **Model** (mis. `TF85MLY`): 52 px bold, putih.
  - **SN** (mis. `3RN58S2`): 34 px, 500, `#DDDDDD`.
- Data: engine yang sedang disiapkan, dipilih lewat tablet.

### 3.2 Kotak Rak (3 kolom sama lebar, jarak 14 px)

Tinggi kotak mengisi sisa ruang antara bar engine dan panel Sudah Dikirim. Warna bingkai, latar, dan judul mengikuti status (lihat tabel warna status).

| Blok | Tinggi | Isi |
|---|---|---|
| Judul rak | 44 px | `RAK 27`, 32 px bold |
| Sisa | sisa ruang | `Sisa harus di-pick` (18 px, `#DDDDDD`). Angka sisa **72 px bold** + `pcs` (28 px bold). Warna angka `#FFD54A`, jadi `#3DDC84` jika sisa = 0. Di bawahnya `dari {total} pcs` (20 px, `#DDDDDD`) |
| Status | 46 px | Garis atas 2 px `#707070`. Kiri: `Diambil x/y part` (20 px). Kanan (lebar 118 px): label status 22 px bold |

**Perhitungan:**

- `total` = jumlah qty semua part di rak itu untuk engine yang sedang disiapkan.
- `sisa` = jumlah qty part yang **belum** dicentang di tablet. Angka ini berkurang setiap ada part yang dicentang.

**Logika status:**

| Kondisi | Status |
|---|---|
| Tombol OK rak di tablet sudah ditekan | **OK** |
| Sudah ada part dicentang, belum OK | **PROSES** |
| Belum ada part dicentang | **BELUM** |

### 3.3 Panel Sudah Dikirim dan Selesai

Engine yang sudah dikirim **hari ini**, urut **jam kirim**: yang pertama dikirim hari ini ada di
baris paling atas sebagai nomor 1 (lihat bagian 8).

Sejak 23 Des 2026 isinya **dipecah jadi dua card bersebelahan** dengan lebar sama (lihat bagian 8):

| Card | Isi | Periode | Header |
|---|---|---|---|
| **Sudah Dikirim** (kiri) | Masih ada jam yang kosong — belum diterima Moriawase, atau belum diterima Packing | **Semua hari**, bukan cuma hari ini | Biru `#1F4E8C` |
| **Selesai** (kanan) | Jam Moriawase **dan** Packing dua-duanya sudah terisi | **Hari ini**, dihitung dari jam Packing terima | Hijau `#1E8A44` |

Keduanya memakai enam kolom yang sama persis dan penomoran yang sama (1 = paling awal).

**Tanggal hanya muncul kalau harinya beda** — kalau semuanya terjadi di hari yang sama, semua
kolom jam tampil polos seperti biasa. Aturan yang sama dipakai di ketiga panel layar ini:

| Kolom | Tanggal muncul kalau | Tampilan |
|---|---|---|
| `Dikirim` | dikirim **bukan hari ini** | jam berubah kuning `#FFD54A`, tanggal di bawahnya |
| `Moriawase` | diterima **bukan di hari yang sama dengan jam kirim** | jam tetap putih, tanggal kuning di bawahnya |
| `Packing` | sama seperti Moriawase | idem |
| `Jam` di **Antrian Outstanding** | request masuk **bukan hari ini** | jam berubah kuning, tanggal di bawahnya |

Tanggal ditaruh **di bawah jamnya**, 0.62× ukuran jam — bukan di sampingnya, karena kolom-kolom ini
sempit dan tanggal yang sebaris memaksa jamnya mengecil sampai sulit dibaca dari jauh.

- Tinggi baris card 292 px, bingkai 3 px `#A0A0A0`; lebar area kiri dibagi dua rata, jarak 14 px.
- Header 42 px: judul (24 px bold) di kiri, `{n} unit hari ini` (20 px) di kanan.
- Judul kolom 42 px, latar `#1B2A3D`, 17 px bold, garis bawah 2 px `#A0A0A0`.
- Baris: tinggi 40 px, teks 20 px, garis bawah 1 px `#3A3A3A`.
- Menampilkan **5 baris**. Jika lebih, area baris bisa di-**scroll**.

| Kolom | Lebar | Judul | Isi & gaya |
|---|---|---|---|
| No | 64 px | `No` | Nomor urut 1, 2, 3, … dari atas (1 = **yang pertama dikirim hari ini**), `#BBBBBB`, rata tengah |
| Model | 1.2 fr | `Model` | Bold, putih, rata kiri (padding 16 px) |
| SN | 1 fr | `SN` | `#DDDDDD`, rata kiri (padding 16 px) |
| Dikirim | 1 fr | `Dikirim` | Jam dikirim, **bold `#7FD4A0`**, rata tengah |
| Moriawase | 1 fr | `Moriawase` + sub `Jam diterima` (14 px) | Jam diterima Moriawase, putih, rata tengah |
| Packing | 1 fr | `Packing` + sub `Jam diterima` (14 px) | Jam diterima Packing, putih, rata tengah |

### 3.4 Panel Antrian Outstanding

Engine yang sudah di-request tapi belum mulai disiapkan, urut dari yang **paling lama** di atas.

- Mengisi seluruh tinggi kolom kanan, bingkai 3 px `#A0A0A0`.
- Header 50 px, latar **`#FFC21A`**, teks `#1A1A1A`: `Antrian Outstanding` (22 px bold) + `{n} unit` (20 px bold).
- Judul kolom 32 px, latar `#1B2A3D`, 16 px bold.
- Kolom: `40px | 1fr | 104px | 64px` → **No · Model · SN · Jam**.
- Baris: tinggi 54 px, teks 20 px. No bold `#FFD54A`, Model bold, SN `#DDDDDD`, Jam `#BBBBBB`.
- Menampilkan **10 baris**. Jika lebih, area baris bisa di-**scroll**.

### 3.5 Data

```json
{
  "engine": { "model": "TF85MLY", "serial": "3RN58S2" },
  "racks": [
    { "no": "27", "qtys": [2, 4, 1, 1, 4], "picked": 5, "ok": true },
    { "no": "28", "qtys": [4, 8, 1, 2, 1], "picked": 2, "ok": false },
    { "no": "29", "qtys": [1, 1, 2, 1, 1], "picked": 0, "ok": false }
  ],
  "queue": [
    { "model": "TF105ML", "serial": "2KD31F5", "time": "08:40" }
  ],
  "sentToday": [
    { "model": "TF75MLY", "serial": "3RN58R9", "sentAt": "08:36", "moriawase": "08:21", "packing": "08:29" }
  ]
}
```

> Di contoh, `picked` adalah jumlah part (dari urutan awal) yang sudah dicentang. Di sistem asli lebih baik memakai status per part.

---

## 4. Kondisi 2 – Kosong (Tidak Ada Permintaan)

Ditampilkan saat **tidak ada engine yang sedang disiapkan** dan **antrian outstanding = 0**.

```
┌──────────────────────────────────────────────────────────────────────┐
│ REQUEST FROM PACKING                  Rabu, 23 Desember 2026 08:20:00│
├─────────────────────────────────────────────┬────────────────────────┤
│                                             │ Antrian Outstanding  0 │
│                                             │ No│Model  │SN     │Jam │
│          TIDAK ADA PERMINTAAN               │                        │
│      Menunggu request dari packing          │   Tidak ada antrian    │
│                                             │                        │
├─────────────────────────────────────────────┤                        │
│ Sudah Dikirim                8 unit hari ini│                        │
│ No│Model  │SN     │Dikirim│Moriawase│Packing│                        │
│ 1 │TF75MLY│3RN58R9│ 08:36 │  08:21  │ 08:29 │                        │
└─────────────────────────────────────────────┴────────────────────────┘
```

### 4.1 Perbedaan dari Kondisi 1

| Bagian | Kondisi kosong |
|---|---|
| Header | Sama |
| Bar engine & kotak rak | **Tidak ditampilkan**, diganti satu panel kosong |
| Sudah Dikirim | **Sama persis** dengan kondisi 1 (posisi, kolom, 5 baris + scroll) |
| Antrian Outstanding | Header jadi **abu-abu** `#2A2A2A`, teks putih, `0 unit`. Judul kolom tetap ada, isi diganti teks `Tidak ada antrian` |

### 4.2 Panel Kosong

- Mengisi area kiri dari bawah header sampai atas panel Sudah Dikirim.
- Bingkai 3 px `#A0A0A0`, latar `#0A0A0A`.
- Isi rata tengah, jarak 14 px:
  - `TIDAK ADA PERMINTAAN`: 60 px bold, putih.
  - `Menunggu request dari packing`: 28 px, 500, `#BBBBBB`.

### 4.3 Antrian Kosong

- Teks `Tidak ada antrian`: 22 px, 500, `#BBBBBB`, rata tengah di area baris.

---

## 5. Aturan Perpindahan Kondisi

| Engine sedang disiapkan | Antrian | Layar yang tampil |
|---|---|---|
| Ada | berapa pun | **Kondisi 1** (header antrian kuning jika > 0, abu-abu + "Tidak ada antrian" jika 0) |
| Tidak ada | 0 | **Kondisi 2 – Kosong** |
| Tidak ada | > 0 | Perlu diputuskan: langsung ambil antrian no. 1 sebagai engine berikutnya, atau tampilkan kondisi kosong dengan antrian terisi |

---

## 6. Catatan Implementasi

- **Scroll di TV:** tidak ada yang memegang mouse di depan TV, jadi list yang lebih dari 10 (antrian) atau 5 (history) sebaiknya **bergulir otomatis** pelan-pelan, atau berganti halaman setiap beberapa detik.
- Data diperbarui otomatis (polling atau WebSocket). Jam berjalan sendiri di sisi klien.
- Jalankan browser dalam mode fullscreen / kiosk.

## 7. Hal yang Belum Diputuskan

- Cara scroll otomatis (bergulir terus atau ganti halaman) dan kecepatannya.
- Kasus "tidak ada engine aktif tapi antrian > 0" (lihat bagian 5).
- Resolusi pasti TV 32": HD 1366 × 768 atau Full HD 1920 × 1080. Jika Full HD, skalakan layout ± ×1.4.

---

## 8. Status Implementasi (23 Des 2026)

Dokumen ini **sudah dikerjakan** di `pages/tv-center.php`, `assets/css/tv.css`, `assets/js/tv-center.js`
dan `api/tv.php` (`view=center`). Versi sebelumnya dari dokumen ini disimpan di riwayat git.

Yang berbeda dari tulisan di atas, dan alasannya:

| Bagian | Di kode | Kenapa |
|---|---|---|
| Jam di header | `HH:MM`, **tanpa detik** | Keputusan user setelah melihat layar terpasang: angka detik yang berkedip di TV dinding menarik mata menjauh dari isi layar. **Dikonfirmasi ulang 23 Des 2026** terhadap dokumen ini, jadi `HH:MM:SS` di bagian 2 memang tidak dipakai. Lihat `docs/tv-screens.md` 5.0 |
| Rak yang tidak dipakai engine ini | Angka diganti `–`, footer kiri `Tidak dipakai`, status `–` | `0 pcs` hijau akan terbaca sebagai "rak ini sudah selesai", padahal tidak ada apa-apa di situ |
| Jam Moriawase / Packing yang belum ada | Tanda `–` abu-abu, bukan sel kosong | Sel kosong di TV terbaca sebagai layar rusak; tanda hubung terbaca sebagai "belum sampai" |
| Scroll otomatis (bagian 6) | **Bergulir pelan dan menyambung**, 4 detik per baris, hanya kalau barisnya lebih dari yang muat | Tidak ada yang memegang mouse; ganti halaman membuat orang yang sedang membaca kehilangan barisnya |
| Bagian 5 baris ketiga ("tidak ada engine aktif tapi antrian > 0") | Panel diam di kiri, antrian kanan tetap terisi | Keadaan ini nyata dan sering. TV tidak menebak engine berikutnya: yang tampil hanya engine yang picker buka sendiri di `/leaktest/py`. Lihat `docs/tv-screens.md` 5.1b |
| Bagian 7 "resolusi pasti" | Dibangun 1366×768 lalu **diskalakan otomatis** ke ukuran layar | Satu halaman yang sama pas di HD maupun Full HD, tidak perlu dipilih sekarang |
| Riwayat kiriman | **Dua card bersebelahan**, lebar sama: `Sudah Dikirim` (masih ada jam yang kosong) dan `Selesai` (Moriawase + Packing dua-duanya sudah terima) | Permintaan user 23 Des 2026. Satu daftar campur membuat orang harus membaca tiga kolom jam dulu sebelum tahu mana yang masih perlu dikejar. Dipisah, card kiri isinya tinggal pekerjaan yang belum beres dan card kanan jadi hitungan hasil hari ini. Header biru vs hijau mengikuti arti warna yang sudah dipakai kotak rak |
| Sub-judul `Jam diterima` di bawah `Moriawase` / `Packing` | Hanya tampil kalau card-nya cukup lebar (≥ 600 px) | Di card setengah lebar, tulisan itu memaksa judul kolom mengecil sampai `Moriawase` terpotong. Nama stasiun lebih penting daripada keterangannya |
| Periode card `Sudah Dikirim` | **Lintas hari**: baris bertahan sampai Moriawase dan Packing dua-duanya terima, berapa hari pun. Header-nya `{n} unit` saja, tanpa keterangan periode | Permintaan user 24 Des 2026: engine yang belum diterima siapa pun tidak berhenti jadi tanggungan saat lewat tengah malam. Kalau dihapus tiap ganti hari, justru yang paling perlu dikejar yang hilang duluan dari layar |
| Periode card `Selesai` | Hari ini, dihitung dari `dest_confirmed_at` (jam Packing terima), bukan dari jam kirim | Supaya engine yang dikirim kemarin dan baru selesai pagi ini **pindah** dari card kiri ke card kanan, bukan hilang dari dua-duanya |
| Tanggal di kolom `Moriawase` / `Packing` | Muncul kalau jam terimanya jatuh di hari yang berbeda dari jam kirim; kalau sehari, jamnya saja | Permintaan user 24 Des 2026. Kalau card-nya lintas hari, `06:30` sendirian bisa terbaca sebagai sore yang sama padahal itu besok paginya. Pembandingnya jam kirim, bukan hari ini, supaya baris itu membaca sama terus — tidak berubah arti besok pagi |
| Tanggal di kolom `Jam` Antrian Outstanding | Muncul kalau request-nya masuk sebelum hari ini | Antrian memang tidak pernah disaring per tanggal — request yang belum dikerjakan tidak berhenti menunggu saat tengah malam — tapi jamnya saja membuat antrian kemarin terbaca seperti request pagi ini. Permintaan user 24 Des 2026 |
| Urutan panel Sudah Dikirim | **Yang pertama dikirim = nomor 1**, di baris paling atas (bagian 3.3 di atas sudah ikut diubah) | Permintaan user 23 Des 2026. Nomor 1 jadi berarti sama di kedua panel: di Antrian Outstanding nomor 1 juga yang paling lama menunggu. Kiriman terbaru pindah ke baris bawah, dan kalau barisnya lebih banyak dari yang muat, panel bergulir sendiri sampai ke situ |
