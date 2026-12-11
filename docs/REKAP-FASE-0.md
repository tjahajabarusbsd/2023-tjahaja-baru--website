# Rekap Fase 0 — THETA

**Tanggal:** 2 Desember 2026  
**Cakupan:** aplikasi konsumen Flutter (`tbmobileapps`) + API Laravel/Backpack (`2023-tjahaja-baru--website`)  
**Sifat dokumen:** ringkasan status untuk internal dan bahan briefing ke bos, bukan PRD.

---

## 1. Kesimpulan

Fase 0 sudah cukup untuk **demo internal end-to-end** pada alur inti: motor, Point, check-in, scan QR, pembuatan dan tukar voucher, serta booking servis (dealer maupun SKY).

Fase 0 **belum siap rilis produksi**. Tiga penghambat utamanya:

1. **Panel kasir/POS belum ada.** Tanpa QR yang dibuat kasir, mesin Point tidak bergerak.
2. **Booking SKY hanya tersimpan di database.** Belum ada antrean CS atau notifikasi otomatis.
3. **Verifikasi identitas dan pengamanan anti-fraud belum dibangun.**

Konten yang belum punya API sengaja ditampilkan sebagai **“segera hadir”** atau diberi label contoh. Tidak ada angka transaksi atau penawaran palsu yang ditampilkan sebagai data nyata.

---

## 2. Yang sudah berfungsi

| Area | Yang sudah jalan | Bukti / catatan |
|---|---|---|
| Akun | Login, registrasi, OTP, profil, ganti nomor HP, FCM token | `AuthController`, `login_screen.dart`, `akun_screen.dart` |
| Beranda | Sapaan, saldo Point, tier, notifikasi, kartu motor, check-in, menu cepat, deal | `theta_home_header.dart`, `beranda_screen.dart` |
| Kartu Motor | Multi-motor, geser kartu, pilih motor, pengingat oli | `beranda_motor_slider.dart`, `OilReminderHelper` |
| My Motor | Daftar motor, registrasi + verifikasi, riwayat servis, detail servis, ulasan | `MyMotorController`, `motor_saya_screen.dart` |
| Detail Servis | Tanggal, kategori, mekanik, **KM (milage)**, paket, part, total biaya | `detail_services_screen.dart`, `milage` dari API eksternal |
| Booking dealer | Form booking, pilih dealer, tanggal/jam, jenis servis, status, batal, pengingat | `BookingServiceController`, `layanan_servis_screen.dart` |
| Booking SKY | Pilih dealer/rumah, peta OpenStreetMap, alamat + patokan, estimasi biaya kunjungan, simpan booking | `SkyVisitFeeService`, `sky_location_picker_screen.dart` |
| Point | Ledger `point_transactions`, batas 1.000/hari, idempoten, saldo, riwayat | `PointService`, `point_screen.dart` |
| Check-in | +5 Point/hari, streak, ikut batas harian | `CheckinController`, `beranda_checkin_card.dart` |
| QR kasir | QR merchant dengan kolom `poin`, scan memberi Point, kuota harian | `QrScanController`, `QrcodeCrudController` |
| Voucher | Katalog tukar dari `rewards`, admin dapat membuat voucher di Backpack, klaim, kode voucher, QR, sekali pakai, scope merchant | `RewardCrudController`, `RewardController`, `VoucherScanLogController`, `voucher_saya_screen.dart` |
| Level | Bronze–Platinum, Point 12 bulan + syarat transaksi/servis | `LoyaltyTierController`, `config/loyalty.php` |
| Katalog motor | Produk baru, detail, order motor (tanpa Point), simulasi kredit, cari dealer | `ProductController`, `produk_screen.dart` |
| Event & notifikasi | Event dealer, check-in QR event, daftar notifikasi | `EventController`, `NotificationController`; check-in event belum memberi Point |

### 2.1 Update 2 Desember 2026 — pembuatan voucher dari admin

Sebelumnya katalog voucher belum bisa dibuat dari panel admin, sehingga tab **Tukar** kosong. Sekarang:

