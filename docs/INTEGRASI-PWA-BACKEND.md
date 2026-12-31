# Integrasi Backend PWA THETA

Dokumen ini merinci integrasi backend/API PWA di `pwa/` dengan Laravel API THETA.
Acuan perilaku dan bentuk data adalah aplikasi Android di:

`D:\Mobile Apps\tbmobileapps-adi\tbmobileapps`

PWA memakai API yang sama, bukan backend baru.

## 1. Arsitektur

- PWA: Vue 3 + Vite, disajikan Laravel di `/app/`.
- API: `/api/v1` pada domain yang sama.
- Base URL dapat dioverride dengan `VITE_API_BASE`.
- Autentikasi: Bearer token.
- Token konsumen disimpan di `localStorage` (`theta_token`, `theta_role`, `theta_user`). Token Sanctum kedaluwarsa **30 hari** (env `SANCTUM_EXPIRATION_MINUTES`, default `43200`); PWA menangani 401 dengan menghapus sesi lalu mengarahkan ke login (`?expired=1`).
- Token kasir memakai guard `user_merchant`.
- Semua request memakai wrapper `pwa/src/lib/api.js`:
  - `Authorization: Bearer <token>` jika ada sesi,
  - timeout 20 detik,
  - response 401 menghapus sesi lokal,
  - envelope `status`, `code`, `message`, `data` dibaca konsisten.

## 2. Endpoint yang sudah terintegrasi

### 2.1 Autentikasi

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/auth/login` | POST | Publik | `LoginView` | Body `phone_number`, `password`; menghasilkan token konsumen. |
| `/auth/merchant-login` | POST | Publik | `MerchantLoginView` (`/merchant/login`) | Body `login`, `password`; login email/nomor HP kasir. |
| `/auth/register` | POST | Publik | `RegisterView` | Body `name`, `birth_date` (`dd/mm/yyyy`, wajib, minimal 18 tahun), `phone_number`, `password`, `password_confirmation`; menyimpan `tgl_lahir` ke `user_public_profiles`, membuat akun pending, dan mengirim OTP. |
| `/auth/verify-otp-register` | POST | Publik | `OtpView` | Body `phone_number`, `otp` 6 digit; mengaktifkan akun. Maks. 5 salah per OTP (OTP hangus), limiter `otp-verify` per nomor HP (10/menit). |
| `/resend-otp-register` | POST | Publik | `OtpView` | Body `phone_number`; kirim ulang OTP registrasi. |
| `/auth/forgot-password` | POST | Publik | `ForgotPasswordView` | Body `phone_number`; mengirim OTP reset password. |
| `/auth/verify-otp-forgot-password` | POST | Publik | `OtpView` | Body `phone_number`, `otp` 6 digit; mengembalikan `reset_token`. Maks. 5 salah per OTP, limiter per nomor HP. |
| `/auth/reset-password` | POST | Publik | `ResetPasswordView` | Body `phone_number`, `reset_token`, `new_password`, `new_password_confirmation`. |
| `/resend-otp-forgot-password` | POST | Publik | `OtpView` | Body `phone_number`; kirim ulang OTP reset password. |
| `/logout` | POST | `user_public` | `AccountView` | Logout konsumen. |
| `/auth/merchant-logout` | POST | `user_merchant` | `AccountView` | Logout kasir. |

Catatan: nomor HP dinormalisasi backend ke format `62...`. Login tetap bisa memakai `08...` karena backend menormalisasi input.

### 2.1.1 Alur registrasi, OTP, dan lupa password

Registrasi:

1. `RegisterView` mengirim `name`, `birth_date`, `phone_number`, `password`, `password_confirmation` ke `/auth/register`.
   `birth_date` wajib berformat `dd/mm/yyyy` dan ditolak 422 (`Anda harus berusia minimal 18 tahun untuk mendaftar`) bila calon member belum berumur 18 tahun; tanggal lahirnya disimpan sebagai `user_public_profiles.tgl_lahir`.
2. Backend membuat akun berstatus `pending` dan mengirim OTP WhatsApp **6 digit** (berlaku 5 menit).
3. PWA membuka `OtpView` dengan query `phone` dan `type=register`.
4. `OtpView` mengirim `phone_number` + `otp` 6 digit ke `/auth/verify-otp-register`.
5. Setelah berhasil, PWA membuka halaman sukses dan mengarahkan pengguna ke login.
6. Tombol kirim ulang memakai `/resend-otp-register`.

Keamanan OTP (registrasi, lupa password, ganti nomor HP):

- Kode OTP **6 digit** angka 0–9 (`OtpService::OTP_LENGTH`), bukan lagi 4 digit tanpa angka 4.
- **Maksimal 5 percobaan salah per OTP** (`OtpService::MAX_ATTEMPTS`). Salah ke-5 menghanguskan OTP (pesan `Kode OTP salah. Batas percobaan tercapai. Silakan minta kode OTP baru.`, HTTP 429); pengguna harus minta kode baru. Percobaan salah ke-1..4 tetap dihitung walau OTP belum hangus.
- Verifikasi dibatasi **per nomor HP** lewat limiter `otp-verify`: 10 percobaan/menit per nomor (bukan per IP), memakai nomor yang dinormalisasi sehingga `08...` dan `628...` masuk kunci yang sama. Kirim/permintaan OTP (`otp-send`) juga memakai kunci nomor HP yang dinormalisasi (10/hari + cooldown 1 menit).
- Kolom `otp_attempts` ada di `user_publics` dan `phone_change_requests`; di-reset setiap OTP baru dikirim dan setelah verifikasi berhasil.

Lupa password:

1. `ForgotPasswordView` mengirim nomor HP ke `/auth/forgot-password`.
2. PWA membuka `OtpView` dengan `type=forgot`.
3. Verifikasi OTP memakai `/auth/verify-otp-forgot-password` dan menerima `reset_token`.
4. `ResetPasswordView` mengirim `phone_number`, `reset_token`, `new_password`, dan `new_password_confirmation` ke `/auth/reset-password`.
5. Setelah berhasil, pengguna diarahkan ke halaman sukses lalu login kembali.
6. Kirim ulang OTP memakai `/resend-otp-forgot-password`.

Penjagaan stack: halaman sukses hanya boleh dibuka sekali setelah OTP berhasil. Tombol back browser dari halaman sukses diarahkan ke login, dan halaman OTP/daftar/reset lama tidak bisa dibuka kembali setelah sukses. Ini meniru `pushAndRemoveUntil` + `PopScope(canPop: false)` pada aplikasi Android.

### 2.2 Beranda konsumen

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/user` | GET | `user_public` | `ConsumerHome`, fallback `AccountView` | Nama dan saldo Point. |
| `/user-motor` | GET | `user_public` | `ConsumerHome` | Kartu Motor Saya; filter `approved`/`verified`, fallback `pending`. |
| `/checkin` | GET | `user_public` | `ConsumerHome` | Status check-in, streak, point hari ini. |
| `/checkin` | POST | `user_public` | `ConsumerHome` | Check-in harian. |
| `/loyalty-tiers` | GET | `user_public` | `ConsumerHome`, `PointView` | Level efektif terjamin (`current_tier`, `achieved_at`, `review_at`), `points_earned_12m`, `transactions_12m` (transaksi terverifikasi), `ontime_services_12m`, `transactions_breakdown`, `next_tier` + `shortages`. |
| `/daily-deals` | GET | Publik (auth opsional) | `ConsumerHome` | Deal harian aktif pada periode hari ini; `umum` untuk semua, `khusus_silver` hanya untuk Silver ke atas; acak stabil per hari; satu batas total `display_limit`. |
| `/rewards` | GET | Publik (token opsional) | `PointView` | Katalog reward yang bisa ditukar dengan Point. Bila token dikirim, tiap item menyertakan status klaim pengguna (`max_per_user`, `claimed_count`, `remaining_claim_quota`, `can_claim`). |
| `/notifications/unread-count` | GET | `user_public` | `ConsumerHome` | Titik notifikasi pada lonceng. |
| `/activity` | GET | `user_public` | `PointView` | Riwayat perolehan/pemakaian Point. Mendukung `?page=&per_page=` (default 10, maks 50) → `data.items` + `data.meta`; tanpa parameter tetap array (kompatibel Flutter). |

### 2.3 Notifikasi

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/notifications` | GET | `user_public` | `NotificationsView` | Pagination `page`; filter `category`. |
| `/notifications/{id}/read` | POST | `user_public` | `NotificationsView` | Menandai satu notifikasi dibaca. |
| `/notifications/read-all` | POST | `user_public` | `NotificationsView` | Menandai semua notifikasi dibaca. |
| `/notifications/unread-count` | GET | `user_public` | `ConsumerHome` | Jumlah belum dibaca. |

Kategori yang dikenali backend: `QR Scan`, `Order Motor`, `Booking Service`, `Service Reminder`, `Nomor Rangka`.

Catatan: halaman detail notifikasi (`GET /notifications/{id}`) belum dibuat di PWA.

### 2.4 Akun

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/account/profile` | GET | `user_public` | `AccountView`, `ProfileView` | Nama, nomor HP, foto profil, membership/tier dan Point. |
| `/user` | GET | `user_public` | fallback `AccountView` | Dipakai jika endpoint profil gagal. |
| `/account/profile/edit` | POST | `user_public` | `ProfileView` | Multipart `full_name`, `gender`, `birth_date` (`dd/mm/yyyy`, minimal 18 tahun — ditolak 422 "Anda harus berusia minimal 18 tahun."), `photo_filename` opsional. |
| `/account/profile/ganti-password` | POST | `user_public` | `ChangePasswordView` | `old_password`, `new_password`, `new_password_confirmation`. |
| `/account` | DELETE | `user_public` (throttle 5/jam) | `SettingsView` | Body `password` + `confirm` (`HAPUS`). Nonaktifkan akun (`status_akun=nonaktif`) **tanpa menghapus data**; 422 bila ada transaksi aktif (booking, pesanan toko/motor, pengajuan BPR, iklan mokas pending); password salah 422 "Password tidak sesuai."; sukses mencabut token login & token push. |
| `/account/request-ganti-nomor-hp` | POST | `user_public` | `ChangePhoneView` | `new_phone_number`; mengirim OTP ke nomor baru. |
| `/account/verify-ganti-nomor-hp` | POST | `user_public` | `PhoneOtpView` | `phone_number`, `otp` 6 digit. Maks. 5 salah per OTP (OTP hangus), limiter `otp-verify` per nomor HP. |
| `/account/resend-otp-change-number` | POST | `user_public` | `PhoneOtpView` | `new_phone_number`; kirim ulang OTP. |

Halaman akun PWA sekarang mengikuti struktur aplikasi Android: ringkasan profil, menu `THETA`, `ACCOUNT`, `DUKUNGAN`, `SESI`, tombol muat ulang, dan konfirmasi sebelum keluar. Halaman turunan:

- Profil Saya: edit nama, tanggal lahir, jenis kelamin, dan foto; nomor HP hanya-baca.
- Pengaturan: Ganti Password dan Ganti Nomor HP.
- Ganti Nomor HP: kirim OTP, verifikasi 6 digit, kirim ulang setelah 60 detik.
- Bantuan: FAQ dan kontak WhatsApp/email.

Catatan: `api()` di PWA mendukung opsi `clearAuthOn401: false` agar password lama yang salah tidak menghapus sesi login.

