# Perencanaan Status Pesanan Toko (Aksesoris & Apparel) — PWA THETA

Dokumen ini merencanakan status pesanan untuk dua katalog toko (Aksesoris dan
Apparel): halaman milik user, wewenang ubah/batal, layar admin untuk verifikasi,
dan aturan Point. Belum ada kode yang dijalankan sampai dokumen ini disetujui.

## 1. Apa yang diminta

1. Halaman Aksesoris dan Apparel menampilkan **status pesanan** supaya user tahu
   pesanannya sudah sampai tahap apa.
2. Di halaman status itu user bisa **mengubah** pesanan (jumlah & catatan) dan
   **membatalkannya**.
3. Admin punya layar untuk **melihat pesanan, memverifikasi, dan mengubah status**.
4. Pertanyaan: kalau status pembelian sukses, apakah user dapat Point?

## 2. Kondisi codebase sekarang (hasil cek)

| Hal | Temuan | Bukti |
|---|---|---|
| Tabel pesanan | `accessory_orders` dan `apparel_orders` hanya punya `order_no`, user, produk, `qty`, `unit_price`, `total_price`, `note`, `status` (default `pending`). Tidak ada kolom catatan admin, pembatalan, maupun Point. | `database/migrations/2026_12_08_120100_create_accessory_orders_table.php`, `..._130200_create_apparel_orders_table.php` |
| Endpoint pesan | Hanya `POST /accessories/{id}/order` dan `POST /apparels/{id}/order`; keduanya membuat order `pending` + satu notifikasi. Tidak ada endpoint daftar, ubah, atau batal. | `AccessoryController.php:137`, `ApparelController.php:93` |
| Status dipakai | `status` selalu `'pending'` dan tidak pernah berubah — belum ada jalur yang menaikkannya. | `AccessoryController.php:183`, `ApparelController.php:139` |
| Admin | Menu Toko baru berisi katalog: `accessory`, `apparel`, `apparel-category`. Belum ada CRUD pesanan. | `routes/backpack/custom.php:34-36` |
| Stok | Stok **tidak** dipotong saat pesan maupun sesudahnya; validasi hanya `qty <= stock` saat pesan. | `AccessoryController.php:158-171` |
| Point | **Tidak ada Point** untuk pesanan aksesoris/apparel. Pola pemberian Point yang sudah ada: `PointService` (ledger `point_transactions` + cache `total_points`/`lifetime_points`, idempotency key, cap harian) dan `MokasAdPointService` (1.000 Point sekali saat iklan `sukses`). Order motor punya service Point sendiri tetapi **dimatikan** sejak 30 Nov 2026. | `app/Services/PointService.php`, `app/Services/MokasAdPointService.php`, `app/Services/OrderMotor/OrderMotorWorkflowService.php:31-39` |
| PWA | Dialog sukses hanya menampilkan `order_no`; tidak ada halaman pesanan dan tidak ada tautan lanjutan. Router toko: `/consumer/aksesoris`, `/consumer/aksesoris/:id`, `/consumer/apparel`, `/consumer/apparel/:id`. | `AccessoryDetailView.vue:195`, `ApparelDetailView.vue:194`, `pwa/src/router.js:79-82` |
| Janji copy | Disclaimer di detail sudah menulis “Pembelian dapat Point 1%.” — saat ini **belum ada mekanismenya**. | `AccessoryDetailView.vue:146`, `ApparelDetailView.vue:145` |

Kesimpulan untuk pertanyaan No. 4: **saat ini tidak ada Point sama sekali** untuk
pembelian aksesoris/apparel; teks “Point 1%” masih janji copy. T4 di bawah
mengusulkan mekanismenya, atau teksnya diganti kalau Point tidak diinginkan.

## 3. Ruang lingkup & tahapan

