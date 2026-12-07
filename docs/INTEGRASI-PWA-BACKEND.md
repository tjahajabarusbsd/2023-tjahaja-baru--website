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
- Token konsumen disimpan di `localStorage` (`theta_token`, `theta_role`, `theta_user`).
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
| `/auth/merchant-login` | POST | Publik | `LoginView` | Body `login`, `password`; login email/nomor HP kasir. |
| `/logout` | POST | `user_public` | `AccountView` | Logout konsumen. |
| `/auth/merchant-logout` | POST | `user_merchant` | `AccountView` | Logout kasir. |

Catatan: nomor HP dinormalisasi backend ke format `62...`. Login tetap bisa memakai `08...` karena backend menormalisasi input.

### 2.2 Beranda konsumen

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/user` | GET | `user_public` | `ConsumerHome`, fallback `AccountView` | Nama dan saldo Point. |
| `/user-motor` | GET | `user_public` | `ConsumerHome` | Kartu Motor Saya; filter `approved`/`verified`, fallback `pending`. |
| `/checkin` | GET | `user_public` | `ConsumerHome` | Status check-in, streak, point hari ini. |
| `/checkin` | POST | `user_public` | `ConsumerHome` | Check-in harian. |
| `/loyalty-tiers` | GET | `user_public` | `ConsumerHome`, `PointView` | Tier aktif, progress, daftar tier. |
| `/rewards` | GET | Publik | `ConsumerHome`, `PointView` | Deal dan katalog penukaran. |
| `/notifications/unread-count` | GET | `user_public` | `ConsumerHome` | Titik notifikasi pada lonceng. |
| `/activity` | GET | `user_public` | `PointView` | Riwayat perolehan/pemakaian Point. |

### 2.3 Notifikasi

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/notifications` | GET | `user_public` | `NotificationsView` | Pagination `page`; filter `category`. |
| `/notifications/{id}/read` | POST | `user_public` | `NotificationsView` | Menandai satu notifikasi dibaca. |
| `/notifications/read-all` | POST | `user_public` | `NotificationsView` | Menandai semua notifikasi dibaca. |
| `/notifications/unread-count` | GET | `user_public` | `ConsumerHome` | Jumlah belum dibaca. |

Kategori yang dikenali backend: `QR Scan`, `Order Motor`, `Booking Service`, `Service Reminder`.

Catatan: halaman detail notifikasi (`GET /notifications/{id}`) belum dibuat di PWA.

### 2.4 Akun

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/account/profile` | GET | `user_public` | `AccountView` | Nama, nomor HP, foto profil, membership/tier dan Point. |
| `/user` | GET | `user_public` | fallback `AccountView` | Dipakai jika endpoint profil gagal. |

Data profil yang sudah tampil:

- nama,
- nomor HP,
- foto profil jika tersedia,
- tier membership,
- saldo Point.

Belum dibuat di PWA:

- edit profil + upload foto (`POST /account/profile/edit`),
- ganti password (`POST /account/profile/ganti-password`),
- ganti nomor HP + OTP.

### 2.5 Motor dan katalog

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/products` | GET | Publik | `MotorView` | Katalog motor baru; kategori dan produk. |
| `/products/{id}` | GET | Publik | `ProductDetailView` | Detail varian, fitur, spesifikasi. |
| `/user-motor` | GET | `user_public` | `ConsumerHome` | Motor milik user dan riwayat servis. |

Belum dibuat di PWA:

- registrasi motor (`POST /motor-registration`),
- order motor (`POST /products/order`, `GET /order-motor`),
- booking servis/SKY,
- simulasi kredit,
- dealer.

### 2.6 Scan QR

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/qr/scan` | POST | `user_public` | `ConsumerScan` | Body `qr_code`; kamera dan input manual. |
| `/qr/redeem` | POST | `user_public` | belum dipakai | Endpoint input manual tersedia di backend; PWA saat ini mengirim input manual ke `/qr/scan`. |
| `/qr-scan-logs/{id}` | GET | `user_public` | belum dipakai | Detail log scan. |

QR event dengan prefix `EVT-` ditangani backend melalui `EventCheckinService` pada endpoint `/qr/scan`.

### 2.7 Voucher dan Point

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/reward-claims` | GET | `user_public` | `VouchersView` | Daftar voucher aktif/terpakai/kedaluwarsa. |
| `/reward/{id}/claim` | POST | `user_public` | `PointView` | Tukar Point menjadi voucher. |
| `/rewards` | GET | Publik | `PointView` | Katalog reward yang bisa ditukar. |
| `/activity` | GET | `user_public` | `PointView` | Riwayat transaksi Point. |

