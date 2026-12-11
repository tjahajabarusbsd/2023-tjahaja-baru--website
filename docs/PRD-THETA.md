# PRD — Aplikasi Konsumen THETA

**Teman Hemat, Enak, Terpercaya, Andal**

| Item | Keterangan |
|---|---|
| Versi dokumen | 1.0 (draft untuk direview) |
| Tanggal | 30 November 2026 |
| Sumber produk | `261129-ThetaApp-Pitch.pdf` — Juklak & Pitch, Grup Theta / CV. Tjahaja Baru, Desember 2026 |
| Basis proyek | Backend: `D:\Website-TB\2023-tjahaja-baru--website` (Laravel + Backpack, API `v1`)<br>Mobile: `D:\Mobile Apps\tbmobileapps-adi\tbmobileapps` (Flutter, package `tjahajabaru`, app "TB One") |
| Pemilik produk | Tim Aplikasi (IT) Grup Theta |
| Pemangku kepentingan | Marketing/CRM, Keuangan, Kepala Unit (Kinol, Hawker, Theta Mart, Toko ATK/UMC, Dealer, Theta Mokas), Legal & Kepatuhan BPR, Tim Konten Kuliner |
| Status | Draft — menunggu persetujuan scope Fase 0 |

**Cara membaca:** Bagian 1–4 menjelaskan *mengapa* dan *untuk siapa*. Bagian 5–6 adalah audit kode nyata dan keputusan arsitektur. Bagian 7–13 adalah spesifikasi yang bisa langsung dipecah menjadi tiket. Bagian 14–18 adalah model data, API, keamanan, dan metrik. Lampiran memetakan setiap fitur ke file/endpoint yang sudah ada.

---

## 1. Ringkasan Eksekutif

THETA adalah aplikasi konsumen baru Grup Theta yang menggantikan "TB One". Masalah yang diselesaikan jujur dan spesifik: aplikasi lama hanya dibuka 2–4 kali setahun, yaitu saat servis motor. Tidak ada alasan harian untuk membukanya, dan tidak ada alur yang mengarahkan konsumen ke unit usaha grup.

THETA memberi lima alasan harian lewat lima pilar:

| Pilar | Janji ke konsumen | Unit yang diuntungkan |
|---|---|---|
| **T**eman | Klub, touring, event, misi mingguan | Dealer, komunitas, seluruh unit |
| **H**emat | Point dari setiap belanja, Voucher Saya, deal harian | Kinol, Hawker, Theta Mart, Toko ATK |
| **E**nak | Menu & rumah makan terbaik Sumbar, ulasan berstruk | Kinol, Hawker, merchant kuliner luar |
| **T**erpercaya | Motor baru & bekas, kredit dana tunai BPR resmi | Dealer, Theta Mokas, BPR Tjahaja Baru |
| **A**ndal | Kartu Motor, booking servis dealer/SKY, aksesoris | Bengkel, dealer, CS |

Keputusan produk yang mengikat seluruh dokumen ini:

1. **Nama tampilan berubah menjadi THETA.** Nama paket tetap `com.tjahajabaru.app`. Tidak ada migrasi akun karena TB One belum beroperasi untuk konsumen.
2. **Point adalah mata uang internal** (1 Point = Rp 10) dengan buku besar (ledger) sebagai sumber kebenaran, bukan kolom saldo.
3. **Scan QR di kasir adalah inti alasan harian**, dipasang di tombol tengah navigasi yang sudah ada.
4. **Peluncuran bertahap 4 fase** (Des 2026 – Okt 2027) dengan gerbang kualitas, bukan tanggal semata.

---

## 2. Latar Belakang & Masalah

### 2.1 Diagnosis dari pitch

- Konsumen hanya butuh servis 2–4 kali setahun. Di luar itu aplikasi tidak punya alasan untuk dibuka.
- Fitur booking servis sudah benar, tetapi belum punya keunggulan dibanding aplikasi Yamaha yang juga punya booking.
- Merchant luar sulit diajak kerja sama pada tahap awal. Karena itu program dimulai dari unit grup sendiri agar biaya Point berupa biaya pokok barang, bukan uang tunai keluar.
- Poin lama tidak terasa manfaatnya karena tidak bisa ditukar di semua unit.

### 2.2 Masalah teknis yang ditemukan di basis proyek (ringkas)

Audit kode (detail di Bagian 5) menemukan bahwa **kerangka produk sudah ada, tetapi mesin ekonominya belum**:

- Pemindaian QR hanya memvalidasi promo/voucher sekali pakai. **Tidak ada perolehan Point dari transaksi.**
- Saldo poin disimpan sebagai kolom (`user_public_profiles.total_points`, `lifetime_points`) tanpa ledger, tanpa kedaluwarsa, tanpa pembalikan.
- Endpoint `GET /v1/vouchers` mengembalikan **data dummy hardcoded**, bukan voucher milik pengguna.
- Layar Voucher, Rewards, Membership, dan Aktivitas sudah dibuat di Flutter tetapi **tidak terhubung ke menu mana pun** (kode mati).
- Level memakai `config/loyalty.php` dengan ambang *lifetime points* dan nama "Basic", bukan aturan 12 bulan + syarat transaksi + nama "Bronze".
- Penanda `merchants.is_internal` ada di model dan request, tetapi **field admin dinonaktifkan** dan tidak diekspos API — sehingga label "Mitra Grup" belum mungkin ditampilkan.
- Dokumen identitas (KTP/KK) disimpan di disk `uploads` yang berakar di `public/uploads`, sehingga file dapat diakses langsung lewat URL tanpa enkripsi maupun otorisasi — bertentangan dengan janji "data konsumen aman".
- SKY (servis di rumah) hanya ada sebagai form website dengan notifikasi WhatsApp, **belum ada di API mobile**.
- Katalog `/v1/products` sebenarnya adalah katalog **motor** (kategori → grup → varian). Belum ada entitas untuk aksesoris/apparel.
- Belum ada entitas klub, misi, referral, kuliner, motor bekas, taksiran, atau pengajuan BPR di sisi mobile API.

---

## 3. Tujuan & Non-Tujuan

### 3.1 Tujuan (12 bulan pertama)

| # | Tujuan | Ukuran |
|---|---|---|
| G1 | Memberi alasan membuka aplikasi setiap hari | Pengguna aktif bernilai per minggu naik 4 minggu berturut-turut (target angka diisi manajemen) |
| G2 | Mengarahkan belanja ke unit grup | Transaksi QR Point per unit per bulan; minimal 1 scan/akun/bulan di 4 unit internal |
| G3 | Membuat Point terasa | ≥ 60% pengguna aktif memiliki ≥ 1 voucher aktif atau penukaran dalam 90 hari |
| G4 | Menjaga kepercayaan data & uang | Kecocokan Point dengan data POS ≥ 95% saat audit bulanan; biaya Point terkendali vs anggaran |
| G5 | Menambah retensi bengkel | Servis tepat waktu (pengingat oli/STNK) naik; booking dari aplikasi tercatat per dealer |

### 3.2 Non-tujuan (di luar lingkup PRD ini)

- Payment gateway / pembayaran langsung di aplikasi. Pembayaran tetap di kasir; event dibayar ke rekening penyelenggara.
- Pengiriman/logistik sendiri. Pengiriman aksesoris memakai ekspedisi dealer.
- Aplikasi merchant terpisah. Panel kasir cukup berbasis web (responsif tablet).
- e-KYC otomatis. Verifikasi KTP tetap manual oleh admin sampai dinyatakan siap.
- Program Duta Theta. Dihapus; penggantinya hanya referral pengguna.
- Pemberian Point untuk pengajuan pinjaman BPR. Dilarang secara produk.

---

## 4. Pengguna & Kebutuhan

### 4.1 Persona utama

| Persona | Konteks | Kebutuhan utama | Pemicu membuka aplikasi |
|---|---|---|---|
| **Pemilik motor harian** (Uda Fikri, NMAX) | Commuter, servis 3–4x/tahun | Pengingat oli & pajak, booking cepat, poin belanja | Scan QR kasir, cek poin, deal hari ini |
| **Pencari makan** (keluarga muda Padang) | Memutuskan makan siang/malam | Peringkat menu terdekat, harga asli, ulasan jujur | Cari "sate terenak", baca ulasan |
| **Anggota komunitas** (klub motor Sumbar) | Touring bulanan | Event, check-in QR, klub resmi | Misi mingguan, event, touring |
| **Pembeli motor** (cash/kredit) | Transaksi besar, butuh rasa aman | Harga OTR, simulasi, hubungi dealer, motor bekas terinspeksi | Bandingkan model, minta taksiran |
| **Karyawan unit** (kasir, sales, CS) | Melayani konsumen di lapangan | Alat kerja 1 layar: buat QR Point, terima voucher, catat servis | Setiap transaksi |

### 4.2 Tingkat verifikasi akun (3 tingkat)

| Tingkat | Syarat | Bisa apa | Tidak bisa |
|---|---|---|---|
| **Dasar** | Nomor HP + OTP (WhatsApp) | Tukar Point, booking servis, kuliner, event, Hubungi Dealer | Referral STU, pasang iklan motor bekas, admin klub, tukar Point besar, pengajuan BPR |
| **Terverifikasi** | Foto KTP + swafoto memegang KTP, dicek manual admin | + Referral STU, iklan motor bekas, admin klub, penukaran bernilai besar | Pengajuan pembiayaan |
| **Pembiayaan** | + KK, BPKB, dokumen usaha | + Pengajuan kredit dana tunai BPR | — |

Aturan: usia minimal 18 tahun; KTP + swafoto **tidak pernah** tampil ke kasir atau sales; staf hanya melihat status "Terverifikasi".

---

## 5. Audit Basis Proyek

### 5.1 Backend (Laravel + Backpack)

Stack: Laravel dengan guard `user_public` (konsumen) dan `user_merchant` (merchant), admin Backpack pada guard `users`; semua endpoint di bawah `routes/api.php` prefix `v1`; envelope respons `{status, code, message, data}` dari `App\Helpers\ApiResponse`; OTP via WhatsApp (`OtpService` → `WhatsAppService`).

