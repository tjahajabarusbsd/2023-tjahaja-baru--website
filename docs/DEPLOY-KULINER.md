# Deploy Fitur Kuliner ke Server Live

Ringkasan: modul Kuliner menambah **6 migrasi**, **3 service**, **5 controller (2 API + 3 admin)**, **3 request**, **2 komponen + 4 view PWA**, serta route API & admin baru. Tidak ada variabel `.env` wajib baru.

Produksi:
- API: `https://tjahaja-baru.com/api/v1`
- PWA: `https://tjahaja-baru.com/app/#/consumer/kuliner`
- Admin: `https://tjahaja-baru.com/admin/culinary-review`

---

## 0. Sebelum mulai (cek sekali)

| Hal | Cara cek |
|---|---|
| PHP upload cukup | `upload_max_filesize` ≥ 8M, `post_max_size` ≥ 16M (satu ulasan bisa membawa struk 5 MB + foto menu 3 MB) |
| Folder writable | `storage/` dan `public/uploads/` bisa ditulis web server (755/775) |
| Akun admin | Punya permission `access cms` **dan** `can_manage_menu_mobile` (grup menu Kuliner ada di sana) |
| Backup | Salin `public/app`, `public_html/app`, dan dump database sebelum migrasi |

Migrasi aman dijalankan berulang: feature flag memakai `insertOrIgnore`, semua tabel baru.

---

## 1. Kode backend (Git)

1. Commit semua perubahan Kuliner (daftar file di bagian 6).
2. Push → PR di GitHub → merge ke `master`.
3. cPanel → **Git Version Control** → repository project → **Pull or Deploy**.
4. Bila pull gagal karena file baru di `resources/views/vendor/...`, pastikan tidak ada perubahan manual di server yang bertabrakan.

---

## 2. PWA (upload ZIP)

Build sudah dibuat: `theta-pwa-build.zip` (isi = isi folder `public/app/`, `index.html` di root ZIP).

1. Backup dulu:
   - `project--live/public/app` → rename jadi `public/app.bak-<tanggal>`
   - `public_html/app` → rename jadi `app.bak-<tanggal>`
2. Upload `theta-pwa-build.zip` ke dalam `project--live/public/`, ekstrak **ke folder `app`** (isi ZIP langsung di dalam `app`, bukan subfolder baru).
3. Ulangi untuk `public_html/` (domain root): upload ZIP, ekstrak ke `app`.
4. Pastikan struktur akhir:
   ```
   public/app/index.html
   public/app/assets/index-*.js
   public/app/fonts/...
   public/app/icons/...
   public/app/sw.js
   ```
5. Hapus folder `app.bak-*` setelah situs dipastikan normal.
6. Service worker: pengguna lama perlu tutup-buka aplikasi / refresh sekali. Kalau perlu paksa update, naikkan versi cache di `sw.js` pada build berikutnya (bukan di server).

---

## 3. Migrasi database

SSH / Terminal cPanel, di root project live:

```bash
php artisan migrate --force
```

Yang akan jalan (6):

1. `create_culinary_places_table`
2. `create_culinary_menu_items_table`
3. `create_culinary_reviews_table`
4. `create_culinary_review_menus_table`
5. `seed_theta_kuliner_feature` (menambah baris `feature_statuses` key `theta_kuliner`, aktif)
6. `fix_culinary_reviews_moderated_by_foreign_key` (FK `moderated_by` dipindah dari `staffs` ke `users` — perbaikan error 1452 saat approve)

Cek:

```bash
php artisan migrate:status | grep culinary
```

Catatan pembaruan bertahap: bila live sudah menjalankan 5 migrasi Kuliner sebelumnya, `migrate --force` hanya menjalankan **1** migrasi (`fix_culinary_reviews_moderated_by_foreign_key`). Tidak ada tabel/data yang dihapus.

---

## 4. Bersihkan cache

```bash
php artisan optimize:clear
php artisan route:clear
php artisan config:clear
php artisan view:clear
```

Catatan: **jangan** jalankan `route:cache` di server ini — beberapa route memakai closure dan akan gagal di-cache. `route:clear` sudah cukup karena ada route baru (`/culinary/*`, `/admin/culinary-*`).