- Route `/admin/reward` dan menu **Rewards** di Backpack sudah aktif.
- Admin dapat membuat katalog voucher dengan merchant, gambar, harga Point, stok, masa berlaku, deskripsi, dan syarat.
- Merchant **wajib** dipilih; promo tidak diperlukan karena voucher terikat ke merchant, bukan ke promo.
- Tipe reward ditampilkan sebagai **Voucher Publik** atau **Voucher Loyalty**.
- `GET /api/v1/rewards` mengirim nama merchant, logo merchant, harga Point, dan stok; jika belum ada reward, API mengembalikan daftar kosong dengan status 200, bukan error.
- Kartu di tab **Tukar** menampilkan logo merchant, nama reward, nama merchant, dan Point.
- Klaim voucher membuat baris `reward_claims` + `kode_voucher`; voucher tampil di **Voucher Saya** pada tab **Aktif**, **Terpakai**, dan **Kedaluwarsa**.
- Alur lama hanya berupa QR promo statis tanpa Point; fitur ini yang mengubahnya menjadi tukar Point → voucher.

**Batas implementasi saat ini:** pemakaian voucher masih lewat kasir yang memindai QR voucher. **Belum ada auto-use** saat konsumen memindai QR kasir. Teks di layar voucher masih menjelaskan target PRD, bukan perilaku aktual.

**Bukti pengujian lokal yang sudah dilakukan:**

- Migrasi Point/check-in/SKY berhasil dijalankan.
- `flutter analyze` bersih (hanya warning lama `_navy` di layar darurat).
- PHP lint seluruh file yang diubah bersih.
- Uji API lokal:
  - check-in pertama `+5`, check-in kedua `409`;
  - scan QR uji `+50`, saldo naik;
  - klaim reward 20 Point → voucher, saldo turun;
  - scan voucher kasir pertama `valid`, kedua `sudah digunakan`;
  - booking SKY tersimpan dengan `type=sky`, `visit_fee=18.000`, `distance_km=3,06`;
  - uji emulator 2 Desember: tab **Tukar** menampilkan 2 reward dengan logo dan nama merchant; klaim reward 1 Point menghasilkan voucher di tab **Aktif**; tab **Terpakai** dan **Kedaluwarsa** menampilkan data uji dengan status yang benar.

**Belum diuji end-to-end:**

- Booking dealer sampai DPACK/N8n produksi.
- Pengambilan `milage` dari API riwayat servis asli (API eksternal tidak mengembalikan data untuk nomor rangka uji lokal).
- Build release, signing, dan deployment produksi.

---

## 3. Yang masih statis / placeholder

| Bagian | Status | Perilaku |
|---|---|---|
| Deal hari ini | **Statis** | Tiga contoh hardcoded di `beranda_deal_section.dart`, diberi label “Contoh tampilan” |
| Banner Kredit Dana Tunai | **Statis** | Copy promosi, klik masuk halaman “segera hadir” |
| Menu Aksesoris | **Placeholder** | `ComingSoonScreen` |
| Menu Apparel | **Placeholder** | `ComingSoonScreen` |
| Motor bekas | **Placeholder** | Tab “Motor bekas” berisi ajakan pasang iklan + stok belum tersedia |
| Komunitas | **Placeholder** | `KomunitasScreen` |
| Kuliner | **Placeholder** | `KulinerScreen` |
| Verifikasi identitas | **Placeholder** | Menu Akun → “segera hadir” |
| Event di Beranda | **Dinonaktifkan** | Blok lama dikomentari, bukan dihapus |
| Section Merchant | **Dinonaktifkan** | Blok lama dikomentari |
| Menu Cepat lama | **Dinonaktifkan** | Diganti menu cepat baru |

Catatan: label “statis” bukan berarti rusak. Ini keputusan sadar agar aplikasi tidak menampilkan penawaran/transaksi palsu sebelum API-nya ada.

---

## 4. Yang belum ada dan menjadi penghambat

