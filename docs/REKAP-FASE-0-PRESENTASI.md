# THETA Fase 0 — Catatan Presentasi

**Tanggal:** 2 Desember 2026  
**Untuk:** briefing internal / bos  
**Sifat:** ringkasan presentasi, bukan dokumen teknis

> Cara pakai: setiap bagian `## Slide` di bawah ini bisa dijadikan satu halaman PowerPoint. Bagian *Poin bicara* adalah catatan pembicara, bukan teks yang harus dimasukkan semua ke slide.

---

## Slide 1 — Cover

**THETA Fase 0**  
Status pengembangan dan keputusan yang dibutuhkan

Desember 2026

*Poin bicara:*  
“Fase 0 sudah sampai tahap bisa didemokan. Presentasi ini menjelaskan apa yang sudah jalan, apa yang masih contoh, dan keputusan apa yang perlu diambil sebelum rilis.”

---

## Slide 2 — Ringkasan dalam satu menit

- Fase 0 **sudah bisa didemokan end-to-end**.
- **Belum siap rilis produksi.**
- Tiga penghambat utama:
  1. Panel kasir belum ada.
  2. Operasional booking SKY belum ada.
  3. Verifikasi identitas dan keamanan data belum selesai.
- **Kabar baik:** voucher sekarang sudah bisa dibuat admin dan ditukar konsumen.

*Poin bicara:*  
“Jangan presentasikan ini sebagai aplikasi siap rilis. Ini adalah fondasi yang sudah berjalan, dengan beberapa komponen operasional yang masih harus dibangun.”

---

## Slide 3 — Apa yang berubah dari model lama

| Model lama | Model THETA |
|---|---|
| QR promo statis di merchant | QR + Point + voucher |
| Konsumen scan QR, langsung dapat hadiah | Konsumen mengumpulkan Point, lalu menukar voucher |
| Tidak ada saldo Point | Ada saldo, riwayat, dan level |
| Tidak ada voucher milik konsumen | Voucher masuk ke menu **Voucher Saya** |

*Poin bicara:*  
“Perubahan besarnya bukan sekadar tampilan. Kita pindah dari promo sekali scan menjadi hubungan berulang: belanja, kumpulkan Point, tukar voucher, kembali belanja.”

---

## Slide 4 — Yang sudah berjalan

- **Akun:** login, daftar, OTP, profil, ganti nomor HP.
- **Beranda:** kartu motor, saldo Point, level, check-in, notifikasi.
- **My Motor:** multi-motor, riwayat servis, detail servis.
- **Booking servis:** dealer dan SKY; SKY sudah memakai peta, alamat, patokan rumah, dan estimasi biaya kunjungan.
- **Point:** saldo, riwayat, check-in harian, scan QR merchant.
- **Voucher:** pembuatan katalog oleh admin, tukar Point, QR voucher, status aktif/terpakai/kedaluwarsa.
- **Katalog motor:** motor baru, detail, simulasi kredit, order motor, cari dealer.
- **Event dan notifikasi:** event dealer dan check-in event.

*Poin bicara:*  
“Semua ini sudah dicoba di lokal dan emulator, bukan hanya desain.”

---

## Slide 5 — Update terbaru: voucher sudah bisa dibuat

**Sebelumnya:** tab Tukar kosong karena katalog voucher belum bisa dibuat dari admin.

**Sekarang:**

- Admin punya menu **Rewards**.
- Admin bisa membuat voucher: merchant, gambar, harga Point, stok, masa berlaku, syarat.
- Tab **Tukar** menampilkan logo merchant, nama reward, nama merchant, dan Point.
- Setelah ditukar, voucher masuk **Voucher Saya**.
- Tiga tab voucher sudah berfungsi: **Aktif**, **Terpakai**, **Kedaluwarsa**.

**Yang perlu diketahui:** merchant wajib dipilih. Promo tidak diperlukan karena voucher terikat ke merchant.

