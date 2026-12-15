# Perencanaan Fitur Kuliner (PWA THETA)

Sumber acuan tampilan: `261129-ThetaApp-Draft.html` — tab **Kuliner** (Menu / Rumah Makan), halaman **Rumah Makan**, sheet **Ulas menu**.
Acuan aturan bisnis: `docs/PRD-THETA.md` §9.3 (FR-E1..E9), §10.1 (Point), §15.4 (kontrak API).

Status: **T1 selesai** (migrasi, model, config, feature flag, data contoh). Tab Kuliner di PWA masih `ComingSoonView`; API dan UI menyusul T2–T6.

---

## 1. Apa yang diminta prototipe

### 1.1 Tab Kuliner
| Elemen | Perilaku di prototipe |
|---|---|
| Header "Kuliner" + tombol bulat `+` | Membuka form ulasan |
| Segmen **Menu / Rumah Makan** | Dua mode daftar |
| Chips jenis | Semua, Kafe, Resto Padang, Resto Sunda, Bakery, Warkop Tradisional, Oriental, Bakso & Mie |
| Urutkan (6) | Terdekat, Terjauh, Ulasan terbanyak, Ulasan tersedikit, Bintang tertinggi, Bintang terendah |
| Batas wilayah | "Dalam radius 20 km dari lokasimu" |
| Kartu menu | Blok warna + badge ★, badge jenis, nama menu, `tempat · jarak · harga`, "N ulasan berstruk" |
| Kartu tempat | Inisial nama, badge jenis, nama, `jarak · N ulasan · M menu`, rata-rata ★ |
| Empty state | "Belum ada ulasan untuk jenis ini." |

### 1.2 Halaman detail rumah makan
- Kartu identitas: inisial, nama, `jenis · jarak`, ★ rata-rata.
- **Penilaian tempat (N ulasan)**: 3 bar aspek — Desain & suasana, Pelayanan, Harga.
- **Menu dan harga**: nama menu, "Harga terakhir dari struk", harga, ★ (N).
- Catatan: "Harga dari laporan struk pengguna terbaru. Bisa berbeda dengan harga di tempat."
- CTA "Ulas tempat dan menu ini".

### 1.3 Form ulasan (4 langkah + ketentuan)
1. **Tempat**: pilih dari daftar terdekat, atau **tambah tempat manual** (nama, alamat, jenis) → "dicek admin sebelum tampil".
2. **Foto struk (wajib)**, disebut "tanggal dan menu terbaca".
3. **Ulas tempat** (3 aspek bintang, opsional, **+10 Point** bila lengkap). Tidak ada unggah foto tempat.
4. **Menu yang diulas**: maks **5 menu dari struk yang sama**; tiap menu: pilih dari daftar / ketik manual, bintang 1–5, foto makanan (**+10/foto**), "Ubah harga" / "+ Tambah harga" bila beda dengan struk; komentar opsional.

**Ketentuan yang ditampilkan prototipe** (harus jadi validasi server):
1. Struk asli dari tempat itu, tanggal maks 7 hari, nama tempat & menu terbaca.
2. Satu struk hanya untuk satu akun, sekali pakai.
3. Maks 5 menu per struk; boleh manual asalkan tercantum di struk.
4. Harga beda → "Ubah harga"; harga dicocokkan ke struk sebelum diperbarui.
5. Ulasan tempat opsional (+10 Point bila lengkap).
6. Foto makanan opsional (+10 Point/foto).
7. Point: 50 menu pertama + 10 per menu tambahan; ikut batas Point non-transaksi.
8. Pemilik/karyawan tidak boleh mengulas tempatnya sendiri; ulasan palsu dihapus & Point dibatalkan.

**Rumus Point:** `50 + 10 × (jumlah_menu − 1) + 10 × jumlah_foto + 10 (bila 3 aspek tempat lengkap)`.
**Layar sukses:** "Point masuk setelah struk lolos pengecekan (biasanya otomatis, sebagian dicek admin)."

---

## 2. Kondisi codebase sekarang (hasil cek)

| Komponen | Status | Bukti |
|---|---|---|
| Route PWA Kuliner | Masih halaman "segera hadir" | `pwa/src/router.js:78` |
| Bottom nav Kuliner | Sudah ada (tab ke-5) | `pwa/src/components/AppShell.vue:32` |
| Tabel/model kuliner | **Belum ada** | `database/migrations` s.d. `2026_12_10_*`, `app/Models` |
| Mesin Point (ledger) | Ada, satu pintu | `app/Services/PointService.php` (`award`, `spend`, cap harian, idempotency) |
| Reward setelah moderasi | Pola sudah dipakai | `app/Services/MokasAdPointService.php` |
| Feature gate | Middleware ada, baru `qr_scan` ter-seed | `app/Http/Middleware/CheckFeatureActive.php`, `feature_statuses` |
| Upload gambar | Disk `uploads` → `public/uploads`, URL via `asset()` | `config/filesystems.php:67`, `AccessoryController.php:217` |
| Haversine | Sudah ada | `app/Services/SkyVisitFeeService.php:141` |
| Envelope API | `status/code/message/data` | `app/Helpers/ApiResponse.php` |
| Kontrak API kuliner | Sudah ditetapkan PRD (§15.4) | `/culinary/places`, `/culinary/rankings`, `/culinary/reviews`, `/culinary/routes` |
| OCR struk | **Belum ada sama sekali** | grep `ocr` hanya kena `PromoCreated` |

