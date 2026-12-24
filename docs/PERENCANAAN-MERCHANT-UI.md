# Perencanaan UI Khusus Merchant (PWA)

Status: **rencana, belum ada kode yang diubah**. Tanggal: 23 Desember 2026.

## 1. Apa yang diminta

Merchant punya halaman/aplikasi sendiri (bukan `/admin`), dengan menu utama:

1. **QR Scan** — merchant/kasir memindai QR voucher konsumen.
2. **Daftar Voucher** — voucher yang dimiliki/terkait merchant.
3. **Log Scan** — riwayat scan milik merchant sendiri.

Akun merchant dibuat admin lewat Backpack **Authentication → Users**, lalu dihubungkan ke merchant. Saat ini relasi user ke merchant diisi manual di database karena form Users belum punya dropdown merchant. Merchant masih login di `/admin` untuk melihat log scan.

## 2. Kondisi codebase sekarang

### 2.1 Akun & relasi merchant (sudah ada)

- `users.merchant_id` nullable, FK ke `merchants.id` (`database/migrations/2025_12_10_143341_add_merchant_id_to_users_table.php`).
- `App\User` (`app/User.php:24-37`) sudah punya `merchant_id` di `$fillable` dan relasi `merchant()` (`app/User.php:60-63`).
- `Merchant` (`app/Models/Merchant.php:42-45`) punya relasi `users()`; tabel `merchants` tidak punya kolom email/password — kredensial login ada di `users`.
- Role yang dipakai: `merchant_admin` (punya permission `access cms` dan `can_manage_menu_merchant`).

### 2.2 Login merchant (sudah ada)

- Endpoint `POST /api/v1/auth/merchant-login` (`routes/api.php:64`) → `AuthController@merchantLogin` (`app/Http/Controllers/Api/v1/AuthController.php:140-188`).
- Input: `login` (email atau nomor HP) + `password` (`MerchantLoginRequest`).
- Alur: cari `App\User` berdasarkan email/no HP → `Hash::check` → wajib `merchant_id` ada, `merchant` ada dan `aktif = true`, role `merchant_admin` atau `admin` → buat token Sanctum (`theta_pwa_cashier`) → respons berisi `token`, `role: cashier`, `id`, `name`, `phone_number`, dan `merchant: { id, name, image_url }`.
- Guard API: `user_merchant` (`config/auth.php`, driver `sanctum`, provider `users`).
- Route merchant: `POST /auth/merchant-logout`, `GET /voucher-scans`, `POST /voucher-scans` (`routes/api.php:262-266`), semuanya di bawah middleware `auth:user_merchant`.

### 2.3 Scan voucher (sudah ada)

- `VoucherScanLogController` (`app/Http/Controllers/VoucherScanLogController.php`):
  - `store()` → `VoucherRedemptionService::redeem($kode, MODE_CASHIER, $merchant)`.
  - `index()` → daftar log `voucher_scan_logs` milik `scanned_by_merchant_id = $request->user()->merchant_id`; saat ini belum paginasi, hanya filter `month`/`year`, dan field hasil `title`, `date_time`, `status`.
- `VoucherRedemptionService` (`app/Services/VoucherRedemptionService.php`) memvalidasi `reward.merchant_id` harus sama dengan merchant yang login, expiry, status `aktif`, lalu update atomik `aktif → terpakai` dan menulis `voucher_scan_logs` untuk semua hasil (valid/kadaluarsa/sudah dipakai/merchant salah/tidak ditemukan).
- Log scan **voucher** ada di `voucher_scan_logs`; kolom `kode_voucher` tidak disimpan di log (hanya `reward_claim_id`).

### 2.4 Log scan yang saat ini dilihat merchant di `/admin`

- `QrScanLog` (`app/Models/QrScanLog.php:52-78`) punya global scope `merchant`: kalau user Backpack ber-role `merchant_admin`, data difilter lewat `qrcode → promo → merchant_id`.
- `QrScanCrudController` menampilkan `qr_scan_logs` (scan QR promo oleh **konsumen**), bukan `voucher_scan_logs`.
- `qrcodes`/`qr_scan_logs` adalah fitur QR promo lama. Alur voucher yang relevan untuk merchant: tukar Point → `reward_claims` (dari `rewards`) → merchant scan voucher → hasil masuk `voucher_scan_logs`. Jadi **Log Scan merchant = `voucher_scan_logs`**, bukan `qr_scan_logs`.
- Dashboard admin untuk `merchant_admin` sudah diganti: menu **Voucher Scan Logs** (`admin/voucher-scan-log`) membaca `voucher_scan_logs` milik merchant-nya; menu QR Code scans lama hanya untuk admin/mobile_admin.

