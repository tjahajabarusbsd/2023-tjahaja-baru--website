# Perencanaan Verifikasi Identitas (KTP + Swafoto) — PWA THETA

Dokumen ini menjawab dua hal: **untuk apa** verifikasi identitas ada menurut
Pitch & Review, dan **bagaimana** menerapkannya di menu Akun PWA tanpa
menambah risiko data pribadi. Belum ada kode yang dijalankan sampai disetujui.

## 1. Apa yang diminta prototipe

Di layar **Akun**, Draft (`261129-ThetaApp-Draft.html`, decoded) hanya memuat
satu kartu oranye dan satu tombol — tidak ada form verifikasi. Naskahnya apa
adanya:

> **Verifikasi identitas belum selesai**
> Foto KTP + swafoto memegang KTP. Dibutuhkan untuk referral motor, jual motor
> bekas, Kredit Dana Tunai dan menjadi pengurus klub.
> **[Verifikasi sekarang]**

Selain kartu itu, di daftar menu Akun ada item bernama **Verifikasi identitas**
yang di PWA sekarang masih "segera hadir" (`AccountView.vue:143`, `openSoon`).
Footer Akun di Draft juga menyebut **"Pengguna minimal 18 tahun"** — aturan yang
sudah kita terapkan di pendaftaran & profil.

Kartu itu adalah *status*, bukan alur. Karena itu layar form, status menunggu,
dan status ditolak dirancang di dokumen ini (§7), bukan disalin dari Draft.

## 2. Untuk apa verifikasi ini (menurut Pitch & Review)

**Pitch (`261129-ThetaApp-Pitch.pdf`, pilar 4 "Terpercaya"):**

- "KTP, KK, dan BPKB hanya diminta saat perlu. Disimpan terenkripsi dan
  dibagikan antar unit hanya dengan persetujuan konsumen."
- Point: "Lengkapi profil + tambah motor — sekali — 200" (kategori besar).

**Review (`261129-ThetaApp-Review.pdf`), bagian Marketplace UMC — akses bertingkat:**

| Tingkat | Yang boleh |
|---|---|
| Tanpa login | lihat katalog, foto, tahun, km, status pajak, kisaran harga |
| Login (HP + OTP) | harga pasti, simpan favorit, notifikasi turun harga |
| **Verifikasi KTP + swafoto** | **pasang iklan motor bekas, hadiah referral STU, menjadi admin klub, Kredit Dana Tunai** |
| KK & BPKB | hanya saat pengajuan pembiayaan (di BPR, saat bertemu) |

Review juga menegaskan dua koreksi yang harus dipatuhi:

1. "verifikasi KTP/KK jangan dijadikan syarat untuk sekadar melihat stok UMC …
   meminta KK hanya untuk melihat katalog bertentangan dengan prinsip
   minimalisasi data UU PDP."
2. "Hubungi Dealer cukup nama dan nomor HP; dokumen kredit boleh menyusul."

**Risiko yang dinyatakan Review (bagian Risiko & Kepatuhan):**

> "Risiko terbesar adalah foto KTP, KK, BPKB dan swafoto yang tersimpan di
> server kita. Data ini incaran utama penipuan pinjaman. **Fitur verifikasi
> tidak boleh dirilis sebelum pengamanannya diuji.**"
>
> Mitigasi: enkripsi saat disimpan, akses berbasis peran, log akses, uji
> penetrasi pihak ketiga sebelum rilis, hapus otomatis dokumen yang tidak
> terpakai, persetujuan terpisah per tujuan (dealer, UMC, BPR).

Dan soal metode: **"e-KYC ditunda; verifikasi KTP + swafoto dilakukan manual
oleh admin."** Jadi tidak ada OCR/liveness/third-party e-KYC di rilis ini —
admin memeriksa foto dan mencocokkan NIK.

**Kesimpulan "untuk apa":** verifikasi bukan syarat masuk aplikasi, melainkan
gerbang untuk empat hal bernilai tinggi/berisiko: (a) iklan motor bekas milik
pengguna, (b) hadiah referral STU, (c) menjadi pengurus klub, (d) pengajuan
Kredit Dana Tunai ke BPR (BPR tetap verifikasi dokumen saat bertemu). Selain
itu ia menutup celah multi-akun yang dipakai untuk menguras Point.