| Modul | Bukti di kode | Status | Kesenjangan terhadap pitch |
|---|---|---|---|
| Auth HP + OTP | `AuthController`, `OtpController`, `PasswordController`, tabel `user_publics`, `user_identities` (provider phone/google/facebook) | **Ada** | Belum ada device binding 1 akun 1 perangkat; verifikasi KTP belum ada |
| Profil & akun | `UserController::getAccount`, `user_public_profiles` | **Ada** | Field verifikasi tidak ada; foto identitas ber-URL publik |
| Kartu Motor | `MyMotorController`, tabel `nomor_rangkas` (nomor rangka, plat, model, KTP, KK, status_verifikasi), riwayat servis dari API eksternal | **Ada (1 motor)** | Belum multi-motor per tab; belum kolom km, tanggal pajak STNK, status KSG, interval oli |
| Booking servis | `BookingServiceController`, `booking_services`, `BookingCancelPolicy` (cutoff jam, commit `dc2ee25`), `ServiceReminderService` (60/30/15 menit), integrasi n8n ke sistem dealer | **Ada** | Belum ada tipe SKY + biaya kunjungan + berbagi lokasi; katalog menu layanan belum diekspos ke app |
| SKY | `SkyController` (web), `sky_submissions` | **Sebagian** | Hanya form website, kirim WhatsApp; `user_id` mengacu ke tabel `users`, bukan `user_publics` |
| Katalog motor baru | `ProductController` (`/products` = kategori → grup → varian), `GroupProductSpec`, `Variant` (`is_recommended`) | **Ada** | Perlu label harga OTR & "Hubungi Dealer" yang konsisten |
| Simulasi kredit | `CreditSimulationController`, `credit_tenors` | **Ada** | — |
| Order motor (STU) | `OrderMotorController`, `order_motors` | **Ada** | Belum terhubung ke referral STU / Prospek Bintang |
| Dealer | `DealerController`, `dealers` (lat/lng, `is_booking_service_available`) | **Ada** | Belum ada jam operasional/radius untuk SKY |
| Event + check-in QR | `EventController`, `events` (`checkin_token` `EVT-<uuid>`), `event_checkins` (unik event+user), `EventCheckinService` | **Ada** | Belum klub, pendaftaran berbayar, misi |
| Promo & QR promo | `QrScanController`, `qrcodes` (sekali per user, kuota harian, jam/hari aktif, tipe kode/link), `qr_scan_logs` | **Ada** | **Tidak memberi Point**; semantik kupon, bukan QR per transaksi |
| Reward & voucher | `Reward`, `RewardClaim` (`kode_voucher`, `expires_at`, status), `VoucherScanLog`, guard `user_merchant` | **Sebagian** | `VoucherController` mengembalikan **data dummy**; tidak ada kaitan ke transaksi/merchant tertentu; masa berlaku 7 hari, pitch minta 12 bulan |
| Loyalitas/level | `config/loyalty.php` (Basic/Silver/Gold/Platinum berbasis lifetime points), `LoyaltyService`, `LoyaltyTierController` | **Sebagian** | Tidak sesuai pitch: Bronze, jendela 12 bulan, syarat transaksi & servis, multiplier, masa jaminan 12 bulan |
| Riwayat aktivitas poin | `ActivityController`, `activity_logs` (polymorphic, `points`) | **Ada (tulis manual)** | Hanya ditulis saat klaim reward; tidak ada pencatatan perolehan |
| Notifikasi | `notifications` (source polymorphic, category, reminder_stage), FCM token di `user_publics` | **Ada** | Satu token per akun; perlu tabel perangkat |
| Feature gate | `FeatureStatus`, `AppConfigController`, middleware `feature:qr_scan`, `FeatureMaintenanceDialog` di app | **Ada** | Perlu key baru per modul agar rollout bertahap tanpa rilis app |
| Merchant/unit | `Merchant` (`is_internal`, `thumbnail`, `bank_accounts`), `MerchantController` | **Sebagian** | `is_internal` tidak diekspos API & field admin dikomentari |
| Review | `reviews` (konten produk: `group_id`, `thumbnail`, `uri`) | **Bukan untuk ini** | Tabel ini konten editorial, bukan ulasan pengguna berstruk |
| Aksesoris & apparel | — | **Belum ada** | Perlu katalog + order terpisah dari katalog motor |
| Kuliner | — | **Belum ada** | Perlu tempat, menu, ulasan struk, OCR, peringkat radius 20 km |
| Klub / misi / referral | — | **Belum ada** | — |
| Motor bekas / taksiran | — | **Belum ada** | — |
| BPR dana tunai | `pinjaman_dana` (form lama, FK ke `users`) | **Legacy** | Perlu entitas pengajuan baru yang terikat `user_publics` + status + dokumen |
| Analitik aktivitas bernilai | — | **Belum ada** | Perlu event bermakna untuk KPI Fase 0 |

### 5.2 Mobile (Flutter)

Konvensi yang harus dipertahankan: struktur `lib/model`, `lib/infrastructur` (service HTTP), `lib/application` (Provider), `lib/presentation/screens`, widget per layar; font Poppins (Regular/SemiBold/Bold); header gradient navy `#002E8A`; state `provider`; token di SharedPreferences key `token`; teks UI berbahasa Indonesia.

| Area | Bukti di kode | Status | Catatan |
|---|---|---|---|
| Navigasi utama | `main_screen.dart` (5 slot), `navigation_widget.dart` (4 item + FAB Scan tengah, label Inggris: Home/Product/My Motor/Account) | **Ada** | Label perlu Indonesia; slot kosong indeks 2 adalah FAB Scan |
| Beranda | `beranda_screen.dart`: header, Kartu Motor Saya, quick menu (Booking, Dealer, Darurat), slider motor, event, merchant (disembunyikan) | **Ada** | Belum ada kartu Point/level, deal hari ini, misi |
| Katalog motor | `produk_screen.dart`, `detail_produk_screen.dart`, `simulasi_kredit_screen.dart`, `form_pemesanan_screen.dart` | **Ada** | — |
| Kartu Motor | `motor_saya_screen.dart`, `registrasi_motor_screen.dart`, `oil_reminder_helper.dart` | **Ada** | Guard hanya 1 motor valid (`MotorStatusHelper.getValidMotor`) |
| Booking servis | `layanan_servis_screen.dart`, `booking_baru_tab.dart`, `status_booking_tab.dart`, `detail_services_screen.dart` | **Ada** | Belum ada opsi SKY |
| Scan QR | `scanqr_screen.dart`, `qr_manually_screen.dart`, `scan_success_screen.dart`, `event_checkin_success_screen.dart` | **Ada** | Sukses scan hanya menampilkan promo; belum ada tampilan Point masuk "tertunda" |
| Event | `event_screen.dart`, `detail_event_screen.dart` (check-in QR) | **Ada** | — |
| Voucher | `akun/voucher_screen.dart`, `detail_voucher_screen.dart` | **Ada, tidak terpakai** | Tidak ada entri menu; data dari endpoint dummy |
| Rewards | `akun/rewards_screen.dart`, `detail_rewards_screen.dart` | **Ada, tidak terpakai** | — |
| Membership | `akun/membership_screen.dart` | **Ada, tidak terpakai** | Warna tier hardcoded di layar |
| Aktivitas poin | `aktivitas/aktivitas_screen.dart` | **Ada, tidak terpakai** | — |
| Akun | `akun_screen.dart` hanya: Profil Saya, Pengaturan, Bantuan, Keluar | **Ada** | Perlu Voucher Saya, Point & Level, Referral, Verifikasi |
| Notifikasi | `notifikasi_screen.dart`, `detail`, `controller`, FCM | **Ada** | — |
| Darurat | `darurat/*` | **Ada** | Tidak ada di pitch; dipertahankan sebagai fitur pendukung |
| Onboarding | `onboarding_screen.dart`, `splash_screen.dart` | **Ada** | Perlu materi ulang bermerek THETA |

**Kesimpulan audit:** sekitar 60% kerangka Fase 0 (auth, motor, booking, katalog, event, notifikasi, feature gate, desain sistem) sudah ada dan dapat dipakai ulang. Yang harus **dibangun baru** adalah mesin Point (ledger, aturan, QR kasir, rekonsiliasi) dan lapisan "Voucher Saya" yang benar-benar bekerja. Kuliner, klub, motor bekas, dan BPR adalah modul baru pada fase berikutnya.

---

## 6. Prinsip Produk & Keputusan Arsitektur

| # | Keputusan | Alasan | Konsekuensi |
|---|---|---|---|
| A1 | **Ledger Point sebagai sumber kebenaran** (`point_transactions`), saldo dihitung/di-cache | Butuh pending → aktif → reversal → kedaluwarsa, dan audit vs POS | Kolom `total_points`/`lifetime_points` jadi cache/legacy, bukan tempat menulis |
| A2 | **QR kasir adalah entitas baru** (`pos_point_qrs` + `pos_transactions`), bukan `qrcodes` | `qrcodes` adalah kupon promo statis dengan semantik "sekali per user"; QR Point harus sekali pakai per transaksi, berbatas waktu, dan membawa nominal | Endpoint scan memakai *dispatcher prefix*: `POS-`, `EVT-`, sisanya promo lama |
| A3 | **Unit usaha = `merchants` + `is_internal`** | Tabel, admin, dan relasi reward sudah ada; tidak perlu tabel unit baru | `is_internal` harus diaktifkan kembali di admin dan diekspos API + label "Mitra Grup" |
| A4 | **Aturan Point & level disimpan di DB, di-seed dari config** | Keuangan & Marketing harus bisa mengubah nilai tanpa deploy | Tabel `point_rules`, `loyalty_levels`; config hanya nilai awal |
| A5 | **Voucher memakai ulang `rewards` + `reward_claims`** | Sudah ada katalog, klaim, kode voucher, log scan merchant | Perbaiki `VoucherController`, tambah status pemakaian & pengait transaksi |
| A6 | **Rekonsiliasi POS dua mode** | Unit belum tentu punya POS terintegrasi | Mode A panel kasir (Fase 0), Mode B integrasi POS (Fase 1+) |
| A7 | **Feature gate per modul** | Rollout bertahap per unit tanpa rilis app | Tambah key `theta_point`, `theta_kuliner`, `theta_bekas`, `theta_bpr`, `theta_clubs`, `theta_deals`, `theta_missions`, `referral` |
| A8 | **Dokumen identitas pindah ke disk privat terenkripsi** | Kewajiban UU PDP & janji pitch | Kolom path + signed URL, akses berbasis peran, log akses |
| A9 | **Satu akun satu perangkat** (`user_devices`) | Kontrol anti-kecurangan yang diminta pitch | Device ID dikirim saat register; perubahan perangkat butuh verifikasi |
| A10 | **Tidak ada migrasi akun** | TB One belum rilis konsumen | Rilis THETA sebagai versi baru dengan nama tampilan/ikon baru |

---

## 7. Ruang Lingkup per Fase

### 7.1 Ringkasan fase (mengikuti jadwal pitch)

| Fase | Periode | Tema | Isi utama | Gerbang keluar |
|---|---|---|---|---|
| **Fase 0** | Des 2026 – Jan 2027 | Fondasi | Kartu Motor (multi-motor) + booking dealer/SKY, katalog motor baru, **Point + Voucher Saya**, **Scan QR di 4 unit internal**, panel kasir, verifikasi identitas dasar | Pengguna aktif bernilai naik 4 minggu berturut-turut; uji keamanan lulus; Point cocok ≥95% dengan POS |
| **Fase 1** | Feb – Apr 2027 | Kuliner & Komunitas | Menu & rumah makan (radius 20 km), ulasan berstruk + OCR, klub & touring, aksesoris & apparel, referral motor baru | Moderasi ulasan stabil; 200–300 menu terisi; retensi mingguan naik |
| **Fase 2** | Mei – Jul 2027 | Motor bekas | Stok dealer + iklan pengguna, taksiran & tukar tambah, verifikasi identitas tingkat penuh | Uji penetrasi dokumen identitas lulus; persetujuan Legal |
| **Fase 3** | Agu – Okt 2027 | BPR & merchant luar | Formulir Kredit Dana Tunai ke BPR, merchant kuliner luar grup | Persetujuan kepatuhan BPR/OJK |

### 7.2 Fase 0 — rincian dalam/luar

**Dalam lingkup (harus selesai):**