### 2.5 UI merchant/kasir yang sudah ada di PWA

PWA sebenarnya sudah punya peran `cashier`:
- Login tab **Kasir** (`pwa/src/views/LoginView.vue`), memanggil `loginCashier` → `POST /auth/merchant-login`.
- Route `/cashier` (Home), `/cashier/scan` (Scan), `/cashier/history` (Riwayat) di `pwa/src/router.js:109-111`, dijaga `meta.role: 'cashier'`.
- `CashierHome.vue`, `CashierScan.vue`, `CashierHistory.vue` sudah ada; `CashierScan` memakai `QrScannerPanel` dan `POST /voucher-scans`.
- Belum ada halaman **Daftar Voucher**, belum ada pemisahan menu yang diminta, dan belum ada endpoint daftar voucher milik merchant.

### 2.6 Form Users di admin (belum ada dropdown merchant)

- Route `user` ada di `routes/backpack/permissionmanager.php:20`, memakai controller vendor `Backpack\PermissionManager\app\Http\Controllers\UserCrudController`.
- Field vendor hanya `name`, `email`, `password`, `password_confirmation`, roles/permissions (`vendor/backpack/permissionmanager/src/app/Http/Controllers/UserCrudController.php`). Tidak ada `merchant_id`, jadi dropdown merchant belum muncul. Solusinya override controller lokal (lihat T1).

## 3. Jawaban: bagaimana merchant login mengambil data dari tabel merchant?

**Kredensial tidak diambil dari tabel `merchants`.** Tabel `merchants` adalah profil merchant (nama, alamat, foto, aktif); kredensial login ada di tabel `users` (model `App\User`), yang dihubungkan lewat `users.merchant_id → merchants.id`.

Alurnya:

```text
Admin membuat user di tabel users (email/phone, password, role merchant_admin, merchant_id)
                    │
Merchant login (email/no HP + password)
                    │
POST /api/v1/auth/merchant-login
                    │
Cari App\User (email atau phone)
  → cek password (Hash::check)
  → cek role merchant_admin / admin
  → cek $user->merchant_id tidak null
  → cek $user->merchant ada dan merchants.aktif = true
                    │
Buat token Sanctum untuk user tersebut
                    │
Respons: token + data user + merchant { id, name, image_url }
                    │
Request berikutnya: Authorization: Bearer <token>
  → middleware auth:user_merchant (guard user_merchant, provider users)
  → $request->user() = App\User yang login
  → $merchant = $request->user()->merchant   // dari relasi belongsTo
  → semua query difilter memakai $merchant->id
```

Poin penting:
- Satu merchant bisa punya beberapa akun staff (pemilik, kasir); semuanya user di `users` dengan `merchant_id` yang sama. Karena itu login tidak bisa langsung ke `merchants`.
- **`merchant_id` tidak pernah dikirim client** di query/body untuk menentukan data. Server selalu mengambil dari token user (`$request->user()->merchant`), sehingga merchant A tidak bisa membaca voucher/log merchant B dengan mengganti ID.
- `users.merchant_id` sudah nullable dan sudah ada di `$fillable`; yang kurang hanya form admin untuk mengisinya (T1).
- Kalau merchant dinonaktifkan setelah token terbit, login baru sudah ditolak; endpoint merchant perlu pengecekan ulang `merchant.aktif` di middleware (T2).
- Merchant yang bisa login di PWA: role `merchant_admin` atau `admin` dengan `merchant_id` aktif. Akun uji lokal: `kinol@test.com`, `kasir.pwa@test.local` (merchant_id 1); `hawker@test.com` (merchant_id 2) tidak bisa login karena `merchants.aktif = 0`.

### Konsekuensi untuk admin

Di Backpack **Authentication → Users**, setelah T1 admin cukup:
1. Isi Nama, Email, Password.
2. Pilih role `merchant_admin`.
3. Pilih **Merchant** dari dropdown (baru di T1).
4. Simpan. Tidak perlu edit database manual.