*Poin bicara:*  
“Ini fitur baru yang sebelumnya tidak ada. Konsumen sekarang benar-benar bisa menukar Point dan melihat vouchernya.”

---

## Slide 6 — Yang masih contoh atau belum aktif

| Bagian | Status |
|---|---|
| Deal Hari Ini | **Contoh statis**, bukan data live dan bukan acak dari reward |
| Banner Dana Tunai | **Contoh statis** |
| Aksesoris, Apparel | Halaman “segera hadir” |
| Motor bekas | Belum ada stok |
| Komunitas | Halaman “segera hadir” |
| Kuliner | Halaman “segera hadir” |
| Verifikasi identitas | Belum aktif |
| Section Event dan Merchant di Beranda | Dinonaktifkan sementara |

*Poin bicara:*  
“Konten contoh ini disengaja. Kita tidak ingin menampilkan penawaran atau angka transaksi palsu sebagai data nyata.”

---

## Slide 7 — Kenapa dashboard admin belum bisa jadi panel kasir

Dashboard admin saat ini cocok untuk **back-office**, belum untuk kasir.

| Bisa | Belum bisa |
|---|---|
| Membuat merchant | Membuat transaksi dengan nominal |
| Membuat katalog voucher | Menghitung diskon |
| Membuat QR promo | Memindai voucher konsumen |
| Melihat log scan | Menutup kasir dan laporan harian |

Alasannya:

- Login admin bukan login kasir.
- Kasir bisa melihat data seluruh unit, bukan hanya unitnya.
- Tidak ada nominal transaksi, jadi Point dan voucher tidak bisa dihitung dengan benar.
- Tidak ada proses batal transaksi dan pengembalian voucher.

*Poin bicara:*  
“Dashboard yang ada jangan diberikan ke kasir. Itu bukan alat kerja kasir, dan berisiko dari sisi akses data.”

---

## Slide 8 — Voucher: siapa yang memindai QR?

| PRD / Pitch | Aplikasi dan draft saat ini |
|---|---|---|
| Kasir membuat QR transaksi | Teks voucher: **“Tunjukkan QR ini ke kasir.”** |
| Konsumen memindai QR kasir | Teks lain: **“Terpakai otomatis saat kamu Scan QR.”** |
| Voucher otomatis terpakai di unit yang sesuai | Sistem saat ini: kasir yang mengirim kode voucher |

**Pertanyaan untuk bos:**

> Alur mana yang dimaksud untuk Fase 0?

*Poin bicara:*  
“Di dokumen dan di layar ada dua arah yang berbeda. Ini yang perlu diputuskan, bukan dianggap sudah selesai.”

---

## Slide 9 — Pertanyaan yang perlu dijawab

1. Fase 0 memakai alur yang mana:
   - konsumen memindai QR kasir,
   - kasir memindai QR konsumen,
   - atau kedua-duanya?

2. Kalau konsumen yang memindai:
   - QR kasir dibuat per transaksi atau QR merchant statis?
   - Apakah QR harus membawa nominal belanja?

3. Kalau kasir yang memindai:
   - kasir memindai dengan alat apa, karena aplikasi merchant belum dianggap ada?
   - Apakah cukup input kode manual?

4. Voucher dipilih otomatis oleh sistem, atau konsumen melihat dan mengonfirmasi dulu?

5. Kalau konsumen punya lebih dari satu voucher, voucher mana yang dipakai?

6. Apakah kata **“otomatis”** berarti tanpa konfirmasi konsumen, atau setelah konsumen menyetujui?

7. Apa teks yang harus dipasang di layar voucher selama alur ini belum final?

*Poin bicara:*  
“Saya tidak mengusulkan arah pada slide ini. Ini keputusan bisnis dan operasional yang perlu ditetapkan lebih dulu.”

---

## Slide 10 — Yang belum ada dan menjadi penghambat