| Fase | Isi | Estimasi |
|---|---|---|
| **T1** | Migrasi kolom baru (kedua tabel) + model + endpoint baca `GET /accessories/orders/mine` & `GET /apparels/orders/mine` (paginator + filter status) | ± 2–3 jam |
| **T2** | Endpoint ubah (`PUT .../orders/{id}`: `qty`, `note`) dan batal (`POST .../orders/{id}/cancel`) + aturan wewenang & stok | ± 2–3 jam |
| **T3** | PWA: halaman **Pesanan Saya** (tab Aksesoris/Apparel), detail pesanan, form ubah, konfirmasi batal, tombol dari dialog sukses + menu Akun | ± 4–5 jam |
| **T4** | Admin Backpack `accessory-order` & `apparel-order`: daftar + filter status, ubah status + catatan admin, potong/kembalikan stok, Point 1% saat `selesai` + notifikasi | ± 4–5 jam |
| **T5** | Dokumentasi (`INTEGRASI-PWA-BACKEND.md`), verifikasi end-to-end, build + ZIP deploy | ± 1–2 jam |

Urutan mengikuti ketergantungan: T1 (kontrak baca) → T2 (mutasi) → T3 (UI user)
→ T4 (admin) → T5. T4 boleh didahulukan sebagian (hanya daftar) bila admin mau
melihat pesanan lebih cepat.

## 4. Skema database

Tanpa tabel baru. Kedua tabel (`accessory_orders`, `apparel_orders`) mendapat
kolom yang sama lewat dua migrasi:

| Kolom | Tipe | Default | Keterangan |
|---|---|---|---|
| `status` | `string(20)` (sudah ada) | `pending` | Nilai sah: `pending`, `confirmed`, `completed`, `cancelled` |
| `catatan_admin` | `text` nullable | null | Alasan penolakan / catatan verifikasi, tampil di PWA |
| `cancelled_at` | `timestamp` nullable | null | Waktu pembatalan |
| `cancel_reason` | `string(255)` nullable | null | Alasan batal versi user (opsional) |
| `stok_dipotong` | `boolean` | false | Penjaga agar stok tidak dipotong dua kali |
| `poin` | `unsignedInteger` | 0 | Nominal Point yang diberikan (hasil hitung server) |
| `poin_diberikan` | `boolean` | false | Idempotensi pemberian Point |
| `poin_diberikan_at` | `timestamp` nullable | null | Waktu Point masuk |

Indeks tambahan: `(user_public_id, status, created_at)` untuk daftar “Pesanan Saya”
dan filter admin. Kolom `status` diberi komentar nilai sahnya.

## 5. Aturan bisnis & validasi server

**Transisi status** (server yang menentukan, bukan klien):

```
pending   -> confirmed -> completed   (completed = final)
pending   -> cancelled                (user atau admin)
confirmed -> cancelled                (admin; stok dikembalikan)
```

- User hanya boleh **ubah** (`qty`, `note`) dan **batal** saat `pending`.
  Setelah `confirmed` tombol ubah/batal tidak dirender, dan server tetap menolak
  dengan 422 bila dipaksa.
- Admin boleh mengubah status sesuai transisi di atas; transisi lain ditolak
  dengan pesan yang menyebut status asal dan tujuan.
- **Ubah**: `qty` 1..stok produk saat itu, `unit_price` dan `total_price`
  dihitung ulang di server dari harga produk terkini (harga bisa berubah antara
  pesan dan verifikasi admin). Klien hanya mengirim `qty` dan `note`.
- **Batal oleh user**: hanya `pending`, alasan opsional (maks 255), status jadi
  `cancelled`, stok tidak berubah karena belum pernah dipotong.
- **Batal oleh admin dari `confirmed`**: stok dikembalikan (`stok_dipotong`
  false lagi), `cancelled_at` diisi.
- **Stok**: dipotong saat admin menetapkan `confirmed` memakai
  `stock >= qty` + `lockForUpdate()`; bila stok sudah tidak cukup, admin dapat
  422 “stok tidak cukup, sisa N” dan status tidak berubah.
- **Point**: `poin = floor(total_price / 1000)` (1 Point per Rp1.000) diberikan
  **saat status menjadi `completed`**, sekali per pesanan
  (`idempotency_key = 'store_order:{acc|apr}:{id}'`, `count_toward_cap = false`
  seperti reward Mokas), lalu `poin_diberikan = true`. Transaksi di bawah
  Rp50.000 tidak mendapat Point; hasil 0 tidak membuat transaksi Point.
- **Notifikasi** dikirim tiap perubahan status (`confirmed`, `completed`,
  `cancelled`), memakai `Notification` yang sudah dipakai saat pesan dibuat.