## 4. Ruang lingkup & tahapan

| Tahap | Isi | Status |
|---|---|---|
| T1 | Dropdown merchant di CRUD Users + kolom Merchant di daftar user | Selesai |
| T2 | API merchant: middleware merchant aktif, daftar voucher berjalan dari `rewards`, log scan dari `voucher_scan_logs`, dashboard admin merchant memakai Voucher Scan Logs, sembunyikan Status Fitur dari merchant_admin | Selesai |
| T3 | UI PWA khusus Merchant: login, layout, menu QR Scan / Voucher / Log Scan, build | Selesai |
| T4 | Dokumentasi, hardening, opsi menonaktifkan akses `/admin` untuk akun merchant | Belum |

### T1 — Admin: dropdown merchant di Users

- Buat `app/Http/Controllers/Admin/UserCrudController.php` yang extends `Backpack\PermissionManager\app\Http\Controllers\UserCrudController`.
- Tambah field di create/update:
  - `phone_number` (text, opsional).
  - `merchant_id` bertipe `relationship`, `entity => 'merchant'`, `attribute => 'title'`, `model => App\Models\Merchant::class`, label “Merchant”, hint “Pilih merchant untuk akun merchant. Kosongkan untuk akun admin/konsumen website.”
- Tambah kolom daftar: Merchant (relationship `merchant`, atribut `title`).
- Arahkan route `user` di `routes/backpack/permissionmanager.php` ke controller lokal (route permission & role tetap memakai controller vendor).
- Validasi: `merchant_id` nullable dan `exists:merchants,id`; `phone_number` nullable string.
- Tidak ada migrasi baru; kolom `merchant_id` sudah ada.

### T2 — Backend merchant API

1. **Middleware `EnsureMerchantActive`** (alias route merchant): tolak 403 bila `$request->user()` tidak punya `merchant_id`, merchant tidak ada/tidak aktif, atau tidak ber-role `merchant_admin`/`admin`.
2. **`GET /api/v1/merchant/profile`** — mengembalikan identitas merchant dari relasi user (`id`, `name`, `image_url`, `phone`, `lokasi`, `aktif`) untuk header UI. Login tetap mengembalikan data yang sama.
3. **`GET /api/v1/merchant/vouchers`** — daftar **voucher yang sedang berjalan** dari tabel `rewards` milik merchant (keputusan bos: bukan daftar klaim):
   - Query: `rewards.merchant_id = merchant_id` user, `aktif = true`, periode `masa_berlaku_mulai`/`masa_berlaku_selesai` mencakup hari ini.
   - Field item: `id`, `title`, `description`, `terms_conditions`, `image_url`, `point`, `quantity`, `discount_type`, `discount_value`, `discount_label`, `type`, `period{start_date,end_date}`; respons `data.items` + `data.total`.
   - Voucher yang kedaluwarsa, belum berlaku, nonaktif, atau milik merchant lain tidak ditampilkan.
4. **Penyesuaian `GET /api/v1/voucher-scans`** (endpoint yang sudah ada):
   - Tetap kompatibel: tanpa query `page`/`per_page`, bentuk respons lama dipertahankan.
   - Tambah paginasi opt-in, filter `month`, `year`, `status`; label status yang lebih lengkap: `valid` → Valid, `expired` → Kadaluarsa, `invalid_merchant` → Merchant tidak sesuai, `used` → Sudah terpakai, `inactive` → Tidak aktif, `not_found` → Tidak ditemukan.
   - Opsional (butuh migrasi): tambah kolom nullable `kode_voucher` di `voucher_scan_logs` agar percobaan scan yang gagal juga menampilkan kode yang dicoba; `VoucherRedemptionService::recordLog` diisi kode yang di-scan.
5. **Log Scan merchant hanya `GET /api/v1/voucher-scans`** (sumber `voucher_scan_logs`). Tidak ada endpoint log `qr_scan_logs` untuk merchant karena QR promo adalah fitur lama.
6. Semua route di grup `auth:user_merchant` + `EnsureMerchantActive`; tidak ada route yang menerima `merchant_id` dari client.

### T3 — UI PWA khusus Merchant