Kalau produksi memakai config cache, boleh lanjutkan dengan:

```bash
php artisan config:cache
```

(jangan `route:cache`.)

---

## 5. Verifikasi setelah deploy

### 5.1 API publik

```bash
curl -s https://tjahaja-baru.com/api/v1/culinary/types
curl -s "https://tjahaja-baru.com/api/v1/culinary/places?lat=-0.9471&lng=100.4172&per_page=3"
curl -s "https://tjahaja-baru.com/api/v1/culinary/menus?lat=-0.9471&lng=100.4172&per_page=3"
curl -s --get --data-urlencode "url=https://www.google.com/maps/place/Kinol+Bistro/@-0.9420127,100.422288,17z" \
  https://tjahaja-baru.com/api/v1/culinary/map-resolve
```

Tiga yang pertama harus `"status":"success"`. Yang terakhir harus mengembalikan `lat`/`lng` — dipakai tombol "Tempel link Google Maps" di form ulasan (termasuk link pendek `maps.app.goo.gl`).

Data tempat akan kosong sampai Tim Konten mengisi katalog (lihat langkah 7).

### 5.2 Feature flag

```bash
php artisan tinker --execute="echo \App\Models\FeatureStatus::where('key','theta_kuliner')->value('is_active');"
```

`1` = aktif. Bisa juga dilihat/diubah di **Admin → Status Fitur**.

### 5.3 Admin

1. Login `https://tjahaja-baru.com/admin`.
2. Sidebar harus ada dropdown **Kuliner**: Tempat Makan, Menu, Ulasan & Moderasi.
3. Buka `/admin/culinary-place` → tambah satu tempat uji (nama, jenis, lat/lng) → centang **Terverifikasi** → simpan.
4. Pastikan muncul di `curl .../culinary/places`.

### 5.4 Alur ulasan end-to-end

1. Login PWA → tab Kuliner → tombol `+`.
2. Pilih tempat, unggah struk (≤5 MB), isi tanggal & total, bintang menu, centang ketentuan, kirim.
3. Harus muncul "Ulasan terkirim … menunggu pengecekan".
4. Admin → **Kuliner → Ulasan & Moderasi** → filter "Hanya yang menunggu" → buka → foto struk tampil → ubah status **Disetujui**.
5. Cek: ulasan muncul di detail tempat, peringkat berubah, Point masuk ke akun pengguna, notifikasi terkirim.
6. Cek file tersimpan: `storage/app/culinary-receipts/<user_id>/...` (privat) dan `public/uploads/culinary/<user_id>/...` (foto menu).

---

## 6. Daftar file yang ikut commit

**Migrasi & config**
- `database/migrations/2026_12_11_100000_create_culinary_places_table.php`
- `..._100100_create_culinary_menu_items_table.php`
- `..._100200_create_culinary_reviews_table.php`
- `..._100300_create_culinary_review_menus_table.php`
- `..._100400_seed_theta_kuliner_feature.php`
- `..._160000_fix_culinary_reviews_moderated_by_foreign_key.php`
- `config/culinary.php` (baru), `config/points.php`

**Model & service**
- `app/Models/CulinaryPlace.php`, `CulinaryMenuItem.php`, `CulinaryReview.php`, `CulinaryReviewMenu.php`
- `app/Services/CulinaryService.php`, `CulinaryReviewService.php`, `CulinaryModerationService.php`
- `app/Services/PointService.php` (tambah `reverse()`)
- `app/Support/Geo.php`

**API**
- `app/Http/Controllers/Api/v1/CulinaryController.php`, `CulinaryReviewController.php`
- `routes/api.php`

**Admin Backpack**
- `app/Http/Controllers/Admin/CulinaryPlaceCrudController.php`, `CulinaryMenuItemCrudController.php`, `CulinaryReviewCrudController.php`
- `app/Http/Requests/CulinaryPlaceRequest.php`, `CulinaryMenuItemRequest.php`, `CulinaryReviewRequest.php`
- `resources/views/admin/culinary_review_detail.blade.php`
- `routes/backpack/custom.php`
- `resources/views/vendor/backpack/base/inc/sidebar_content.blade.php`