1. Rebrand tampilan: nama THETA, ikon, onboarding, splash, teks 5 pilar.
2. Navigasi 5 slot dengan label Indonesia: **Beranda, Jelajah, Scan, Motor, Akun**. *Catatan: pada Fase 0 slot "Jelajah" berisi katalog motor; pada Fase 1 berubah menjadi Kuliner dan katalog motor pindah ke tab Motor — lihat 8.1.*
3. Kartu Motor multi-motor: tambah motor, tab per motor, riwayat servis, pengingat oli, pajak STNK.
4. Booking servis dealer + **SKY** (servis di rumah) dengan biaya kunjungan dan berbagi lokasi.
5. Katalog motor baru + simulasi kredit + Hubungi Dealer (sudah ada, dirapikan).
6. **Point**: ledger, aturan perolehan, batas harian, kedaluwarsa 12 bulan, riwayat.
7. **Level** Bronze/Silver/Gold/Platinum sesuai pitch (dapat dimulai tanpa benefit penuh; multiplier & benefit diaktifkan Fase 1).
8. **Voucher Saya**: katalog penukaran, klaim, QR voucher, status aktif/terpakai/kadaluarsa.
9. **Scan QR kasir**: pembuatan QR per transaksi oleh kasir, klaim Point, status tertunda → aktif, pemakaian voucher otomatis.
10. **Panel kasir web** untuk 4 unit internal (Kinol, Hawker, Theta Mart, Toko ATK/UMC).
11. Verifikasi identitas tingkat Dasar & Terverifikasi (antrean admin).
12. Feature gate per modul + dashboard metrik Fase 0.

**Di luar lingkup Fase 0:** deal harian & misi mingguan (Fase 1, tapi skema disiapkan), klub, touring berbayar, kuliner, ulasan struk, aksesoris, referral, motor bekas, BPR.

> **Ketergantungan kritis Fase 0:** panel kasir dan kebiasaan kasir. Tanpa QR dibuat di kasir, seluruh mesin Point tidak bergerak. Karena itu panel kasir dan pelatihan kasir adalah *deliverable* Fase 0, bukan tambahan.

---

## 8. Arsitektur Informasi & Navigasi Mobile

### 8.1 Navigasi utama (5 slot, FAB Scan tetap di tengah)

| Slot | Tab | Isi | Fase |
|---|---|---|---|
| 0 | **Beranda** | Sapaan, kartu Point+level, deal hari ini (F1), misi (F1), Kartu Motor ringkas, event/touring, shortcut (booking, dealer, darurat) | 0 |
| 1 | **Jelajah** | Fase 0: katalog motor baru + simulasi + Hubungi Dealer. Fase 1: berubah menjadi **Kuliner** (tempat, peringkat menu, ulasan) dengan akses katalog motor dari dalam | 0/1 |
| — | **Scan** (FAB) | Kamera QR: QR kasir `POS-`, check-in event `EVT-`, QR voucher/promo lama | 0 |
| 3 | **Motor** | Tab: Kartu Motor (per motor), Booking servis, Beli motor (baru/bekas), Aksesoris (F1) | 0 |
| 4 | **Akun** | Profil, **Point & Level**, **Voucher Saya**, Riwayat aktivitas, Referral (F1), Verifikasi identitas, Pengaturan, Bantuan, Keluar | 0 |

**Rasional:** pitch menyebut "satu tab per motor" dan "tombol Scan di tengah aplikasi". Memindahkan katalog motor ke dalam "Motor" pada Fase 1 menjaga lima pilar tetap terwakili tanpa menambah tab keenam.

### 8.2 Peta layar baru → folder Flutter

Mengikuti konvensi yang ada (`model/`, `infrastructur/`, `application/`, `presentation/screens/`):

```
lib/model/point/            point_summary_model.dart, point_transaction_model.dart, point_rule_model.dart
lib/model/voucher/          voucher_model.dart (perluas model akun yang ada), voucher_detail_model.dart
lib/model/kuliner/          culinary_place_model.dart, menu_item_model.dart, review_model.dart
lib/model/klub/             club_model.dart, club_review_model.dart
lib/model/bekas/            used_motor_model.dart, appraisal_model.dart
lib/model/bpr/              bpr_application_model.dart
lib/model/verifikasi/       verification_model.dart
lib/infrastructur/point/    point_services.dart
lib/infrastructur/voucher/  voucher_services.dart (ganti pemakaian dummy)
lib/infrastructur/kuliner/  culinary_services.dart
lib/infrastructur/klub/     club_services.dart
lib/infrastructur/bekas/    used_motor_services.dart
lib/infrastructur/bpr/      bpr_services.dart
lib/infrastructur/verifikasi/ verification_services.dart
lib/application/point/      point_provider.dart
lib/application/voucher/    voucher_provider.dart
lib/presentation/screens/point/    point_screen.dart, level_screen.dart, riwayat_point_screen.dart
lib/presentation/screens/voucher/  voucher_saya_screen.dart (pindahkan/rename dari akun/voucher_screen.dart), voucher_detail_screen.dart
lib/presentation/screens/kuliner/  kuliner_screen.dart, detail_tempat_screen.dart, tulis_ulasan_screen.dart, peringkat_menu_screen.dart
lib/presentation/screens/klub/     klub_screen.dart, detail_klub_screen.dart
lib/presentation/screens/bekas/    motor_bekas_screen.dart, detail_bekas_screen.dart, taksiran_screen.dart
lib/presentation/screens/bpr/      kredit_dana_tunai_screen.dart, status_pengajuan_screen.dart
lib/presentation/screens/verifikasi/ verifikasi_identitas_screen.dart
lib/presentation/screens/scanqr/   scan_result_point_screen.dart (status tertunda), scan_result_voucher_screen.dart
```

### 8.3 Perubahan pada layar yang sudah ada

| File | Perubahan |
|---|---|
| `main_screen.dart` | Slot 1 judulnya dinamis; guard login tetap; tambah refresh Point saat resume |
| `navigation_widget.dart` | Label Indonesia: Beranda, Jelajah/Kuliner, Motor, Akun; FAB tetap |
| `beranda_screen.dart` | Tambah `PointCard`, `DealHariIni`, `MisiMingguan` (feature-gated) |
| `beranda_quick_menu.dart` | Tambah pintasan "Tukar Point" & "Voucher Saya" |
| `scanqr_screen.dart` | Routing hasil scan berdasarkan prefix; tampilkan nominal, poin didapat, status tertunda |
| `akun_screen.dart` | Tambah seksi "Theta": Point & Level, Voucher Saya, Riwayat Aktivitas, Referral, Verifikasi |
| `motor_saya_screen.dart` | Dukung daftar motor + tab; tombol + tambah motor; status verifikasi per motor |
| `layanan_servis_screen.dart` | Pilih tipe: di dealer / SKY (rumah) + biaya kunjungan + lokasi |
| `onboarding_screen.dart` | Materi 5 pilar THETA, tanpa klaim fitur yang belum aktif |

---

## 9. Spesifikasi Fungsional per Pilar

Format: kebutuhan bernomor (`FR-xx`), lalu kriteria penerimaan yang dapat diuji.

### 9.1 PILAR TEMAN — Klub, touring, event, misi

| ID | Kebutuhan | Fase |
|---|---|---|
| FR-T1 | Daftar event/touring dengan status akan datang / berlangsung / selesai; event selesai tampil abu-abu | 0 (sudah ada) |
| FR-T2 | Detail event: deskripsi, lokasi, tanggal, jumlah peserta, tombol daftar/check-in | 0 |
| FR-T3 | Check-in event hanya lewat QR `EVT-` yang dibuat panitia; satu akun satu check-in per event; jendela waktu check-in dihormati | 0 (sudah ada) |
| FR-T4 | Poin hadir event (+100) diberikan otomatis setelah check-in berhasil, tercatat di ledger | 0 |
| FR-T5 | Klub resmi: dibuat hanya admin klub terverifikasi atau Tjahaja Baru; maksimal 3 admin (ketua, sekretaris, bendahara) | 1 |
| FR-T6 | Anggota dapat memberi ulasan klub; pengurus dapat membalas; **ulasan tidak dapat dihapus** (hanya dapat disembunyikan dari daftar publik oleh admin Tjahaja Baru dengan alasan tercatat) | 1 |
| FR-T7 | Touring: peserta menyetujui S&K; biaya dibayar ke rekening penyelenggara (di luar aplikasi); bukti bayar opsional diunggah | 1 |
| FR-T8 | Misi mingguan: 3 misi ringan terbit setiap Senin, progres dihitung server dari aksi nyata (bukan klaim manual) | 1 |

**Kriteria penerimaan FR-T4 (Fase 0):**
- Given pengguna memindai QR `EVT-` di luar jendela check-in, when scan, then ditolak dengan pesan "Check-in belum dibuka/ditutup" dan tidak ada poin.
- Given check-in berhasil, then `event_checkins` bertambah, `point_transactions` berisi baris +100 berstatus `active`, dan saldo pengguna naik dalam ≤2 detik.
- Given pengguna memindai QR event yang sama dua kali, then ditolak "Anda sudah check-in di event ini".
- Given event dibatalkan admin, then poin check-in dibalik (`reversed`) dan saldo turun.

### 9.2 PILAR HEMAT — Point, Voucher Saya, deal harian, QR kasir

| ID | Kebutuhan | Fase |
|---|---|---|
| FR-H1 | Point didapat dari aksi aktivitas (lihat 10.1) dengan batas 1.000 Point/hari gabungan | 0 |
| FR-H2 | Point dari belanja 1% nilai transaksi (1 Point per Rp 1.000), minimal belanja Rp 50.000 per struk, tanpa batas harian | 0 |
| FR-H3 | Point berstatus **tertunda** sampai transaksi cocok dengan data kasir; tampil jelas di aplikasi | 0 |
| FR-H4 | Voucher Saya: daftar voucher aktif/terpakai/kadaluarsa, detail dengan QR, instruksi ke kasir | 0 |
| FR-H5 | Penukaran Point menjadi voucher di katalog; stok terbatas; penukaran tidak menurunkan level | 0 |
| FR-H6 | Point & voucher berlaku 12 bulan; pengingat 30, 7, dan 1 hari sebelum hangus | 0 |
| FR-H7 | Scan QR kasir sekali pakai: nominal, unit, nomor struk; kedaluwarsa 5 menit | 0 |
| FR-H8 | Voucher aktif terpakai otomatis saat scan di unit yang sesuai | 0 |
| FR-H9 | Deal hari ini: satu penawaran bergilir per hari dari unit grup | 1 |
| FR-H10 | Biaya Point dicatat per unit dan tampil di laporan harian Keuangan | 0 |

**Kriteria penerimaan FR-H2/H3:**
- Given transaksi Rp 49.999, when scan, then ditolak "Minimal belanja Rp 50.000 untuk mendapat Point".
- Given transaksi Rp 80.000, when scan, then Point tertunda = 80.
- Given kasir menandai transaksi selesai dan cocok, then status berubah `pending → active` dan saldo naik 80 dalam ≤5 detik; `pos_transactions.reconciled_at` terisi.
- Given transaksi dibatalkan/retur dalam 30 hari, then `point_transactions` asal dibalik (`reversed`) dan saldo turun; bila saldo tidak cukup, saldo boleh negatif dan tercatat sebagai piutang poin.

**Kriteria penerimaan FR-H8:**
- Given pengguna punya 2 voucher aktif untuk unit yang sama, when scan, then hanya **satu** voucher dipakai: yang nilainya terbesar dan masih memenuhi syarat; pengguna melihat voucher mana yang dipakai sebelum konfirmasi.
- Given voucher terpakai, then `reward_claims.status = terpakai`, `used_at` terisi, `voucher_scan_logs` mencatat `pos_transaction_id`.
- Given kasir membatalkan transaksi ≤15 menit, then voucher kembali `aktif` dan Point dibalik.