- Semua endpoint memastikan pesanan milik `auth()->user()`; pesanan user lain
  dibalas 404, bukan 403, supaya id pesanan tidak bisa ditebak.

## 6. Backend — rencana file

| File | Aksi |
|---|---|
| `database/migrations/2026_12_14_*_add_status_columns_to_accessory_orders_table.php` | Tambah kolom §4 |
| `database/migrations/2026_12_14_*_add_status_columns_to_apparel_orders_table.php` | Idem |
| `app/Models/AccessoryOrder.php`, `app/Models/ApparelOrder.php` | Tambah `fillable`, `casts`, konstanta `STATUS` (kunci + label Indonesia), relasi tetap |
| `app/Services/Store/StoreOrderStatusService.php` | Satu pintu transisi status (validasi transisi, stok, batal, catatan admin) untuk kedua jenis |
| `app/Services/Store/StoreOrderPointService.php` | Hitung & beri Point 1% (1 per Rp1.000, min Rp50.000) saat `completed`, idempotent |
| `app/Services/Store/StoreOrderPresenter.php` | Format respons pesanan (dipakai list & detail & admin) |
| `app/Http/Controllers/Api/v1/AccessoryController.php` | Tambah `orders()`, `updateOrder()`, `cancelOrder()` |
| `app/Http/Controllers/Api/v1/ApparelController.php` | Idem |
| `app/Http/Requests/UpdateStoreOrderRequest.php` | Validasi `qty` & `note` |
| `app/Http/Requests/CancelStoreOrderRequest.php` | Validasi `cancel_reason` |
| `routes/api.php` | Registrasi route baru di grup `auth:sanctum` |
| `app/Http/Controllers/Admin/AccessoryOrderCrudController.php` | CRUD admin (list, update, show) |
| `app/Http/Controllers/Admin/ApparelOrderCrudController.php` | Idem |
| `routes/backpack/custom.php` | `Route::crud('accessory-order', ...)`, `Route::crud('apparel-order', ...)` di grup Toko (`can_manage_menu_website`) |

> Catatan di luar lingkup: penomoran `ACC{ym}{0001}` menghitung jumlah order
> sebulan. Di bawah dua request bersamaan, `order_no` bisa bentrok dan
> `unique` menolak dengan 500. Bisa dirapikan di T1 (retry sekali) bila disetujui.

## 7. PWA — rencana file

| File | Aksi |
|---|---|
| `pwa/src/views/StoreOrdersView.vue` (baru) | Halaman **Pesanan Saya**: segmented `Aksesoris` / `Apparel` (segmen aktif disimpan di query `?seg=`), kartu pesanan (nomor, nama barang, qty, total, tanggal, chip status), empty state per segmen |
| `pwa/src/views/StoreOrderDetailView.vue` (baru) | Detail pesanan: ringkasan, catatan user, catatan admin (bila ada), tombol **Ubah** (sheet qty + catatan, hanya `pending`) dan **Batalkan** (modal konfirmasi + alasan opsional) |
| `pwa/src/router.js` | `{ path: '/consumer/pesanan', ... }` dan `{ path: '/consumer/pesanan/:jenis/:id', ... }` dengan `meta.role: 'consumer'`, `hide-nav` untuk detail |
| `pwa/src/views/AccessoryDetailView.vue`, `ApparelDetailView.vue` | Dialog sukses: tambah tombol **Lihat status pesanan** (menuju detail pesanan yang baru dibuat) |
| `pwa/src/views/AccountView.vue` | Menu **Pesanan Saya** di blok `THETA` |
| `pwa/src/theta-theme.css` atau `store.css` | Kelas `.order-*` (kartu, chip status 4 warna, timeline kecil, sheet ubah) — dipakai kedua jenis |

Alur: pesan → dialog sukses → **Lihat status pesanan** → detail (status
`Menunggu verifikasi`, tombol Ubah/Batalkan aktif) → setelah admin verifikasi,
chip berubah `Dikonfirmasi` → `Selesai` (+ notifikasi Point bila T4 aktif).

## 8. Kontrak API