## 3. Kondisi codebase sekarang (hasil cek)

| Hal | Temuan | Bukti |
|---|---|---|
| Menu Akun | Item **Verifikasi identitas** masih `openSoon('Verifikasi identitas', 'Verifikasi identitas segera hadir')` | `pwa/src/views/AccountView.vue:143-146` |
| Kolom identitas di profil | `user_public_profiles` sudah punya `foto_ktp` & `foto_kk`, tetapi **tidak ada** status verifikasi, NIK, selfie, catatan admin, atau waktu verifikasi | `app/Models/UserPublicProfile.php:14-24`, migrasi `2025_07_31_142122` |
| Status verifikasi yang ada | Hanya **level motor**: `nomor_rangkas.status_verifikasi` (pending/verified/rejected). Tidak ada status identitas per akun | `app/Http/Controllers/Api/v1/MyMotorController.php:33` |
| Penyimpanan KTP motor | Foto KTP/KK motor disimpan ke disk `uploads` yang **root-nya `public_path('uploads')`** → URL-nya bisa diakses publik (`/uploads/users/ktp/thumbnail/...`) | `config/filesystems.php:67-71`, `app/Models/NomorRangka.php:58-74`, data: `nomor_rangkas.ktp` berisi path `uploads/users/ktp/thumbnail/...` |
| Gerbang iklan motor bekas | `POST /mokas-ads` hanya butuh login; tidak ada cek identitas | `app/Http/Controllers/Api/v1/MokasAdController.php:20-44` |
| Gerbang BPR | `POST /bpr/applications` tidak memeriksa identitas; dokumen dikumpulkan saat survei | `routes/api.php` (grup BPR), `BprCreditApplicationController::store` |
| Pengurus klub | Ditunjuk lewat nomor HP (json `officers`), belum ada syarat KTP | `ClubCrudController`, modul Komunitas |
| Referral STU | **Belum ada fitur referral sama sekali** (tidak ada route/model) | `grep referral routes/api.php app/Models` → kosong |
| Point 200 "lengkapi profil + verifikasi" | Belum diimplementasikan | `app/Services/PointService.php` (rule yang ada: checkin, qr_scan, redeem) |
| Usia 18+ | Sudah berlaku di daftar & profil | `RegisterRequest.php`, `EditProfileRequest.php` |

**Temuan yang perlu dibereskan bersamaan:** KTP/KK motor sekarang tersimpan di
folder publik. Ini persis risiko yang disebut Review, dan karena modul ini juga
menyimpan KTP, T1 harus memindahkannya ke disk privat + akses admin ber-log.

## 4. Ruang lingkup & tahapan

| Fase | Isi | Estimasi |
|---|---|---|
| **T1** | Tabel `user_identity_verifications` + kolom cache status di profil; disk privat `identity`; konsen & versi; perbaikan penyimpanan KTP/KK motor ke disk privat | ± 3–4 jam |
| **T2** | API: `GET /identity`, `POST /identity` (multipart), hapus dokumen; gerbang di `POST /mokas-ads`, `POST /bpr/applications`, penunjukan pengurus klub; pesan 403/422 yang jelas | ± 3–4 jam |
| **T3** | PWA: kartu status di Akun (naskah Draft), halaman `/account/verifikasi` (data + unggah + konsen), status Menunggu/Terverifikasi/Ditolak + unggah ulang | ± 4–5 jam |
| **T4** | Admin: CRUD `identity-verification` (antrean pending, setujui/tolak + catatan), rute dokumen ber-permission + log akses, perintah hapus otomatis dokumen kedaluwarsa, Point 200 sekali saat disetujui | ± 4–5 jam |
| **T5** | Dokumentasi kontrak, uji end-to-end, build + ZIP, catatan uji keamanan sebelum rilis produksi | ± 2 jam |

Urutan mengikuti risiko: fondasi penyimpanan aman dulu (T1), baru gerbang (T2)
dan layar (T3), moderasi (T4), lalu rilis (T5).

## 5. Skema database

### 5.1 Tabel baru `user_identity_verifications`