| Kebutuhan | Dampak | Prioritas |
|---|---|---|
| Panel kasir web + `pos_point_qrs` | Kasir belum bisa membuat QR per transaksi; Point hanya bisa dari QR admin yang diisi manual | **Kritis** |
| Auto-use voucher saat scan QR konsumen | Teks UI menyebut voucher terpakai otomatis, tetapi backend baru mendukung kasir memindai kode voucher; belum ada pemilihan voucher/`pos_transaction_id` | **Tinggi** |
| Rekonsiliasi POS / pencocokan 95% | Target utama Fase 0 belum bisa dibuktikan | **Kritis** |
| Antrean CS untuk SKY | Booking SKY masuk DB, tetapi tidak ada layar/notifikasi untuk CS menindaklanjuti | **Tinggi** |
| Verifikasi identitas + penyimpanan dokumen privat | Belum sesuai UU PDP; dokumen KTP/KK belum dipindahkan ke disk privat terenkripsi | **Tinggi** |
| Anti-fraud satu akun satu perangkat | Belum ada `user_devices`; Point rawan disalahgunakan | **Tinggi** |
| Job kedaluwarsa Point + FIFO | `expires_at` sudah dicatat, tetapi belum ada job yang menghanguskan/memotong saldo | Sedang |
| Tabel `user_loyalty_states` + job level | Level masih dihitung on-the-fly setiap request | Sedang |
| Referral, misi, deal harian | Belum ada API/UI | Sedang |
| Kolom motor: KM, pajak, KSG | Kartu motor belum bisa menampilkan data kendaraan lengkap | Sedang |
| Release hardening | Release signing, URL produksi, monitoring, backup | **Kritis sebelum rilis** |

---

## 5. Yang harus disampaikan ke bos

1. **Fase 0 sudah bisa didemokan, belum bisa dirilis.**
   Alur motor → Point → QR → voucher → booking servis sudah jalan di lokal. Yang belum adalah komponen operasional dan produksi.

2. **Panel kasir adalah pekerjaan paling kritis.**
   Tanpa panel kasir, kasir tidak bisa membuat QR bernilai transaksi. Artinya mesin Point tidak bergerak di unit. Perlu keputusan: bangun panel sendiri atau integrasi POS lebih dulu.

3. **Target “Point cocok ≥95% dengan POS” belum bisa diukur.**
   Belum ada data POS pembanding. Ini harus jadi kriteria UAT, bukan asumsi.

4. **SKY sudah bisa dipesan, tetapi belum ada proses operasionalnya.**
   Booking hanya tersimpan di `booking_services`. Belum ada antrean CS, penugasan mekanik, atau notifikasi otomatis. Perlu kesepakatan siapa yang memantau dan menghubungi konsumen.

5. **Konten statis memang disengaja.**
   Deal hari ini masih contoh, Aksesoris/Apparel/Dana/Komunitas/Kuliner masih “segera hadir”. Jangan dipresentasikan sebagai fitur live.

6. **Voucher sekarang bisa dibuat dari admin.**
   Route dan menu **Rewards** sudah aktif, dan tab **Tukar** sudah membaca katalog reward. Namun pemakaian voucher masih lewat kasir yang memindai QR voucher. **Auto-use saat konsumen memindai QR kasir belum diimplementasikan**; teks di layar voucher masih menjelaskan target PRD. Perlu keputusan bos: implementasikan auto-use, atau ubah teksnya menjadi “tunjukkan ke kasir” untuk Fase 0.

7. **Perlu keputusan bisnis sebelum rilis:**
   - katalog reward dan stok awal;
   - biaya kunjungan SKY dan radius layanan;
   - masa berlaku serta aturan kedaluwarsa Point;
   - siapa yang menanggung biaya Point per unit;
   - apakah voucher boleh digabung dengan promo kasir.

8. **Perlu keputusan legal/keamanan:**
   - penyimpanan dokumen KTP/KK/BPKB di disk privat;
   - log akses dokumen;
   - aturan satu akun satu perangkat.

9. **Deployment produksi belum dilakukan.**
   Perlu jadwal untuk migrasi database, pengaturan `qrcodes.poin`, release signing, penggantian `API_URL`, monitoring, dan backup.

---

## 6. Rekomendasi 2 minggu berikutnya

1. Bangun panel kasir minimal: login kasir, buat QR nominal, konfirmasi transaksi, laporan harian.
2. Sambungkan QR kasir ke Point dan uji rekonsiliasi terhadap data POS.
3. Putuskan auto-use voucher: implementasikan pemilihan voucher saat scan QR kasir, atau ubah teks UI menjadi instruksi “tunjukkan ke kasir” untuk Fase 0.
4. Buat layar antrean SKY untuk CS + notifikasi WhatsApp/email.
5. Selesaikan verifikasi identitas dan pemindahan dokumen ke disk privat.
6. UAT di 4 unit internal: Kinol, Hawker, Theta Mart, Toko ATK/UMC.
7. Siapkan build release + deployment produksi.

---

## 7. Satu kalimat untuk bos

> “Fase 0 sudah punya alur inti yang bisa didemokan, tetapi belum layak rilis karena panel kasir, antrean SKY, verifikasi identitas, dan deployment produksi belum ada.”