### 9.3 PILAR ENAK — Kuliner (Fase 1)

| ID | Kebutuhan |
|---|---|
| FR-E1 | Daftar rumah makan & menu dalam radius 20 km dari lokasi pengguna, urut jarak atau peringkat |
| FR-E2 | Peringkat per menu (contoh "sate terenak di Padang") dan per rumah makan; hanya ulasan terverifikasi struk yang dihitung |
| FR-E3 | Harga menu berasal dari struk terverifikasi, ditampilkan dengan tanggal verifikasi |
| FR-E4 | Ulasan wajib menyertakan foto struk; 1 struk = 1 ulasan; hingga 5 menu per struk |
| FR-E5 | Penilaian tempat: desain, pelayanan, harga (skala 1–5) + komentar + foto |
| FR-E6 | OCR membaca nominal, tanggal, nama merchant; deteksi struk duplikat; moderasi admin sebelum poin aktif |
| FR-E7 | Poin ulasan: 50 + 10 per menu tambahan dan per foto tambahan; batas harian aktivitas berlaku |
| FR-E8 | Label "Mitra Grup" untuk Kinol/Hawker **tanpa** menaikkan peringkat |
| FR-E9 | Rute kuliner touring terkurasi (Bukittinggi, Payakumbuh, Pariaman, Pesisir Selatan) |

**Kriteria penerimaan inti:**
- Given struk yang sama diunggah dua akun, then unggahan kedua ditolak "Struk sudah pernah digunakan" (hash nomor struk + merchant + tanggal + nominal).
- Given ulasan disetujui admin, then poin masuk `active` dan peringkat tempat dihitung ulang dalam ≤5 menit.
- Given ulasan negatif tentang Kinol, then ulasan tetap tampil (tidak dihapus) dan dapat dibalas pengelola.
- Given peringkat dihitung, then tempat berlabel Mitra Grup tidak mendapat bobot tambahan apa pun.

### 9.4 PILAR TERPERCAYA — Motor baru, bekas, BPR, data

| ID | Kebutuhan | Fase |
|---|---|---|
| FR-R1 | Katalog motor baru: harga OTR Sumbar, spesifikasi, simulasi kredit, Hubungi Dealer | 0 (ada) |
| FR-R2 | Hubungi Dealer masuk ke prospek dealer dan ditanggapi ≤1 hari kerja | 0 |
| FR-R3 | Motor bekas stok dealer terinspeksi, ditandai terpisah dari iklan pengguna | 2 |
| FR-R4 | Iklan motor bekas pengguna: wajib Terverifikasi; respons taksiran ≤1 hari kerja; poin 1.000 | 2 |
| FR-R5 | Taksiran & tukar tambah: pengguna mengajukan, dealer menawar, riwayat tawaran tersimpan | 2 |
| FR-R6 | Kredit Dana Tunai BPR: formulir → diteruskan ke BPR (email/antrean) → BPR menghubungi & memproses manual; status terlihat pengguna | 3 |
| FR-R7 | **Tidak ada Point** untuk pengajuan pinjaman atau pembelian motor dengan kredit BPR | 0 (aturan) |
| FR-R8 | Dokumen identitas hanya diminta saat perlu, disimpan terenkripsi, dibagikan antar unit hanya dengan persetujuan tercatat | 0 |

### 9.5 PILAR ANDAL — Kartu Motor, booking, aksesoris

| ID | Kebutuhan | Fase |
|---|---|---|
| FR-A1 | Multi-motor: tombol + tambah motor; tab per motor | 0 |
| FR-A2 | Per motor: riwayat servis, pengingat ganti oli, tanggal pajak STNK + pengingat, status KSG | 0 |
| FR-A3 | Booking servis di dealer: pilih dealer, menu layanan, tanggal/jam; kebijakan pembatalan dari server | 0 (ada) |
| FR-A4 | Booking SKY: servis di rumah, biaya kunjungan, berbagi lokasi, ringkasan permintaan | 0 |
| FR-A5 | Servis tepat waktu → +300 Point; dicatat sekali per booking | 0 |
| FR-A6 | CS bengkel wajib memastikan motor sudah ada di Kartu Motor sebelum servis dicatat | 0 (prosedur + panel) |
| FR-A7 | Aksesoris & apparel: katalog, pesanan dikirim ke dealer, pilihan pasang saat servis / ambil / kirim, Point 1% | 1 |

**Kriteria penerimaan FR-A3/A4:**
- Given dealer `is_booking_service_available = false`, then dealer tidak muncul untuk booking, tetapi tetap muncul di direktori.
- Given booking SKY, then `booking_services.type = 'sky'`, `visit_fee` terisi, `location_lat/lng` dan alamat wajib ada; CS menerima notifikasi/antrean.
- Given pembatalan melewati cutoff (`BookingCancelPolicy`), then tombol batal nonaktif dan alasan ditampilkan dari server.
- Given booking berstatus selesai dan tanggal servis ≤ tanggal pengingat oli, then +300 Point masuk `active` sekali saja (idempoten via `points_awarded_at`).

---

## 10. Aturan Bisnis Point

### 10.1 Perolehan Point

**A. Aktivitas — maksimum 1.000 Point per hari (gabungan)**

| Aksi | Frekuensi | Point | `rule_key` |
|---|---|---|---|
| Check-in harian di aplikasi | Harian | 5 | `daily_checkin` |
| Scan QR kasir (Point diatur admin per QR) | Per transaksi | sesuai isian `qrcodes.poin` (0 = tanpa Point) | `qr_scan` |
| Ulasan kuliner berstruk | Harian | 50 (+10/menu tambahan, +10/foto tambahan) | `culinary_review` |
| Lengkapi profil + tambah motor | Sekali | 200 | `profile_complete` |
| Hadir event (check-in QR) | Musiman | 100 | `event_checkin` |
| Servis tepat waktu di dealer | 3–4x/tahun | 300 | `ontime_service` |
| Ajak teman buat akun baru | Sesekali | 500 | `referral_signup` |
| Pasang iklan / minta taksiran motor bekas | Sesekali | 1.000 | `used_motor_ad` |

**B. Transaksi — tanpa batas harian**

| Aksi | Point | `rule_key` |
|---|---|---|
| Belanja di unit grup (min. Rp 50.000/struk) | 1% = 1 Point per Rp 1.000 | `shop_purchase` |
| Ajak teman beli motor (jadi STU) | 10.000 (= Rp 100.000) | `referral_stu` |

**Rumus:** `points = floor(nilai_belanja / 1000) × multiplier_level`, di mana multiplier = 1,00 (Bronze/Silver), 1,25 (Gold), 1,50 (Platinum). Multiplier **hanya** untuk `shop_purchase`.

**Aturan tambahan:**
- 1 Point = Rp 10 (nilai tukar).
- Point transaksi berstatus `pending` sampai cocok dengan data kasir (`pos_transactions.reconciled_at`).
- Point aktivitas langsung `active` setelah aksi tervalidasi server; ulasan kuliner menunggu moderasi.
- Batas harian mencegah eksploitasi; transaksi & referral STU dikecualikan.
- **Order motor tidak memberi Point** (dicabut 30 November 2026). Poin lama yang sudah masuk ke `user_public_profiles` tetap menjadi saldo dan dapat ditukar, tetapi tidak ada perolehan baru dari pembelian motor.
- **Implementasi Fase 0 QR kasir:** memakai QR merchant yang sudah ada (`qrcodes` + kolom `poin`), bukan `pos_point_qrs`. Point langsung `active`, ikut batas 1.000/hari, dan idempoten per `qr_scan_logs.id`.
- Point kedaluwarsa 12 bulan setelah didapat. Pemakaian bersifat **FIFO** (yang paling tua dipakai lebih dulu).
- Transaksi batal/retur mengurangi hitungan poin (reversal), termasuk pada perhitungan level.
- Kecurangan: akun dibekukan dan level dicabut.

### 10.2 Buku besar (ledger)

Setiap mutasi adalah satu baris `point_transactions` — **tidak boleh ada** penulisan saldo langsung dari controller.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | |
| `user_public_id` | FK | |
| `type` | enum | `earn`, `redeem`, `expire`, `reversal`, `adjustment` |
| `status` | enum | `pending`, `active`, `reversed`, `expired` |
| `points` | int | positif untuk earn, negatif untuk redeem/reversal/expire |
| `rule_key` | string | dari `point_rules` |
| `source_type` / `source_id` | morph | `PosTransaction`, `EventCheckin`, `RewardClaim`, `CulinaryReview`, `BookingService`, `Referral` |
| `merchant_id` | FK nullable | unit penanggung biaya Point |
| `count_toward_cap` | boolean | 1 = masuk batas 1.000 Point/hari |
| `idempotency_key` | string unik | mencegah poin ganda |
| `expires_at` | datetime | `created_at + 12 bulan` (null = tidak hangus) |
| `created_at`, `updated_at` | datetime | waktu transaksi |
| `note` | string | alasan penyesuaian |

**Saldo** = `SUM(points) WHERE status='active'` (earn positif, redeem negatif). Cache saldo saat ini disimpan di `user_public_profiles.total_points` dan diperbarui dalam transaksi DB yang sama; tabel `user_point_balances` menyusul saat volume naik.

### 10.3 Katalog penukaran (contoh awal)

| Voucher | Point | Unit | Masa berlaku |
|---|---|---|---|
| Snack pilihan | 500 | Theta Mart | 12 bulan |
| Voucher Theta Mart Rp 10 rb | 1.000 | Theta Mart | 12 bulan |
| Es kopi | 1.500 | Kinol Bistro | 12 bulan |
| Voucher ATK Rp 15 rb | 1.500 | Toko ATK | 12 bulan |
| Diskon ganti oli Rp 25 rb | 2.500 | Bengkel | 12 bulan |
| Menu pilihan | 3.000 | Hawker | 12 bulan |

Biaya Point = `point × Rp 10`. Anggaran Point belanja = 1% nilai transaksi. Keuangan mencatat Point beredar sebagai kewajiban (liabilitas) dan memantau biaya per unit vs anggaran.

---

## 11. Level & Siklus Hidup

### 11.1 Definisi level (12 bulan terakhir)

| Level | Syarat | Keuntungan |
|---|---|---|
| **Bronze** | Otomatis saat daftar | Point dari semua aksi, deal harian, pengingat oli & pajak STNK |
| **Silver** | ≥ 2.000 Point didapat | Semua Bronze + voucher ulang tahun + deal khusus Silver |
| **Gold** | ≥ 6.000 Point didapat **dan** ≥ 6 transaksi terverifikasi | Semua Silver + antrean servis prioritas + Point belanja ×1,25 |
| **Platinum** | ≥ 15.000 Point didapat **dan** ≥ 2 servis tepat waktu | Semua Gold + antar-jemput motor servis + Point belanja ×1,5 + event eksklusif |

"Point didapat" = seluruh Point yang masuk dalam 12 bulan terakhir, **termasuk yang sudah ditukar**. Syarat transaksi mencegah level naik hanya dari check-in harian.

### 11.2 Aturan naik/turun