### 2.5 Motor dan katalog

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/products` | GET | Publik | `MotorView` | Katalog motor baru; kategori dan produk. |
| `/products/{id}` | GET | Publik | `ProductDetailView` | Detail varian, fitur, spesifikasi. |
| `/products/order` | POST | `user_public` | `OrderMotorView` | `variant_id`, `model`, `warna`, `tipe_pembayaran` (`cash`/`kredit`), `setuju_dihubungi`. **Penjagaan anti-spam:** ditolak 422 bila user masih punya pesanan motor berstatus `pending` (`data.pending_order_id`, `data.pending_order`); baris user dikunci dalam transaksi sehingga dua tap bersamaan tidak meloloskan dua pesanan. Respons memuat `order_id`, `status_label`, `status_tone`, `can_cancel`. |
| `/order-motor` | GET | `user_public` | `StoreOrdersView` (tab Motor), `OrderMotorView` | Daftar pesanan motor milik user (array di `data`), terbaru dulu: `order_id`, `model`, `warna`, `tipe_pembayaran(_label)`, `status`, `status_label`, `status_tone`, `can_cancel`, `image`, `price`, `variant_name`, `group_name`, `created_at`, `updated_at`. |
| `/order-motor/{orderId}` | GET | `user_public` | `MotorOrderDetailView` | Detail satu pesanan milik user (menerima `order_id` atau `id`); pesanan user lain 404. |
| `/order-motor/{orderId}/cancel` | POST | `user_public` | `MotorOrderDetailView` | Batalkan hanya saat status `pending`; user lain 404; status lain 400 dengan pesan Indonesia. Setelah batal mengirim Notification + FCM "Pemesanan Motor Dibatalkan" dan mengembalikan data pesanan terbaru (`can_cancel=false`). |
| `/credit-simulation/tenors` | GET | Publik | `CreditSimulationView` | Pilihan tenor aktif. |
| `/credit-simulation/variants/{id}` | GET | Publik | `CreditSimulationView` | OTR, DP minimal, dan nama varian. |
| `/credit-simulation/calculate` | POST | Publik | `CreditSimulationView` | `variant_id`, `tenor_id`, `dp`; hasil angsuran dan disclaimer. |
| `/user-motor` | GET | `user_public` | `ConsumerHome`, `MyMotorView`, `BookingServiceView` | Motor milik user dan riwayat servis. Riwayat diambil dari cache per nomor rangka (30 menit, kunci `riwayat_servis:{rangka}`); motor yang belum ada di cache diambil paralel (`Http::pool`, `connectTimeout(3)`, `timeout(5)`), motor `rejected` dilewati. |
| `/motor-registration` | POST | `user_public` | `AddMotorView` | JSON `nomor_rangka`, `phone_number`, `nik` (16 digit). **Verifikasi otomatis:** backend mengecek kepemilikan lewat API data penjualan (`POST` nomor_rangka + NIK, endpoint sama dengan riwayat servis) → cocok: status `verified` + notifikasi/FCM "Verifikasi Nomor Rangka Berhasil"; tidak cocok atau API gagal/timeout: status `pending` untuk verifikasi manual admin. NIK tidak disimpan. KTP/KK tidak lagi diunggah di tambah motor (kolom, disk privat `identity`, command `identity:secure-motor-documents`, dan route admin `GET /admin/motor-document/{id}/{ktp\|kk}` tetap ada untuk data lama dan pengajuan Dana Tunai). Throttle `10,60` (10 percobaan/jam per user). |
| `/services/{nomorRangka}/{svsId}` | GET | `user_public` | `ServiceDetailView` | Detail satu riwayat servis: invoice, dealer, mekanik, paket, part, total biaya. |
| `/dealers?feature=service` | GET | Publik | `BookingServiceView` | Dealer yang tersedia untuk booking servis. |
| `/dealers?feature=sky` | GET | Publik | `BookingServiceView` | Dealer SKY tunggal: Sentral Yamaha Padang beserta koordinatnya. |
| `/booking-servis` | POST | `user_public` | `BookingServiceView` | Membuat booking servis di dealer atau SKY. Ditolak 422 bila akun masih punya booking aktif (`pending/booking/confirmed/progress`); pesan menyebut kode booking & status. H+2–H+7, slot 08:00–15:00. |
| `/booking-servis/sky-estimate` | POST | `user_public` | `BookingServiceView` | Estimasi jarak dan biaya SKY dalam radius 10 km dari Sentral Yamaha Padang. |
| `/booking-servis/status` | GET | `user_public` | `BookingStatusView` | Pagination status booking; `can_cancel` dan `cancel_reason` dari backend. |
| `/booking-servis/batal` | POST | `user_public` | `BookingStatusView` | Body `booking_id`; dealer memakai DPACK, SKY hanya ubah database lokal. |

**Point servis tepat waktu:** booking dealer (`type=dealer`) yang berstatus selesai (`done`/`completed`) mendapat **300 Point** bila tanggal selesai (`completed_at`) tidak melewati `tanggal` booking. Rule `ontime_service`, idempotency `booking_service:{id}`, masuk batas aktivitas 1.000 Point/hari, dan maksimal **4 kali per tahun kalender** (servis ke-5 di tahun yang sama tidak mendapat Point). Booking SKY tidak mendapat Point ini. `completed_at` diisi saat status berubah menjadi `done`/`completed`, baik dari admin maupun sinkron DPACK.

Belum dibuat di PWA:

- detail dealer.

Alur pesanan motor: form `OrderMotorView` → setelah sukses langsung `router.replace` ke `/consumer/pesanan-motor/{order_id}?baru=1` (`MotorOrderDetailView`) sehingga tombol back tidak membuka form lagi. Selama user punya satu pesanan motor `pending`, tombol **Pesan Sekarang** dinonaktifkan dengan banner peringatan + tautan ke detail, dan server menolak permintaan baru dengan 422 (satu pesanan `pending` per user, dikunci di transaksi). Riwayat & pembatalan: Akun → **Pesanan Saya** tab **Motor** (`/consumer/pesanan?seg=motor`); pembatalan hanya saat status `pending` dan mengirim notifikasi + FCM.

Alur tambah motor:

1. Tombol Tambah Motor aktif jika tidak ada motor berstatus `pending`.
2. Jika ada motor `pending`, tombol dinonaktifkan dan muncul keterangan bahwa motor sedang dalam proses verifikasi.
3. `AddMotorView` mengirim JSON `nomor_rangka`, `phone_number`, dan `nik` (16 digit) ke `/motor-registration`.
4. Backend mengecek kepemilikan ke API data penjualan (POST `nomor_rangka` + `nik`).
   - Cocok (`ditemukan: true`) → motor langsung `verified`, lalu `nomor_plat` & `nama_model` diisi dari data servis (`GET ?id={nomor_rangka}`, baris pertama `plat`/`prod_nm`, sama seperti verifikasi manual admin), notifikasi + FCM "Verifikasi Nomor Rangka Berhasil" dibuat; halaman sukses menyatakan motor sudah terverifikasi. Bila data servis kosong/gagal diambil, motor tetap `verified` dengan `nomor_plat`/`nama_model` null.
   - Tidak cocok, atau API gagal/timeout → motor `pending` dan diverifikasi manual admin; halaman sukses menampilkan estimasi verifikasi maksimal 2 hari kerja.
5. Verifikasi manual admin (`NomorRangkaCrudController`) tetap berlaku untuk motor `pending`.
6. Notifikasi kategori `Nomor Rangka` tampil di halaman Notifikasi PWA.

Verifikasi otomatis memakai `App\Services\Motor\MotorOwnershipService` (config `services.riwayat_service.url` + `secret`, token `X-XSRF-TOKEN` = `md5(tanggal + secret)`); NIK dan nomor rangka tidak ditulis ke log. Bila motor diverifikasi admin, moment yang sama tetap mengisi `nomor_plat`/`nama_model` dari data servis seperti sebelumnya.

Alur My Motor:

1. `MyMotorView` memuat `/user-motor`.
2. Motor terverifikasi (`approved`/`verified`) bisa dipilih dan dipakai untuk booking; motor `pending` tetap tampil dengan status menunggu verifikasi.
3. Riwayat servis dibaca dari `riwayat_servis` pada response `/user-motor`.
4. Menekan satu riwayat membuka `ServiceDetailView` dan memanggil `/services/{nomorRangka}/{svsId}`.
5. Tombol Layanan Servis membuka `BookingServiceView` dengan motor terpilih; halaman memuat `/dealers?feature=service` dan mengirim booking ke `/booking-servis`.
6. Bottom navigation disembunyikan di halaman Motor Saya, Detail Servis, Booking Servis, dan Status Booking.
7. Booking hanya menerima tanggal 2–7 hari dari hari ini. Form PWA memakai input tanggal native (`input[type=date]` dengan `min` H+2 / `max` H+7); batas tanggal tetap dijaga `BookingServiceRequest` di backend (pesan “Tanggal servis hanya bisa dipilih antara 2 sampai 7 hari dari hari ini.”). Jam servis dealer dan SKY sama: `08:00`–`15:00` interval 30 menit, dijaga di kedua sisi.

Alur status booking:

1. Tab `Status Booking` membuka `BookingStatusView`.
2. Halaman memuat `GET /booking-servis/status` dengan pagination.
3. Kartu menampilkan kode booking, motor, plat, jadwal, dealer, layanan, permintaan khusus, status, serta `can_cancel`/`cancel_reason`.
4. Tombol Batalkan Booking membuka konfirmasi lalu mengirim `POST /booking-servis/batal`.
5. Setelah berhasil, daftar dimuat ulang; jika backend menolak, pesan backend ditampilkan.

Alur SKY:

1. Pilihan tempat servis `SKY` memakai dealer tetap Sentral Yamaha Padang; dropdown dealer biasa tidak ditampilkan.
2. PWA memuat `/dealers?feature=sky` untuk koordinat dealer.
3. User memilih titik rumah lewat peta OpenStreetMap/Leaflet. Saat peta dibuka, PWA otomatis meminta lokasi GPS dan memilih titik saat ini bila diizinkan. Titik di luar radius 10 km ditolak; backend juga memvalidasi lewat `/booking-servis/sky-estimate`.
4. Booking SKY disimpan dengan `type=sky`, `dealer_id` Sentral, koordinat, alamat, patokan, jarak, dan biaya kunjungan.
5. Booking SKY tidak dikirim ke N8N/DPACK. Pembatalan SKY juga hanya mengubah status database lokal dan membuat notifikasi in-app.

### 2.6 Scan QR

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/qr/scan` | POST | `user_public` | `ConsumerScan` (dulu) | Body `qr_code`; kamera dan input manual. Masih tersedia; PWA kini memakai `/qr/consumer-scan`. |
| `/qr/consumer-scan` | POST | `user_public` | `ConsumerScan` | Body `code`; satu pintu scan konsumen tanpa tab mode. Server mengenali jenis kode: **prefix `STRUK-` → QR Code Struk merchant** (`ReceiptTransactionService::scan`; Point dicatat `pending` menunggu konfirmasi kasir; **satu voucher aktif milik konsumen untuk merchant yang sama otomatis ditandai `terpakai`**; respons `data.type = "receipt"`, `title`, `message`, `merchant_name`, `kode_transaksi`, `kode_struk`, `total_belanja`, `points_pending`, `voucher_applied`, `voucher: {claim_id,title,merchant_name,kode_voucher,expired_at}`), prefix `EVT-` / `qrcodes.kode` → alur QR promo/check-in event (sama dengan `/qr/scan`, termasuk cek fitur `qr_scan`), `reward_claims.kode_voucher` → penukaran voucher milik sendiri (`VoucherRedemptionService` mode `consumer_self`, `data.type = "voucher"`), selain itu 404 `QR atau kode tidak dikenali`. |
| `/qr/redeem` | POST | `user_public` | belum dipakai | Endpoint input manual tersedia di backend; PWA kini mengirim input manual ke `/qr/consumer-scan`. Middleware `feature:qr_scan` + `throttle:10,1` (10/menit; ke-11 → 429). |
| `/qr-scan-logs/{id}` | GET | `user_public` | belum dipakai | Detail log scan. |

QR event dengan prefix `EVT-` ditangani backend melalui `EventCheckinService` pada endpoint `/qr/scan`.

Check-in QR event resmi mencatat kehadiran sekaligus memberi **100 Point** (`config('points.rules.event_checkin.points')`, rule `event_checkin`, idempotency `event_checkin:{event_id}:{user_id}`). Point ini masuk batas aktivitas **1.000 Point/hari**. Respons `data` menambahkan `points_awarded`, `points_capped`, `points_balance`, `daily_used`, dan `daily_cap`; bila batas harian tercapai, check-in tetap tercatat dengan `points_awarded = 0` dan `points_capped = true`. Check-in ganda tetap ditolak (400) oleh unique `(event_id, user_public_id)`.