Satu baris = satu pengajuan (riwayat disimpan, bukan ditimpa).

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | |
| `user_public_id` | FK `user_publics` cascade | pemilik akun |
| `status` | `string(20)` | `pending`, `verified`, `rejected` |
| `nik` | `text` | **disimpan terenkripsi** (cast `encrypted`) |
| `nik_hash` | `string(64)` index | SHA-256 NIK untuk deteksi satu NIK di banyak akun |
| `nama_ktp` | `string(100)` | nama sesuai KTP |
| `foto_ktp_path` | `string(255)` | path di disk privat `identity` |
| `foto_selfie_path` | `string(255)` | path di disk privat `identity` |
| `consent_at` | `timestamp` | waktu menyetujui pernyataan |
| `consent_version` | `string(20)` | versi teks persetujuan (mis. `2026-12`) |
| `catatan_admin` | `text` nullable | alasan penolakan / catatan pemeriksaan |
| `reviewed_by` | FK `users` nullable | admin pemeriksa |
| `reviewed_at` | `timestamp` nullable | |
| `dokumen_dihapus_at` | `timestamp` nullable | setelah foto dihapus (retensi) |
| `timestamps` | | |

Indeks: `(user_public_id, status)`, `(status, created_at)`, `nik_hash`.

### 5.2 Kolom cache di `user_public_profiles`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `identity_status` | `string(20)` default `belum` | `belum / pending / verified / rejected` — cache dari pengajuan terakhir, dipakai gerbang tanpa join |
| `identity_verified_at` | `timestamp` nullable | diisi saat admin menyetujui |
| `identity_consent_at` | `timestamp` nullable | |

### 5.3 Tabel baru `identity_document_access_logs`

| Kolom | Tipe |
|---|---|
| `id`, `verification_id` FK, `admin_user_id` FK `users`, `jenis` (`ktp`/`selfie`), `ip`, `created_at` |

Wajib ada karena Review meminta **log akses**; tanpa itu tidak ada bukti siapa
yang membuka dokumen.

### 5.4 Penyimpanan berkas

- Disk baru `identity` → `storage/app/identity` (**di luar `public/`**), tidak
  ada symlink publik.
- Struktur: `ktp/{uuid}.jpg`, `selfie/{uuid}.jpg`; maks 5 MB, `jpg|jpeg|png`.
- Nama file UUID; path asli tidak pernah dikirim ke PWA.
- `config/identity.php`: `disk`, `max_kb`, `retention_days_rejected` (30),
  `consent_version`, `points_verified` (200).

## 6. Aturan bisnis & validasi server

1. **Hanya akun aktif** (OTP terverifikasi) yang boleh mengajukan; satu
   pengajuan `pending` dalam satu waktu.
2. **NIK**: wajib 16 digit angka, harus lolos format tanggal lahir di NIK
   (digit 7–12) dan bukan NIK uji berulang (`0000000000000000`). NIK yang sama
   sudah `verified` di akun lain → ditolak 422 "NIK sudah terverifikasi di akun
   lain." (satu NIK satu akun; mencegah multi-akun Point).
3. **Nama KTP** wajib 3–100 karakter huruf/spasi. Boleh berbeda dari nama
   profil (nama panggilan), tetapi selisihnya ditampilkan ke admin sebagai
   "perlu dicocokkan", bukan diblokir.
4. **Foto**: `foto_ktp` wajib, `foto_selfie` wajib, `image|mimes:jpg,jpeg,png|max:5120`.
   Swafoto harus memegang KTP — ini aturan copy + pemeriksaan admin, bukan
   deteksi otomatis (e-KYC ditunda).
5. **Konsen**: `setuju_data` wajib `accepted`; `consent_at` diisi server,
   `consent_version` dari config. Teks konsen menyebut: data dipakai untuk
   verifikasi, dibagikan ke PT BPR Tjahaja Baru **hanya** bila user mengajukan
   Kredit Dana Tunai, dan bisa diminta hapus.
6. **Status**: `belum → pending → verified | rejected`; `rejected` boleh
   diajukan ulang (baris baru). `verified` tidak bisa diajukan ulang kecuali
   admin mencabut (tidak dibuat di rilis ini).
7. **Gerbang** (hanya tiga yang sudah ada fiturnya):
   - `POST /mokas-ads` → 403 `"Verifikasi identitas dulu untuk memasang iklan motor bekas."`
   - `POST /bpr/applications` → 403 `"Verifikasi identitas dulu untuk mengajukan Kredit Dana Tunai."`
   - Penunjukan/link pengurus klub oleh admin → ditandai "belum verifikasi" sampai akunnya `verified`.
   Referral STU belum digerbang karena fiturnya belum ada; dicatat sebagai §11 butir terbuka.