Implikasi: modul ini **dibangun dari nol** (skema, model, service, API, admin, UI), tetapi Point, upload, geo, dan pola moderasi sudah tersedia untuk dipakai ulang.

---

## 3. Ruang lingkup & tahapan

Prinsip: **kerjakan alur inti dulu tanpa OCR**. OCR adalah nilai tambah, bukan penghalang rilis. Deteksi struk ganda dan verifikasi tetap bisa dilakukan lewat hash file + input tanggal/nominal + moderasi admin, persis seperti janji di prototipe ("sebagian dicek admin").

| Tahap | Isi | Hasil yang bisa diuji |
|---|---|---|
| **T1** | Skema DB + model + config + rule Point | Migrasi jalan, relasi & cast benar, data seed contoh |
| **T2** | API baca: daftar tempat, daftar menu (ranking), detail tempat, daftar ulasan tempat | Postman/curl mengembalikan data radius 20 km + 6 sort |
| **T3** | PWA: tab Kuliner (Menu/Rumah Makan), chips, sort, kartu, detail tempat | Layar setara prototipe dengan data nyata |
| **T4** | API tulis: kirim ulasan (multipart), validasi, dedupe struk, batas harian | Ulasan masuk `pending`, struk ganda ditolak 409 |
| **T5** | Admin Backpack: CRUD tempat/menu + antrean moderasi (approve/reject, award Point) | Ulasan disetujui → Point masuk + peringkat ter-update |
| **T6** | PWA form ulasan 4 langkah + layar sukses + status ulasan saya | Alur ulasan ujung-ke-ujung sesuai prototipe |
| **T7** (opsional) | OCR struk, rute kuliner touring, impor CSV 200–300 menu | — |

Estimasi kasar (1 developer, pola Backpack/Laravel sudah dikuasai): T1–T2 ≈ 2–3 hari, T3 ≈ 2 hari, T4 ≈ 2 hari, T5 ≈ 2 hari, T6 ≈ 2–3 hari. T7 dipisah.

---

## 4. Skema database

Semua tabel baru, prefix `culinary_*` mengikuti PRD. Kolom isi berbahasa Inggris agar konsisten dengan `accessories`/`apparels`; label Indonesia di API & admin.

### 4.1 `culinary_places`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigint PK | |
| `merchant_id` | FK `merchants` nullable, nullOnDelete | Penanda **Mitra Grup** (Kinol, Hawker). Tanpa bobot peringkat (FR-E8) |
| `name` | string(150) | |
| `type` | string(40) | `kafe`, `resto_padang`, `resto_sunda`, `bakery`, `warkop`, `oriental`, `bakso_mie` |
| `address` | text nullable | |
| `kota` | string(80) nullable | Untuk filter tampilan |
| `latitude`, `longitude` | decimal(10,7) nullable | Diisi dari peta saat pendaftaran; `null` = jarak dikosongkan |
| `maps_url` | string(255) nullable | Link peta siap buka: `https://www.google.com/maps/search/?api=1&query={lat},{lng}` (dibuat server dari koordinat) |
| `map_ref` | string(80) nullable | ID sumber peta, mis. `osm:node/123456` atau Google place id (opsional) |
| `phone` | string(30) nullable | |
| `opening_hours` | json nullable | `[{day:1,open:"08:00",close:"22:00"}]` |
| `price_level` | tinyint nullable | 1–3 (murah/sedang/premium) |
| `is_active` | bool default true | Sembunyikan tanpa hapus |
| `is_verified` | bool default false | Tempat buatan user wajib dicek admin |
| `source` | string(10) | `admin` / `user` |
| `created_by_user_id` | FK `user_publics` nullable | Dasar blokir ulasan tempat sendiri |
| `rating_design`, `rating_service`, `rating_price` | decimal(3,2) nullable | Cache aspek |
| `rating_avg` | decimal(3,2) default 0 | Rata-rata 3 aspek |
| `review_count`, `menu_count` | uint default 0 | Cache |
| `last_review_at` | timestamp nullable | |
| `timestamps` | | |

Index: `(is_active, type)`, `(latitude, longitude)`, `(kota)`.

**Aturan jarak:** `distance_km` dihitung saat query (haversine), bukan kolom tersimpan. Bila `latitude/longitude` null, `distance_km` dikirim `null` dan UI mengosongkan bagian jarak. Tempat tanpa koordinat tidak ikut filter radius 20 km maupun urutan terdekat/terjauh (selalu di akhir), tetapi tetap muncul lewat pencarian nama setelah diverifikasi admin.