### 2.7 Voucher dan Point

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/reward-claims` | GET | `user_public` | `VouchersView` | Daftar voucher aktif/terpakai/kedaluwarsa. |
| `/reward/{id}/claim` | POST | `user_public` | `PointView` | Tukar Point menjadi voucher. Ditolak 422 "Kamu sudah mencapai batas klaim reward ini." bila melebihi `rewards.max_per_user` (default 1; kosong = tanpa batas). Error server 500 hanya mengembalikan pesan umum. |
| `/vouchers/redeem` | POST | `user_public` | belum dipakai (digantikan `/qr/consumer-scan`) | Body `kode_voucher`; penukaran voucher milik sendiri **default mati** (`VOUCHER_SELF_REDEEM_ENABLED=false` sejak akun kasir tersedia) → 403 "Scan voucher hanya dapat dilakukan oleh kasir merchant". Bila flag diaktifkan lagi, response sama dengan `/voucher-scans` (`is_valid`, `voucher_name`, `merchant_name`, `user_name`, `expired_at`, `voucher_code`). |
| `/rewards` | GET | Publik (token opsional) | `PointView` (tab Tukar) | Katalog reward yang bisa ditukar. Item berisi `id`, `title`, `merchant_name`, `image_url`, `merchant_image_url`, `points_required`, `quantity`, `detail`/`description`, `terms_conditions`, `kind` (`hadiah`/`diskon`), `discount_label` (`Hadiah Langsung`, `Diskon 10%`, `Potongan Rp 25.000`), `period` (`start_date`, `end_date`), serta `max_per_user`, `claimed_count`, `remaining_claim_quota`, `can_claim` bila token dikirim. |
| `/activity` | GET | `user_public` | `PointView` | Riwayat transaksi Point. Dengan `page`/`per_page` mengembalikan `data.items` + `data.meta` (`current_page`, `last_page`, `per_page`, `total`, `from`, `to`); default 10, maks 50; tanpa parameter tetap array. |
| `/missions` | GET | `user_public` | `PointView` (tab Misi) | `missions`: misi sekali "Lengkapi profil + tambah motor" (`steps[].done`, `completed`, `rewarded`). `weekly`: 3 misi mingguan (`key`, `title`, `description`, `target`, `progress`, `done`, `points`, `rewarded`), periode Senin–Minggu WIB. Keduanya otomatis memberi Point bila syarat terpenuhi. |

Point `profile_complete` (200, sekali): profil dianggap lengkap bila nama, tanggal lahir, dan jenis kelamin terisi (tanpa foto) dan user punya minimal satu motor berstatus **`verified`** (motor `pending`/`rejected` tidak dihitung; status `pending` harus disetujui admin dulu). `GET /missions` menghitung progres dan otomatis memberi Point saat kedua syarat terpenuhi (idempotency `profile_complete:{user_id}`, masuk cap aktivitas 1.000/hari). Point dicek saat profil diperbarui, saat motor terverifikasi otomatis (`/motor-registration`), dan saat admin memverifikasi motor pending (`Nomor Rangka → Ubah`).

Misi mingguan (`weekly`): 3 misi ringan per periode Senin 00.00–Minggu 23.59 WIB, diatur di `config/points.php` (`weekly_missions`). Misi yang tersedia: `review_2_menus` (2 menu dari ulasan kuliner `approved` dengan `moderated_at` di minggu berjalan), `store_order_1` (misi "Belanja di Theta Mart": 1 transaksi QR Code Struk `confirmed` minimal Rp 50.000 di merchant internal/unit grup, `confirmed_at` di minggu berjalan; metric `receipt_transaction_confirmed`), `checkin_3_days` (3 tanggal check-in berbeda). Point diberikan otomatis dengan idempotency `weekly_mission:{week_start}:{key}:{user_id}:{round}`, masuk cap aktivitas 1.000/hari; bila ulasan yang sudah disetujui lalu ditolak sehingga target tidak lagi terpenuhi, Point misi dibalik (`weekly_mission_reverse:...`). Progres juga dicek saat check-in, saat ulasan disetujui, dan saat pesanan selesai; `GET /missions` menjadi catch-up.

Kedaluwarsa Point: setiap award aktif membentuk lot di `point_transactions.remaining_points`. Penukaran (`PointService::spend`) dan pembatalan (`PointService::reverse`) memotong lot secara FIFO (kedaluwarsa terdekat lebih dulu); reverse memakai `target_transaction_id` bila tersedia. Command `points:expire` (harian 00:15) membuat transaksi `type=expire` negatif + ActivityLog `Kedaluwarsa` untuk sisa lot yang lewat `expires_at`, mengurangi `total_points` tanpa mengurangi `lifetime_points`; `points:expire-reminder` (harian 08:00) membuat Notification kategori `Point Expiry` tahap H-30/H-7 (`reminder_stage = 30:YYYY-MM-DD` / `7:YYYY-MM-DD`) + FCM bila ada token; `points:audit` adalah pengecekan read-only saldo profil vs ledger vs sisa lot, activity log yatim, dan lot kedaluwarsa tertunda.

Level & benefit: syarat level tetap di `config/loyalty.php` (Bronze 0; Silver 2.000; Gold 6.000 + 6 transaksi terverifikasi; Platinum 15.000 + 2 servis tepat waktu). State per user ada di `user_loyalty_states` (`level_slug`, `achieved_at`, `review_at`, `warned_60_at`, `warned_30_at`) dengan riwayat di `user_loyalty_level_logs`. Point didapat 12 bulan = earn aktif/pending + adjustment negatif (pembatalan); redeem/expire tidak mengurangi. Transaksi terverifikasi = **struk QR Code Struk `confirmed` dengan `total_belanja >= Rp50.000` di merchant grup (`merchants.is_internal = true`)** (`receipt_min_verified`) + pesanan toko `completed` dengan `completed_at` dalam 12 bulan dan `total_price >= Rp50.000`; `qr_merchant` (QR statis lama) sudah **dimatikan** (`false`). Struk dari merchant non-grup tetap memberi Point belanja, tetapi tidak dihitung sebagai transaksi terverifikasi. Sumber diatur di `config('loyalty.verified_transaction_sources')` agar ulasan kuliner bisa ditambahkan nanti. Naik level langsung saat syarat terpenuhi; jaminan 12 bulan; saat `review_at` syarat terpenuhi diperpanjang 12 bulan, kalau tidak turun satu tingkat. Command `loyalty:init` membuat state awal (idempoten), `loyalty:review` harian 00:30 WIB mengevaluasi review dan mengirim peringatan H-60/H-30. Point belanja toko memakai `shop_multiplier` level (Gold ×1,25, Platinum ×1,5, dibulatkan ke bawah).

Deal Hari Ini: `daily_deals` (`title`, `description`, `discount_text`, `terms`, `image`, `merchant_id`, `point_cost` wajib bila aktif, `min_level` nullable `silver|gold|platinum` = level minimum, `daily_quota` nullable, `max_per_user_per_day` default 1, `start_date`, `end_date`, `aktif`). Pool harian = semua deal aktif ber-`point_cost` pada periodenya, **semua level ikut diundi** (deal level tetap tampil ke Bronze dalam keadaan terkunci). `daily_deal_settings.display_limit` (default 3, 1–20) membatasi jumlah tampil; pemilihan acak deterministik per tanggal: **1 slot teaser level tertinggi** (bila limit ≥ 2) + sisanya acak, dengan **maks. 1 deal per merchant** bila variasi merchant ≥ limit. Tukar Point lewat `POST /daily-deals/{id}/redeem` (auth) memakai `PointService::spend` dan membuat voucher `daily_deal_redemptions` (`DLY-...`, `expires_at` = `end_date` deal + 7 hari pukul 23:59:59 WIB, Poin hangus bila tidak dipakai); voucher terpisah dari RewardClaim tetapi memakai mesin scan/auto-use yang sama (auto-use memprioritaskan voucher Deal Hari Ini karena masa berlakunya paling dekat; voucher tetap sah sampai `expires_at` meski periode deal sudah berakhir/deal dinonaktifkan; batal struk mengembalikan voucher aktif). `GET /daily-deals` memuat `point_cost`, `min_level_label`, `locked`, `lock_reason`, `level_requirement`, `points_to_level`, `quota_left`, `can_redeem`, `redeem_block_reason`, `points_shortfall`, `user_level`, `points_balance`, `period`, `voucher_valid_days` (7), `voucher_valid_until`. Voucher tampil di `GET /reward-claims` dengan `source=daily_deal`, `isDailyDeal=true`. Admin: **Deal Harian** (`admin/daily-deal`), **Penukaran Deal Harian** (`admin/daily-deal-redemption`, read-only; `DailyDealRedemption` memakai `CrudTrait`), **Pengaturan Deal** (`admin/daily-deal-setting`). Job tiap 5 menit menandai voucher yang lewat `expires_at` sebagai `kedaluwarsa`.

Belum dibuat di PWA:

- detail voucher (`GET /voucher/{id}`),
- detail reward (`GET /reward/{id}`),
- halaman detail checkout/alamat pengiriman.

### 2.8 Kasir / Portal Merchant

Semua endpoint merchant memakai guard `user_merchant` + middleware `merchant.active` (merchant harus ada, `aktif = 1`, dan user ber-role `merchant_admin`/`admin`). `merchant_id` selalu diambil dari user token, bukan dari request.

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/merchant/profile` | GET | `user_merchant` | `MerchantProfileView` | Profil merchant dari relasi user: `id`, `name`, `image_url`, `phone`, `address`, `aktif`, `user`, plus status ganti password: `password_changed_at`, `password_changed_at_label`, `password_next_change_at`, `password_next_change_at_label`, `can_change_password`, `password_cooldown_hours` (48). |
| `/merchant/change-password` | POST | `user_merchant` | `MerchantChangePasswordView` | Body `current_password`, `password`, `password_confirmation` (kekuatan sama seperti ganti password konsumen: min 8, huruf besar+kecil, angka, simbol). Tanpa OTP. Dibatasi sekali setiap 2×24 jam (dihitung dari log terakhir; tolak 422 dengan sisa waktu). Perubahan dicatat di `merchant_password_logs` (`user_id`, `merchant_id`, `changed_at`, `ip_address`, `user_agent`) — **tidak ada password/hash di log**; admin melihatnya di **Merchants → Log Password Merchant** (`admin/merchant-password-log`). |
| `/merchant/vouchers` | GET | `user_merchant` | `MerchantVouchersView` (menu Voucher) | Daftar voucher **yang sedang berjalan** dari tabel `rewards` milik merchant: `aktif = true` dan periode `masa_berlaku_mulai`/`masa_berlaku_selesai` mencakup hari ini. Data: `items[]` (`id`, `title`, `description`, `terms_conditions`, `image_url`, `point`, `quantity`, `discount_type`, `discount_value`, `discount_label`, `type`, `period{start_date,end_date}`) + `total`. |
| `/voucher-scans` | GET | `user_merchant` | `MerchantLogsView` (Log Scan) | Riwayat scan voucher merchant dari **`voucher_scan_logs`** (hanya log `scan_mode = cashier` milik merchant tersebut). Voucher yang dipindai berasal dari `reward_claims` (tukar Point dengan `rewards`). Tanpa `page`/`per_page` bentuk lama (array) tetap; dengan parameter mengembalikan `data.items` + `data.meta`. Filter `month`, `year`, `status` (`valid`, `expired`, `invalid_merchant`, `used`, `inactive`, `not_found`, `not_owner`). Item berisi `id`, `title`, `customer_name`, `date_time`, `scan_time`, `result_status`, `status` (label Indonesia). |
| `/voucher-scans` | POST | `user_merchant` | `MerchantScanView` (QR Scan) | Body `kode_voucher`; validasi dan pemakaian voucher oleh kasir merchant pemilik reward. |
| `/merchant/receipts` | GET | `user_merchant` | `MerchantReceiptView` (menu Struk) | Daftar 30 struk terbaru milik merchant (`items[]`: `id`, `kode_transaksi`, `kode_struk`, `qr_token`, `total_belanja`, `poin`, `status`, `status_label`, `status_tone`, `consumer_name`, `qr_expires_at`, `scanned_at`, `confirmed_at`, `cancelled_at`, `cancel_reason`, `created_at`) + `limit` (`daily_limit` 20, `daily_used`, `min_total` 50.000, `max_total` 5.000.000, `points_per_rupiah` 1.000, `qr_ttl_minutes` 10). QR waiting yang lewat 10 menit otomatis diubah `expired`. |
| `/merchant/receipts` | POST | `user_merchant` | `MerchantReceiptView` (Buat QR Code Struk) | Body `total_belanja` (integer Rp50.000–Rp5.000.000), `kode_struk` (opsional, maks 40, unik per merchant), `tanpa_nomor_struk` (boolean). **Penjagaan:** bila `tanpa_nomor_struk` tidak true dan `kode_struk` kosong → 422 `Isi nomor struk.`; bila true → nomor struk diabaikan dan `kode_transaksi` (`STR-{yymmdd}-{0001}`) dibuat otomatis. Poin = `floor(total / 1000)`. Batas 20 struk/merchant/hari. Throttle 30/menit. |
| `/merchant/receipts/{id}` | GET | `user_merchant` | `MerchantReceiptView` (polling 3 dtk saat QR waiting) | Status terkini satu struk milik merchant (404 bila milik merchant lain). |
| `/merchant/receipts/{id}/confirm` | POST | `user_merchant` | `MerchantReceiptView` (Transaksi selesai) | Hanya status `scanned`; mengaktifkan Point tertunda (`PointService::activatePending`), membuat notifikasi kategori `Belanja`. Idempoten bila sudah `confirmed`. Status lain → 400 dengan pesan (mis. `Konsumen belum memindai QR struk.`). |
| `/merchant/receipts/{id}/cancel` | POST | `user_merchant` | `MerchantReceiptView` (Batalkan) | Body opsional `reason`. Menghapus Point tertunda (`PointService::cancelPending`), status `cancelled`, notifikasi pembatalan bila konsumen sudah scan. Struk `confirmed` tidak bisa dibatalkan (400). |
| `/auth/merchant-logout` | POST | `user_merchant` | PWA | Hapus token merchant yang sedang dipakai. |

PWA merchant: halaman login sendiri di **`/merchant/login`** (`MerchantLoginView`, hanya form login tanpa tab, tanpa lupa password & daftar — keduanya lewat pengajuan ke admin Tjahaja Baru). `/login` khusus konsumen; tautan lama `/login?role=merchant` otomatis dialihkan ke `/merchant/login`. Route `/merchant` (Voucher berjalan), `/merchant/struk` (menu **Struk** — QR Code Struk: buat QR, konfirmasi/batal, daftar struk terbaru), `/merchant/scan` (QR Scan), `/merchant/logs` (Log Scan), `/merchant/profil` (profil + kartu keamanan), `/merchant/profil/password` (ganti password tanpa OTP); bottom nav kasir: Voucher, Struk, Scan (tengah), Log Scan, Profil; tombol profil tidak lagi di header merchant (header hanya ikon keluar). Route lama `/cashier`, `/cashier/scan`, `/cashier/history` dialihkan ke route baru. Role internal tetap `cashier` agar sesi lama kompatibel. Guard role `cashier` mengarah ke `merchant-login` bila belum login.

### 2.8.1 QR Code Struk (belanja unit grup)

Alur manual di portal merchant: kasir mengisi **total belanja** (Rp50.000–Rp5.000.000 → `poin = floor(total / 1000)`, min Rp50.000) dan **nomor struk** (opsional, dengan centang **"Centang ini jika tidak ada nomor struk"** yang menonaktifkan input dan membuat `kode_transaksi` otomatis `STR-{yymmdd}-{0001}` per merchant per hari). Guard di client & server: nomor struk kosong tanpa centang → pesan `Isi nomor struk.`. Nomor struk yang diisi bersifat unik per merchant (422 `Nomor struk sudah dipakai.`). Batas 20 transaksi per merchant per hari; QR (`qr_token` prefix `STRUK-`, 36 karakter acak) berlaku 10 menit dan sekali scan.

Tabel `receipt_transactions`: `merchant_id`, `user_merchant_id` (kasir pembuat), `kode_transaksi`, `kode_struk` (nullable), `qr_token`, `total_belanja`, `poin`, `status` (`waiting` → `scanned` → `confirmed` / `cancelled` / `expired`), `qr_expires_at`, `user_public_id`, `point_transaction_id`, `scanned_at`, `confirmed_at`, `confirmed_by`, `cancelled_at`, `cancelled_by`, `cancel_reason`, `expired_at`. Service: `app/Services/Receipt/ReceiptTransactionService.php`.

Point: saat konsumen scan, `PointService::award(..., rule_key='receipt_transaction', status='pending', count_toward_cap=false)` membuat lot `pending` **tanpa menambah saldo/riwayat**; saldo baru bertambah saat kasir menekan **Transaksi selesai** (`PointService::activatePending`, expiry 12 bulan, ActivityLog `Belanja di {merchant}`, notifikasi `Belanja`). Saat kasir membatalkan, `PointService::cancelPending` menghapus lot pending. `PointService::award` kini tidak mengkredit profil untuk status `pending`. Point struk tidak kena cap 1.000/hari dan dihitung sebagai transaksi terverifikasi untuk level (lihat §2.7).

Catatan: menu **Status Fitur** di admin hanya untuk admin/mobile_admin (`can_manage_menu_mobile`); akun `merchant_admin` tidak melihat menu dan mendapat 403 bila membuka `admin/feature-status` langsung. Dashboard admin untuk `merchant_admin` sekarang menampilkan menu **Voucher Scan Logs** (`admin/voucher-scan-log`) berisi `voucher_scan_logs` milik merchant-nya sendiri (hanya role `merchant_admin`/`admin`; admin bisa melihat semua merchant + filter). Menu lama **QR Code scans** (`admin/qr-scan-log`) hanya untuk admin/mobile_admin; `merchant_admin` mendapat 403. Log scan merchant hanya memakai `voucher_scan_logs`; `qr_scan_logs`/`qrcodes` adalah fitur QR promo lama (scan konsumen) dan bukan bagian portal merchant.

Ganti password merchant: menu admin **Log Password Merchant** (`admin/merchant-password-log`, grup `can_manage_menu_mobile`; hanya role pemilik menu mobile/admin, `merchant_admin` tidak melihatnya). Tabel `merchant_password_logs` hanya menyimpan metadata perubahan (waktu, akun, merchant, IP, perangkat) sehingga admin tahu kapan password diganti tanpa pernah melihat password barunya. Batas 2×24 jam dihitung dari `changed_at` terakhir (zona waktu aplikasi WIB) dan ditegakkan di server (`MerchantPasswordService`, HTTP 422).

Scan konsumen dan scan kasir memakai `VoucherRedemptionService` yang sama. Log `voucher_scan_logs` mencatat `scan_mode` (`cashier` / `consumer_self`), `scanned_by_merchant_id` (kasir) dan `scanned_by_user_id` (konsumen). Penukaran oleh konsumen sendiri sudah **dimatikan default** (`VOUCHER_SELF_REDEEM_ENABLED=false`, karena akun kasir sudah tersedia); `/vouchers/redeem` dan cabang voucher `/qr/consumer-scan` menjawab 403.

### 2.9 Endpoint publik yang tersedia tetapi belum dipakai UI PWA

| Endpoint | Keterangan |
|---|---|
| `/app-config` | Konfigurasi aplikasi/feature flag; PWA tidak lagi membaca `voucher_self_redeem` (catatan tukar voucher sendiri sudah dihapus dari layar Voucher Saya dan scan konsumen memakai `/qr/consumer-scan`). |
| `/onboarding` | Data onboarding. |
| `/promos/banner` | Banner promo. Saat ini section ini juga dinonaktifkan di aplikasi Android. |
| `/events`, `/events/{id}` | Event dan detail event. Section event diganti Deal Hari Ini di Android. |
| `/merchants`, `/merchant/{id}` | Merchant dan detail merchant. Section merchant sedang disembunyikan di Android. |