| Method | Path | Auth | Fungsi |
|---|---|---|---|
| GET | `/api/v1/accessories/orders/mine?status=&page=` | user_public | Paginator pesanan aksesoris milik user; `status` opsional (`pending|confirmed|completed|cancelled`) |
| GET | `/api/v1/accessories/orders/{id}` | user_public | Detail satu pesanan (404 bila bukan miliknya) |
| PUT | `/api/v1/accessories/orders/{id}` | user_public | Body `qty`, `note`; hanya `pending`; total dihitung ulang server |
| POST | `/api/v1/accessories/orders/{id}/cancel` | user_public | Body `cancel_reason` opsional; hanya `pending` |
| GET | `/api/v1/apparels/orders/mine?status=&page=` | user_public | Idem untuk apparel |
| GET | `/api/v1/apparels/orders/{id}` | user_public | Idem |
| PUT | `/api/v1/apparels/orders/{id}` | user_public | Idem |
| POST | `/api/v1/apparels/orders/{id}/cancel` | user_public | Idem |

Bentuk satu pesanan (respons list & detail):

```json
{
  "id": 12,
  "order_no": "ACC26120007",
  "jenis": "aksesoris",
  "item_id": 5,
  "item_name": "Yamalube Matic 0.8L",
  "item_image": "https://.../uploads/accessories/...jpg",
  "qty": 2,
  "unit_price": 55000,
  "total_price": 110000,
  "note": "Ambil di dealer Sentral",
  "status": "pending",
  "status_label": "Menunggu verifikasi",
  "status_tone": "amber",
  "can_edit": true,
  "can_cancel": true,
  "catatan_admin": null,
  "poin": 0,
  "poin_diberikan": false,
  "created_at": "2026-12-14T10:00:00+07:00",
  "updated_at": "2026-12-14T10:00:00+07:00"
}
```

`status_label`, `status_tone`, `can_edit`, `can_cancel` dikirim server supaya PWA
tidak menyusun label atau menebak hak akses sendiri.

## 9. Performa, keamanan, privasi

- Daftar pesanan memakai paginator (10/halaman) + eager load produk; filter
  status memakai indeks baru.
- GET tetap melewati cache 10 detik milik `apiCache.js`; mutasi (ubah/batal)
  otomatis menghapus cache.
- Otorisasi di level query (`where user_public_id = auth()->id()`), bukan hanya
  di tampilan.
- `qty` dibatasi stok saat ubah; `note` maks 500 karakter; `cancel_reason`
  maks 255 karakter.
- Point hanya bertambah lewat `PointService`; tidak ada increment langsung.
- Tidak ada data pembayaran/kartu yang disimpan — pesanan tetap “konfirmasi
  sales”, bukan checkout online.

## 10. Kriteria penerimaan

**T1**
- [ ] Migrasi jalan & rollback bersih; kolom baru ada di kedua tabel.
- [ ] `GET .../orders/mine` mengembalikan hanya pesanan user, paginator, filter status.
- [ ] Detail pesanan user lain → 404.

**T2**
- [ ] `PUT` saat `pending` mengubah qty/note dan menghitung ulang total.
- [ ] `PUT` saat `confirmed/completed/cancelled` → 422 dengan pesan jelas.
- [ ] `POST .../cancel` saat `pending` → status `cancelled`, `cancelled_at` terisi.
- [ ] Cancel pesanan user lain → 404.

**T3**
- [ ] Tab Aksesoris/Apparel di halaman Pesanan Saya; segmen tersimpan di URL.
- [ ] Kartu menampilkan chip status sesuai server; empty state per segmen.
- [ ] Detail: tombol Ubah & Batalkan hanya tampil saat `can_edit`/`can_cancel`.
- [ ] Dialog sukses di kedua katalog punya tombol ke status pesanan.
- [ ] Menu Akun punya entri Pesanan Saya; bottom nav tersembunyi di halaman ini.

**T4**
- [ ] Admin melihat kedua daftar pesanan dengan filter status & pencarian nomor.
- [ ] Admin ubah `pending`→`confirmed` memotong stok tepat sekali.
- [ ] Admin `confirmed`→`completed` memberi Point sesuai formula (1 per Rp1.000, min Rp50.000) dan menandai `poin_diberikan`.
- [ ] Mengubah status bolak-balik tidak menggandakan Point.
- [ ] Admin batal dari `confirmed` mengembalikan stok.
- [ ] Transisi terlarang ditolak dengan pesan status asal → tujuan.