### 4.2 `culinary_menu_items`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | PK | |
| `place_id` | FK cascade | |
| `name` | string(150) | Nama tampil |
| `name_key` | string(150) | Normalisasi (lowercase, rapikan spasi) untuk dedupe & ranking |
| `price` | bigint nullable | Harga **terverifikasi terbaru** dari struk |
| `price_verified_at` | timestamp nullable | Ditampilkan sebagai "harga terakhir dari struk" |
| `rating_avg` | decimal(3,2) default 0 | Cache dari ulasan approved |
| `review_count` | uint default 0 | |
| `photo_path` | string nullable | Foto menu publik (opsional) |
| `is_active` | bool default true | |
| `is_verified` | bool default true | Menu dari ulasan manual bisa `false` sampai dicek |

Unique: `(place_id, name_key)`.

### 4.3 `culinary_reviews`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | PK | |
| `user_public_id` | FK cascade | |
| `place_id` | FK cascade | |
| `receipt_path` | string | **Disk privat**, bukan `uploads` publik |
| `receipt_hash` | char(64) **unique** | sha256(isi file + nama merchant + tanggal + total) |
| `receipt_date` | date | Harus ≤ 7 hari |
| `receipt_total` | bigint | Nominal struk |
| `receipt_merchant_name` | string(150) | Isian user, dicocokkan admin/OCR |
| `place_ratings` | json nullable | `{design,service,price}` 1–5, harus lengkap atau kosong |
| `comment` | text nullable | |
| `agreed_at` | timestamp | Diisi saat pengguna mencentang pernyataan kejujuran |
| `terms_version` | string(10) | Versi ketentuan yang disetujui, mis. `v1` |
| `status` | string(12) default `pending` | `pending`/`approved`/`rejected` |
| `reject_reason` | string(255) nullable | Tampil di "Ulasan saya" |
| `ocr_status` | string(12) default `none` | Disiapkan untuk T7: `none/pending/done/failed` |
| `ocr_data` | json nullable | Hasil OCR (T7) |
| `points_awarded` | uint default 0 | Diisi saat approve |
| `points_awarded_at` | timestamp nullable | |
| `moderated_by`, `moderated_at` | FK `staff`/timestamp | Jejak audit |
| `timestamps` | | |

Index: `(status, created_at)`, `(user_public_id, created_at)`, `(place_id, status)`.

### 4.4 `culinary_review_menus`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | PK | |
| `review_id` | FK cascade | |
| `menu_item_id` | FK `culinary_menu_items` nullable, nullOnDelete | Null bila menu manual/menunggu verifikasi |
| `menu_name` | string(150) | Nama sesuai struk |
| `menu_name_key` | string(150) | |
| `price` | bigint nullable | Harga di struk (bila diisi) |
| `rating` | tinyint 1–5 | Wajib |
| `photo_path` | string nullable | Foto makanan asli (unggah multipart), disk `uploads`, maks 1 per menu |
| `price_changed` | bool default false | Menandai koreksi harga |
| `points` | uint default 0 | Rincian poin per menu (audit) |

Unique: `(review_id, menu_name_key)` → mencegah menu dobel dalam satu struk.

### 4.5 `culinary_routes`, `culinary_route_stops` (T7)
`routes`: `title`, `description`, `distance_km`, `hero_image`, `is_active`, `sort_order`.
`stops`: `route_id`, `place_id`, `day_no`, `order_no`, `note`.
Tidak dikerjakan di rilis pertama (tidak ada di prototipe yang diminta).

### 4.6 Perubahan tabel lama
- `config/points.php`: tambah `rules['culinary_review']` (label "Ulasan kuliner berstruk", `points => null` karena dinamis).
- `feature_statuses`: seed key `theta_kuliner` (aktif) agar bisa dimatikan tanpa rilis.
- `merchants`: **tidak diubah** dulu. Mitra Grup cukup lewat `culinary_places.merchant_id`. Kolom `type/lat/lng/jam_operasional` di PRD §14.2 bisa menyusul bila merchant non-grup mulai dipakai sebagai tempat kuliner.

---

## 5. Aturan bisnis & validasi server

| Aturan | Implementasi |
|---|---|
| Struk wajib & segar | File `jpg/png/webp` maks 5 MB; `receipt_date ≥ today-7`; tanggal & nominal wajib |
| 1 struk = 1 akun, sekali pakai | `receipt_hash` unique → tolak **409** "Struk sudah pernah digunakan" |
| Maks 5 menu per struk | Validasi array 1–5; menu dobel ditolak |
| Menu wajib berbintang | `rating` 1–5 per menu |
| Ulasan tempat opsional | 3 aspek harus lengkap atau kosong; +10 Point bila lengkap |
| Foto makanan | Unggah file asli per menu (jpg/png/webp, maks 3 MB, 1 foto/menu), +10 Point/foto |
| Struk tanpa OCR | `receipt_date`, `receipt_total`, `receipt_merchant_name` diisi pengguna; admin mencocokkan dengan foto struk |
| Tempat tanpa koordinat | `latitude/longitude` null → `distance_km` null, UI mengosongkan jarak; tidak ikut filter radius |
| Titik tempat (form ulasan) | GPS satu ketuk atau tempel link Google Maps / `lat, lng`; server mengekstrak koordinat lewat `GET /culinary/map-resolve`. Tidak ada pencarian OpenStreetMap di form |
| Data moderasi tidak publik | `status`, `reject_reason`, `moderated_by/at`, `ocr_*` hanya di endpoint pemilik & admin, tidak di endpoint publik |
| Pemilik tidak boleh mengulas | Tolak bila `place.created_by_user_id === user->id` (FR-E6/ketentuan 8) |
| Batas harian | Maks **5 ulasan/hari** per akun; Point tetap kena cap `config('points.daily_activity_cap')` = 1.000 |
| Point hanya setelah approve | Award lewat `PointService::award` saat admin approve, `idempotency_key = culinary_review:{id}`, `count_toward_cap = true` |
| Point dibatalkan saat ulasan dihapus | Reversal lewat `PointService` (butuh method `reverse`, lihat §6.3) |
| Peringkat tanpa bobot Mitra | Agregasi murni rata-rata ulasan approved; `merchant_id` tidak pernah dipakai di rumus |
| Harga menu | Dari struk terbaru yang approved; bila user menandai "Ubah harga", nilai baru masuk setelah approve |
| Tempat manual | `source='user'`, `is_verified=false`; tidak tampil di daftar radius sampai admin setujui, tapi ulasan tetap tersimpan dan menunjuk tempat itu |