### 2.10 Dana Tunai / BPR

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/bpr/applications` | POST | `user_public` | `DanaTunaiView` | **Gerbang:** akun harus `identity_status = verified` (403 "Verifikasi identitas dulu untuk mengajukan Kredit Dana Tunai."). Multipart: `amount` (Rp 1–25 juta), `tenor` (3–36 bulan), `collateral_type` (`motor`/`mobil`), `agree=1`, dan **5 dokumen wajib** `dokumen[bpkb]`, `dokumen[stnk]`, `dokumen[nota_pajak]`, `dokumen[ktp]`, `dokumen[kk]` (gambar JPG/JPEG/PNG maks. 5 MB, disimpan disk privat `identity`). Ditolak 422 bila masih ada pengajuan aktif ("Masih ada pengajuan Dana Tunai yang sedang diproses (...). Batalkan...") atau batas bulanan tercapai ("Batas 3 pengajuan Dana Tunai per bulan sudah tercapai.", angka dari Backpack **Pengaturan Dana Tunai**). Nomor `KDT{ym}{0001}`. |
| `/bpr/applications/mine` | GET | `user_public` | `DanaTunaiView` | Riwayat pengajuan milik user beserta status dan angsuran, plus `status_label`, `progress_step`, `steps[]`, `is_rejected`, `notes`, `status_updated_at`, `cancelled_at`, `cancel_reason`, `can_cancel`. Status `cancelled` = Dibatalkan. |
| `/bpr/applications/{id}/cancel` | POST | `user_public` | `DanaTunaiView` | Batalkan pengajuan milik user yang masih aktif (`submitted/contacted/surveyed/approved`); body opsional `alasan`. 422 bila tidak bisa dibatalkan; sukses status `cancelled`, `cancelled_at` terisi, pengguna bisa membuat pengajuan baru. |

Migrasi baru: `2026_12_08_100000_create_bpr_credit_applications_table` dan `2026_12_26_110000_add_progress_to_bpr_credit_applications_table` (`progress_step`, `status_updated_at`). Jalankan `php artisan migrate --force` di server live sebelum tombol ajukan dipakai.

Alur status pengajuan (dikelola admin lewat menu **Dana Tunai → Pengajuan Dana Tunai**, CRUD `admin/bpr-application`, permission `can_manage_menu_bpr`, role `bpr_admin`): `submitted` (Diajukan) → `contacted` (Dihubungi) → `surveyed` (Survei Jaminan) → `approved` (Disetujui) → `disbursed` (Dicairkan), dengan `rejected` (Ditolak) bisa dipilih sebelum disetujui. Semua transisi lewat `App\Services\Bpr\BprApplicationService::updateStatus()` — transisi ilegal ditolak dengan pesan Indonesia, `progress_step` & `status_updated_at` diisi, `handled_by` = admin yang mengubah, dan pengguna menerima Notification kategori `Dana Tunai` (+ FCM bila ada token). Catatan petugas (`notes`) tampil di kartu status PWA. Role `bpr_admin` + permission dibuat oleh `php artisan db:seed --class=BprRoleSeeder` (idempoten; role `admin` juga diberi permission).

Rumus simulasi mengikuti draft: angsuran = `round((amount / tenor + amount * 0.20 / 12) / 100) * 100`, admin = `Rp 150.000 × ceil(tenor / 12)`.

### 2.11 Aksesoris

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/accessories` | GET | publik | `AccessoriesView` | Filter `category_id`, `q`, `sort` (`newest`/`price_asc`/`price_desc`/`name`). Respons `items`, `categories` (chip + jumlah item), `total`. |
| `/accessories/{id}` | GET | publik | `AccessoryDetailView` | Detail: nama, harga, stok, deskripsi, `image` (null → placeholder di PWA), kategori motor. |
| `/accessories/motor-context` | GET | `user_public` | `AccessoriesView` | Motor milik user + kategori hasil `Category::matchCategoryByModelName()` untuk filter otomatis. |
| `/accessories/{id}/order` | POST | `user_public` | `AccessoryDetailView` | Body `qty`, `note` (opsional). Validasi `qty` 1..stok. Nomor pesanan `ACC{ym}{0001}`; respons memuat `id` supaya PWA bisa langsung membuka status pesanan. Stok **tidak** berkurang sampai admin mengonfirmasi. |
| `/accessories/orders/mine` | GET | `user_public` | `StoreOrdersView` | Paginator pesanan milik user (`data`, `current_page`, `last_page`, `total`, `statuses`). Filter opsional `status` = `pending|confirmed|completed|cancelled`. |
| `/accessories/orders/{id}` | GET | `user_public` | `StoreOrderDetailView` | Detail satu pesanan (`data.order`). Pesanan milik user lain dibalas 404. |
| `/accessories/orders/{id}` | PUT | `user_public` | `StoreOrderDetailView` | Body `qty`, `note`. Hanya status `pending`; harga & total dihitung ulang server dari harga produk saat ini. |
| `/accessories/orders/{id}/cancel` | POST | `user_public` | `StoreOrderDetailView` | Body `cancel_reason` (opsional, maks 255). Hanya status `pending`; status jadi `cancelled`. |

Migrasi baru: `2026_12_08_120000_create_accessories_table`, `2026_12_08_120100_create_accessory_orders_table`. Jalankan `php artisan migrate --force` di server live.

Data dummy: `php artisan db:seed --class=AccessorySeeder` (16 item di 5 kategori motor, termasuk satu item stok habis). `image` dibiarkan null; PWA menampilkan placeholder ikon paket.

Kategori motor user ditentukan dari `nomor_rangkas.nama_model` yang dicocokkan ke keyword di `config/motor_category.php` (mis. `nmax`/`aerox`/`lexi` → Maxi). Motor yang namanya belum ada di mapping tidak memicu filter otomatis — katalog tetap tampil semua.

### 2.12 Apparel

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/apparels` | GET | publik | `ApparelsView` | Filter `apparel_category_id`, `q`, `sort`. Respons `items`, `categories` (Pakaian/Pelindung/Jas Hujan/…), `total`. Tidak terhubung ke motor user. |
| `/apparels/{id}` | GET | publik | `ApparelDetailView` | Detail apparel: nama, harga, stok, deskripsi, kategori apparel. |
| `/apparels/{id}/order` | POST | `user_public` | `ApparelDetailView` | Body `qty`, `note` (opsional). Validasi `qty` 1..stok. Nomor pesanan `APR{ym}{0001}`; respons memuat `id`. Stok tidak berkurang sampai admin mengonfirmasi. |
| `/apparels/orders/mine` | GET | `user_public` | `StoreOrdersView` | Paginator pesanan apparel milik user; filter `status` sama seperti aksesoris. |
| `/apparels/orders/{id}` | GET | `user_public` | `StoreOrderDetailView` | Detail satu pesanan apparel (`data.order`). |
| `/apparels/orders/{id}` | PUT | `user_public` | `StoreOrderDetailView` | Body `qty`, `note`; hanya `pending`. |
| `/apparels/orders/{id}/cancel` | POST | `user_public` | `StoreOrderDetailView` | Body `cancel_reason` opsional; hanya `pending`. |

Migrasi baru: `2026_12_08_130000_create_apparel_categories_table`, `2026_12_08_130100_create_apparels_table`, `2026_12_08_130200_create_apparel_orders_table`, `2026_12_14_090000_add_status_columns_to_accessory_orders_table`, `2026_12_14_090100_add_status_columns_to_apparel_orders_table`.

Status pesanan (kedua tabel, ditangani `App\Services\Store\StoreOrderService`):

| Status | Label PWA | Aksi user | Efek |
|---|---|---|---|
| `pending` | Menunggu verifikasi | ubah qty/catatan, batalkan | — |
| `confirmed` | Dikonfirmasi | lihat saja | stok produk dipotong sekali (`stok_dipotong`) |
| `completed` | Selesai | lihat saja | Point 1% (`floor(total_price/1000)`, min Rp50.000) masuk sekali lewat `StoreOrderPointService` |
| `cancelled` | Dibatalkan | lihat saja | stok dikembalikan bila sempat dipotong |

`present()` mengirim `status_label`, `status_tone`, `can_edit`, `can_cancel` supaya PWA tidak menyusun label atau menebak hak aksi. Transisi hanya `pending→confirmed→completed`, `pending→cancelled`, `confirmed→cancelled`; selain itu dibalas 422 dengan pesan status asal dan tujuan.

Data dummy: `php artisan db:seed --class=ApparelSeeder` (16 item di 4 kategori apparel, termasuk satu item stok habis).

### 2.13 CRUD admin (Backpack)

Menu **Toko** di panel admin: `admin/accessory`, `admin/apparel`, `admin/apparel-category`, `admin/accessory-order`, `admin/apparel-order` (permission `can_manage_menu_website`). Keduanya muncul sebagai item **Pesanan Aksesoris** dan **Pesanan Apparel** di dropdown Toko pada `resources/views/vendor/backpack/base/inc/sidebar_content.blade.php`. Dua yang terakhir adalah verifikasi pesanan: daftar + filter status, ubah status (`Menunggu verifikasi` → `Dikonfirmasi` → `Selesai`, atau `Dibatalkan`) dan catatan admin; perubahan status dijalankan lewat `StoreOrderService` sehingga stok dan Point ikut terjaga. Gambar disimpan ke `uploads/accessories/thumbnail` dan `uploads/apparel/thumbnail`; kalau dikosongkan, PWA memakai placeholder ikon.

### 2.14 Motor bekas (mokas)

| Endpoint | Metode | Auth | Keterangan |
|---|---|---|---|
| `/mokas` | GET | publik (throttle 60/menit; token opsional) | Daftar motor bekas dari API mokas. Parameter opsional `merek` (mis. `HONDA`) dan `tahun_min` (mis. `2020`). Respons juga memuat facet `brands` (nama + jumlah unit), `tahun` (`min`/`maks`), dan `filter` yang aktif. Tiap baris punya `is_mine` (default `false`): `true` hanya untuk user login pemilik permohonan `mokas_ads` berstatus `sukses` yang sudah dipasangkan admin ke unit tersebut. Unit tampil tanpa foto/harga (`gambar: null`, `harga: null`, `harga_tersedia: false`) sampai admin mengisi di **Toko → Motor Bekas**. |
| `/mokas/{id}` | GET | publik (throttle 60/menit; token opsional) | Detail satu unit (`id` = `a_nomor`), termasuk `is_mine` untuk pemilik yang login dan `whatsapp_number` (nomor pertama dari `NO_SALES_MOKAS`, dipakai tombol "Tanya unit via WhatsApp"). 404 kalau unit tidak ada / disembunyikan. |

Aturan pengambilan data sama dengan riwayat servis: URL dari `config('services.mokas_list.url')` (`GET_URL_MOKAS_LIST`), token `md5(now('Asia/Jakarta')->format('Y_m_d') . secret)` di header `X-XSRF-TOKEN`, `connectTimeout(3)` + `timeout(5)`.

**Harga jual tidak dikirim API penjualan**, jadi disimpan di database sendiri:
- Tabel `mokas_listings` (migrasi `2026_12_09_160000`, `2026_12_09_170000` untuk `brand`, `2026_12_09_180000` untuk `tersedia`, `2026_12_09_190000` untuk `km`/`gambar`): `external_id` (unik, = `a_nomor`), `brand`, `nama` (model), `tahun`, `km`, `gambar`, `harga`, `harga_dp`, `kondisi`, `deskripsi`, `is_published`, `tersedia`. Gambar disimpan di `uploads/mokas/thumbnail` (upload lewat admin, dikosongkan = ikon motor di PWA).
- `php artisan mokas:sync` menarik daftar unit terbaru, membuat baris untuk unit baru, dan menandai `tersedia = false` untuk unit yang sudah tidak muncul di sumber (terjual/ditarik). Harga/kondisi yang sudah diisi tidak ditimpa.
- Perintah itu dijadwalkan **tiap jam** (`app/Console/Kernel.php`), jadi unit baru otomatis siap diisi harga. Di server, cron `php artisan schedule:run` per menit harus aktif.
- Admin: menu **Toko → Motor Bekas** (`admin/mokas-listing`) untuk mengisi harga/DP/kondisi/deskripsi, menyembunyikan unit, dan memfilter "Unit tidak ada di sumber". Setiap perubahan otomatis menghapus cache `/mokas`.
- Unit tanpa harga tetap tampil dengan `harga: null`, `harga_tersedia: false` → PWA menampilkan "Hubungi dealer".

Field tiap baris: `id`, `merek` (brand, mis. HONDA), `nama` (model, mis. BEAT SPORTY CBS), `model`, `warna`, `tahun`, `status`, `tanggal_masuk` (`d F Y`), `umur_unit`, `km`, `gambar` (URL, null kalau belum diunggah), `harga`, `harga_tersedia`, `harga_dp`, `kondisi`, `deskripsi`.

Kolom yang sengaja **tidak** dibuka ke publik: `a_nomor_rangka`, `a_nomor_mesin`, `a_no_plat`, `a_no_bpkb`, `a_tgl_pajak`. Whitelist ada di `MokasService::KOLOM_UPSTREAM`; kolom baru di upstream tidak otomatis ikut keluar.

Pengamanan yang berlaku: cache 300 detik menyimpan **payload yang sudah disaring** (bukan data mentah), lock `mokas_list_fetch` supaya saat cache kedaluwarsa hanya satu request memanggil API penjualan, TLS verification aktif, dan maksimal 100 baris per respons.

### 2.15 Iklan motor bekas dari pengguna

Banner "Jual motormu di THETA" di tab **Motor Bekas** membuka form `Pasang iklan motor bekas` (butuh login).

| Endpoint | Metode | Auth | Keterangan |
|---|---|---|---|
| `/mokas-ads` | POST | `auth:user_public` | Kirim iklan (`multipart/form-data`). **Gerbang:** akun harus **`identity_status = verified`** (403 "Verifikasi identitas dulu untuk memasang iklan motor bekas."). Wajib minimal 3 foto dari 6 slot (`foto[depan]`, `foto[samping_kiri]`, `foto[samping_kanan]`, `foto[belakang]`, `foto[odometer]`, `foto[mesin]`), tiap foto gambar maks. 5 MB (dikompres di PWA). Semua pernyataan penjual wajib `1`. Mengembalikan `ad_no` (format `IKL{ym}{0001}`) dan `status: pending`. |
| `/mokas-ads/mine` | GET | `auth:user_public` | 20 permohonan terakhir milik user (status, catatan admin, `poin_diberikan`, URL foto internal), plus `tampil_di_daftar` (true bila status `sukses` dan unit terkait masih tersedia di API mokas) dan `unit_id` (`a_nomor` unit terkait). Tidak memuat nomor HP/penjual. |

Field wajib: `merek_tipe`, `tahun`, `km`, `harga` (min Rp 100.000), `lokasi`; opsional `pajak_stnk` (tanggal). Preferensi: `bpkb_nama_sendiri`, `minta_taksiran`, `blur_plat`.

Tabel `mokas_ads` (migrasi `2026_12_10_100000`; kolom `mokas_listing_id` nullable FK ke `mokas_listings` ditambahkan migrasi `2026_12_30_140000`): data motor, `foto` (JSON slot → path `uploads/mokas-ads/{user_id}/...`), empat kolom `setuju_*`, `status` (`pending`/`gagal`/`sukses`), `catatan_admin`, serta `poin_diberikan` + `poin_diberikan_at`. Alur: permohonan user → WA ke sales mokas → unit diproses di sistem penjualan → unit muncul dari API mokas di `/mokas` → admin memasangkan unit di `mokas_listing_id` dan mengubah status manual. Kontak penjual hanya ada di WA sales mokas dan halaman CRUD admin, tidak pernah keluar di API publik/PWA.

Foto profil dan foto permohonan mokas dikompres di browser lewat `pwa/src/lib/image.js` (`compressImageFile`: canvas → JPEG, dimensi & kualitas turun otomatis sampai di bawah batas) sebelum dikirim; batas server tetap 2 MB (foto profil) dan 5 MB (foto mokas).

**Reward Point:** saat admin mengubah status menjadi `sukses` **dan** iklan `minta_taksiran = true`, `MokasAdPointService` memberi **1.000 Point** lewat `PointService` (rule `mokas_ad_verified`, `count_toward_cap = false`, kunci idempotensi `mokas_ad:{id}`) plus notifikasi. Status bolak-balik tidak menggandakan poin karena `poin_diberikan` dan kunci idempotensi. Iklan tanpa taksiran tetap bisa `sukses` tetapi tanpa Point.

Admin: menu **Toko → Iklan Motor Bekas** (`admin/mokas-ad`) — daftar dengan filter status dan "minta taksiran", halaman **Lihat** menampilkan semua data + grid foto (klik untuk ukuran penuh), halaman **Ubah** menampilkan seluruh data kiriman pengguna (termasuk nama & no HP penjual, pernyataan, dan preview foto) sebagai teks read-only — yang bisa diubah hanya **status**, **Unit di sistem penjualan** (`mokas_listing_id`, pilihan dari `mokas_listings`), dan **catatan admin**. Status `sukses` + unit dipilih membuat unit ditandai `is_mine` untuk penjual di `/mokas` (badge "Motor Anda") dan `tampil_di_daftar: true` di `/mokas-ads/mine`. Hapus iklan juga menghapus file fotonya.

`blur_plat` saat ini hanya **disimpan sebagai preferensi**; pengaburan plat nomor belum diproses otomatis di server.

### 2.16 Detail motor untuk kartu "Motor Saya"

Kartu motor di Beranda PWA memakai **milage servis terakhir** dari API riwayat servis sebagai odometer. Pengingat ganti oli = milage terakhir + **3.000 km** (konstanta `OIL_INTERVAL_KM` di `pwa/src/lib/motor.js`).

Data pelengkap disimpan di `nomor_rangkas` (migrasi `2026_12_10_120000`, kolom `km_terakhir`/`interval_oli_km` dihapus lagi oleh `2026_12_10_130000`):
- `warna` (string), `tahun` (smallint), `pajak_stnk` (date) — opsional, diisi admin di **Nomor Rangka → Ubah**.
- `servis_gratis_kuota` (default 4), `servis_gratis_terpakai` (default 0) — tile KSG tampil "—" selama `terpakai` masih 0.

`GET /user-motor` mengembalikan `warna`, `tahun`, `pajak_stnk`, `servis_gratis_kuota`, `servis_gratis_terpakai`, plus `riwayat_servis` (dipakai untuk milage).

Tampilan kartu:
- Meta: `warna · tahun · {milage} km` (bagian yang kosong tidak ditampilkan).
- Dua tile sejajar: **Ganti oli** = `milage servis terakhir + 3.000` ditampilkan sebagai total (mis. 12.964 → "15.964 km"); "—" bila belum ada riwayat servis. **Pajak STNK** = tanggal `pajak_stnk`, "—" sampai admin mengisi.
- Tile KSG dihapus dari kartu; kolom `servis_gratis_kuota` / `servis_gratis_terpakai` masih ada di database untuk kebutuhan lain.

Pemilihan motor memakai chip nomor plat yang bisa digeser (swipe, chip aktif otomatis di-scroll ke dalam area) + tombol `+` (dipin di kanan) untuk ke halaman tambah motor. Chevron kanan atas tetap membuka halaman **Motor Saya**. Ilustrasi motor dihapus; kartu hanya teks. Ikon motor memakai `MotorIcon.vue` (path Tabler Icons "motorbike", MIT) di tab Motor dan header kartu.

### 2.17 Cache Beranda (stale-while-revalidate)

`pwa/src/lib/homeCache.js` menyimpan data terakhir Beranda di memori (nama, point, level, motor, check-in, deal harian) per `user_id`. Saat pengguna kembali ke Beranda, komponen langsung merender cache (terukur ±20 ms) lalu memperbarui data di latar belakang melalui request yang sama seperti sebelumnya. Cache dihapus saat logout (`clearSession`). Muat pertama (cold start) tetap menampilkan placeholder karena cache belum ada; keenam request (`/daily-deals`, `/user`, `/user-motor`, `/checkin`, `/loyalty-tiers`, `/notifications/unread-count`) kini dijalankan paralel, bukan dua gelombang. Bagian "Deal hari ini" di Beranda memakai `/daily-deals` dan menampilkan badge Khusus Silver serta sheet detail (deskripsi, periode, syarat); `/rewards` tetap dipakai di halaman Point tab Tukar.

### 2.18 Kuliner

Modul ulasan berstruk. Semua endpoint baca publik; tulis butuh token konsumen dan moderasi admin.

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/culinary/places` | GET | publik | `CulinaryView` | Parameter `lat`+`lng` (berpasangan), `radius` (default 20 km, maks 50), `type`, `sort` (`dekat\|jauh\|banyak\|sedikit\|tinggi\|rendah`), `q`, `page`, `per_page`. Respons `items` + `meta` (memuat `radius_km`, `sort`, `location_source`). Tempat tanpa koordinat tidak ikut filter radius. |
| `/culinary/places/{id}` | GET | publik | `CulinaryPlaceView` | Detail + 3 aspek penilaian + menu + 5 ulasan terbaru. |
| `/culinary/places/{id}/reviews` | GET | publik | `CulinaryPlaceView` | Ulasan berstatus `approved`, berhalaman. |
| `/culinary/menus` | GET | publik | `CulinaryView` (segmen Menu) | Peringkat menu; parameter sama dengan daftar tempat. |
| `/culinary/types` | GET | publik | `CulinaryView` | Jenis tempat + jumlah tempat per jenis (chip filter). |
| `/culinary/map-resolve` | GET | publik (throttle 20/menit) | `PlaceLocationPicker` | Parameter `url` = link "Bagikan" Google Maps atau `lat, lng`. Mengembalikan `lat`, `lng`, `name` (bila ada), `maps_url`. Klien melakukan satu retry diam-diam sebelum menampilkan error. |
| `/culinary/reviews` | POST | `user_public` | `CulinaryReviewView` | Multipart: `place_id` **atau** `place_name`+`place_type` (+ `place_address`, `place_lat`, `place_lng`), `receipt` (jpg/png/webp ≤ 5 MB, wajib), `receipt_date` (maks 7 hari lalu), `receipt_total`, `receipt_merchant`, `receipt_number` (opsional, dinormalisasi huruf besar/alnum), `place_ratings.{design,service,price}`, `menus[]` (maks 5, tiap menu bintang wajib, foto opsional), `comment`. Ditolak 409 "Struk sudah pernah digunakan." bila hash file sama, phash (dHash) mirip ≤5 bit, atau nomor struk sama di merchant sama. Masuk sebagai `pending`; Point cair setelah disetujui. |
| `/culinary/reviews/mine` | GET | `user_public` | `MyCulinaryReviewsView` | Ulasan milik pengguna + status + alasan tolak; `per_page` default 10 (maks 20). |