| Kejadian | Aturan |
|---|---|
| Naik level | Otomatis dan langsung saat syarat terpenuhi; boleh lompat dua tingkat |
| Jaminan | Level dijamin 12 bulan sejak tanggal naik (`review_at = achieved_at + 12 bulan`) |
| Evaluasi | Dicek ulang saat `review_at`; bila syarat terpenuhi, diperpanjang 12 bulan |
| Turun | Bila tidak terpenuhi, turun **satu** tingkat (bukan langsung Bronze) |
| Peringatan | Notifikasi 60 dan 30 hari sebelum evaluasi berisi kekurangan spesifik |
| Pembalikan | Point dari transaksi batal/retur dikurangi dari hitungan; kecurangan → akun dibekukan + level dicabut |

Contoh acuan: Ibu Sari naik Gold 10 Maret 2027; pada 10 Maret 2028 poin 12 bulan terakhirnya 4.500 → turun ke Silver, bukan Bronze.

### 11.3 Implementasi

- Tabel `loyalty_levels` (seed dari `config/loyalty.php` yang diperbarui) berisi `slug`, `name`, `min_points`, `min_verified_transactions`, `min_ontime_services`, `shop_multiplier`, `benefits` (JSON), `sort_order`.
- Tabel `user_loyalty_states`: `level_slug`, `achieved_at`, `review_at`, `points_12m_snapshot`, `transactions_12m`, `ontime_services_12m`.
- Job harian `RecalculateLoyaltyLevels` menghitung jendela 12 bulan dari ledger + `pos_transactions` terverifikasi + `booking_services` selesai tepat waktu.
- Endpoint `GET /loyalty-tiers` diubah agar mengembalikan `slug`, `points_earned_12m`, `transactions_12m`, `ontime_services_12m`, `progress_to_next`, `review_at`. **Breaking change** — versi Flutter THETA wajib memakai bentuk baru; jangan dihapus dari server sebelum rilis THETA.

**Status 30 November 2026:** `config/loyalty.php` sudah memakai 4 level dengan `min_points`, `min_transactions`, `min_ontime_services`, `shop_multiplier`, dan `benefits`; `GET /loyalty-tiers` sudah menghitung 12 bulan dari ledger + `qr_scan_logs` + `booking_services` selesai. Tabel `loyalty_levels`, `user_loyalty_states`, dan job `RecalculateLoyaltyLevels` belum dibuat — perhitungan masih on-the-fly per request. Point lama yang tidak punya baris ledger (mis. dari order motor sebelum 30 Nov 2026) tetap menjadi saldo yang bisa ditukar, tetapi tidak dihitung ke level karena tidak ada riwayat 12 bulan.

---

## 12. Referral

| Aturan | Nilai |
|---|---|
| Teman buat akun baru (kode referral) | +500 Point, terkirim setelah teman bertransaksi pertama kali dalam 30 hari |
| Teman beli motor (jadi STU) | +10.000 Point (= Rp 100.000), setelah motor terkirim dan tidak dibatalkan |
| Syarat penerima STU | Pengundang berstatus **Terverifikasi** |
| Batas | Maksimal 10 referral akun baru per bulan per pengguna |
| Pengecualian | Akun karyawan grup tidak mendapat Point referral |
| Pencatatan prospek | Referral STU tercatat di sistem prospek sebagai "Referral Theta"; sales menindaklanjuti lewat Prospek Bintang |
| Kode referral | Unik per pengguna, dapat dibagikan sebagai teks/tautan; tidak dapat diubah |

Implementasi: tabel `referrals` (`referrer_id`, `referee_id`, `code`, `type` = `account|stu`, `status` = `pending|qualified|rewarded|void`, `qualified_at`, `rewarded_at`), unik pada (`referrer_id`, `referee_id`, `type`). Validasi anti-abuse: nomor HP keluarga/karyawan (daftar `employee_phones`), device ID sama, IP sama dalam 24 jam → ditandai untuk audit.

---

## 13. Alur Kunci End-to-End

### 13.1 Alur Point di kasir (inti Fase 0)

1. Kasir mencatat transaksi di POS/panel: nomor struk, nilai, unit.
2. Kasir menekan **"Buat QR Point"** → server membuat `pos_point_qrs` berisi token bertanda tangan (HMAC), nominal, unit, nomor struk, kedaluwarsa 5 menit, status `issued`.
3. Konsumen menekan tombol Scan di tengah aplikasi dan memindai QR di layar kasir.
4. Server memvalidasi: token sah & belum dipakai, belum kedaluwarsa, akun tidak dibekukan, 1 akun 1 perangkat, batas harian, nilai ≥ Rp 50.000.
5. Server membuat `pos_transactions` (status `pending`) + `point_transactions` (status `pending`) + memilih voucher yang layak.
6. Aplikasi menampilkan: nominal, **Point tertunda**, voucher yang terpakai, dan pesan "Point aktif setelah transaksi dicocokkan".
7. Kasir menandai transaksi selesai (Mode A: tombol "Konfirmasi lunas" di panel; Mode B: webhook POS) → `point_transactions.status = active`, saldo diperbarui, `pos_transactions.reconciled_at` terisi.
8. Voucher ditandai `terpakai` dan dicatat di `voucher_scan_logs` dengan `pos_transaction_id`.
9. Laporan harian per unit: transaksi, Point beredar, biaya Point, voucher terpakai.

**Mode rekonsiliasi:**

| Mode | Kapan | Cara | Risiko dikendalikan dengan |
|---|---|---|---|
| A — Panel kasir | Fase 0 | Kasir membuat & mengonfirmasi transaksi di panel web | Audit acak harian Kepala Unit; QR berbatas waktu; idempoten |
| B — Integrasi POS | Fase 1+ | POS memanggil API dengan kunci merchant | Webhook bertanda tangan, rekonsiliasi otomatis, alert bila cocok < 95% |

**Status QR:** `issued → scanned → confirmed → reconciled` atau `expired` / `cancelled`. Status Point: `pending → active → reversed|expired`.

**Implementasi 30 November 2026 (Fase 0):** alur di atas adalah target panel kasir. Yang sudah berjalan: QR dibuat admin merchant di `QrcodeCrudController` dengan kolom `poin`; konsumen memindai lewat `POST /qr/scan`; `QrScanController` mencatat `qr_scan_logs`, memberi Point langsung (`active`) lewat `PointService`, dan menghormati `max_harian` + batas 1.000 Point/hari. Belum ada status `pending`, nominal struk, atau rekonsiliasi.

### 13.2 Ulasan berstruk (Fase 1)

1. Pengguna memilih tempat/menu → "Tulis ulasan".
2. Unggah foto struk (kamera), pilih hingga 5 menu, isi nilai desain/pelayanan/harga, komentar, foto tambahan.
3. Server menyimpan `culinary_reviews` status `pending`, menjalankan job OCR (nominal, tanggal, merchant), cek duplikat (hash nomor struk + merchant + tanggal + nominal).
4. Admin memoderasi (antrean). Bila disetujui: poin 50 + bonus, harga menu diperbarui dari struk, peringkat dihitung ulang.
5. Bila ditolak: alasan ditampilkan, tidak ada poin, ulasan tidak dipublikasikan.

**Kegagalan yang harus ditangani:** struk tidak terbaca (fallback input manual + moderasi), struk duplikat, struk milik orang lain (sanksi), foto buram (minta ulang), koneksi putus saat unggah (retry/antrean lokal).

### 13.3 Check-in event

Sudah berjalan (`EventCheckinService`, `event_checkins`). Tambahan Fase 0: pemberian poin idempoten, pembalikan saat event dibatalkan, dan tampilan tiket check-in.

### 13.4 Booking servis & SKY

1. Pilih motor → pilih tipe layanan: **Dealer** atau **SKY**.
2. Dealer: pilih dealer (`is_booking_service_available`), menu layanan (`master_menu_layanan`), tanggal & jam.
3. SKY: alamat, titik lokasi, kendala, biaya kunjungan ditampilkan sebelum konfirmasi.
4. Server membuat `booking_services` (n8n meneruskan ke sistem dealer untuk tipe dealer), mengirim notifikasi, menjadwalkan pengingat 60/30/15 menit.
5. Selesai servis → +300 Point bila tepat waktu, sekali saja.
6. Batal: hanya bila `BookingCancelPolicy` mengizinkan; alasan dari server.

**Implementasi 1 Des 2026:** SKY disimpan di `booking_services` dengan `type='sky'`, `visit_fee`, `distance_km`, `location_lat/lng`, `address`, dan `address_note`. Biaya dihitung dari dealer terdekat (`config/sky.php`: base + per km di luar 3 km pertama, maksimum 25 km). Booking SKY **tidak** dikirim ke N8n/DPACK; antrean kunjungan dibaca CS dari tabel booking. Aplikasi memakai peta OpenStreetMap untuk memilih titik rumah, reverse geocoding untuk mengisi alamat, dan menampilkan estimasi biaya sebelum konfirmasi.

### 13.5 Penukaran Point → voucher

1. Katalog penukaran menampilkan stok, syarat, masa berlaku.
2. Konfirmasi → server memeriksa saldo aktif (FIFO), membuat `reward_claims` (`kode_voucher` unik, `expires_at` +12 bulan), menulis `point_transactions` negatif.
3. Voucher muncul di Voucher Saya; detail menampilkan QR bertanda tangan berumur pendek (60 detik, diperbarui otomatis) — bukan kode statis yang bisa difoto.
4. Kasir memindai/memasukkan kode → `user_merchant` API mencatat `voucher_scan_logs`, status `terpakai`.
5. Bila tidak dipakai hingga kedaluwarsa → status `kadaluarsa`, **Point tidak dikembalikan** (dinyatakan di S&K sebelum klaim).

---

## 14. Model Data & Perubahan Skema

### 14.1 Tabel baru