Catatan teknis penting: `PointService::award()` sekarang **selalu** menambah `total_points` walau `status='pending'`, dan `dailyUsed()` menghitung pending. Jadi jangan memberi Point saat submit. Pola yang benar sudah ada: `MokasAdPointService` → award saat status final.

---

## 6. Backend — rencana file

### 6.1 Migrasi (urutan)
1. `xxxx_create_culinary_places_table.php`
2. `xxxx_create_culinary_menu_items_table.php`
3. `xxxx_create_culinary_reviews_table.php`
4. `xxxx_create_culinary_review_menus_table.php`
5. (T7) `xxxx_create_culinary_routes_table.php`, `xxxx_create_culinary_route_stops_table.php`
6. `xxxx_seed_theta_kuliner_feature.php` (insert `feature_statuses` bila belum ada)

### 6.2 Model (`app/Models/`)
- `CulinaryPlace.php` — relasi `merchant`, `menus`, `reviews`, `creator`; scope `active()`, `nearby($lat,$lng,$radius)`; cast `opening_hours => array`, desimal.
- `CulinaryMenuItem.php` — `place`, `reviews`; helper `normalizeName()`.
- `CulinaryReview.php` — `user`, `place`, `menus` (`hasMany CulinaryReviewMenu`), `moderator`; konstanta `STATUS`, `POINT_BASE`, dll.
- `CulinaryReviewMenu.php`.
- (T7) `CulinaryRoute.php`, `CulinaryRouteStop.php`.

### 6.3 Service (`app/Services/`)
- `CulinaryService.php`
  - `placesNearby($lat,$lng,$radius,$type,$sort)` — bounding box SQL + haversine PHP (pakai ulang rumus di `SkyVisitFeeService::haversine`, jadikan trait/helper statis agar tidak duplikat).
  - `menuRanking(...)` — join menu×tempat, urut jarak/rating/ulasan.
  - `recomputePlace($place)` & `recomputeMenu($menu)` — isi cache `rating_*`, `review_count`, `price`.
- `CulinaryReviewService.php`
  - `submit(UserPublic $user, array $data, UploadedFile $receipt)` → hash, dedupe, simpan file privat, simpan review + menus dalam satu transaksi DB, kembalikan estimasi poin.
  - `approve(CulinaryReview $review, Staff $admin)` → ubah status, `PointService::award(...)`, recompute, notifikasi.
  - `reject(CulinaryReview $review, Staff $admin, string $reason)` → notifikasi + alasan.
- `PointService.php` — **tambah** `reverse(UserPublic $user, int $points, array $options)` untuk pembatalan Point saat ulasan palsu dihapus (ledger `type='adjustment'`, idempotent). Ini dipakai juga nanti oleh pembatalan scan QR.

### 6.4 Config
`config/culinary.php`:
```php
return [
    'radius_default' => 20,          // km
    'radius_max' => 50,
    'max_menu_per_review' => 5,
    'max_photos_per_review' => 3,
    'max_reviews_per_day' => 5,
    'receipt_max_age_days' => 7,
    'points' => ['base' => 50, 'extra_menu' => 10, 'photo' => 10, 'place_review' => 10],
    'receipt_disk' => 'local',        // privat, bukan 'uploads'
];
```

### 6.5 Controller API (`app/Http/Controllers/Api/v1/`)
- `CulinaryController.php`
  - `index()` GET `/culinary/places` — param `lat,lng,radius,type,sort,q`.
  - `show($id)` GET `/culinary/places/{id}` — detail + aspek + menu.
  - `menus()` GET `/culinary/menus` — tab Menu (ranking menu + jarak + harga).
  - `placeReviews($id)` GET `/culinary/places/{id}/reviews` — ulasan approved, paginasi.
  - `types()` GET `/culinary/types` — chip dinamis dari DB.
- `CulinaryReviewController.php`
  - `store()` POST `/culinary/reviews` (multipart) — validasi, panggil service.
  - `mine()` GET `/culinary/reviews/mine` — status + alasan tolak + poin.