Admin: `admin/culinary-place`, `admin/culinary-menu`, `admin/culinary-review` (grup `can_manage_menu_mobile`), foto struk privat di `storage/app/culinary-receipts` lewat route bertanda tangan `admin/culinary-review/{id}/receipt`. Feature gate: `feature:theta_kuliner`.

### 2.19 Komunitas (klub)

Modul klub komunitas — Fase A. **T2 baru menyediakan endpoint baca**; endpoint tulis (daftar klub, gabung, acara, ulasan klub) menyusul T4/T8.

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/community/clubs` | GET | publik | `CommunityView` | Parameter `focus`, `city`, `q`, `sort` (`rating` default, `anggota`, `baru`), `page`, `per_page`. Hanya klub `verified`. Dengan Bearer token respons menambah `my_status` (`active`/`pending`/null), `btn_label` (`Gabung`/`Menunggu admin`/`Anggota ✓`), `btn_state`, `can_manage`, dan gate fokus motor: `focus_rule_text` (`Khusus motor Sport`; null bila fokus `semua`), `focus_gate_message` (alasan penolakan; null bila lolos/tamu), `focus_gate_hint` (catatan tambahan bila semua motor belum dikenali), `my_focus_ok` (`true`/`false`; null untuk tamu), `my_motors` (`[{nama_model, focus_label, category_label, cocok}]` — motor `verified` pengguna). |
| `/community/clubs/{id}` | GET | publik | `ClubDetailView` | Detail klub: `meta_text`, `mode_text`, `fee_text`, `rating`, `reviews_count`, `aspects` (4 aspek: `org`, `safety`, `cost`, `punctuality`), `reviews_preview` (5 terbaru), `my_membership`, plus gate fokus motor (`focus_rule_text`, `focus_gate_message`, `focus_gate_hint`, `my_focus_ok`, `my_motors`). Klub belum `verified` hanya terbuka untuk pembuat/pengurus; pengguna lain mendapat 404. `bank_account` & `proposed_officers` hanya untuk pengurus/pembuat. |
| `/community/clubs/{id}/reviews` | GET | publik | `ClubDetailView` (T9 memakainya) | Ulasan berstatus `approved` berhalaman (`items` + `meta`). |
| `/community/clubs` | POST | `user_public` (throttle 5/menit) | `CreateClubView` (T5) | **Gerbang:** akun harus `identity_status = verified` (403 "Verifikasi identitas dulu untuk mendaftarkan klub atau menjadi pengurus klub."). Pendaftaran klub baru (JSON, tanpa unggahan): `name`, `city`, `focus`, `membership_mode`, `fee_monthly`, `bank_account`, `secretary_name`+`secretary_phone`, `treasurer_name`+`treasurer_phone`, `agree_1..agree_5`. Klub selalu `pending`; nomor HP pengurus dinormalisasi dan ditautkan otomatis ke akun yang sudah ada. 422: nama dipakai, ketua kedua, rekening kosong saat beriuran, nomor HP kembar. |
| `/community/clubs/{id}/join` | POST | `user_public` (throttle 20/menit) | `JoinClubSheet` | Body `agree_terms=1`. Klub `open` tanpa iuran → `active`; `approval`/beriuran → `pending` + notifikasi ke pengurus. **Gate fokus motor**: klub dengan fokus selain `semua` hanya menerima pengguna yang punya minimal satu motor `verified` sekategori (kategori diturunkan dari `nomor_rangkas.nama_model` lewat `config/motor_category.php`; `daily` = `matic`) → 422 `Klub ini khusus motor Sport. …`. 403 klub belum verified, 409 sudah anggota / masih ditinjau. Respons memuat `status`, `btn_label`, `btn_state`, `members_count`. |
| `/community/manage/clubs` | GET | `user_public` (throttle 30/menit) | `MyClubView` | Klub tempat pengguna menjadi pengurus aktif: `members_count`, `pending_count`, `rating`, `aspects`, `admins`, `my_role_label`, rekening & iuran. Kosong bila bukan pengurus. |
| `/community/manage/clubs/{id}/members` | GET | pengurus klub | `MyClubView` (tab Anggota) | Param `q` (cari nama). Item: `name`, `role_label`, `joined_label`, `motor` (nama model motor terverifikasi), `attended_count`. 403 bila bukan pengurus klub itu. |
| `/community/manage/clubs/{id}/requests` | GET | pengurus klub | `MyClubView` (tab Menunggu) | Daftar `club_members` status `pending`. |
| `/community/manage/clubs/{id}/requests/{member}/approve` | POST | pengurus klub | `MyClubView` | Menjadikan anggota aktif, tambah `members_count`, notifikasi ke anggota. 409 bila sudah diproses. |
| `/community/manage/clubs/{id}/requests/{member}/reject` | POST | pengurus klub | `MyClubView` | Body `reason` opsional; notifikasi penolakan ke pengguna. 409 bila sudah diproses. |
| `/community/my-submissions` | GET | `user_public` | `MyClubView` (Pengajuan klub saya) | Klub yang diajukan pengguna beserta `status`, `status_label`, `badge_label/tone`, `reject_reason`, `created_label`, `can_edit`, `can_withdraw` (keduanya true hanya saat `pending`). |
| `/community/clubs/{id}` | PUT | pendaftar (hanya `pending`) | `CreateClubView` mode ubah (`?id=`) | Ubah nama, kota, fokus, mode keanggotaan, iuran, rekening, sekretaris/bendahara (nama+HP). Pernyataan pengurus tidak diulang. 403 bukan pendaftar, 409 sudah diproses, 422 nama dipakai/rekening kosong. |
| `/community/clubs/{id}/withdraw` | POST | pendaftar (hanya `pending`) | `MyClubView` | Menarik pengajuan → status `withdrawn` ("Ditarik pendaftar"). Baris tidak dihapus agar admin punya jejak. 409 bila sudah diproses. |

Data: tabel `clubs`, `club_members`, `club_activities`, `club_activity_participants`, `club_reviews`, `club_admin_change_requests`. Contoh lokal: `php artisan db:seed --class=CommunityDemoSeeder`. Feature gate untuk endpoint tulis: `feature:theta_komunitas`.

Admin Backpack: **Komunitas → Klub & Verifikasi** (`admin/community-club`, grup `can_manage_menu_mobile`). Super admin mengubah `status` klub menjadi `Terverifikasi` (klub tampil publik, pengurus ditunjuk otomatis dari `proposed_officers` yang akunnya sudah ada) atau `Ditolak` + alasan (dikirim ke pendaftar lewat notifikasi `Komunitas`).

Audit acara klub (**Komunitas → Acara & Peserta**, T8.1): `admin/community-activity` (daftar acara lintas klub, filter klub/jenis/status/tanggal mulai, detail, tombol **Batalkan acara** → form alasan wajib di `admin/community-activity/{id}/cancel` → `ClubActivityService::adminCancel()`, notifikasi ke peserta aktif/menunggu, jejak `cancel_reason/cancelled_at/cancelled_by/cancelled_by_admin`) dan `admin/community-activity-participant` (antrean peserta, filter acara/status lewat `?activity={id}`, tombol **Setujui**/**Tolak** lewat service sehingga kuota `participants_count` dan notifikasi terjaga, jejak `reviewed_by_admin`). Bukti transfer dibuka lewat `admin/community-proof/{participant}` (wajib login + permission `can_manage_menu_mobile`, disk privat `community-proofs/`) — bukan URL publik.

### 2.20 Notifikasi WhatsApp ke staf (K5)

Notifikasi keluar (server-side, tanpa layar PWA) ke nomor PIC di `.env` lewat `config('services.whatsapp.*')`; beberapa nomor boleh dipisah koma dan dinormalisasi `62…`:

| Env | Config key | Event | Dipanggil di |
|---|---|---|---|
| `NO_SALES` | `sales_number` | Pesanan motor baru | `ProductController@order` |
| `NO_SALES_MOKAS` | `sales_mokas_number` | Iklan motor bekas masuk (status `pending`) | `MokasAdController@store` |
| `NO_BPR` | `bpr_number` | Pengajuan Dana Tunai baru | `BprCreditApplicationController@store` |
| `NO_CS` | `cs_number` | Booking servis dealer & SKY | `BookingServiceWorkflow::create` |

Pengirim: `App\Services\StaffNotifier` (method `orderMotorCreated`, `mokasAdCreated`, `bprApplicationCreated`, `bookingServiceCreated`; `recipients($channel)` untuk cek nomor). Pesan berisi ringkasan transaksi (no. order/pengajuan/kode iklan/booking, nama, no HP, detail utama) dan **wajib satu baris**: provider template menolak `newline`, `tab`, dan lebih dari 4 spasi berturut-turut (error `Param text cannot have new-line/tab characters...`), jadi `compose()` menyusun `"Judul. Field: nilai, Field: nilai, ..."` dan `sanitize()` meratakan semua whitespace sebelum kirim (nilai dari user seperti catatan/alamat ikut dibersihkan — pola sama dengan `buildMessageBody` di `ConsultationController`/`ContactController`). Semua best-effort: kegagalan/timeout WA ditangkap dan dicatat ke `storage/logs/whatsapp.log` (`Staff notifier gagal`) — submit user tetap sukses; `WhatsAppService::send` memakai timeout 10 detik. SKY tetap lokal-ke-backend (WA keluar saja, bukan perubahan alur N8N). Tabel `notification_recipients` + CRUD admin belum dibuat (menunggu PIC resmi; ganti nomor sementara = ubah `.env` + `php artisan optimize:clear`).

### 2.21 Push per perangkat & WA transaksional booking (K4)

**T1 — Token FCM per perangkat (selesai 30 Des 2026)**
- Tabel `user_fcm_tokens` (`user_public_id`, `token_hash` sha256 unique, `token`, `platform` `android|web|ios` default `android`, `user_agent`, `last_used_at`); model `App\Models\UserFcmToken`.
- `POST /update-fcm-token` (`auth:user_public`) body `fcm_token` (wajib), `platform` opsional (default `android`, jadi panggilan Flutter yang lama tetap jalan) → upsert per `token_hash`; token yang sama milik akun lain dipindah ke user yang login; token `android` tetap mengisi kolom lama `user_publics.fcm_token` (kompatibilitas Flutter).
- `POST /remove-fcm-token` (`auth:user_public`) body `fcm_token` → hapus token perangkat saat logout.
- `FcmService::sendToUser($user, $title, $body, $data)` mengirim ke semua token user (fallback kolom lama bila tabel kosong): token `web` dapat `notification` + `webpush` (`icon` absolut HTTPS dari `APP_URL`, skema http dipaksa https; tanpa `fcm_options.link` — klik ditangani handler `notificationclick` di `sw.js`, default `/app/#/notifications`), token `android` tetap `data`-only + `android.priority=high`. Token dihapus otomatis **hanya** untuk error token tidak terdaftar (`UNREGISTERED`/`NOT_FOUND`), bukan `INVALID_ARGUMENT` dari kesalahan bentuk pesan.
- Semua pengirim notifikasi lama (`BookingStatusNotifier`, `ServiceReminderService`, `OrderMotorNotificationService`, `BprApplicationService`, `LoyaltyLevelService`, `PointExpiryService`, `MyMotorController`, CRUD admin Nomor Rangka/Booking, `NotificationService::sendFCM`) memakai `sendToUser`, sehingga notifikasi yang sudah ada ikut sampai ke PWA.