| Kebutuhan | Dampak |
|---|---|
| Panel kasir dan QR per transaksi | Point tidak bergerak di unit; voucher belum bisa otomatis |
| Pencocokan dengan POS | Target “Point cocok ≥95%” belum bisa diukur |
| Antrean CS untuk SKY | Booking masuk, tetapi belum ada yang menindaklanjuti |
| Verifikasi identitas | Belum sesuai kebutuhan perlindungan data |
| Satu akun satu perangkat | Belum ada pengamanan anti-fraud |
| Deployment produksi | Belum ada jadwal rilis, signing, monitoring, backup |

*Poin bicara:*  
“Yang paling kritis adalah panel kasir. Tanpa itu, mesin Point belum bisa dipakai di lapangan.”

---

## Slide 11 — Keputusan yang perlu diambil

1. **Panel kasir:** bangun sendiri atau integrasi dengan POS yang sudah ada?
2. **Voucher otomatis:** bangun fitur auto-use, atau ubah teks menjadi “tunjukkan ke kasir” untuk Fase 0?
3. **Point dari transaksi:** dihitung sebelum atau sesudah diskon voucher?
   - Rekomendasi: sesudah diskon, agar biaya Point lebih terkendali.
4. **Voucher dan promo:** boleh digabung atau tidak?
   - Rekomendasi: tidak.
5. **Operasional SKY:** siapa yang memantau booking dan menghubungi konsumen?
6. **Verifikasi identitas:** kapan mulai dan siapa yang bertanggung jawab?
7. **Anggaran Point:** siapa yang menanggung biaya Point per unit?

*Poin bicara:*  
“Keputusan nomor satu dan dua menentukan apakah Fase 0 bisa masuk uji lapangan atau masih berhenti sebagai demo.”

---

## Slide 12 — Rencana 2 minggu ke depan

1. Bangun panel kasir minimal: login kasir, transaksi, QR, diskon, laporan harian.
2. Hubungkan QR kasir ke Point dan voucher.
3. Putuskan auto-use voucher atau perbaiki teksnya.
4. Siapkan antrean SKY untuk CS.
5. Selesaikan verifikasi identitas dan pengamanan dokumen.
6. Uji di 4 unit internal: Kinol, Hawker, Theta Mart, Toko ATK/UMC.
7. Siapkan build release dan deployment.

*Poin bicara:*  
“Urutannya tidak boleh dibalik. Panel kasir dulu, baru auto-use voucher, baru uji lapangan.”

---

## Slide 13 — Penutup

> **Fase 0 sudah punya alur inti yang bisa didemokan, tetapi belum layak rilis karena panel kasir, operasional SKY, verifikasi identitas, dan deployment produksi belum ada.**

Langkah berikutnya:

- setujui prioritas panel kasir;
- putuskan aturan Point dan voucher;
- tentukan pemilik operasional SKY;
- jadwalkan uji lapangan di 4 unit internal.

*Poin bicara:*  
“Kita tidak kekurangan ide fitur. Yang kita butuhkan sekarang adalah keputusan operasional dan urutan pengerjaan.”

---

## Catatan untuk pembuatan PowerPoint

- Gunakan **satu pesan utama per slide**.
- Hindari istilah teknis seperti nama tabel, endpoint, atau nama file.
- Gunakan warna status:
  - **Hijau:** sudah berjalan.
  - **Kuning:** contoh / belum aktif.
  - **Merah:** penghambat / butuh keputusan.
- Jangan menampilkan angka transaksi atau penawaran contoh sebagai data nyata.
- Jika menampilkan screenshot, gunakan screenshot aplikasi dengan data uji dan beri label **“data uji”**.
- Untuk slide 8–9, tampilkan dua arah alur sebagai pertanyaan, bukan sebagai rekomendasi:
  - **PRD/Pitch:** kasir buat QR → konsumen scan.
  - **Aplikasi saat ini:** konsumen tunjukkan QR voucher → kasir scan.
  - **Pertanyaan:** alur mana yang dipakai untuk Fase 0?