- (T7) `CulinaryRouteController.php` — GET `/culinary/routes`, `/culinary/routes/{id}`.

Ikuti gaya yang sudah ada: validasi di controller dengan pesan Indonesia, respons `ApiResponse::success`, format manual `private function format(...)`, gambar via `asset()` bila di disk publik.

### 6.6 Route (`routes/api.php`)
```php
// publik
Route::get('/culinary/places', [CulinaryController::class, 'index']);
Route::get('/culinary/places/{id}', [CulinaryController::class, 'show'])->whereNumber('id');
Route::get('/culinary/places/{id}/reviews', [CulinaryController::class, 'placeReviews'])->whereNumber('id');
Route::get('/culinary/menus', [CulinaryController::class, 'menus']);
Route::get('/culinary/types', [CulinaryController::class, 'types']);
Route::get('/culinary/routes', [CulinaryRouteController::class, 'index']); // T7

// login
Route::post('/culinary/reviews', [CulinaryReviewController::class, 'store'])
    ->middleware(['feature:theta_kuliner', 'throttle:10,60,culinary-review']); // 10/jam
Route::get('/culinary/reviews/mine', [CulinaryReviewController::class, 'mine']);
```
Throttle pakai nama terpisah agar tidak memakan kuota `global-api` pengguna lain di IP yang sama.

### 6.7 Admin Backpack (`app/Http/Controllers/Admin/`)
- `CulinaryPlaceCrudController.php` — list (nama, jenis, kota, jarak? tidak, status, rating, jumlah ulasan), create/update (termasuk lat/lng teks + pratinjau), filter jenis/kota/status, tombol "Verifikasi" untuk tempat buatan user.
- `CulinaryMenuCrudController.php` — CRUD menu + filter tempat; tombol impor CSV (T7).
- `CulinaryReviewCrudController.php` — antrean moderasi: filter `status`, tampilkan struk (signed route ke disk privat), menu terkait, hitung poin, tombol **Setujui** / **Tolak** (custom operation, pola mirip `MokasAdCrudController` dengan `UpdateOperation` + hook saving).
- (T7) `CulinaryRouteCrudController.php` + repeatable stop.
- Daftarkan di sidebar admin (grup **Kuliner**) dan pastikan permission `access cms` sudah menutupi.
- Route privat struk: `GET /admin/culinary/review/{id}/receipt` dengan middleware admin + signed URL / cek permission.

### 6.8 Perintah artisan (opsional, T7)
`php artisan culinary:import {csv}` — nama tempat, jenis, alamat, kota, lat, lng, menu, harga. Untuk mengisi 200–300 menu awal dari Tim Konten tanpa entry satu-satu.

---

## 7. PWA — rencana file

Mengikuti pola yang sudah dipakai (Vue 3 `<script setup>`, `AppShell`, `api()` dari `lib/api.js`, hash router).

| File | Isi |
|---|---|
| `pwa/src/lib/geo.js` *(baru)* | `getPosition()` dengan cache 5 menit; fallback pusat Padang `-0.9471, 100.4172` + flag `isFallback` |
| `pwa/src/components/PlaceLocationPicker.vue` *(baru)* | Titik lokasi tanpa peta: tombol GPS ("Gunakan lokasi saya"), tempel link Google Maps / `lat, lng` (parse lokal + fallback `map-resolve`), pratinjau koordinat + tautan "Buka di Maps". Mengembalikan `lat`, `lng`, `name` |
| `pwa/src/views/CulinaryView.vue` | Header + tombol `+`, segmen Menu/Rumah Makan, chips jenis, sort 6, info radius, kartu menu & tempat, empty state, loading skeleton |
| `pwa/src/views/CulinaryPlaceView.vue` | Detail: identitas, 3 bar aspek, daftar menu+harga, catatan harga dari struk, daftar ulasan approved, CTA ulas |
| `pwa/src/views/CulinaryReviewView.vue` | Form 4 langkah (tempat/manual, unggah struk, aspek tempat, menu 1–5), ketentuan, hitung poin live, persetujuan, layar sukses |
| `pwa/src/views/MyCulinaryReviewsView.vue` | Daftar ulasan saya + status (`pending`/`approved`/`rejected` + alasan) — dipakai juga dari Akun |
| `pwa/src/components/StarRating.vue` *(baru, opsional)* | Bintang 1–5 yang dipakai form & detail |
| `pwa/src/router.js` | Ganti route `/consumer/kuliner` dari `ComingSoonView` ke `CulinaryView`; tambah `/consumer/kuliner/tempat/:id`, `/consumer/kuliner/ulas`, `/account/ulasan-kuliner` |
| Bottom nav | Sudah ada, tidak perlu diubah |