**T3 — WA transaksional booking servis (selesai 30 Des 2026)**
- Service `App\Services\Booking\BookingWhatsAppNotifier` (`confirmed`, `cancelled`, `reminderH1`) memakai `WhatsAppService` ke `user_publics.phone_number`, pesan **satu baris** (judul + Kode/Nama/Motor/Lokasi/Jadwal), best-effort: gagal dicatat di `storage/logs/whatsapp.log` (`WA booking gagal`), tidak menggagalkan aksi.
- Event: booking **dikonfirmasi** (`BookingStatusNotifier` untuk sinkron DPACK; cabang `confirmed` admin `BookingServiceCrudController`), booking **dibatalkan** (sinkron DPACK/SKY lewat `BookingStatusNotifier`; cabang `cancelled` admin), dan **pengingat H-1** lewat `ServiceReminderService::sendDayBeforeReminders()` (dipanggil command `booking:service-reminder` yang sudah berjalan tiap 5 menit; aktif mulai pukul 08:00, dedupe `reminder_stage = H-1`, kirim notifikasi in-app + FCM + WA). Untuk dealer, Lokasi = nama dealer; untuk SKY = `SKY (servis di rumah)`.

**T2 — Web Push di PWA (selesai 30 Des 2026)**
- Dependency `firebase` (dynamic import → chunk terpisah, bundle awal tetap ringan). Config publik Firebase Web + VAPID di `pwa/src/lib/firebaseConfig.js` (project `tb-app-project`; bisa dioverride env `VITE_FIREBASE_*` saat build).
- `pwa/src/lib/push.js`: `getPushState()`, `enablePushNotifications()` (daftar `/app/sw.js`, ambil token FCM dengan registration yang sama, `POST /update-fcm-token` `platform: 'web'`, simpan token lokal, handler foreground `onMessage`; `getPushState()` saat status `enabled` mengirim ulang token ke server agar baris `user_fcm_tokens` pulih otomatis bila sempat terhapus), `removePushToken()` dipanggil dari `logout()` sebelum sesi dihapus (`POST /remove-fcm-token` + `deleteToken`); deteksi iOS Safari → `needs-install` (harus dipasang ke layar utama).
- `pwa/public/sw.js` tetap satu service worker: cache `theta-pwa-v15` + handler `push` (menampilkan notifikasi dari payload FCM `notification`/`data`) + `notificationclick` (fokus tab atau buka `data.url`, default `/app/#/notifications`).
- UI: `PushNotificationToggle.vue` + `push.css` — banner/tombol **Aktifkan notifikasi** di halaman Notifikasi & Profil; izin hanya diminta lewat klik (gestur user), status `enabled/denied/needs-install/unsupported` ditampilkan.
- Build & deploy: `cd pwa && npm run build` → `public/app` + `theta-pwa-build.zip` (16 entri, `sw.js` identik). Uji notifikasi nyata perlu HTTPS production + device (Android Chrome normal; iOS setelah install ke home screen).

### 2.22 Verifikasi identitas (KTP + swafoto) & gerbang fitur

Moderasi manual admin sesuai `docs/PERENCANAAN-VERIFIKASI-IDENTITAS.md`. Dokumen di disk privat `identity` (`storage/app/identity`), NIK disimpan terenkripsi (`cast encrypted`) + `nik_hash` sha256; API tidak pernah mengirim path/URL foto maupun NIK polos.

| Method | Path | Auth | Fungsi |
|---|---|---|---|
| GET | `/identity` | `user_public` | Ringkasan status: `status` (`belum`/`pending`/`verified`/`rejected`), `status_label`, `can_submit`, `catatan_admin` (saat rejected), `nik_masked`, `submitted_at`, `reviewed_at`, `verified_at`, `consent_version`, `has_documents`. |
| POST | `/identity` | `user_public` (throttle 10/jam) | Multipart `nik` (16 digit, valid tanggal lahir, bukan digit berulang), `nama_ktp` (3–100 huruf/spasi/titik/petik/strip), `foto_ktp` + `foto_selfie` (gambar jpg/jpeg/png maks. 5 MB; PWA kompres dulu), `setuju_data=1`. Satu NIK hanya untuk satu akun `verified` (422 "NIK sudah terverifikasi di akun lain."). Satu pengajuan `pending` dalam satu waktu. Menghasilkan baris `pending`, cache profil `identity_status=pending`, notifikasi "Pengajuan verifikasi diterima". |
| DELETE | `/identity/documents` | `user_public` | Hapus foto KTP/swafoto tersimpan (hak subjek data); status verifikasi tetap. |
| GET | `/admin/identity-document/{verification}/{jenis}` | admin (`can_manage_menu_mobile`) | Stream foto privat `ktp`/`selfie`; setiap pembukaan tercatat di `identity_document_access_logs` (admin, jenis, IP, waktu). |

**Alur & aturan**
- `IdentityVerificationService`: `isVerified`, `statusFor`, `submit`, `approve`, `reject`, `deleteDocuments`, `cleanupRejectedDocuments`; admin CRUD **Verifikasi Identitas** (`admin/identity-verification`, menu Verifikasi Identitas) menampilkan data + foto read-only dan hanya status (`verified`/`rejected`) + catatan admin yang bisa diubah. Menyetujui mengisi `user_public_profiles.identity_status=verified`, `identity_verified_at`, dan memberi **200 Point sekali** (`rule_key=identity_verified`, `idempotency_key=identity:{user_id}`, `count_toward_cap=false`). Menolak wajib catatan; foto dihapus otomatis setelah `identity.retention_days_rejected` (30 hari) oleh command harian `identity:cleanup-rejected` (jadwal 01:00).
- **Sinkronisasi status**: `IdentityVerificationService::statusFor` menganggap status `verified` final — jika baris pengajuan sudah `verified` tetapi cache `user_public_profiles.identity_status` tertinggal, `GET /identity` mengembalikan `verified` sekaligus memperbaiki cache profil. `approve()` menyimpan status pengajuan + cache profil dalam transaksi terpisah dari efek samping (Point 200, notifikasi, referral); kegagalan efek samping dicatat ke log dan tidak membatalkan status verified.
- **Navigasi PWA**: tombol **Kembali ke Akun** di halaman `/account/verifikasi` memakai `backTo(router, '/account')` (pop bila berasal dari Akun, replace bila tidak) agar tombol back tidak memutar Akun ↔ Verifikasi; kartu identitas Akun dan halaman verifikasi menyegarkan status saat tab kembali aktif (`focus`/`visibilitychange`).
- **Gerbang aktif** (403 dengan pesan Indonesia): `POST /mokas-ads` ("Verifikasi identitas dulu untuk memasang iklan motor bekas."), `POST /bpr/applications` ("Verifikasi identitas dulu untuk mengajukan Kredit Dana Tunai."), `POST /community/clubs` ("Verifikasi identitas dulu untuk mendaftarkan klub atau menjadi pengurus klub."). Penunjukan pengurus saat verifikasi klub (`ClubMembershipService::syncProposedOfficers`) hanya menautkan akun `verified`; admin melihat badge "Belum verifikasi" di tabel calon pengurus. Katalog motor bekas, harga, Hubungi Dealer, belanja, booking, kuliner, dan melihat komunitas tidak digerbang.
- **PWA**: kartu status identitas di halaman Akun + menu **Verifikasi identitas** → `/account/verifikasi` (`IdentityVerificationView.vue`, `identity.css`); form mengompres foto via `pwa/src/lib/image.js`; halaman Pasang Iklan, Dana Tunai, dan Daftarkan Klub menampilkan panel gerbang + tombol ke halaman verifikasi. Notifikasi kategori `Verifikasi Identitas` dikenali `NotificationController@show` dan filter Notifikasi PWA.
- Referral dijelaskan di §2.23.

### 2.23 Referral (kode undangan akun baru & STU)

Aturan mengikuti `docs/PRD-THETA.md` §12: kode unik per pengguna (format `TH` + 6 karakter, tidak berubah), input opsional di form register, bonus **500 Point** ke pengundang setelah teman bertransaksi pertama dalam **30 hari**, maksimal **10 referral akun baru/bulan** per pengguna, bonus **10.000 Point** untuk teman yang beli motor (STU) setelah order `completed` dan pengundang berstatus Terverifikasi, akun karyawan grup tidak mendapat Point (`REFERRAL_EMPLOYEE_PHONES`).

| Method | Path | Auth | Fungsi |
|---|---|---|---|
| — | `POST /auth/register` | publik (middleware `ValidateReferralCode`) | Field opsional `referral_code`. Kode terisi tapi tidak valid → **422** "Kode referral tidak valid. Kosongkan kolom referral untuk melanjutkan." — user tidak dibuat, OTP tidak dikirim, kuota OTP tidak terpakai, sehingga user bisa langsung mengirim ulang setelah mengosongkan input. Kode kosong = lanjut normal. Kode valid disimpan sementara di `user_publics.pending_referral_code` dan baru menjadi baris `referrals` (`account` + `stu`, status `pending`) setelah OTP registrasi berhasil. |
| GET | `/referral/me` | `user_public` | Kode referral (dibuat otomatis bila belum ada), `share_text`, `share_url` (`/app/#/login/register?ref=KODE`), `monthly_limit` (10), `monthly_used`, `monthly_remaining`, ringkasan `account` & `stu` (pending/qualified/rewarded, points_each), `total_points_earned`. |
| POST | `/referral/apply` | `user_public` (throttle 10/jam) | Terapkan kode referral untuk akun yang sudah terdaftar: body `{code}`. 422 bila kode tidak valid / kode sendiri / sudah pernah memakai kode referral. |

**Implementasi & hook**
- Tabel `referrals` (`referrer_id`, `referee_id`, `code`, `type` `account|stu`, `status` `pending|qualified|rewarded|void`, `qualified_at`, `rewarded_at`, unik `referrer_id+referee_id+type`) + kolom `user_publics.referral_code` (unik) dan `pending_referral_code`; migrasi `2026_12_30_150000_create_referrals_table`; config `config/referral.php` (`REFERRAL_ACCOUNT_POINTS` 500, `REFERRAL_STU_POINTS` 10000, `REFERRAL_ACCOUNT_QUALIFY_DAYS` 30, `REFERRAL_MONTHLY_ACCOUNT_LIMIT` 10, `REFERRAL_EMPLOYEE_PHONES`).
- `ReferralService`: `ensureCode`, `resolveRegistrationCode`, `registerOnActivation`, `applyCode`, `qualifyAccount`, `rewardQualifiedFor`, `qualifyStu`, `rewardPendingStuForReferrer`, `statsFor`, `expireStalePending`, `isEmployeePhone`. Reward memakai `PointService` dengan rule `referral_signup` (idempotency `referral_account:{id}`, kena cap harian) dan `referral_stu` (`referral_stu:{id}`, `count_toward_cap=false`); notifikasi kategori `Referral` + Web Push ke pengundang.
- Hook kualifikasi: `PointService::award` / `activatePending` (transaksi/aktivitas Point selain check-in, profil, misi mingguan, verifikasi identitas, dan reward referral) memanggil `qualifyAccount`; `OrderMotorWorkflowService` saat status `completed` memanggil `qualifyStu`; `IdentityVerificationService::approve` memanggil `rewardPendingStuForReferrer` agar STU yang menunggu verifikasi langsung dibayar setelah pengundang terverifikasi.
- PWA: field **Kode referral (opsional)** di Register (prefill dari query `?ref=KODE`, otomatis huruf besar, max 20), menu **Kode referral** di Akun → `/account/referral` (`ReferralView.vue`: kode, salin, bagikan WA, kuota bulanan, rincian hadiah & ringkasan), filter kategori `Referral` di Notifikasi.