| Tabel | Kolom inti | Catatan |
|---|---|---|
| `point_rules` | `key` unik, `label`, `points`, `calc` (fixed/percent), `percent`, `min_amount`, `daily_cap_group`, `is_active`, `valid_from`, `valid_to` | Seed dari 10.1
| `point_transactions` | lihat 10.2 | Sumber kebenaran
| `user_point_balances` | `user_public_id` unik, `balance`, `pending`, `earned_12m`, `updated_at` | Cache baca
| `pos_point_qrs` | `token_hash`, `merchant_id`, `cashier_user_id`, `receipt_no`, `amount`, `status`, `expires_at`, `scanned_by`, `scanned_at` | Sekali pakai
| `pos_transactions` | `merchant_id`, `user_public_id`, `receipt_no`, `amount`, `points`, `status` (`pending/confirmed/reconciled/refunded`), `source` (`panel/pos`), `confirmed_by`, `reconciled_at`, `refunded_at` | Unik (`merchant_id`,`receipt_no`)
| `pos_cashiers` | `merchant_id`, `user_id` (admin), `name`, `pin_hash`, `is_active` | Login panel kasir
| `merchant_point_budgets` | `merchant_id`, `month`, `budget_points`, `used_points` | Laporan Keuangan
| `loyalty_levels` | `slug`, `name`, `min_points`, `min_verified_transactions`, `min_ontime_services`, `shop_multiplier`, `benefits`, `sort_order` | Ganti `config/loyalty.php`
| `user_loyalty_states` | `user_public_id` unik, `level_slug`, `achieved_at`, `review_at`, `points_12m`, `transactions_12m`, `ontime_services_12m` | Job harian
| `daily_deals` | `merchant_id`, `reward_id`, `deal_date` unik, `title`, `quota`, `claimed`, `is_active` | 1 per hari
| `missions` | `title`, `action_key`, `target`, `points`, `week_start` | 3 per Senin
| `mission_progress` | `mission_id`, `user_public_id`, `progress`, `completed_at` | Unik pasangan
| `clubs` | `name`, `slug`, `description`, `logo`, `is_verified`, `verified_by`, `city` | Klub resmi; maksimal 3 pengurus |
| `club_members` | `club_id`, `user_public_id`, `role` (`ketua/sekretaris/bendahara/anggota`), `joined_at` | Unik pasangan; maks 3 pengurus ditegakkan server
| `club_reviews` | `club_id`, `user_public_id`, `rating`, `body`, `is_hidden`, `hidden_reason` | Tidak dapat dihapus pengguna
| `club_review_replies` | `club_review_id`, `user_public_id`, `body` | Balasan pengurus
| `culinary_places` | `merchant_id` nullable, `name`, `address`, `lat`, `lng`, `city`, `price_level`, `avg_rating`, `review_count`, `is_internal`, `is_active` | Index spasial (`lat`,`lng`)
| `culinary_menus` | `culinary_place_id`, `name`, `price`, `photo`, `category`, `verified_at`, `rating_cache` | Harga dari struk terverifikasi |
| `culinary_reviews` | `user_public_id`, `culinary_place_id`, `receipt_no`, `receipt_photo`, `receipt_hash` unik, `amount`, `receipt_date`, `design_score`, `service_score`, `price_score`, `body`, `ocr_payload`, `status`, `moderated_by`, `moderated_at`, `reject_reason` | Status `pending/approved/rejected` |
| `culinary_review_items` | `culinary_review_id`, `culinary_menu_id` nullable, `menu_name`, `price`, `rating`, `photo` | Hingga 5 per ulasan
| `used_motor_listings` | `source` (`dealer/user`), `dealer_id` nullable, `user_public_id` nullable, `variant_id`, `year`, `km`, `price`, `description`, `photos`, `status`, `is_inspected`, `expires_at` | Iklan pengguna wajib Terverifikasi
| `motor_appraisals` | `user_public_id`, `dealer_id`, `listing_id` nullable, `offered_price`, `status`, `notes` | Taksiran/tukar tambah
| `user_verifications` | `user_public_id`, `level` (`terverifikasi/pembiayaan`), `ktp_path`, `selfie_path`, `kk_path`, `bpkb_path`, `status`, `reviewed_by`, `reviewed_at`, `reject_reason` | Path disk privat
| `identity_access_logs` | `user_verification_id`, `accessed_by`, `purpose`, `accessed_at`, `ip` | Audit akses dokumen
| `data_sharing_consents` | `user_public_id`, `scope` (`bpr/dealer/marketing`), `granted_at`, `revoked_at` | Persetujuan antar unit
| `user_devices` | `user_public_id`, `device_id` unik, `platform`, `app_version`, `fcm_token`, `last_seen_at`, `is_blocked` | 1 akun 1 perangkat
| `referrals` | lihat Bagian 12 | Kode referral, status, pembayaran poin |
| `analytics_events` | `user_public_id` nullable, `event_key`, `subject_type`, `subject_id`, `merchant_id`, `metadata` json, `occurred_at`, `device_id` | KPI
| `bpr_credit_applications` | `user_public_id`, `amount`, `tenor`, `purpose`, `collateral_type`, `documents` json, `status` (`draft/submitted/contacted/approved/rejected`), `submitted_at`, `handled_by`, `notes` | Fase 3
| `shop_products` / `shop_orders` | katalog aksesoris/apparel & pesanan ke dealer (`fulfillment`: `pasang_saat_servis/ambil_dealer/kirim`) | Fase 1

### 14.2 Perubahan tabel yang ada

| Tabel | Perubahan | Alasan |
|---|---|---|
| `merchants` | Aktifkan kembali field `is_internal` di admin; ekspos di API; tambah `type` (`kuliner/retail/atk/bengkel`), `lat`, `lng`, `jam_operasional` | Label "Mitra Grup", radius kuliner, laporan unit |
| `nomor_rangkas` | Tambah `tahun`, `warna`, `km_terakhir`, `km_updated_at`, `servis_terakhir_at`, `next_oil_km`, `tanggal_pajak`, `ksg_status`, `is_primary`; pindahkan `ktp`,`kk` ke path privat | Multi-motor + pengingat + keamanan |
| `booking_services` | Tambah `type` (`dealer/sky`), `visit_fee`, `location_lat`, `location_lng`, `address`, `completed_at`, `ontime` | SKY + poin servis |
| `user_public_profiles` | `total_points`,`lifetime_points` jadi **cache** yang diisi dari ledger; hentikan penulisan langsung dari controller | Konsistensi |
| `reward_claims` | Tambah `used_at`, `used_merchant_id`, `pos_transaction_id`; status `aktif/terpakai/kadaluarsa` ditegakkan job | Voucher nyata |
| `events` | Tambah `club_id` nullable, `registration_required`, `fee`, `organizer_bank` | Touring/klub |
| `feature_statuses` | Seed key baru (A7) | Rollout bertahap |
| `activity_logs` | Dipertahankan sebagai tampilan riwayat; ditulis dari ledger (bukan manual) | Backward compat |
| `sky_submissions` | Perbaiki FK ke `user_publics`; tambah `booking_service_id`, `visit_fee`, `lat`, `lng` | SKY di mobile |
| `notifications` | Tambah `dedupe_key` unik | Cegah notifikasi ganda (pengingat poin/level) |

### 14.3 Data legacy

- `qrcodes` (promo kupon) **tetap** untuk promo merchant; jangan dipakai untuk Point.
- `reviews` (konten produk) **tetap**; kuliner memakai `culinary_reviews`.
- `pinjaman_dana` dibiarkan sebagai arsip form lama; pengajuan baru memakai `bpr_credit_applications`.
- Poin lama: karena TB One belum rilis konsumen, ledger dimulai dari nol. Bila ada data uji, lakukan `adjustment` bertanda `migrasi_uji` agar terlihat di audit.

---

## 15. Kontrak API (prefix `/api/v1`)

Konvensi: envelope `ApiResponse` (`status`,`code`,`message`,`data`); guard `auth:user_public` untuk konsumen, `auth:user_merchant` untuk kasir/merchant; throttle per endpoint; error 400/401/403/409/422 dengan pesan berbahasa Indonesia.

### 15.1 Point & Voucher

| Method | Path | Auth | Keterangan |
|---|---|---|---|
| GET | `/points/summary` | user_public | saldo, pending, level, poin hangus terdekat, progress level |
| GET | `/points/transactions` | user_public | ledger, cursor pagination, filter `type` |
| GET | `/points/rules` | publik | aturan perolehan & batas harian (untuk layar "Cara dapat Point") |
| GET | `/points/redemptions` | user_public | katalog penukaran (alias `rewards` publik) |
| POST | `/points/redeem` | user_public | body `{reward_id}` → voucher |
| GET | `/vouchers` | user_public | **mengganti dummy**: voucher milik user + status |
| GET | `/voucher/{id}` | user_public | detail + token QR berumur pendek |
| POST | `/voucher/{id}/refresh-qr` | user_public | token QR baru (60 detik) |
| GET | `/deals/today` | publik | deal hari ini |
| GET | `/missions` | user_public | misi minggu ini + progres |
| GET | `/referral/me` | user_public | kode, statistik, batas bulanan |
| POST | `/referral/apply` | user_public | body `{code}` |

**Endpoint yang sudah aktif (30 November 2026):**

| Method | Path | Auth | Keterangan |
|---|---|---|---|
| GET | `/checkin` | user_public | status check-in hari ini, streak, `daily_used`, `daily_cap` |
| POST | `/checkin` | user_public | check-in +5 Point, idempoten per hari (409 bila sudah) |
| GET | `/loyalty-tiers` | user_public | level 12 bulan + syarat transaksi/servis + benefits |
| GET | `/rewards` | user_public | katalog tukar (endpoint lama, tetap dipakai) |
| POST | `/reward/{id}/claim` | user_public | tukar Point → voucher 12 bulan, tercatat di ledger |
| GET | `/reward-claims` | user_public | voucher saya + `kode_voucher` |

### 15.2 QR kasir & POS

| Method | Path | Auth | Keterangan |
|---|---|---|---|
| POST | `/qr/scan` | user_public | **diperluas**: `POS-` → point engine; `EVT-` → check-in (ada); lainnya → promo (ada) |
| POST | `/pos/point-qrs` | user_merchant/cashier | buat QR per transaksi (token, expires_at) |
| POST | `/pos/point-qrs/{id}/cancel` | user_merchant/cashier | batalkan QR belum dipakai |
| POST | `/pos/transactions/{id}/confirm` | user_merchant/cashier | Mode A: tandai lunas → poin aktif |
| POST | `/pos/transactions/{id}/refund` | user_merchant/cashier | reversal poin & voucher |
| GET | `/pos/transactions` | user_merchant/cashier | riwayat harian unit |
| POST | `/pos/webhook/{merchant}` | signature | Mode B: integrasi POS (Fase 1) |

**Status 30 November 2026:** `POST /qr/scan` untuk QR merchant sudah memberi Point dari `qrcodes.poin` dan mengembalikan `points_awarded`, `points_balance`, `points_capped`. Endpoint `pos/*` dan panel kasir belum dibangun; QR dibuat lewat CRUD `QrcodeCrudController` milik merchant.

### 15.3 Motor, booking, SKY

| Method | Path | Auth | Keterangan |
|---|---|---|---|
| GET | `/motors` | user_public | daftar motor + ringkasan pengingat |
| POST | `/motors` | user_public | registrasi motor (KTP/KK hanya bila diminta) |
| PATCH | `/motors/{id}` | user_public | update km, plat, tanggal pajak |
| GET | `/motors/{id}/reminders` | user_public | oli, pajak, KSG |
| GET | `/booking-servis/options` | user_public | dealer + menu layanan + slot |
| POST | `/booking-servis` | user_public | tambah `type`, `visit_fee`, lokasi untuk SKY |
| POST | `/booking-servis/sky-estimate` | user_public | estimasi jarak & biaya kunjungan dari `location_lat/lng` |
| GET | `/shop/products` | publik | aksesoris/apparel (Fase 1) |
| POST | `/shop/orders` | user_public | pesanan ke dealer (Fase 1) |

### 15.4 Kuliner, klub, bekas, BPR, verifikasi

| Method | Path | Auth | Fase |
|---|---|---|---|
| GET | `/culinary/places?lat&lng&radius=20&sort=` | publik | 1 |
| GET | `/culinary/places/{id}` | publik | 1 |
| GET | `/culinary/rankings?menu=&lat=&lng=` | publik | 1 |
| POST | `/culinary/reviews` (multipart) | user_public | 1 |
| GET | `/culinary/routes` | publik | 1 |
| GET | `/clubs`, `/clubs/{id}` | publik | 1 |
| POST | `/clubs/{id}/join`, `/clubs/{id}/reviews` | user_public | 1 |
| POST | `/events/{id}/register` | user_public | 1 |
| GET | `/used-motors`, `/used-motors/{id}` | publik | 2 |
| POST | `/used-motors/listings` | user_public (Terverifikasi) | 2 |
| POST | `/used-motors/appraisals` | user_public | 2 |
| POST | `/bpr/applications`, GET `/bpr/applications/mine` | user_public (Pembiayaan) | 3 |
| POST | `/verification/submit`, GET `/verification/status` | user_public | 0 |

### 15.5 Perubahan endpoint lama