Detail perilaku:
- **Lokasi**: minta izin saat tab dibuka. Ditolak → daftar tetap tampil, urut "Ulasan terbanyak", info "Aktifkan lokasi untuk urut terdekat".
- **Unggah struk**: `FormData`, pratinjau gambar, progres, validasi tipe & 5 MB di klien; server tetap validasi.
- **Hitung poin live**: rumus sama dengan server; angka final dari respons server.
- **Setelah submit**: tampil "menunggu pengecekan", Point **belum** bertambah; halaman ulasan saya memperlihatkan status.
- **Cache**: `apiCache` GET 10 detik sudah ada; submit ulasan otomatis `clearApiCache()` (mutasi) sehingga daftar/peringkat ter-refresh.
- **Konsistensi visual**: pakai token & komponen yang ada (`theta-theme.css`, `AppShell`, `ThetaPageHeader`), bukan menyalin inline style prototipe.
- Fitur yang belum aktif (mis. rute kuliner) memakai placeholder/komentar seperti kebiasaan proyek — jangan dihapus.

---

## 8. Kontrak API (detail)

### 8.1 `GET /api/v1/culinary/places`
Query: `lat`, `lng`, `radius` (default 20, maks 50), `type`, `sort` (`dekat|jauh|banyak|sedikit|tinggi|rendah`, default `banyak`), `q`, `page`.

```json
{ "status": "success", "code": 200, "message": "OK", "data": {
  "items": [{
    "id": 12, "name": "Kinol", "type": "kafe", "type_label": "Kafe",
    "distance_km": 0.8, "rating": 4.5, "review_count": 162, "menu_count": 3,
    "is_group_partner": true, "initial": "KI", "color": "#C98B5A", "price_from": 22000,
    "maps_url": "https://www.google.com/maps/search/?api=1&query=-0.9471,100.4172"
  }],
  "meta": { "total": 7, "radius_km": 20, "location_source": "device" }
} }
```

`distance_km` bertipe `number|null`: `null` bila tempat belum punya koordinat, dan UI menampilkan bagian jarak kosong.

### 8.2 `GET /api/v1/culinary/menus`
Query sama (tanpa `q`). Item: `menu_name`, `place {id,name,distance_km,type_label}`, `price`, `price_verified_at`, `rating`, `review_count`, `color`.

### 8.3 `GET /api/v1/culinary/places/{id}`
Detail: `place` (termasuk aspek `design/service/price`, rata-rata, jumlah ulasan), `menus[]` (`name`, `price`, `price_note`, `rating`, `review_count`), `reviews[]` (nama pengguna disamarkan seperti pola lain, rating, komentar, tanggal).

### 8.4 `POST /api/v1/culinary/reviews` (multipart)
```
place_id            // atau place_manual: name, address, type, lat, lng, maps_url (lat/lng opsional)
receipt             // file wajib
receipt_date        // Y-m-d, ≤ 7 hari
receipt_total       // int
receipt_merchant    // string
place_ratings[design|service|price]  // opsional, lengkap semua
comment             // opsional
menus[0][menu_item_id|name]          // 1..5
menus[0][price]     // opsional
menus[0][rating]    // wajib 1..5
menus[0][photo]     // file foto makanan, opsional
agree               // accepted
```
Respons sukses: `review_id`, `status: "pending"`, `estimated_points`, `points_released_after: "moderasi"`.

Error yang harus jelas: 409 struk duplikat, 422 struk kedaluwarsa/menu kosong/rating kosong/lokasi wajib, 429 batas harian.

### 8.5 Moderasi
- Approve → `status='approved'`, hitung poin final, `PointService::award` (idempotency `culinary_review:{id}`), recompute tempat+menu, notifikasi "Ulasan disetujui, +N Point".
- Reject → `status='rejected'`, `reject_reason`, notifikasi. Tidak ada poin.
- Hapus ulasan yang sudah approve → reversal poin + recompute (dengan konfirmasi admin).

---

## 9. Performa, keamanan, privasi

- **Geo**: filter bounding box (`latitude BETWEEN … AND longitude BETWEEN …`) memakai index, lalu haversine di PHP untuk presisi. Cukup untuk ratusan tempat; bila tumbuh, pertimbangkan kolom `POINT` + `SPATIAL INDEX`.
- **Cache**: hasil daftar di-cache 5 menit per kombinasi query (`Cache::remember`), invalidasi saat approve/CRUD. PWA sudah punya cache 10 detik.
- **Struk = data sensitif**: simpan di disk privat (`storage/app/culinary-receipts/{user_id}`), akses admin via signed route; **jangan** di `public/uploads`. Respons API hanya status, bukan path struk.
- **Upload**: batasi mime & ukuran; kompres/rotate (ada `app/Support/CroRotation.php`) dan simpan versi kecil untuk daftar.
- **Rate limit**: 10 ulasan/jam per user + 5/hari di service; throttle namespace sendiri.
- **Audit**: `moderated_by`, `moderated_at`, `activity_logs` untuk jejak approve/reject/reversal.
- **Konten**: ulasan negatif tentang Mitra Grup tetap tampil (FR-E8) — jangan sediakan fitur hapus demi reputasi.

---

## 10. Kriteria penerimaan