Belum dibuat di PWA:

- detail voucher (`GET /voucher/{id}`),
- detail reward (`GET /reward/{id}`),
- halaman detail checkout/alamat pengiriman.

### 2.8 Kasir

| Endpoint | Metode | Auth | Dipakai di | Keterangan |
|---|---|---|---|---|
| `/voucher-scans` | GET | `user_merchant` | `CashierHome`, `CashierHistory` | Riwayat scan voucher merchant. |
| `/voucher-scans` | POST | `user_merchant` | `CashierScan` | Body `kode_voucher`; validasi dan pemakaian voucher. |

### 2.9 Endpoint publik yang tersedia tetapi belum dipakai UI PWA

| Endpoint | Keterangan |
|---|---|
| `/app-config` | Konfigurasi aplikasi/feature flag. |
| `/onboarding` | Data onboarding. |
| `/promos/banner` | Banner promo. Saat ini section ini juga dinonaktifkan di aplikasi Android. |
| `/events`, `/events/{id}` | Event dan detail event. Section event diganti Deal Hari Ini di Android. |
| `/merchants`, `/merchant/{id}` | Merchant dan detail merchant. Section merchant sedang disembunyikan di Android. |
| `/dealers` | Daftar dealer. |
| `/credit-simulation/*` | Simulasi kredit. |

## 3. Pemetaan UI ke API

| UI PWA | API utama |
|---|---|
| Beranda | `/user`, `/user-motor`, `/checkin`, `/loyalty-tiers`, `/rewards`, `/notifications/unread-count` |
| Login | `/auth/login`, `/auth/merchant-login` |
| Voucher Saya | `/reward-claims` |
| Point & Level | `/user`, `/loyalty-tiers`, `/activity`, `/rewards`, `/reward/{id}/claim` |
| Motor | `/products` |
| Detail Motor | `/products/{id}` |
| Akun | `/account/profile` |
| Notifikasi | `/notifications`, `/notifications/{id}/read`, `/notifications/read-all` |
| Scan konsumen | `/qr/scan` |
| Panel kasir | `/voucher-scans` |
| Riwayat kasir | `/voucher-scans` |

## 4. Perbedaan perilaku yang perlu diketahui

- PWA memakai hash router (`/app/#/...`) karena static hosting Laravel.
- PWA tidak memakai Firebase/FCM; notifikasi hanya in-app.
- PWA tidak menyimpan cache API; service worker hanya cache shell dan aset.
- Kamera browser membutuhkan HTTPS atau `localhost`/`127.0.0.1`.
- Manual input scan PWA saat ini memakai `/qr/scan`; backend juga menyediakan `/qr/redeem` untuk mode manual.
- Data motor difilter seperti Android: prioritaskan `approved`/`verified`, fallback `pending`.
- Nama, nomor HP, tier, dan foto akun diambil dari `/account/profile` dengan fallback `/user`.

## 5. Endpoint yang belum diintegrasikan ke UI

- Registrasi dan OTP: `/auth/register`, `/auth/verify-otp-register`, `/resend-otp-register`.
- Lupa password: `/auth/forgot-password`, `/auth/verify-otp-forgot-password`, `/auth/reset-password`.
- Edit profil dan upload foto.
- Ganti password.
- Ganti nomor HP dan verifikasi OTP.
- Detail notifikasi.
- Detail voucher/reward.
- Booking servis, SKY, pembatalan.
- Order motor dan pembatalan order.
- Registrasi motor.
- Dealer dan event detail.
- Simulasi kredit.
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

Kasir harus terhubung ke merchant aktif dan memiliki role `merchant_admin`/`admin`.

## 7. Catatan keamanan

Token disimpan di `localStorage` untuk POC. Untuk produksi, pindahkan autentikasi ke cookie HttpOnly/Sanctum agar tidak rentan XSS. Backend tetap menjadi sumber kebenaran untuk saldo Point, validitas voucher, dan status check-in.