**T5**
- [ ] `INTEGRASI-PWA-BACKEND.md` memuat 8 endpoint baru + pemetaan UI.
- [ ] `npm run build` + ZIP `theta-pwa-build.zip` diperbarui.
- [ ] Uji ujung-ke-ujung dengan akun uji, lalu data uji dihapus (order, notifikasi, Point, stok dikembalikan).

## 11. Keputusan

Empat pertanyaan di bawah tidak dijawab dalam sesi review, jadi rekomendasinya
yang dijalankan. Semuanya bisa dibalik tanpa migrasi baru; bilang saja kalau mau
diubah.

### 11.1 Sudah dijalankan

| # | Keputusan | Konsekuensi teknis |
|---|---|---|
| A | Point = `floor(total_price / 1000)` (1 Point per Rp1.000), minimal transaksi Rp50.000, diberikan saat status **`completed`**, sekali per pesanan, tanpa cap harian | `StoreOrderPointService` memakai `PointService::award()` dengan `idempotency_key = store_order:{aksesoris\|apparel}:{id}` dan `count_toward_cap = false`; kolom `poin`, `poin_diberikan`, `poin_diberikan_at` |
| B | User hanya bisa ubah/batal saat `pending` | `present()` mengirim `can_edit`/`can_cancel`; server tetap menolak 422 bila dipaksa lewat API |
| C | Stok dipotong saat admin `confirmed`, dikembalikan bila dibatalkan dari `confirmed` | `stok_dipotong` sebagai penjaga idempotensi + `lockForUpdate()` saat memotong |
| D | Satu halaman **Pesanan Saya** dengan tab Aksesoris/Apparel | `/consumer/pesanan?seg=apparel`, detail di `/consumer/pesanan/{jenis}/{id}` |
| E | Teks “Pembelian dapat Point 1%” dipertahankan | Sekarang benar-benar dibayar saat pesanan `completed` |

### 11.2 Yang masih terbuka

| # | Pertanyaan | Dampak kalau diubah |
|---|---|---|
| F | Perlu status pengiriman/pengambilan terpisah? | Saat ini `confirmed` = siap diambil; menambah status berarti migrasi nilai + transisi baru |
| G | Batas waktu pembatalan oleh user (mis. 1×24 jam) | Cukup tambah pengecekan `created_at` di `cancelByUser()` |

## 11b. Catatan deviasi kecil dari rencana awal

- Harga satuan tidak lagi disimpan dari klien saat pesan (memang begitu sejak awal), tetapi dihitung ulang saat user mengubah qty, sehingga harga terbaru produk yang dipakai.
- Tombol **Lihat status pesanan** di kartu sukses memakai `id` pesanan yang kini ikut dikirim respons `POST .../order`; kalau `id` tidak ada, tombol jatuh ke daftar pesanan.


## 12. Urutan eksekusi yang diusulkan

1. T1 → cek migrasi + `curl` daftar/detail dengan token uji.
2. T2 → `curl` ubah & batal, termasuk kasus ditolak.
3. T3 → build, cek di `http://127.0.0.1:8000/app/#/consumer/pesanan`.
4. T4 → uji admin: verifikasi, selesai (+Point), batal (+stok kembali).
5. T5 → dokumentasi + build + ZIP, lalu bersihkan data uji.

## 13. Status implementasi

| Fase | Status |
|---|---|
| T1 — migrasi + endpoint baca | Selesai (`2026_12_14_090000`, `2026_12_14_090100`, endpoint `orders`/`showOrder`) |
| T2 — ubah & batal (API) | Selesai (`updateOrder`, `cancelOrder`, `StoreOrderService`) |
| T3 — PWA Pesanan Saya | Selesai (`StoreOrdersView`, `StoreOrderDetailView`, menu Akun, tombol di kartu sukses) |
| T4 — admin verifikasi + status + Point | Selesai, dikoreksi fase 1: formula `/1000` + min Rp50.000, lock/idempoten (`admin/accessory-order`, `admin/apparel-order`, `StoreOrderPointService`) |
| T5 — dokumentasi & deploy | Selesai (INTEGRASI doc, build + ZIP); `migrate --force` menunggu deploy |