- [ ] Tab Kuliner menampilkan Menu dan Rumah Makan dengan chips jenis dan 6 opsi urut, hanya dalam radius 20 km dari lokasi pengguna.
- [ ] Kartu menu menampilkan `tempat · jarak · harga` dan jumlah ulasan berstruk; kartu tempat menampilkan `jarak · N ulasan · M menu` dan rata-rata bintang.
- [ ] Detail tempat menampilkan 3 aspek penilaian, daftar menu + "harga terakhir dari struk" dan tanggal verifikasi.
- [ ] Ulasan tanpa struk ditolak; struk > 7 hari ditolak; struk sama dipakai dua akun → 409 "Struk sudah pernah digunakan".
- [ ] Satu ulasan maks 5 menu; tiap menu wajib bintang; menu dobel dalam satu struk ditolak.
- [ ] Point dihitung sesuai rumus (50 + 10/menu tambahan + 10/foto + 10 ulasan tempat) dan **baru masuk setelah disetujui admin**.
- [ ] Cap harian 1.000 Point tetap berlaku; maks 5 ulasan/hari.
- [ ] Pemilik/karyawan tidak bisa mengulas tempatnya sendiri.
- [ ] Penilaian tempat & menu ter-update ≤ 5 menit setelah approve (dengan cache invalidasi langsung).
- [ ] Mitra Grup berlabel tetapi tidak mendapat bobot peringkat.
- [ ] Admin punya antrean moderasi: lihat struk, setujui, tolak dengan alasan, jejak audit.
- [ ] Ulasan `pending`/`rejected` tidak muncul di daftar publik; alasan tolak terlihat oleh penulis.
- [ ] Tempat bisa dicari lewat peta; `maps_url` tersimpan dan membuka lokasi di Google Maps.
- [ ] Tempat tanpa koordinat menampilkan jarak kosong dan tidak ikut filter radius 20 km.
- [ ] Foto makanan terunggah per menu dan tampil di detail tempat.
- [ ] Halaman "Ulasan Saya" menampilkan status `pending`/`approved`/`rejected`, alasan tolak, dan poin yang masuk.
- [ ] Field moderasi (`moderated_by`, `moderated_at`, `ocr_*`) tidak muncul di respons endpoint publik.

---

## 11. Keputusan yang sudah disetujui

| # | Keputusan | Catatan |
|---|---|---|
| 1 | Tempat makan: katalog admin + usulan pengguna, diverifikasi admin | Jarak dikosongkan bila koordinat tidak ada; tempat bisa dicari di peta dan link peta disimpan |
| 2 | Foto struk + isian tanggal/nominal/nama merchant manual, tanpa OCR | OCR menyusul (T7) |
| 3 | Ulasan tempat 3 aspek, **tanpa foto tempat** | +10 Point bila lengkap |
| 4 | Foto makanan diunggah sebagai file asli per menu | +10 Point/foto, maks 1 foto/menu |
| 5 | Ketentuan ulasan berlaku, wajib approval admin | Point cair setelah approve |
| 6 | Data moderasi disimpan tapi tidak diekspos publik; tambah halaman "Ulasan Saya" | Status + alasan tolak terlihat pemilik |
| 7 | Point hanya saat approve | `idempotency_key = culinary_review:{id}` |
| 8 | Struk disimpan di disk privat | Akses admin via signed route |
| 9 | Rute kuliner touring tidak di rilis pertama | Masuk T7 |
| 10 | Data menu awal: CRUD admin + impor CSV | Importer di T7 |

**Yang masih terbuka (dijawab saat T1):**

| # | Pertanyaan | Rekomendasi |
|---|---|---|
| A | Peta: Google Maps API atau OpenStreetMap? | **Diputuskan (T6.3): peta OSM & pencarian Nominatim tidak dipakai di form ulasan.** Pengguna memakai GPS atau tempel link Google Maps. `SkyMapPicker` (booking SKY) tetap memakai Leaflet. Google Places API tetap opsi bila nanti ingin autocomplete nama bisnis |
| B | Retensi foto struk | Simpan 12 bulan untuk audit, lalu hapus file (baris ulasan tetap ada) |
| C | Siapa boleh memverifikasi tempat manual | Admin dengan permission `access cms`, atau permission khusus `verify culinary` |

---

## 12. Urutan eksekusi yang diusulkan

1. Keputusan §11 sudah disetujui; tiga item terbuka (peta, retensi struk, verifikator) diputuskan saat T1.
2. T1: migrasi + model + config + seed feature + data contoh 7 tempat (samakan dengan prototipe: Kinol, RM Padang, Hawker, Sunda, Bakery, Warkop, Bakso).
3. T2: API baca + uji curl (radius, sort, filter).
4. T3: PWA tab Kuliner + detail tempat.
5. T4–T5: API ulasan + admin moderasi + Point.
6. T6: form ulasan PWA + halaman status ulasan.
7. Uji ujung-ke-ujung, lalu deploy (`pwa` build → `public/app`, migrasi `--force`, `optimize:clear`).

---

## 13. Status implementasi