8. **Yang TIDAK digerbang** (sesuai Review): melihat katalog & detail motor
   bekas, harga pasti, favorit, Hubungi Dealer, belanja aksesoris/apparel,
   booking servis, kuliner, komunitas (melihat).
9. **Point 200** sekali saat status menjadi `verified`
   (`rule_key = identity_verified`, `idempotency_key = identity:{userId}`,
   `count_toward_cap = false`) — mengikuti Pitch "lengkapi profil + verifikasi".
10. **Retensi**: saat `rejected`, foto dihapus otomatis setelah
    `retention_days_rejected` hari (perintah artisan harian) dan
    `dokumen_dihapus_at` diisi; NIK tetap disimpan terenkripsi untuk audit.

## 7. PWA — rencana file

| File | Aksi |
|---|---|
| `pwa/src/views/AccountView.vue` | Ganti `openSoon('Verifikasi identitas')` → route `/account/verifikasi`; tambah **kartu status** di atas menu: oranye "Verifikasi identitas belum selesai" + tombol **Verifikasi sekarang** (naskah Draft apa adanya), hijau "Identitas terverifikasi" saat `verified`, amber "Menunggu verifikasi admin" saat `pending`, merah + alasan saat `rejected` + tombol **Unggah ulang** |
| `pwa/src/views/IdentityVerificationView.vue` (baru) | Halaman `/account/verifikasi`: (1) data — NIK 16 digit, nama sesuai KTP, catatan 18+; (2) unggah — slot **Foto KTP** dan **Swafoto memegang KTP** (input file `accept="image/*"`, preview, hapus), panduan singkat ("KTP terlihat jelas, tidak terpotong, swafoto memegang KTP"); (3) pernyataan & konsen; tombol `Kirim Verifikasi` |
| `pwa/src/views/IdentityStatusView.vue` atau bagian dari halaman yang sama | Status `pending` (menunggu maks 1×24 jam), `verified`, `rejected` + catatan admin + tombol unggah ulang |
| `pwa/src/router.js` | `{ path: '/account/verifikasi', meta: { role: 'consumer' } }` |
| `pwa/src/identity.css` (baru) | Kelas `.identity-*` (kartu status, slot unggah, panduan) — tidak menyunting `theta-theme.css` |

Copy yang dipakai apa adanya dari Draft untuk kartu status; teks form baru
mengikuti gaya bahasa yang sudah ada di aplikasi.

## 8. Kontrak API

| Method | Path | Auth | Fungsi |
|---|---|---|---|
| GET | `/api/v1/identity` | `user_public` | Status verifikasi + ringkasan pengajuan terakhir (`status`, `status_label`, `catatan_admin`, `submitted_at`, `reviewed_at`, `nik_masked`, `consent_version`). Tidak pernah mengirim path foto |
| POST | `/api/v1/identity` | `user_public` | Multipart `nik`, `nama_ktp`, `foto_ktp`, `foto_selfie`, `setuju_data=1` → baris `pending` + notifikasi "Verifikasi diterima" |
| DELETE | `/api/v1/identity/documents` | `user_public` | Hapus foto yang tersimpan (hak subjek data); status dipertahankan |
| GET | `/admin/identity-document/{verification}/{jenis}` | admin (permission `can_manage_menu_mobile`) | Stream foto dari disk privat; menulis baris `identity_document_access_logs` |

Bentuk `GET /identity`:

```json
{
  "status": "rejected",
  "status_label": "Ditolak",
  "can_submit": true,
  "catatan_admin": "Foto KTP terpotong, unggah ulang seluruh KTP.",
  "nik_masked": "1371********0001",
  "submitted_at": "2026-12-14T10:00:00+07:00",
  "reviewed_at": "2026-12-14T15:00:00+07:00"
}
```

Gerbang mengembalikan 403 dengan `message` di atas, sehingga PWA dapat
menampilkan pesan server apa adanya lalu menawarkan tombol "Verifikasi sekarang".

## 9. Performa, keamanan, privasi

Mengikuti mitigasi yang diminta Review — ini bagian yang menentukan boleh
tidaknya fitur dirilis:

1. **Tidak ada dokumen di `public/`.** Disk `identity` privat; tidak ada URL
   langsung. KTP/KK motor yang sudah terlanjur di `public/uploads` dipindah di T1.
2. **NIK terenkripsi** (cast `encrypted`) + `nik_hash` untuk pencarian; PWA hanya
   menerima NIK bertopeng.
3. **Akses foto hanya admin ber-permission**, setiap pembukaan tercatat di
   `identity_document_access_logs` (siapa, jenis, IP, kapan).
4. **Retensi & penghapusan**: dokumen ditolak dihapus otomatis (30 hari);
   user bisa meminta hapus dokumennya sendiri.
5. **Minimalisasi data**: tidak minta KK/BPKB di alur ini; KK/BPKB tetap di
   pengajuan pembiayaan BPR sesuai Review.
6. **Konsen eksplisit** + versi teks; persetujuan berbagi ke BPR dipisah dan
   hanya diminta saat user mengajukan Kredit Dana Tunai.
7. **Backup**: folder `storage/app/identity` tidak masuk repo; backup DB+storage
   harus memperlakukan folder ini sebagai data sensitif.
8. **Gerbang rilis**: sebelum produksi — uji akses (user biasa tidak bisa membuka
   foto), uji NIK ganda, uji rate limit, dan **uji penetrasi** sesuai Review.
   Fitur tidak dirilis sebelum poin ini lulus.

## 10. Kriteria penerimaan

**T1**
- [ ] Migrasi + rollback bersih; `identity` disk privat dan tidak bisa diakses via URL.
- [ ] Status cache `identity_status` terisi `belum` untuk semua profil lama.
- [ ] KTP/KK motor dipindah ke disk privat; path lama tidak lagi bisa diakses publik.

**T2**
- [ ] `POST /identity` menolak NIK < 16 digit, NIK duplikat terverifikasi, dan tanpa konsen (422, pesan Indonesia).
- [ ] `GET /identity` tidak pernah memuat path/URL foto.
- [ ] `POST /mokas-ads` & `POST /bpr/applications` menolak akun belum `verified` dengan 403 dan pesan yang menyebut cara verifikasi.
- [ ] Akun `verified` tetap bisa memasang iklan & mengajukan BPR.

**T3**
- [ ] Kartu status di Akun muncul sesuai status dan tombolnya membuka halaman verifikasi.
- [ ] Form menolak NIK salah & foto > 5 MB sebelum kirim; setelah kirim status jadi Menunggu.
- [ ] Status Ditolak menampilkan catatan admin dan tombol unggah ulang.

**T4**
- [ ] Admin melihat antrean `pending`, membuka foto lewat rute ber-permission (tercatat di log akses), menyetujui/menolak + catatan.
- [ ] Menyetujui mengisi `identity_status=verified`, `identity_verified_at`, dan memberi 200 Point sekali.
- [ ] Menolak mengisi catatan + status `rejected`; foto terhapus setelah masa retensi (perintah harian).

**T5**
- [ ] `INTEGRASI-PWA-BACKEND.md` memuat endpoint & gerbang baru.
- [ ] Uji end-to-end dengan akun uji lalu data & foto uji dihapus.
- [ ] Build + ZIP diperbarui; catatan uji keamanan dilampirkan sebelum rilis.

## 11. Keputusan

### 11.1 Sudah disetujui & dijalankan (T1)

Arah rencana disetujui. Konsekuensi teknis T1 yang sudah mendarat: tabel
`user_identity_verifications` + `identity_document_access_logs`, kolom
`identity_status`/`identity_verified_at`/`identity_consent_at` di profil, disk
privat `identity`, serta pemindahan foto KTP/KK motor keluar dari `public/uploads`.

### 11.1b Rekomendasi yang saya jalankan kecuali Anda bilang lain