- Tetap di PWA yang sama (`/app`), tidak membuat aplikasi/build terpisah, tidak mengubah API konsumen.
- Login: tab **Merchant** (saat ini “Kasir”) memakai `POST /auth/merchant-login`; simpan token + data merchant di session. Untuk kompatibilitas, role internal tetap `cashier` sampai UI stabil; route baru `/merchant/*` menjadi halaman utama, route `/cashier/*` diarahkan ulang.
- Layout: AppShell mode merchant dengan header nama + logo merchant, info merchant aktif, dan tombol keluar.
- Navigasi bawah 3 menu:
  1. **QR Scan** (`/merchant/scan`) — `QrScannerPanel` + input kode manual; sukses/gagal memakai `is_valid`; tombol “Scan Lagi”.
  2. **Voucher** (`/merchant/vouchers`) — ringkasan jumlah, segmen status Aktif/Terpakai/Kadaluarsa, daftar voucher (judul reward, nama konsumen, kode, kedaluwarsa, badge status), pencarian, muat lebih banyak.
  3. **Log Scan** (`/merchant/logs`) — **hanya voucher scan logs** (`GET /voucher-scans`), filter bulan/tahun/status, daftar waktu + judul + nama konsumen + status (Valid, Sudah terpakai, Tidak ditemukan, dll).
- Halaman profil/logout ringkas bisa lewat menu header; tidak perlu menu tambahan di tahap awal.
- Setelah perubahan: `npm run build`, repack `theta-pwa-build.zip`, dan update `docs/INTEGRASI-PWA-BACKEND.md`.

### T4 — Hardening & pembersihan

- Update dokumentasi kontrak API merchant.
- Evaluasi menonaktifkan akses `merchant_admin` ke `/admin` (permission `access cms` / `can_manage_menu_merchant`) setelah UI merchant stabil. Ini berisiko ke alur lama, jadi keputusan bos dulu.
- Opsional: index `voucher_scan_logs (scanned_by_merchant_id, scan_time)` dan `reward_claims` filtrasi lewat `rewards.merchant_id` bila volume data sudah besar.

## 5. Skema database

Tidak perlu tabel baru untuk inti fitur merchant. Yang sudah ada:

| Tabel | Kolom relevan | Dipakai untuk |
|---|---|---|
| `users` | `id`, `name`, `email`, `phone_number`, `password`, `merchant_id` | Akun login merchant |
| `merchants` | `id`, `title`, `image`, `lokasi`, `merchant_phone`, `aktif`, `is_internal` | Profil merchant; `aktif` menentukan boleh login |
| `rewards` | `id`, `merchant_id`, `title`, `type`, `aktif`, `point` | Reward/voucher milik merchant |
| `reward_claims` | `id`, `reward_id`, `user_profile_id`, `status`, `kode_voucher`, `point_used`, `expires_at`, `used_at`, `used_merchant_id` | Daftar voucher yang diklaim konsumen |
| `voucher_scan_logs` | `id`, `reward_claim_id` nullable, `scanned_by_merchant_id`, `scan_mode`, `result_status`, `scan_time` | Log scan voucher oleh merchant |
| `qr_scan_logs` | `id`, `user_public_id`, `qrcode_id`, `scanned_at`, `image` | Fitur QR promo lama (scan konsumen); tidak dipakai portal merchant |

Opsional (bila D6 disetujui): migrasi `add_kode_voucher_to_voucher_scan_logs_table` — kolom `kode_voucher` string nullable.

## 6. Aturan bisnis & validasi

1. Login merchant hanya untuk user dengan `merchant_id` valid, merchant `aktif = 1`, dan role `merchant_admin` atau `admin`.
2. Semua data merchant diambil dari `$request->user()->merchant`; tidak ada endpoint yang menerima `merchant_id` dari request.
3. Daftar voucher hanya menampilkan klaim dari Reward milik merchant yang login. Voucher milik merchant lain tidak boleh muncul.
4. Scan voucher tetap memakai `VoucherRedemptionService` yang sudah ada; UI tidak menduplikasi aturan validitas (expired, sudah terpakai, merchant salah, tidak ditemukan).
5. Log scan voucher hanya menampilkan `voucher_scan_logs` dengan `scan_mode = cashier` dan `scanned_by_merchant_id = merchant_id` user.
6. Log Scan merchant hanya memakai `voucher_scan_logs`; `qr_scan_logs` adalah fitur QR promo lama dan tidak ditampilkan di portal merchant.
7. `is_valid: false` adalah respons HTTP 200 yang sah untuk kegagalan bisnis; UI wajib membaca flag `is_valid`, bukan hanya status HTTP.
8. Tidak ada caching offline untuk scan/validasi voucher; data selalu online.