| Tahap | Status | Catatan |
|---|---|---|
| T1 — skema, model, config, seed | **Selesai** | Migrasi `2026_12_11_1000xx`, model `CulinaryPlace/MenuItem/Review/ReviewMenu`, `config/culinary.php`, feature flag `theta_kuliner`, `CulinaryDemoSeeder` |
| T2 — API baca | **Selesai** | `CulinaryService`, `Support\Geo`, `Api\v1\CulinaryController`; 5 endpoint publik hidup. Cache server ditunda ke T5 (baru berguna setelah ada invalidasi saat moderasi) |
| T3 — PWA daftar & detail | **Selesai** | `CulinaryView.vue` (segmen Menu/Rumah Makan, chip jenis, 6 urutan, muat lebih banyak), `CulinaryPlaceView.vue` (aspek, menu+harga, ulasan, link Maps), `lib/geo.js` (cache 5 menit + fallback Padang). Tombol `+` dan CTA ulas masih placeholder sampai T6 |
| T4 — API ulasan | **Selesai** | `CulinaryReviewService` + `Api\v1\CulinaryReviewController`: POST multipart (struk privat, hash unik, maks 5 menu, batas 5 ulasan/hari, throttle 20/jam), GET `/culinary/reviews/mine`. Teruji: 201/409/422/403/429/401 |
| T5 — admin moderasi + Point | **Selesai** | CRUD Backpack `culinary-place`, `culinary-menu`, `culinary-review` (sidebar Kuliner) + route foto struk privat. `CulinaryModerationService` + `PointService::reverse`: approve menyambung/membuat menu, menghitung ulang peringkat, memberi Point (idempotent); reject mengembalikan Point + notifikasi. Teruji siklus approve→reject→approve→hapus (saldo kembali 0) |
| T6 — form ulasan PWA + "Ulasan Saya" | **Selesai** | `CulinaryReviewView.vue` (4 langkah, pencarian tempat+peta, struk, aspek, menu 1–5, ketentuan, estimasi Point, layar sukses), `MyCulinaryReviewsView.vue` (status + alasan tolak + Point), `StarRating.vue`, `PlaceMapPicker.vue`; tombol `+` dan CTA ulas sudah aktif; menu Akun → Ulasan Kuliner. Diuji ujung-ke-ujung di browser: submit 2 menu + 3 aspek → 201, estimasi 70 |
| T6.1 — perbaikan peta & pencarian | **Selesai** | Titik GPS + tombol "Lokasi saya" di pemilih lokasi; pencarian dibatasi sekitar pengguna, hasil diurut jarak + label "jauh"; tempel link Google Maps / lat,lng lewat `GET /culinary/map-resolve` (termasuk link pendek). Catatan: "Kinol Bistro" memang tidak ada di OpenStreetMap — bukan bug pencarian |
| T6.2 — perbaikan approve ulasan | **Selesai** | FK `culinary_reviews.moderated_by` dipindah dari `staffs` ke `users` (error 1452 saat simpan moderator menggagalkan pemberian Point). Relasi `moderator()` ikut diubah; `markModerated` tidak lagi memblokir approve; controller memproses ulang ulasan approved yang Point-nya masih 0 saat disimpan |
| T6.3 — peta OSM keluar dari form ulasan | **Selesai** | `PlaceMapPicker.vue` (Leaflet + Nominatim) dihapus, diganti `PlaceLocationPicker.vue`: GPS satu ketuk atau tempel link Google Maps / `lat, lng` lewat `map-resolve`, plus pratinjau koordinat + "Buka di Maps". Nama tempat dari link ikut mengisi form. Teruji di browser: tempel link Kinol → koordinat tersimpan di form |
| T6.4 — link "Bagikan" tanpa koordinat | **Selesai** | `map-resolve` menelusuri redirect hop-per-hop (`Location` tiap hop), mengirim cookie `CONSENT`, mengikuti `continue=`, dan klien retry sekali. Link HP yang hanya memuat place ID (`data=!4m2!3m1!1s0x…:0x…`) diresolusi lewat CID → `maps.google.com/maps?cid=…&output=embed`. Teruji: `maps.app.goo.gl/7JK2o9K3VPtaqUa5A` → Restoran Selamat `-0.9490194, 100.3594937` |
| T6.5 — simpan ulasan di admin gagal | **Selesai** | `parent::update()` pada `CulinaryReviewCrudController` melempar `BadMethodCallException` karena `update()` berasal dari trait `UpdateOperation`, bukan class induk. Trait di-alias (`update as protected backpackUpdate`), entri dibaca dari `$this->crud->entry` (fallback `getCurrentEntryId()`). Teruji `PUT /admin/culinary-review/{id}` → 302, status & Point tersimpan |
| T6.6 — verifikasi rilis kuliner | **Selesai** | Diuji pengguna di browser HP: ambil koordinat dari link Bagikan, buat ulasan, ubah status di panel admin, verifikasi tempat makan, dan Point masuk saat ulasan disetujui. Fitur kuliner dinyatakan **cukup untuk rilis pertama** (12 Des 2026) |
| T6.7 — pilihan galeri pada unggah foto | **Selesai** | `capture="environment"` pada input file memaksa kamera di Chrome Android sehingga galeri tidak muncul. Input dipecah dua: **Ambil foto** (dengan `capture`) dan **Galeri** (tanpa `capture`) untuk struk dan foto menu. Di desktop keduanya membuka pemilih file biasa |
| T7 — OCR, rute, importer CSV | Belum | |

Data contoh lokal: `php artisan db:seed --class=CulinaryDemoSeeder` (7 tempat, 21 menu, jarak 0,5–2,6 km dari pusat Padang).