| # | Keputusan | Alasan |
|---|---|---|
| A | Verifikasi = **KTP + swafoto memegang KTP**, diperiksa **manual admin** | Draft + Review ("e-KYC ditunda; verifikasi manual oleh admin") |
| B | Gerbang aktif sekarang: **pasang iklan motor bekas, Kredit Dana Tunai, pengurus klub**. Referral STU menyusul saat fiturnya ada | Review menyebut empat gerbang, tetapi referral belum dibangun |
| C | **Tidak** menggating katalog, harga, favorit, Hubungi Dealer, belanja, booking | Review: jangan jadikan verifikasi syarat melihat stok (UU PDP) |
| D | Foto di disk **privat**, NIK **terenkripsi**, akses admin **ber-log**, retensi **30 hari** untuk pengajuan ditolak | Mitigasi risiko yang diminta Review |
| E | **Satu NIK satu akun** (NIK `verified` tidak bisa dipakai akun lain) | Menutup multi-akun penguras Point; disebut Review |
| F | **200 Point sekali** saat verifikasi disetujui | Pitch/Review: "lengkapi profil & verifikasi" masuk kategori Point besar |
| G | KTP/KK motor lama **dipindah** ke disk privat di T1 | Sekarang bisa diakses publik; satu jenis data, satu perlakuan |

### 11.2 Masih terbuka

| # | Pertanyaan | Dampak |
|---|---|---|
| H | Perlu dokumen **KK** juga di verifikasi identitas? Usulan: tidak (hanya saat pembiayaan) | Menambah kolom & slot unggah |
| I | Batas waktu janji "1×24 jam" — perlu SLA admin atau cukup copy? | Mempengaruhi teks & notifikasi |
| J | Apakah pengurus klub yang sudah ada wajib verifikasi sebelum bisa mengelola klub? | Perlu gerbang tambahan di modul Komunitas |
| K | Verifikasi dicabut (mis. NIK terbukti milik orang lain) — perlu status `revoked`? | Menambah nilai status + alur |

## 12. Urutan eksekusi

1. T1 → migrasi + disk privat + pindah KTP/KK motor; cek dengan `curl`/tinker.
2. T2 → API pengajuan + gerbang; uji akun belum/sudah verified.
3. T3 → build, cek `#/account/verifikasi` dan kartu status di Akun.
4. T4 → uji admin: setujui (Point masuk), tolak (+ retensi), log akses.
5. T5 → dokumentasi, bersihkan data uji, build + ZIP, catatan uji keamanan.

## 13. Status implementasi

| Fase | Status |
|---|---|
| T1 — skema + penyimpanan privat | **Selesai** (3 migrasi, disk `identity`, `identity:secure-motor-documents`, rute `admin/motor-document`) |
| T2 — API pengajuan + gerbang | **Selesai** (30 Des 2026) — `IdentityVerificationController` (GET/POST/DELETE `/identity`), `IdentityVerificationService`, `StoreIdentityVerificationRequest`; gerbang 403 di `MokasAdController@store`, `BprCreditApplicationController@store`, `ClubController@store`, dan penunjukan pengurus (`ClubMembershipService::syncProposedOfficers` hanya menunjuk akun `verified`, admin melihat badge status di `ClubCrudController`) |
| T3 — layar Akun & form verifikasi | **Selesai** — `AccountView.vue` kartu status + menu, `IdentityVerificationView.vue` (`/account/verifikasi`), `identity.css`; kompres foto via `lib/image.js` |
| T4 — moderasi admin + Point + retensi | **Selesai** — `admin/identity-verification` + `admin/identity-document/{id}/{ktp\|selfie}` (log akses), `IdentityVerificationCrudController`, `IdentityVerificationRequest`, partial `admin/identity_verification_detail.blade.php`, Point 200 (`identity_verified`, idempotency `identity:{user_id}`), command `identity:cleanup-rejected` (jadwal harian 01:00) |
| T5 — dokumentasi & deploy | **Selesai** — `INTEGRASI-PWA-BACKEND.md` §2.22, build PWA + ZIP; uji end-to-end lokal (lihat §16) |

## 14. Catatan penting T1 (insiden di database lokal)

Saat memverifikasi T1 di database lokal, skrip pembersihan sementara saya
menghapus **4 berkas foto KTP/KK milik motor #1 dan #7** (user 18: NMAX NEO &
SOUL GT) setelah berkas itu dipindahkan ke disk privat. Penyebabnya: pembersihan
memakai filter "berkas yang baru diubah", bukan daftar path dari hasil uji —
kesalahan saya, bukan efek perintah `identity:secure-motor-documents`.

Dampak: baris motor tetap utuh, hanya gambarnya hilang; halaman admin sekarang
menampilkan "Dokumen tidak tersedia." untuk kedua motor itu. Tidak ada
salinan lain di repo maupun folder publik (aslinya sudah dipindah lalu dihapus).