### 2.24 Hardening Tahap 3A (booking, reward, token, nomor dokumen)

- **S1 Booking**: `BookingService::ACTIVE_STATUSES = ['pending','booking','confirmed','progress']`; `BookingServiceWorkflow::create` membungkus cek + create dalam `DB::transaction`, mengunci baris `user_publics` (`lockForUpdate`), dan menolak bila ada booking aktif mana pun (bukan hanya booking terakhir). Pesan 422: "Anda masih memiliki booking servis yang belum selesai (BKG... · status: ...). Selesaikan atau batalkan booking tersebut terlebih dahulu sebelum membuat booking baru." Jadwal tetap H+2–H+7, jam 08:00–15:00.
- **S2 Misi Belanja**: `WeeklyMissionService` metric `receipt_transaction_confirmed` menghitung `receipt_transactions` `status=confirmed`, `total_belanja >= 50000`, `confirmed_at` minggu berjalan, merchant `is_internal = true`. `config/points.php` misi `store_order_1` memakai metric ini dan deskripsi baru.
- **S5 Reward**: migrasi `rewards.max_per_user` (nullable, default 1); admin **Reward → Maks. klaim per pengguna**; `RewardController@index/show` memakai `Auth::guard('user_public')->user()` opsional dan mengembalikan `max_per_user`, `claimed_count`, `remaining_claim_quota`, `can_claim`; `store` menolak 422 bila batas tercapai; catch `Throwable` mengembalikan "Gagal memproses klaim reward. Silakan coba lagi nanti." + `report()`/log, tidak membocorkan pesan exception. `PointView.vue` memanggil `/rewards` dengan token dan menonaktifkan tombol dengan label "Batas klaim" + baris "Batas klaim" di detail.
- **S7 Nomor dokumen**: tabel `document_sequences` (unik `prefix+period`) + `App\Services\Sequence\DocumentNumberService::next($prefix,$period,$fallbackMax,$pad)` — `INSERT IGNORE` baris baru (nilai awal dari nomor existing via fallback max) lalu `UPDATE ... SET last_number = LAST_INSERT_ID(last_number + 1)` atomik; dipakai `BKG` (booking), `ACC`, `APR`, `ORD` (order motor), `KDT` (BPR), `IKL` (iklan mokas). Uji 2 proses paralel × 10 → 20 nomor unik tanpa deadlock.
- **S8 Token**: `config/sanctum.php` expiration default `43200` menit (env `SANCTUM_EXPIRATION_MINUTES`), `AuthService::login` `createToken(..., now()->addMinutes(...))`, jadwal `sanctum:prune-expired --hours=24` harian 01:30; `pwa/src/lib/api.js` pada 401 sesi aktif menghapus sesi lalu `#/login?expired=1` (atau `#/merchant/login?expired=1`), `LoginView`/`MerchantLoginView` menampilkan "Sesi berakhir. Silakan masuk kembali.".
- **R1**: `QrScanLogController.php` (rename dari `QrScanlogController.php`); route `/qr-scan-logs/{id}` tetap.
- **Deploy Tahap 3A**: `git pull` → `php artisan migrate --force` (dua migrasi: `2026_12_30_160000_create_document_sequences_table`, `2026_12_30_170000_add_max_per_user_to_rewards_table`) → `php artisan route:clear` → `php artisan optimize:clear` → upload `theta-pwa-build.zip` ke `public_html/app`. Opsional: isi `SANCTUM_EXPIRATION_MINUTES` di `.env` production (default 43200 = 30 hari; jangan diisi kosong). Tidak ada env wajib baru.

### 2.25 Hardening Tahap 3B (struk kuliner, Dana Tunai, nonaktifkan akun)

- **S3 Struk kuliner**: migrasi `culinary_reviews.receipt_number` (string 60 nullable, index) + `receipt_phash` (string 16 nullable); `CulinaryReviewService` menghitung dHash 64-bit dari foto struk via GD (`perceptualHash`), normalisasi nomor struk (uppercase alnum), dan menolak 409 bila hash file sama / Hamming phash ≤ 5 / nomor struk + merchant sama; `possibleDuplicates()` memberi peringatan "Kemungkinan duplikat" di partial admin `culinary_review_detail.blade.php` (nomor struk & sidik visual ditampilkan). PWA `CulinaryReviewView.vue` menambah input **Nomor struk (opsional)**. OCR tetap manual.
- **S4 Dana Tunai**: request `StoreBprCreditApplicationRequest` mewajibkan `dokumen[bpkb|stnk|nota_pajak|ktp|kk]` (image JPG/JPEG/PNG ≤ 5 MB); `BprCreditApplicationController@store` dalam transaksi mengunci user, menolak bila ada pengajuan aktif (`BprCreditApplication::ACTIVE_STATUSES`) atau jumlah pengajuan bulan ini ≥ `BprSetting::maxMonthlyApplications()` (default 3, diubah admin di **Dana Tunai → Pengaturan Dana Tunai**, `admin/bpr-setting`), menyimpan 5 file ke disk privat `identity` folder `bpr/{user_id}/{application_no}` dan metadata di `documents` JSON; file dibersihkan bila transaksi gagal. `POST /bpr/applications/{id}/cancel` (`BprApplicationService::cancelByUser`) → status `cancelled`, `cancelled_at`, `cancel_reason`, langkah progres dipertahankan; `mine` mengembalikan `can_cancel`/`cancelled_at`/`cancel_reason`. Admin `BprApplicationCrudController@document` menyajikan file privat lewat `admin/bpr-application/{id}/dokumen/{jenis}` (grup `can_manage_menu_bpr`) dan mencatat `identity_document_access_logs`; partial `admin/bpr_application_documents.blade.php` dipakai di Update & Show. PWA `DanaTunaiView.vue`: 5 slot unggah dokumen (kompres via `lib/image.js`), tombol kirim nonaktif sampai semua dokumen + centang, pemberitahuan pengajuan aktif di tab simulasi, tombol **Batalkan pengajuan** + modal konfirmasi di tab status.
- **S6 Nonaktifkan akun**: `DeleteAccountRequest` (`password` + `confirm=HAPUS`), `UserController@deleteAccount`, `AccountDeletionService` (`activeTransactions`, `deactivate`); `DELETE /account` menolak 422 dengan daftar transaksi aktif (booking aktif, pesanan toko/motor, BPR aktif, iklan mokas pending), lalu set `status_akun=nonaktif`, cabut token Sanctum + token FCM, **tidak menghapus data** (profil, dokumen, riwayat tetap ada). Login akun nonaktif → 403 "Akun Anda sudah dinonaktifkan."; registrasi ulang nomor sama → 403 "Akun dengan nomor ini sudah dinonaktifkan.". PWA `SettingsView.vue` menambah menu **Nonaktifkan akun** + modal password/konfirmasi `HAPUS`; sukses → clear sesi, redirect login `?deleted=1` (pesan "Akun berhasil dinonaktifkan.").
- **Deploy Tahap 3B**: `git pull` → `php artisan migrate --force` (3 migrasi: `2026_12_30_180000_add_receipt_number_and_phash_to_culinary_reviews_table`, `2026_12_30_190000_create_bpr_settings_table`, `2026_12_30_200000_add_cancellation_fields_to_bpr_credit_applications_table`) → `php artisan route:clear` → `php artisan optimize:clear` → upload `theta-pwa-build.zip` (build `assets/index-aXzm235c.js`) ke `public_html/app`. Tidak ada env baru.

### 2.26 Auto-use voucher di QR Code Struk & laporan/rekonsiliasi kasir (Mode A)

- **Auto-use voucher**: saat `POST /qr/consumer-scan` memproses token `STRUK-`, `ReceiptTransactionService::scan` memanggil `VoucherRedemptionService::findAutoVoucher($merchant, $user)` → memilih **satu** `reward_claims` berstatus `aktif`, belum kedaluwarsa, `rewards.merchant_id = merchant.id`, urut nilai `rewards.point` terbesar lalu kedaluwarsa terdekat. Voucher ditandai `terpakai` + `used_at` + `used_merchant_id` dan dicatat di `voucher_scan_logs` (`scan_mode = auto_receipt`, `receipt_transaction_id`); `receipt_transactions.reward_claim_id` + `voucher_applied_at` menyimpan relasi. Bila tidak ada voucher yang cocok, scan tetap berjalan normal (hanya Point). `POST /merchant/receipts/{id}/cancel` sebelum konfirmasi mengembalikan voucher ke `aktif` (`used_at`/`used_merchant_id` dikosongkan, log `reverted`) dan membersihkan relasi di transaksi. `POST /merchant/receipts/{id}/confirm` mengisi `confirmed_at`, `confirmed_by`, `reconciled_at` (status `confirmed` = selesai). Scan voucher manual di portal merchant tetap ada. PWA: `ConsumerScan.vue` menampilkan voucher terpakai; `MerchantReceiptView.vue` menampilkan voucher di panel scan/selesai/daftar; `VouchersView.vue` menjelaskan voucher otomatis terpakai saat scan QR Struk.
- **Laporan harian merchant** (`auth:user_merchant` + `merchant.active`): `GET /merchant/reports/daily?date=YYYY-MM-DD` (default hari ini WIB) → `summary` (jumlah transaksi per status, omzet `confirmed`, Point aktif/tertunda/batal, biaya Point = Point × Rp10, jumlah voucher otomatis/manual), `transactions` (tanpa `qr_token`), `vouchers` (auto + manual), `closure` (status sudah dicek), `limit`; `GET /merchant/reports/daily/export?date=...` → CSV (BOM UTF-8, kolom transaksi + voucher); `POST /merchant/reports/daily/close` body `{date, note?}` → menyimpan `merchant_daily_closures` (unik `merchant_id+report_date`, snapshot `summary`, `closed_by`, `closed_at`, `note`); 422 bila tanggal sudah ditutup atau belum berjalan. **Mode A**: angka panel THETA dicocokkan manual dengan kasir/POS (belum integrasi POS Mode B). PWA: menu **Laporan** di portal merchant (`/merchant/laporan`, `MerchantReportView.vue`) menggantikan slot Log Scan di bottom nav; Log Scan tetap bisa dibuka dari tautan di halaman Laporan.
- **Laporan admin**: menu Backpack **Laporan QR Struk** (`admin/laporan-qr-struk`, grup `can_manage_menu_mobile`) filter merchant/rentang tanggal (maks. 92 hari), ringkasan + per unit + daftar transaksi (500 terbaru) + ekspor CSV (`admin/laporan-qr-struk/export`).
- **Deploy**: `git pull` → `php artisan migrate --force` (2 migrasi: `2026_12_30_210000_add_voucher_and_reconciliation_to_receipt_transactions_table`, `2026_12_30_220000_create_merchant_daily_closures_table`) → `php artisan route:clear` → `php artisan optimize:clear` → upload `theta-pwa-build.zip` (build `assets/index-B83mu9Qw.js`) ke `public_html/app`. Tidak ada env baru.

### 2.27 Komunitas lanjutan — QR check-in klub, ulasan, perubahan pengurus (T9/T10)

- **QR check-in acara klub**: kolom `club_activities.checkin_token` (prefix `CLUB-`, unik, di-backfill untuk acara lama) dan `club_activity_participants.checked_in_at`. Token QR tampil di sheet **Kelola acara** pengurus (`GET /community/activities/{id}/manage` → `checkin: {token, enabled, is_open, open_at, close_at, window_text, checked_in_count, active_count}`). Konsumen scan lewat `POST /qr/consumer-scan` (kode `CLUB-...`) → hanya **peserta aktif** acara (bukan pending/ditolak), hanya pada tanggal acara (`start_date` s.d. `end_date`), satu kali per peserta; sukses `data.type = club_checkin` (`activity_title`, `club_name`, `location`, `checked_in_at`, `total_checkins`, `participants_count`), tanpa Point. Pesan error: `QR check-in klub tidak valid.` (404), `Acara sudah dibatalkan penyelenggara.` (422), `Check-in belum dibuka.` / `Check-in sudah ditutup.` (422), `Kamu bukan peserta acara ini.` (403), `Pendaftaranmu belum disetujui admin klub.` (422), `Kamu sudah check-in di acara ini.` (409). `participants[]` di manage/admin menampilkan `checked_in`, `checked_in_label`; `attended_count` di Kelola menghitung peserta yang check-in.
- **Ulasan klub (T9)**: gate = anggota aktif klub + peserta aktif acara yang sudah selesai + **sudah check-in QR**. Endpoint auth: `GET /community/clubs/{id}/review-options` → `{club, activities[], existing[]}`; `POST /community/clubs/{id}/reviews` (`club_activity_id`, `rating_overall` 1–5 wajib, `rating_org/rating_safety/rating_cost/rating_punctuality` opsional 1–5, `body` maks. 1.000) → 201 `status=approved`; `PUT /community/clubs/{id}/reviews/{review}` hanya penulis dalam **7 hari**; 403/409/422 sesuai aturan (`Ulasan hanya untuk anggota klub.`, `Kamu belum mengikuti acara klub ini.`, `Kamu belum check-in di acara ini.`, `Kamu sudah mengulas acara ini.`, `Ulasan hanya bisa diubah dalam 7 hari.`). `GET /community/clubs/{id}` menambah `can_review`, `my_review_editable`; ulasan `hidden` milik sendiri tetap tampil dengan `status_label` + `moderation_note`. `GET /community/manage/clubs/{id}/reviews` untuk tab Rating pengurus. Admin Backpack **Komunitas → Ulasan Klub** (`admin/community-review`, `POST admin/community-review/{id}/moderate` status `hidden|approved` + catatan) → `ClubReviewService::moderate` menghitung ulang cache rating klub dan mengirim notifikasi `Komunitas`. Kolom baru `club_reviews.moderation_note`. Tidak ada Point untuk ulasan.
- **Perubahan pengurus (T10)**: `GET /community/manage/clubs/{id}/admin-requests` → `{officers[], officer_total, max_officers:3, history[]}` (riwayat berisi `action_label`, `role_label`, `current_name`, `new_name`, `status_label`, `reason`, `decision_note`, `doc_url` signed 30 menit); `POST /community/manage/clubs/{id}/admin-requests` (multipart: `action=add|replace|remove`, `role=ketua|sekretaris|bendahara`, `new_name`+`new_phone` untuk add/replace, `reason`, `agree=1`, `berita_acara` opsional PDF/JPG/PNG maks. 2 MB). Aturan: hanya pengurus aktif (403), satu pengajuan pending per klub (409), tambah saat 3 pengurus ditolak 422 `Admin sudah 3 orang, pilih Ganti.`, nomor HP baru wajib punya akun Theta (422 `Nomor HP belum punya akun Theta.`), ketua tidak bisa dicabut (422 `Klub harus punya minimal satu ketua. Pilih Ganti untuk mengganti ketua.`). Berita acara disimpan disk privat `community-berita-acara/{club_id}` dan hanya bisa dibuka lewat signed URL `GET /community/admin-change-doc/{id}` (30 menit) atau admin `admin/community-admin-change-doc/{id}`. Admin Backpack **Komunitas → Perubahan Admin** (`admin/community-admin-request`, `POST .../{id}/approve|reject` + `note`) menerapkan add/replace/remove ke `club_members` dalam satu transaksi, menurunkan admin lama jadi `anggota`, memperbarui `members_count`, dan mengirim notifikasi `Komunitas` ke pengaju + admin terkait.
- **PWA**: sheet `ReviewSheet.vue` (bintang 5 baris, chip acara, teks bebas) + tombol **Tulis ulasan/Ubah ulasan** di detail klub; tab **Rating** Kelola memuat ulasan nyata; `ActivityOwnerSheet.vue` menampilkan QR check-in (`qrcode.vue`) + badge Hadir di daftar peserta; halaman **Scan** menangani `club_checkin`; panel **Admin klub** di Kelola menampilkan tombol **Ajukan perubahan admin ke Tjahaja Baru** + riwayat pengajuan (`AdminChangeSheet.vue`, unggah berita acara).
- **Deploy**: `git pull` → `php artisan migrate --force` (2 migrasi: `2026_12_31_090000_add_checkin_to_club_activities`, `2026_12_31_090100_add_moderation_note_to_club_reviews_table`) → `php artisan route:clear` → `php artisan optimize:clear` → upload `theta-pwa-build.zip` (build `assets/index-DRz4TfKE.js`) ke `public_html/app`. Tidak ada env baru.