## 7. File backend yang direncanakan

**Baru**
- `app/Http/Controllers/Admin/UserCrudController.php` — override Users CRUD untuk field merchant.
- `app/Http/Middleware/EnsureMerchantActive.php` — validasi merchant aktif + role pada route merchant.
- `app/Http/Controllers/Api/v1/MerchantVoucherController.php` — daftar voucher milik merchant (dan opsional detail).
- `app/Http/Controllers/Api/v1/MerchantVoucherController.php` — daftar voucher berjalan dari `rewards`; log scan memakai `VoucherScanLogController` yang sudah ada.
- (opsional) migrasi kolom `kode_voucher` di `voucher_scan_logs`.

**Diubah**
- `routes/backpack/permissionmanager.php` — route `user` ke controller lokal.
- `routes/api.php` — grup route merchant baru.
- `app/Http/Kernel.php` — alias middleware `merchant.active`.
- `app/Http/Controllers/VoucherScanLogController.php` — paginasi/filter/label status.
- `app/Services/VoucherRedemptionService.php` — simpan kode percobaan (jika kolom ditambah).
- `app/Models/QrScanLog.php` — scope eksplisit `forMerchant($merchantId)` untuk API (tanpa mengandalkan `backpack_auth`).
- `docs/INTEGRASI-PWA-BACKEND.md` — kontrak endpoint merchant.

## 8. File PWA yang direncanakan

**Diubah/ditambah**
- `pwa/src/views/LoginView.vue` — label tab “Merchant”, arahkan ke `/merchant`.
- `pwa/src/lib/auth.js` — simpan role internal dan redirect merchant.
- `pwa/src/router.js` — route `/merchant`, `/merchant/scan`, `/merchant/vouchers`, `/merchant/logs`; redirect `/cashier/*`.
- `pwa/src/components/AppShell.vue` — navigasi merchant 3 menu (bisa memakai mode `merchant` terpisah dari `cashier`).
- `pwa/src/views/CashierHome.vue` → dijadikan/ diganti `MerchantVouchersView.vue` (halaman utama Voucher) atau `MerchantHome.vue`.
- `pwa/src/views/CashierScan.vue` → `MerchantScanView.vue` (reuse `QrScannerPanel`).
- `pwa/src/views/CashierHistory.vue` → `MerchantLogsView.vue` (log voucher scan).
- `pwa/public/sw.js` — naikkan versi cache setelah build.
- `pwa/src/views/MerchantVouchersView.vue` — daftar voucher + filter + detail sheet.

## 9. Kontrak API (ringkas)