| Endpoint | Perubahan |
|---|---|
| `GET /vouchers` | Ganti total implementasi dummy → data nyata |
| `GET /voucher/{id}` | QR dinamis bertanda tangan, bukan URL qrserver statis |
| `GET /loyalty-tiers` | Bentuk respons baru (slug, 12 bulan, syarat transaksi/servis) |
| `GET /user`, `GET /account/profile` | Tambah `verification_level`, `level`, `points_active`, `points_pending` |
| `GET /app-config` | Tambah `points` (nilai tukar, aturan), `levels`, `features` baru |
| `POST /reward/{id}/claim` | Dipertahankan sebagai alias `POST /points/redeem` selama transisi |
| `POST /qr/scan` | Dispatcher prefix + hasil menyertakan `points_awarded`, `points_status`, `voucher_used` |

---

## 16. Panel Admin & Kasir

### 16.1 Backpack (admin)

CRUD/panel baru yang wajib ada:

- Aturan Point (`point_rules`) dan katalog penukaran (`rewards`), termasuk stok & masa berlaku.
- Level (`loyalty_levels`) + pemantauan `user_loyalty_states`.
- Unit/merchant: aktifkan `is_internal`, tipe, lokasi, jam operasional, budget poin bulanan.
- Kasir (`pos_cashiers`) dan kredensial panel.
- Moderasi ulasan kuliner + antrean OCR + deteksi duplikat.
- Verifikasi identitas: antrean, penolakan beralasan, log akses dokumen.
- Event/touring, klub (verifikasi & pengurus), misi mingguan, deal harian.
- Motor bekas: stok dealer, iklan pengguna (approve/reject), taksiran.
- BPR: pengajuan, status, penerusan email, catatan penanganan.
- Laporan: transaksi QR per unit, biaya Point per unit, kecocokan POS, referral, WAU bernilai.

### 16.2 Panel kasir (web, tablet-first)

Satu layar, tiga tombol besar:

1. **Buat QR Point** → input nilai belanja + nomor struk → QR tampil besar dengan hitung mundur.
2. **Konfirmasi lunas** → daftar transaksi tertunda hari ini → satu ketuk.
3. **Riwayat hari ini** → transaksi, poin, voucher terpakai.

Persyaratan: login PIN per kasir (terikat unit), tidak menampilkan data pribadi konsumen (hanya nama depan + poin), bekerja pada koneksi lambat, dan mencetak/menampilkan QR unduh aplikasi untuk konsumen yang belum punya akun.

---

## 17. Keamanan, Privasi, Anti-Kecurangan

| Risiko | Kontrol | PIC |
|---|---|---|
| QR difoto & dipindai berulang | Token HMAC + nonce sekali pakai, kedaluwarsa 5 menit, terikat nominal & unit | IT |
| Akun ganda / nomor karyawan | 1 akun 1 perangkat (`user_devices`), cek silang daftar nomor karyawan, batas 10 referral/bulan | IT, HR |
| Ulasan & struk palsu | OCR, hash duplikat, moderasi, poin hanya untuk struk terverifikasi | Tim Konten |
| Transaksi fiktif di kasir | Poin aktif hanya setelah konfirmasi & cocok dengan data POS; audit acak harian | Kepala Unit, Audit Internal |
| Biaya Point membengkak | Anggaran bulanan per unit, batas 1.000 poin aktivitas/hari, laporan biaya harian | Keuangan |
| Kebocoran dokumen identitas | Enkripsi at-rest, disk privat + signed URL, akses berbasis peran, log akses, uji penetrasi sebelum Fase 2 | IT, Legal |
| Kode voucher difoto | QR voucher dinamis 60 detik; validasi sekali pakai di server | IT |
| Manipulasi saldo | Tidak ada penulisan saldo langsung; semua lewat ledger + idempotency key | IT |

**Privasi:** UU PDP — tujuan pengumpulan dinyatakan saat meminta dokumen; persetujuan berbagi antar unit dicatat (`data_sharing_consents`); retensi dokumen identitas ditetapkan (usul: 24 bulan setelah akun tidak aktif, kecuali kewajiban BPR); Play Store Data Safety diperbarui; SDK yang tidak dipakai dilepas.

**Praktik yang dilarang (ditegakkan di sistem & SOP):** mendaftarkan nomor sendiri/keluarga/sesama karyawan untuk poin referral; membuat QR tanpa transaksi atau scan untuk diri sendiri; menulis ulasan palsu atau menyuruh memberi bintang 5; memotret/menyimpan dokumen konsumen di HP pribadi; menjanjikan poin untuk pengajuan pinjaman BPR.

---

## 18. Non-Fungsional & Metrik

### 18.1 Kinerja & keandalan

| Aspek | Target |
|---|---|
| Scan QR (server) | P95 ≤ 1,5 detik |
| Pencarian kuliner radius 20 km | P95 ≤ 500 ms (index `lat,lng` + cache) |
| Ringkasan Point | ≤ 300 ms (cache `user_point_balances`) |
| Unggah struk/foto | ≤ 1 MB setelah kompresi klien; unggah ulang otomatis saat jaringan pulih |
| Ketersediaan | 99,5% bulanan; panel kasir tetap bisa menampilkan QR meski lambat (cache 30 detik) |
| Offline | Aplikasi menampilkan data terakhir; scan & klaim butuh jaringan (tidak boleh antre offline untuk mencegah ganda) |

### 18.2 Observability

- Log setiap scan: `device_id`, `user_id`, `merchant_id`, `cashier_id`, IP, hasil validasi, durasi.
- Job harian rekonsiliasi: hitung kecocokan Point vs POS; alert ke IT & Keuangan bila < 95%.
- Alert: QR gagal > 5% per unit, saldo negatif baru, lonjakan reversal, referral mencurigakan.

### 18.3 Analitik & KPI Fase 0

Event yang dicatat di `analytics_events`:

| `event_key` | Bermakna? | Dipakai untuk |
|---|---|---|
| `qr_scan_purchase` | Ya | Transaksi QR per unit |
| `booking_servis_created` | Ya | Retensi bengkel |
| `review_receipt_submitted` | Ya | Kuliner (F1) |
| `event_checkin` | Ya | Kehadiran |
| `contact_dealer` | Ya | Prospek |
| `used_motor_ad_created` | Ya | Fase 2 |
| `app_open`, `daily_checkin` | **Tidak** | Bukan pengguna aktif bernilai |

**Pengguna aktif bernilai** = minimal 1 aksi bermakna per minggu. Check-in saja tidak dihitung.

| KPI | Definisi | Target |
|---|---|---|
| WAU bernilai | jumlah pengguna dengan ≥1 aksi bermakna / minggu | naik `[__]`% 4 minggu berturut-turut |
| Motor terdaftar | `nomor_rangkas` terverifikasi | `[__]` unit |
| Transaksi QR | transaksi per unit per bulan | `[__]` per unit |
| Kecocokan Point | poin cocok / total saat audit | ≥ 95% |
| Biaya Point | poin beredar vs anggaran | terkendali |
| Servis tepat waktu | booking selesai tepat waktu / total | naik |

Angka `[__]` diisi manajemen sebelum Fase 0 dimulai; tanpa angka, KPI tidak dapat dinilai.

---

## 19. Rencana Kerja & Gerbang

### 19.1 Fase 0 — 8 minggu (Des 2026 – Jan 2027), 4 sprint

| Sprint | Fokus backend | Fokus mobile | Keluar |
|---|---|---|---|
| S1 | Migrasi ledger, `point_rules`, level; perbaikan `VoucherController`; seed data | Rebrand, navigasi Indonesia, layar Point & Level, Voucher Saya terhubung | Poin bisa dilihat & ditukar (manual) |
| S2 | `pos_point_qrs`, `pos_transactions`, dispatcher scan, rekonsiliasi Mode A | Hasil scan: poin tertunda, voucher terpakai; riwayat | Scan kasir uji di 1 unit |
| S3 | Panel kasir web, laporan harian, reversal/refund, multi-motor + SKY API | Multi-motor, SKY, verifikasi identitas | Uji di 2 unit |
| S4 | Feature gate, analitik, hardening, uji beban | Polish, Play Store listing, pelatihan kasir | Rollout 4 unit |

### 19.2 Gerbang antar-fase

Fase berikutnya dimulai hanya bila: (1) pengguna aktif bernilai naik 4 minggu berturut-turut, (2) uji keamanan lulus, (3) persetujuan kepatuhan BPR (khusus Fase 3). Bila gagal, fokus kembali ke Fase 0 — jangan menambah modul di atas fondasi yang belum terbukti.

### 19.3 Tim & tanggung jawab

| Peran | Tanggung jawab |
|---|---|
| Tim Aplikasi (IT) | Fitur, keamanan data, dashboard, perbaikan masalah, SLA insiden |
| Marketing/CRM | Deal harian, misi mingguan, kampanye musiman, notifikasi |
| Keuangan | Nilai & anggaran Point, pencatatan Point beredar sebagai kewajiban, laporan biaya per unit |
| Kepala Unit | Target transaksi QR & pengguna aktif, pemantauan keluhan, keputusan sanksi |
| Legal & Kepatuhan | Persetujuan berbagi data antar badan hukum, materi pembiayaan sesuai ketentuan OJK |
| Tim Konten Kuliner | Isi 200–300 menu awal sebelum Fase 1, moderasi ulasan harian |

---

## 20. Risiko & Pertanyaan Terbuka

### 20.1 Risiko

| # | Risiko | Dampak | Mitigasi |
|---|---|---|---|
| R1 | Kasir tidak membuat QR | Seluruh mesin Point mati | Panel 3 tombol, target per unit, laporan harian, insentif Kepala Unit |
| R2 | Liabilitas Point membengkak | Beban keuangan | Anggaran per unit, laporan harian, nilai tukar 1:10, batas harian |
| R3 | Persepsi "poin tidak berguna" | Kehilangan kepercayaan | Katalog penukaran nyata di unit sendiri sejak hari pertama, pengingat kedaluwarsa |
| R4 | Kecurangan kasir/konsumen | Kerugian & reputasi | QR sekali pakai, rekonsiliasi POS, audit acak, sanksi bertahap |
| R5 | Kebocoran dokumen identitas | Sanksi hukum & reputasi | Disk privat, enkripsi, akses berbasis peran, uji penetrasi |
| R6 | OCR struk tidak akurat | Moderasi menumpuk | Fallback input manual, moderasi bertahap, target akurasi sebelum Fase 1 |
| R7 | Integrasi n8n/dealer gagal | Booking tidak masuk | Retry + antrean, status `external_status`, notifikasi CS |
| R8 | Rollout 4 fase terlalu ambisius untuk tim kecil | Kualitas turun | Gerbang kualitas, scope per fase dikunci, tidak menambah modul di tengah fase |
| R9 | Rebrand membingungkan pengguna lama | — | TB One belum rilis konsumen; komunikasi "aplikasi baru THETA" |

### 20.2 Pertanyaan yang harus dijawab sebelum S1