**Seeder (jangan dijalankan di produksi)**
- `database/seeders/CulinaryDemoSeeder.php` (data contoh 7 tempat / 21 menu)
- `database/seeders/FeatureStatusSeeder.php` (tambah `theta_kuliner`)

**PWA**
- `pwa/src/views/CulinaryView.vue`, `CulinaryPlaceView.vue`, `CulinaryReviewView.vue`, `MyCulinaryReviewsView.vue`
- `pwa/src/components/StarRating.vue`, `PlaceLocationPicker.vue`
- `pwa/src/lib/geo.js`
- `pwa/src/router.js`, `pwa/src/views/AccountView.vue`
- Build: `public/app/**` + `theta-pwa-build.zip` (keduanya tidak masuk Git)

---

## 7. Setelah deploy: isi katalog

1. Tim Konten menambah tempat di **Admin → Kuliner → Tempat Makan** (centang Terverifikasi, isi lat/lng agar ikut radius 20 km).
2. Menu bisa ditambah manual di **Kuliner → Menu**, atau otomatis masuk saat ulasan pengguna disetujui.
3. Target awal: 200–300 menu. Importer CSV direncanakan di T7; sementara ini input manual.
4. **Jangan** jalankan `php artisan db:seed --class=CulinaryDemoSeeder` di produksi — itu data contoh Padang.

---

## 8. Rollback

Kalau ada masalah setelah deploy:

1. PWA: kembalikan folder `app.bak-*` → `app` (kedua lokasi), hapus cache browser pengguna.
2. Backend: revert commit di GitHub → cPanel **Pull or Deploy** → `php artisan optimize:clear`.
3. Database (opsional, **menghapus data ulasan**):
   ```bash
   php artisan migrate:rollback --step=6 --force
   ```
   Rollback menghapus 4 tabel kuliner + baris feature flag, dan mengembalikan FK `moderated_by` ke `staffs`. Data tempat/menu/ulasan akan hilang.
4. Fitur bisa dimatikan tanpa rollback: **Admin → Status Fitur → Kuliner THETA → nonaktif** (POST ulasan dan route admin tetap ada, tapi submit ulasan ditolak `feature` middleware).

---

## 9. Catatan operasional

- Ulasan baru berstatus `pending`; Point **tidak** masuk sampai admin menyetujui.
- Batas: 5 ulasan/hari per akun, throttle 20 POST/jam, maks 5 menu/ulasan, struk maks 7 hari.
- Foto struk disimpan privat; admin melihat lewat `admin/culinary-review/{id}/receipt`. Jangan pindahkan ke `public/uploads`.
- Menghapus ulasan yang sudah disetujui otomatis membatalkan Point (ledger `adjustment`).
- Retensi struk: rencana 12 bulan (belum ada job pembersih; bisa ditambahkan di T7).

### Titik lokasi tempat

- Form ulasan **tidak memakai peta OpenStreetMap**. Pengguna memilih titik lewat dua cara:
  1. **Gunakan lokasi saya** (GPS browser, satu ketuk), atau
  2. **Tempel link Google Maps** (panjang atau pendek `maps.app.goo.gl`) atau ketik koordinat `lat, lng`.
- Link diurai server lewat `GET /culinary/map-resolve`: host dibatasi ke domain Google, redirect maksimal 5, hasil akhir harus memuat koordinat.
- Koordinat ditampilkan di form + tautan "Buka di Maps" untuk pengecekan cepat. Tempat baru tetap `is_verified = false` sampai admin menyetujui.
- Admin mengisi/mengoreksi `latitude`/`longitude` di `/admin/culinary-place`; `maps_url` dibuat otomatis dari koordinat.
- `SkyMapPicker` (booking SKY) tetap memakai Leaflet — paket `leaflet` tidak dihapus dari proyek.
- Alasan pencarian nama dihapus: OSM tidak memuat banyak POI lokal (contoh "Kinol" 0 hasil di seluruh Indonesia), Nominatim publik dibatasi ±1 request/detik, dan hasil jauh (Makassar/Bintan) menyesatkan pengguna.
- Kalau nanti ingin pencarian ala Google (autocomplete nama bisnis), perlu **Google Places API**: API key + billing di Google Cloud. Skema DB tidak berubah (`map_ref` sudah disiapkan).