Semua endpoint merchant memakai header `Authorization: Bearer <token>` dan guard `user_merchant` + `merchant.active`.

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/api/v1/auth/merchant-login` | Login merchant (sudah ada) |
| POST | `/api/v1/auth/merchant-logout` | Logout, hapus token (sudah ada) |
| GET | `/api/v1/merchant/profile` | Profil merchant dari relasi user |
| GET | `/api/v1/merchant/vouchers` | Daftar klaim voucher milik merchant (baru) |
| POST | `/api/v1/voucher-scans` | Scan voucher konsumen (sudah ada) |
| GET | `/api/v1/voucher-scans` | Log scan voucher; ditambah paginasi/filter (diperluas) |
| GET | `/api/v1/merchant/vouchers` | Voucher berjalan dari `rewards` |

Contoh bentuk `GET /merchant/vouchers`:

```json
{
  "status": "success",
  "code": 200,
  "message": "Daftar voucher merchant berhasil diambil",
  "data": {
    "items": [
      {
        "id": "3",
        "title": "Es Kopi Uji Coba",
        "description": null,
        "terms_conditions": null,
        "image_url": null,
        "point": 1,
        "quantity": 4,
        "discount_type": "amount",
        "discount_value": 10000,
        "discount_label": "Potongan Rp 10.000",
        "type": "public",
        "period": {
          "start_date": "2026-12-01",
          "end_date": "2027-01-01"
        }
      }
    ],
    "total": 1
  }
}
```

## 10. Keamanan, privasi, performa

- **Otorisasi**: semua endpoint merchant wajib `auth:user_merchant`; cek ulang merchant aktif + role di middleware; jangan percaya `merchant_id` dari request.
- **Isolasi data**: query voucher dan log selalu dikunci ke merchant user yang login; merchant tidak bisa melihat data merchant lain walaupun mengganti ID di URL.
- **Kode voucher**: hanya dikirim ke merchant pemilik Reward dan ke konsumen pemilik klaim; jangan pernah lewat endpoint publik.
- **Privasi konsumen**: tampilkan nama; nomor HP tidak perlu ditampilkan di daftar voucher merchant (atau disamarkan) karena tidak dibutuhkan untuk verifikasi.
- **Log scan**: `voucher_scan_logs` bisa berisi percobaan gagal; kode voucher tidak disimpan untuk percobaan gagal kecuali kolom baru ditambahkan.
- **Performa**: daftar voucher dan log memakai paginasi; pertimbangkan index pada `voucher_scan_logs (scanned_by_merchant_id, scan_time)` dan relasi `rewards.merchant_id` bila volume besar.
- **Token**: logout merchant menghapus token aktif; token yang bocor tetap bisa dicabut lewat `personal_access_tokens`.

## 11. Keputusan & pertanyaan terbuka

| ID | Pertanyaan | Rekomendasi |
|---|---|---|
| D1 | “Daftar voucher” artinya apa? | **Sudah diputuskan: B — voucher yang sedang berjalan dari tabel `rewards` milik merchant** (aktif + periode mencakup hari ini). |
| D2 | Log Scan menampilkan apa? | **Sudah diputuskan: B — voucher saja (`voucher_scan_logs`)**. `qr_scan_logs` adalah fitur QR promo lama, bukan bagian portal merchant. |
| D3 | Nama route/role UI | **A. Route `/merchant/*`, tab “Merchant”; role internal `cashier` dipertahankan sementara** agar sesi lama tidak rusak. B. tetap `/cashier`. |
| D4 | Kode voucher di daftar voucher | **Tampilkan penuh untuk merchant pemilik Reward** (dibutuhkan verifikasi manual). Alternatif: disamarkan di daftar, penuh di sheet detail. |
| D5 | Setelah UI jalan, apakah akses `merchant_admin` ke `/admin` dimatikan? | **Ya, setelah T3 stabil dan bos setuju** (cabut `access cms`/`can_manage_menu_merchant` dari role `merchant_admin`). Jangan dilakukan di T1/T2. |
| D6 | Simpan kode percobaan scan gagal di `voucher_scan_logs`? | **Ya, opsional** tambah kolom nullable `kode_voucher` agar log “Tidak ditemukan” tetap bisa ditelusuri. |

## 12. Kriteria penerimaan

- [ ] Admin bisa membuat user merchant di **Authentication → Users** dengan dropdown **Merchant** tanpa edit database.
- [ ] User merchant yang `merchant_id`-nya terisi dan merchant `aktif = 1` bisa login lewat tab Merchant di PWA dan menerima nama/logo merchant.
- [ ] User tanpa `merchant_id`, merchant nonaktif, atau role salah ditolak dengan pesan yang jelas.
- [ ] Merchant hanya melihat voucher milik Reward merchant-nya sendiri.
- [ ] Scan voucher valid mengubah status klaim menjadi `terpakai` dan mencatat log; scan gagal tetap tercatat tanpa mengubah klaim.
- [ ] Log Scan hanya menampilkan data merchant yang login; filter bulan/tahun/status berfungsi.
- [ ] Menu PWA Merchant menampilkan QR Scan, Voucher, Log Scan dan bisa dipakai di 360 px tanpa horizontal scroll.
- [ ] PWA build + `theta-pwa-build.zip` sinkron; `docs/INTEGRASI-PWA-BACKEND.md` diperbarui.
- [ ] Tidak ada akses lintas merchant (diuji dengan dua akun merchant berbeda).

## 13. Urutan eksekusi

1. **T1** — override Users CRUD + dropdown merchant; uji buat akun merchant lewat admin.
2. **T2** — middleware + endpoint daftar voucher + perluasan log scan; probe dengan dua akun merchant (isolasi data).
3. **T3** — UI PWA Merchant + build + dokumentasi.
4. **T4** — opsi pencabutan akses `/admin` merchant + index/perbaikan opsional.