1. Angka target KPI Fase 0 (`[__]`) untuk WAU, motor terdaftar, transaksi per unit — siapa yang menetapkan?
2. Berapa anggaran Point per unit per bulan, dan siapa yang menyetujui penambahan?
3. Masa berlaku QR kasir: 5 menit cukup, atau perlu menyesuaikan antrean kasir?
4. Kebijakan voucher: apakah boleh digabung dengan promo kasir? (usulan: tidak)
5. Apakah Point dapat hangus tanpa penggantian saat voucher kedaluwarsa? (usulan: ya, dinyatakan di S&K)
6. Mekanisme hadiah event: doorprize vs undian masih belum diputuskan — memengaruhi skema `events`.
7. Batas penukaran "Point besar" yang mewajibkan status Terverifikasi: berapa nilainya?
8. Daftar nomor karyawan grup untuk pengecualian referral: sumber data mana (HR)?
9. Apakah aplikasi dirilis untuk iOS juga, atau Android saja pada Fase 0? (`in_app_update` menunjukkan Android-first)
10. Retensi dokumen identitas: 24 bulan cukup, atau mengikuti ketentuan BPR?
11. Apakah kredit dana tunai BPR wajib menampilkan disclaimer OJK tertentu di aplikasi?
12. Siapa PIC Aplikasi Theta dan Admin IT untuk pelaporan masalah harian (diisi di materi sosialisasi)?

---

## 21. Definition of Done (Fase 0)

Sebuah fitur dianggap selesai bila seluruh poin berikut terpenuhi:

- [ ] Perilaku sesuai kriteria penerimaan di Bagian 9 dan 13, diuji di perangkat nyata.
- [ ] Semua mutasi poin lewat ledger; tidak ada penulisan `total_points` langsung dari controller.
- [ ] Idempotensi: scan/check-in/konfirmasi berulang tidak menggandakan poin.
- [ ] Endpoint baru punya validasi request, throttle, otorisasi guard yang benar, dan pesan error berbahasa Indonesia.
- [ ] Endpoint baru tercatat di Postman collection `docs/postman` dan di dokumen ini.
- [ ] Feature gate tersedia agar fitur dapat dimatikan tanpa rilis aplikasi.
- [ ] Telemetri: aksi bermakna tercatat di `analytics_events`.
- [ ] Tidak ada data pribadi/dokumen identitas di URL publik atau log.
- [ ] Laporan harian unit (transaksi, poin, voucher) dapat diunduh Keuangan.
- [ ] Layar baru mengikuti desain sistem: Poppins, navy `#002E8A`, teks Indonesia, state kosong & error jelas.
- [ ] SOP kasir & materi pelatihan tersedia untuk unit yang diaktifkan.

---

## 22. Status Implementasi (30 November 2026)

Bagian ini mencatat apa yang **sudah berjalan di kode** setelah mockup `261129-ThetaApp-Draft.html`, agar tidak tertukar dengan rencana.

| Area | Status | Bukti |
|---|---|---|
| Rebrand nama tampilan | Selesai | `main.dart` (`title: 'THETA'`), `AndroidManifest.xml` (`android:label="THETA"`) |
| Navigasi 4 tab + Scan tengah | Selesai | `theta_bottom_nav.dart`, `main_screen.dart` (Beranda, Motor, Scan, Komunitas, Kuliner) |
| Header beranda (logo, sapaan, Point, avatar) | Selesai | `theta_home_header.dart` |
| Pintasan Aksesoris, Apparel, Dana Tunai, Voucher | Selesai | `beranda_screen.dart` + `coming_soon_screen.dart` |
| Deal hari ini (statis) menggantikan section event; Menu Cepat disembunyikan | Sesuai permintaan 30 Nov 2026 | `beranda_deal_section.dart`; blok lama dikomentari di `beranda_screen.dart` |
| Chip tier di samping nama + check-in harian | Selesai (tier dari `/loyalty-tiers`; check-in `GET/POST /checkin`, +5 Point, ikut batas harian) | `theta_home_header.dart`, `beranda_checkin_card.dart`, `CheckinController` |
| Tab Motor: katalog motor baru | Selesai (memakai `ProdukScreen` embedded) | `motor_tab_screen.dart`, `produk_screen.dart` (`embedded`) |
| Tab Motor bekas, Komunitas, Kuliner | Halaman "segera hadir" | `coming_soon_screen.dart`, `komunitas_screen.dart`, `kuliner_screen.dart` |
| Point & Level: saldo, tier, riwayat, katalog tukar | Selesai di mobile (data dari `/user`, `/loyalty-tiers`, `/activity`, `/rewards`, `/reward/{id}/claim`) | `point_screen.dart` |
| Voucher Saya: daftar + QR | Selesai (data `/reward-claims`; QR dari `kode_voucher`) | `voucher_saya_screen.dart`, `RewardClaimController` |
| Menu Akun (Point, Voucher, Verifikasi) | Selesai; verifikasi masih "segera hadir" | `akun_screen.dart` |
| Ledger Point & mesin Point | Selesai | `point_transactions`, `PointService::award/spend`, idempoten + batas 1.000/hari |
| QR kasir memberi Point | Selesai | kolom `qrcodes.poin`, `QrcodeCrudController`, `QrScanController` (`points_awarded`, `points_balance`, `points_capped`) |
| Voucher sekali pakai & scope merchant | Selesai | `reward_claims.used_at/used_merchant_id`, update atomik di `VoucherScanLogController` |
| Order motor tidak memberi Point | Selesai | blok `OrderMotorWorkflowService` dikomentari (tidak dihapus) |
| Level 12 bulan + syarat transaksi/servis | Selesai (on-the-fly) | `LoyaltyTierController`, `config/loyalty.php` |
| Panel kasir, `pos_point_qrs`, rekonsiliasi POS | **Belum** — pekerjaan backend Fase 0 | Bagian 13.1, 16.2 |
| Booking SKY (dealer vs rumah, peta, biaya kunjungan) | Selesai | `booking_services.type/visit_fee/address/location_*`, `SkyVisitFeeService`, `sky_location_picker_screen.dart` |
| Multi-motor (kolom km/pajak/KSG) | **Belum** | Bagian 9.5, 14.2 |
| Deal harian, misi, klub/touring, kuliner, aksesoris, motor bekas, BPR | **Belum** — halaman placeholder | Bagian 7–9 |

**Prinsip yang dipegang:** halaman tanpa API tidak menampilkan angka atau contoh transaksi palsu. Semua ketiadaan data dirender sebagai "segera hadir" dengan penjelasan fitur yang akan datang.

---

## Lampiran A — Peta Fitur ke Kode yang Sudah Ada

| Fitur pitch | Backend | Mobile |
|---|---|---|
| Login HP + OTP | `AuthController`, `OtpService`, `WhatsAppService` | `login_screen.dart`, `otp_screen.dart` |
| Kartu Motor | `MyMotorController`, `nomor_rangkas` | `motor_saya_screen.dart`, `registrasi_motor_screen.dart` |
| Booking servis | `BookingServiceController`, `BookingCancelPolicy`, `ServiceReminderService` | `layanan_servis_screen.dart` + widgets |
| SKY | `SkyController` (web), `sky_submissions` | belum ada |
| Katalog motor | `ProductController`, `Group`, `Variant` | `produk_screen.dart`, `detail_produk_screen.dart` |
| Simulasi kredit | `CreditSimulationController`, `credit_tenors` | `simulasi_kredit_screen.dart` |
| Hubungi Dealer | `DealerController`, `consultations` | `dealer_screen.dart` |
| Event + check-in | `EventController`, `EventCheckinService`, `event_checkins` | `event_screen.dart`, `detail_event_screen.dart` |
| Scan QR | `QrScanController`, `qrcodes`, `qr_scan_logs` | `scanqr_screen.dart`, `scan_success_screen.dart` |
| Voucher/Reward | `Reward`, `RewardClaim`, `RewardController`, `VoucherController` (dummy) | `akun/voucher_screen.dart`, `akun/rewards_screen.dart` (belum terhubung) |
| Level | `config/loyalty.php`, `LoyaltyService`, `LoyaltyTierController` | `akun/membership_screen.dart` (belum terhubung) |
| Riwayat poin | `ActivityController`, `activity_logs` | `aktivitas/aktivitas_screen.dart` (belum terhubung) |
| Notifikasi | `NotificationController`, `notifications`, FCM | `notifikasi_screen.dart` |
| Feature maintenance | `FeatureStatus`, `AppConfigController` | `app_config_provider.dart`, `maintenance_dialog.dart` |
| Klub, misi, referral, kuliner, bekas, BPR, aksesoris | **belum ada** | **belum ada** |

---

## Lampiran B — Backlog Epik (ID untuk tiket)

| Epik | Judul | Fase | Prioritas |
|---|---|---|---|
| E01 | Rebrand THETA (nama, ikon, onboarding, navigasi) | 0 | P0 |
| E02 | Ledger Point + aturan + saldo | 0 | P0 |
| E03 | QR kasir + rekonsiliasi Mode A | 0 | P0 |
| E04 | Panel kasir web + laporan unit | 0 | P0 |
| E05 | Voucher Saya nyata (ganti dummy) | 0 | P0 |
| E06 | Level Bronze–Platinum (12 bulan) | 0 | P1 |
| E07 | Kartu Motor multi-motor + pengingat STNK/oli/KSG | 0 | P0 |
| E08 | Booking SKY + biaya kunjungan + lokasi | 0 | P1 |
| E09 | Verifikasi identitas (2 tingkat) + log akses | 0 | P1 |
| E10 | Device binding + anti-fraud dasar | 0 | P1 |
| E11 | Analitik aksi bermakna + dashboard KPI | 0 | P1 |
| E12 | Deal harian + misi mingguan | 1 | P1 |
| E13 | Kuliner: tempat, menu, peringkat radius 20 km | 1 | P0 |
| E14 | Ulasan berstruk + OCR + moderasi | 1 | P0 |
| E15 | Klub + touring berbayar | 1 | P1 |
| E16 | Aksesoris & apparel | 1 | P2 |
| E17 | Referral (akun & STU) | 1 | P1 |
| E18 | Motor bekas: stok dealer + iklan pengguna | 2 | P0 |
| E19 | Taksiran & tukar tambah | 2 | P1 |
| E20 | BPR Kredit Dana Tunai | 3 | P0 |
| E21 | Merchant kuliner luar grup | 3 | P2 |

---

## Lampiran C — Glosarium

| Istilah | Arti |
|---|---|
| **Point** | Mata uang loyalitas THETA; 1 Point = Rp 10 |
| **Point didapat** | Total Point masuk dalam 12 bulan terakhir, termasuk yang sudah ditukar — dasar perhitungan level |
| **Point tertunda** | Point dari transaksi yang belum cocok dengan data kasir |
| **QR kasir** | QR sekali pakai yang dibuat kasir per transaksi untuk mengklaim Point |
| **Unit** | Unit usaha grup: Kinol, Hawker, Theta Mart, Toko ATK/UMC, bengkel/dealer, Theta Mokas |
| **Mitra Grup** | Label untuk unit internal pada daftar kuliner; tidak menaikkan peringkat |
| **SKY** | Servis Kunjung Yamaha — servis di rumah dengan biaya kunjungan |
| **STU** | Pembelian motor yang tercatat sebagai penjualan unit (referral bernilai 10.000 Point) |
| **KSG** | Kartu Servis Gratis (status servis gratis pada Kartu Motor) |
| **Berstatus Terverifikasi** | Akun dengan KTP + swafoto yang sudah dicek admin |
| **WAU bernilai** | Pengguna dengan minimal 1 aksi bermakna per minggu; check-in saja tidak dihitung |

---

*Dokumen ini adalah draft. Scope Fase 0 dikunci setelah Bagian 20.2 dijawab dan angka KPI Bagian 18.3 ditetapkan.*