### 2.28 Deal Hari Ini — tukar Point & acak harian (31 Des)

- **Endpoint**: `GET /daily-deals` (publik/auth opsional) → `{date, display_limit, has_silver_access, user_level{slug,name,rank}, points_balance, deals[]}`; `POST /daily-deals/{id}/redeem` (auth, throttle 20/menit) → 201 `{message, redemption{id, deal_id, title, merchant_name, kode_voucher, status, deal_date, expires_at, points_spent, points_balance}}`.
- **Aturan tukar**: level user dicek server (`403 Deal ini Silver/Gold/Platinum ke atas.`), kuota harian `422 Kuota deal hari ini sudah habis.`, batas per user/hari `422 Kamu sudah menukar deal ini hari ini.`, saldo kurang `422 Poin tidak cukup. Butuh X Point, saldo kamu Y (kurang Z Point).`; Point dipotong lewat ledger `PointService::spend`; voucher berlaku sampai **7 hari setelah `end_date` deal** pukul 23:59:59 WIB (contoh `end_date` 31/12/2026 → 07/01/2027 23:59 WIB; respons `message` & `expires_at` memuat tanggalnya) dan Poin hangus bila tidak dipakai (job `expireOverdue` tiap 5 menit + lazy di endpoint).
- **Voucher**: kode `DLY-XXXXXXXX` tampil di Voucher Saya (`GET /reward-claims`, item `source=daily_deal`, `sourceLabel=Deal Hari Ini`); bisa dipindai kasir (`POST /voucher-scans`) atau auto-use saat QR Code Struk (`receipt_transactions.daily_deal_redemption_id`), diprioritaskan sebelum voucher Reward; batal struk mengembalikan voucher `aktif` + log `reverted`; log scan & laporan kasir membedakan sumber `Deal Hari Ini`.
- **PWA**: kartu Deal Hari Ini di Beranda menampilkan harga Point, badge level, status terkunci + kekurangan Point; sheet detail menampilkan saldo, syarat level, kekurangan Point ke level atas, kuota, tombol **Tukar N Point**, dan panel sukses kode voucher; Voucher Saya memberi badge **Deal Hari Ini**, masa berlaku tanggal+jam, dan catatan Poin hangus; sheet detail Beranda menampilkan `voucher_valid_until` (7 hari setelah akhir periode) dan panel sukses memakai `expires_at` dari respons.
- **Deploy**: `git pull` → `php artisan migrate --force` (3 migrasi: `2026_12_31_100000_add_redemption_fields_to_daily_deals_table`, `2026_12_31_100100_create_daily_deal_redemptions_table`, `2026_12_31_100200_add_daily_deal_links_to_voucher_tables`) → `php artisan route:clear` → `php artisan optimize:clear` → upload `theta-pwa-build.zip` (build `assets/index-D9kUyadd.js`) ke `public_html/app`. Cron `schedule:run` tiap menit tetap diperlukan untuk expire voucher.

## 3. Pemetaan UI ke API

| UI PWA | API utama |
|---|---|
| Beranda | `/user`, `/user-motor`, `/checkin`, `/loyalty-tiers`, `/rewards`, `/notifications/unread-count` |
| Login | `/auth/login`, `/auth/merchant-login` |
| Daftar | `/auth/register` (opsional `referral_code`) |
| Kode referral | `/referral/me`, `/referral/apply` |
| Verifikasi OTP registrasi | `/auth/verify-otp-register`, `/resend-otp-register` |
| Lupa password | `/auth/forgot-password` |
| Verifikasi OTP lupa password | `/auth/verify-otp-forgot-password`, `/resend-otp-forgot-password` |
| Password baru | `/auth/reset-password` |
| Voucher Saya | `/reward-claims` |
| Point & Level | `/user`, `/loyalty-tiers`, `/activity`, `/rewards`, `/reward/{id}/claim` |
| Motor | `/products` |
| Detail Motor | `/products/{id}` |
| Form Pemesanan Motor | `/products/order` |
| Simulasi Kredit | `/credit-simulation/tenors`, `/credit-simulation/variants/{id}`, `/credit-simulation/calculate` |
| Laporan kasir (merchant) | `/merchant/reports/daily`, `/merchant/reports/daily/close`, `/merchant/reports/daily/export` (admin: **Laporan QR Struk**, `admin/laporan-qr-struk`) |
| Dana Tunai / BPR | `/bpr/applications`, `/bpr/applications/mine`, `/bpr/applications/{id}/cancel` (admin: **Dana Tunai → Pengajuan Dana Tunai**, `admin/bpr-application`; batas bulanan: **Dana Tunai → Pengaturan Dana Tunai**, `admin/bpr-setting`) |
| Aksesoris | `/accessories`, `/accessories/motor-context` |
| Detail Aksesoris | `/accessories/{id}` |
| Pesan Aksesoris | `/accessories/{id}/order` |
| Status Pesanan Aksesoris/Apparel | `/accessories/orders/mine`, `/accessories/orders/{id}`, `/apparels/orders/mine`, `/apparels/orders/{id}` |
| Apparel | `/apparels` |
| Detail Apparel | `/apparels/{id}` |
| Pesan Apparel | `/apparels/{id}/order` |
| Motor Bekas (tab di halaman Motor) | `/mokas` |
| Detail Motor Bekas | `/mokas/{id}` |
| Pasang Iklan Motor Bekas | `/mokas-ads`, `/mokas-ads/mine` |
| Motor Saya | `/user-motor` |
| Tambah Motor | `/motor-registration` |
| Detail Servis | `/services/{nomorRangka}/{svsId}` |
| Booking Servis | `/booking-servis`, `/dealers?feature=service` |
| Status Booking | `/booking-servis/status`, `/booking-servis/batal` |
| Akun | `/account/profile`, `DELETE /account` (nonaktifkan) |
| Profil Saya | `/account/profile`, `/account/profile/edit` |
| Pengaturan / Ganti Password | `/account/profile/ganti-password` |
| Pengaturan / Ganti Nomor HP | `/account/request-ganti-nomor-hp`, `/account/verify-ganti-nomor-hp`, `/account/resend-otp-change-number` |
| Notifikasi | `/notifications`, `/notifications/{id}/read`, `/notifications/read-all` |
| Kuliner | `/culinary/places`, `/culinary/menus`, `/culinary/types` |
| Detail Rumah Makan | `/culinary/places/{id}`, `/culinary/places/{id}/reviews` |
| Ulas tempat & menu | `/culinary/reviews`, `/culinary/map-resolve` |
| Ulasan Saya (kuliner) | `/culinary/reviews/mine` |
| Komunitas — daftar klub | `/community/clubs` |
| Komunitas — detail klub | `/community/clubs/{id}`, `/community/clubs/{id}/reviews` |
| Komunitas — daftarkan klub | `/community/clubs` (POST) |
| Verifikasi identitas | `/identity` (GET/POST/DELETE dokumen) |
| Komunitas — gabung klub | `/community/clubs/{id}/join` |
| Komunitas — kelola klub (anggota, permintaan) | `/community/manage/clubs`, `/community/manage/clubs/{id}/members`, `/community/manage/clubs/{id}/requests` |
| Komunitas — setujui/tolak permintaan | `/community/manage/clubs/{id}/requests/{member}/approve`, `.../reject` |
| Komunitas — pengajuan saya (ubah/batalkan) | `/community/my-submissions`, `PUT /community/clubs/{id}`, `/community/clubs/{id}/withdraw` |
| Komunitas — daftar acara (touring/event) | `GET /community/activities?kind=tour\|event` (publik, token opsional untuk status & detail pembayaran) |
| Komunitas — opsi buat acara | `GET /community/activity-options` (rute contoh, jam kumpul, kuota, refund, klub yang dikelola) |
| Komunitas — terbitkan acara | `POST /community/activities` (pengurus klub terverifikasi) |
| Komunitas — ikut acara + bukti transfer | `POST /community/activities/{id}/join` (multipart `agree_1`, `agree_2`, `proof`) |
| Komunitas — kelola pendaftar acara | `POST /community/manage/clubs/{id}/participants/{participant}/approve\|reject`, `GET /community/manage/clubs/{id}/requests` (kini `type: member\|activity`) |
| Komunitas — bukti transfer (signed) | `GET /community/proof/{participant}?expires=…&signature=…` (dibuka dari `proof_url` di Kelola) |
| Komunitas — acara saya (peserta, ubah, batal) | `GET /community/activities/{id}/manage`, `PUT /community/activities/{id}`, `POST /community/activities/{id}/cancel` (pembuat acara saja) |
| Scan konsumen (QR promo, event, voucher, QR Code Struk dalam satu scan) | `/qr/consumer-scan` |
| QR Code Struk (portal merchant) | `/merchant/receipts`, `/merchant/receipts/{id}`, `/merchant/receipts/{id}/confirm`, `/merchant/receipts/{id}/cancel` |
| Tukar voucher (sementara, milik sendiri) | `/qr/consumer-scan` (endpoint lama `/vouchers/redeem` tetap ada) |
| Panel kasir | `/voucher-scans` |
| Riwayat kasir | `/voucher-scans` |

## 4. Perbedaan perilaku yang perlu diketahui

- PWA memakai hash router (`/app/#/...`) karena static hosting Laravel.
- PWA tidak memakai Firebase/FCM; notifikasi hanya in-app.
- PWA tidak menyimpan cache API; service worker hanya cache shell dan aset.
- Kamera browser membutuhkan HTTPS atau `localhost`/`127.0.0.1`.
- Manual input scan PWA saat ini memakai `/qr/consumer-scan` (satu pintu: QR promo, event, dan voucher); backend juga menyediakan `/qr/scan`, `/qr/redeem`, dan `/vouchers/redeem` untuk kompatibilitas.
- Data motor difilter seperti Android: prioritaskan `approved`/`verified`, fallback `pending`.
- Nama, nomor HP, tier, dan foto akun diambil dari `/account/profile` dengan fallback `/user`.

## 5. Endpoint yang belum diintegrasikan ke UI

- Detail notifikasi.
- Detail voucher/reward.
- Order motor dan pembatalan order.
- Dealer dan event detail.
- FCM token (`/update-fcm-token`).

Endpoint-endpoint tersebut sudah ada di backend dan sudah dipakai aplikasi Android, tetapi belum dibuatkan layar PWA-nya.

## 6. Cara menguji lokal

```powershell
cd "D:\Website-TB\2023-tjahaja-baru--website"
php artisan serve --host=127.0.0.1 --port=8000
```

Buka:

```text
http://127.0.0.1:8000/app/#/
```

Build ulang PWA:

```powershell
cd "D:\Website-TB\2023-tjahaja-baru--website\pwa"
npm.cmd run build
```

Akun uji konsumen lokal:

```text
Nomor HP : 081200000002
Password : Konsumen12345!
```

Akun uji kasir lokal:

```text
Email    : kasir.pwa@test.local
Password : Kasir12345!
```

Kasir harus terhubung ke merchant aktif dan memiliki role `merchant_admin`/`admin`. Login lewat halaman `/merchant/login` (URL terpisah dari login konsumen). Lupa password & pendaftaran akun merchant dilakukan lewat pengajuan ke admin; setelah login, kasir dapat mengganti password sendiri di `/merchant/profil/password` tanpa OTP (maksimal sekali per 2×24 jam, tercatat di `merchant_password_logs`, terlihat admin di **Log Password Merchant**).

## 7. Catatan keamanan

Token disimpan di `localStorage` untuk POC. Untuk produksi, pindahkan autentikasi ke cookie HttpOnly/Sanctum agar tidak rentan XSS. Backend tetap menjadi sumber kebenaran untuk saldo Point, validitas voucher, dan status check-in.

**Rate limit API.** Limiter `global-api` (`RouteServiceProvider`) memakai kunci **per user** (`api-user:{id}`) bila request membawa token, dan **per IP** (`api-ip:{ip}`) untuk tamu. Kuota: 240 request/menit (produksi), 2.000/menit di local. Sebelumnya semua request dikunci per IP dengan 60/menit — banyak pengguna di satu jaringan kantor/NAT bisa saling menghabiskan kuota dan memunculkan 429 "Terlalu banyak percobaan". Throttle per-route `60,1` pada grup katalog publik sudah dihapus; limiter global tetap menjadi pengaman. PWA juga menyimpan hasil GET selama 10 detik (`pwa/src/lib/apiCache.js`) sehingga pindah halaman bolak-balik tidak menembak endpoint yang sama.