Cara memulihkan: unggah ulang dokumen lewat alur pendaftaran motor (nomor rangka
unik akan menolak baris baru, jadi perlu field unggah di CRUD admin — bisa
ditambahkan sebagai bagian T2) atau kirimkan kembali berkasnya untuk ditempatkan
manual. Di produksi perintah ini **belum pernah dijalankan**, jadi data live
belum tersentuh.

## 15. Status keputusan (diperbarui)

**Disetujui bos 30 Des 2026: T2–T5 dilanjutkan dan gerbang diterapkan** — pasang iklan motor bekas, Kredit Dana Tunai, pendaftaran klub, dan penunjukan pengurus klub (hanya akun `verified` yang ditunjuk pengurus; admin melihat penanda "Belum verifikasi" di tabel calon pengurus). Referral STU/akun baru belum digerbang karena fiturnya belum dibuat (usul T6b).

<details><summary>Catatan penahanan sebelumnya</summary>

Verifikasi **ditahan** atas permintaan pemilik produk: iklan motor bekas dan
pembuatan klub akan ditunjukkan lebih dulu ke bos. Bila bos menyetujui, kedua
menu itu dikaitkan dengan verifikasi akun dan T2 dilanjutkan.

Sampai keputusan itu keluar:

- **Tidak ada gerbang aktif.** `POST /mokas-ads`, `POST /bpr/applications`, dan
  `POST /community/clubs` tetap terbuka untuk semua akun login seperti sekarang.
- **Tidak ada perubahan yang terlihat pengguna.** Menu "Verifikasi identitas"
  di Akun tetap "segera hadir"; tidak ada form, badge, atau notifikasi baru.
- T1 (skema, disk privat, penyimpanan KTP/KK motor, log akses admin) tetap
  berlaku karena tidak mengubah alur mana pun dan menutup akses publik ke foto
  KTP/KK motor. Bila ingin dibatalkan seluruhnya, cukup rollback 3 migrasi +
  kembalikan model `NomorRangka`/CRUD ke versi sebelumnya.

Bila nanti ditolak: modul bisa dibuang tanpa menyentuh fitur lain (semua tabel
dan service baru berdiri sendiri). Bila disetujui: lanjut T2 sesuai §8–§10.

</details>

## 16. Uji lokal T2–T5 (30 Des 2026)

- Service (transaksi rollback): NIK 15 digit / tanggal salah / digit berulang ditolak; submit valid → `pending`, NIK terenkripsi di DB, foto tersimpan di disk `identity`, payload tanpa path foto, notifikasi "Pengajuan verifikasi diterima"; submit kedua saat pending ditolak; approve → `verified`, `identity_verified_at` terisi, 200 Point (`identity_verified`) sekali (approve ulang tidak menambah ledger/notifikasi); NIK sama akun lain ditolak; reject → `rejected` + catatan, foto belum dihapus, `identity:cleanup-rejected` menghapus setelah >30 hari; `DELETE /identity/documents` menghapus foto dan status verified tetap; rollback bersih & berkas uji dihapus.
- HTTP (`artisan serve` + `WA_API_URL` diarahkan ke port mati, tanpa WA asli): akun belum verified → 403 untuk `POST /mokas-ads`, `POST /bpr/applications`, `POST /community/clubs`; akun verified → BPR 200, klub 201, iklan mokas 200; `POST /identity` multipart → 200 `pending`, submit ulang → 422; `GET /identity` tidak memuat path foto; `GET /admin/identity-document/{id}/ktp` oleh akun konsumen → 302 ke login dan jumlah log akses tidak bertambah; fixture dibersihkan (user/verifikasi/iklan/BPR/klub = 0).

### 14.1 Pemulihan sementara motor #1 dan #7 (placeholder)

Atas permintaan pemilik produk, slot KTP/KK motor #1 (NMAX NEO) dan #7
(SOUL GT) diisi **gambar placeholder** (`placeholder-nmax-neo-*.jpg`,
`placeholder-soul-gt-*.jpg`) supaya layar admin tidak menampilkan
"Dokumen tidak tersedia." saat demo. Gambar itu **bukan** KTP/KK sebenarnya —
hanya penambal tampilan di database lokal, tidak boleh ikut ke produksi dan
tidak memengaruhi verifikasi apa pun. Ganti dengan dokumen asli bila tersedia.

