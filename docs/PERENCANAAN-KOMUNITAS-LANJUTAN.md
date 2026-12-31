# Perencanaan Lanjutan Fitur Komunitas (PWA THETA) — sisa Fase B & Fase C

> Dokumen lanjutan dari `docs/PERENCANAAN-KOMUNITAS.md` (Fase A klub dan Fase B acara **sudah selesai** sampai T8.2).
> Isi: tahap yang belum dibangun — **T8.1** (Backpack audit acara & peserta), **T9** (ulasan klub), **T10** (perubahan admin), **T11** (opsional: event resmi di tab Event, KTP opsional, check-in QR, laporan dana, poin, laporkan ulasan).
> Ditulis 24 Des 2026. **Status 31 Des 2026:** T8.1 sudah selesai sebelumnya; **T9 (ulasan klub), T10 (perubahan pengurus), dan QR check-in acara klub selesai diimplementasikan** (lihat §12). T11 lain (event resmi di tab Event, KTP opsional, laporan dana, poin, laporkan ulasan) tetap belum. **Perubahan keputusan:** ulasan klub sekarang mensyaratkan **check-in QR** acara klub (Draft: "ulasan hanya dari anggota yang tercatat hadir lewat check-in QR").

---

## 1. Apa yang diminta prototipe (sisa yang belum dibangun)

### 1.1 Sheet tulis ulasan klub (Draft §1.8)

Teks prototipe yang menjadi acuan copy (verbatim):

- Judul seksi: **Tulis ulasan klub**
- Pilih **acara yang diulas** (chip): nama acara + tanggal, mis. `SIS 13 DES · 19/20 peserta`
- Bintang (1–5), urut:
  - `Penilaian keseluruhan` (wajib, satu-satunya yang mengaktifkan tombol)
  - `Koordinasi penyelenggara`
  - `Keselamatan rute`
  - `Transparansi biaya`
  - `Ketepatan waktu`
- Teks bebas: placeholder `Ceritakan pengalamanmu: koordinasi, keselamatan, transparansi biaya…` (maks 1.000 karakter)
- Catatan: `Ulasan tampil dengan nama depanmu.`
- Tombol: `Kirim ulasan` — aktif bila `Penilaian keseluruhan` > 0.
- Di tab Rating detail klub: daftar ulasan + tautan `Balas sebagai pengurus` + catatan `Ulasan tidak bisa dihapus oleh pengurus. Ulasan yang melanggar ketentuan bisa dilaporkan ke Tjahaja Baru.`

### 1.2 Panel admin klub & sheet ajukan perubahan admin (Draft §1.4 & §1.7)

- Panel **Admin klub (ditunjuk Tjahaja Baru, maks. 3)**: daftar peran→nama (Ketua / Sekretaris / Bendahara) + tombol `Ajukan perubahan admin ke Tjahaja Baru`.
- Panel riwayat pengajuan perubahan admin (krem): baris pengajuan + status (`Menunggu` / `Disetujui` / `Ditolak`) + catatan Tjahaja Baru.
- Sheet `Ajukan perubahan admin ke Tjahaja Baru`:
  - `Jenis perubahan`: **Tambah** / **Ganti** / **Cabut**
  - `Jabatan`: **Ketua** / **Sekretaris** / **Bendahara**
  - `Saat ini: {nama}`
  - Bila perlu admin baru: `Nama admin baru` + `Nomor HP akun Theta`
  - `Alasan perubahan, misal hasil rapat anggota tanggal …` (wajib)
  - `+ Unggah berita acara rapat (opsional)` (PDF/JPG/PNG, maks 2 MB)
  - Checkbox persetujuan pengurus
  - Tombol `Kirim ke Tjahaja Baru`; bila admin sudah 3 orang tombol Tambah menolak dengan teks `Admin sudah 3 orang, pilih Ganti`.

### 1.3 Backpack audit acara & peserta (kebutuhan operasional, bukan Draft)

Super admin Tjahaja Baru butuh layar untuk: melihat semua acara klub (touring/event) lintas klub, membatalkan acara dengan alasan, melihat antrean peserta, dan membuka bukti transfer tanpa harus meminjam akun pengurus.

### 1.4 Opsional T11 (sudah tercatat sebagai keputusan di §11 dokumen utama)

- Event resmi Tjahaja Baru masuk tab **Event** lewat `include_theta` (default mati) + layar detail event resmi + UI check-in QR.
- Unggah KTP opsional pada pendaftaran klub (teks pernyataan 1 kembali ke kalimat Draft).
- Check-in QR untuk acara klub (dulu ditolak — lihat §11.1 keputusan 4).
- Laporan dana acara berbayar (`laporkan penggunaan setelah acara`).
- Poin kehadiran (Draft hanya menyebut +100 Point untuk check-in **event resmi**).
- Tombol `Laporkan ulasan`.

---

## 2. Kondisi codebase sekarang (bukti)

| Komponen | Status | Bukti |
|---|---|---|
| Tabel `club_reviews` | **Ada** (unik per klub+acara+anggota, index `club_id,status`, `terms_version`) | `database/migrations/2026_12_13_100500_create_club_reviews_table.php:20-51` |
| Tabel `club_admin_change_requests` | **Ada** (`berita_acara_path`, `status`, `reviewed_by/at`, `decision_note`) | `database/migrations/2026_12_13_100600_create_club_admin_change_requests_table.php:20-48` |
| Model `ClubReview`, `ClubAdminChangeRequest` | **Ada** (`CrudTrait` sudah dipasang, `STATUS` + fillable + `terms_version`) | `app/Models/ClubReview.php:17-47`; `app/Models/ClubAdminChangeRequest.php` |
| `Club::refreshRatings()` | **Ada** (rata-rata dari `status=approved`) | `app/Models/Club.php:266` |
| API baca ulasan | **Ada**: `GET /community/clubs/{id}` + `GET /community/clubs/{id}/reviews`, `formatReview()` sudah mengembalikan `is_mine` | `routes/api.php:116-118`; `app/Http/Controllers/Api/v1/Community/ClubController.php:98-131, 344-360` |
| API tulis ulasan (`POST`/`PUT`) | **Belum ada** | `routes/api.php:183-225` tidak memuat route review |
| Service ulasan (`ClubReviewService`) | **Belum ada** | `app/Services/Community/` hanya `CommunityService, ClubRegistrationService, ClubMembershipService, ClubVerificationService, ClubActivityService, ClubManageService` |
| API/route perubahan admin | **Belum ada** | `grep -rn "admin-request" app/ routes/` kosong |
| Backpack | **Hanya** `community-club` (verifikasi klub) | `routes/backpack/custom.php:70`; sidebar `resources/views/vendor/backpack/base/inc/sidebar_content.blade.php:106-108` |
| Detail klub PWA | Daftar ulasan sudah dirender; tombol `Tulis ulasan` masih komentar | `pwa/src/views/ClubDetailView.vue:112-147`; `:173` (`<!-- Tombol "Tulis ulasan" menyusul di T9. -->`) |
| Kelola klub PWA | Tab `Rating` sudah ada, isinya empty state | `pwa/src/views/MyClubView.vue:37` (label tab), `:436` (empty state) |
| Panel admin klub & pengaturan | Panel admin hanya baca dari `club.officers`; belum ada tombol ajukan perubahan | `pwa/src/views/MyClubView.vue` (panel admin & pengaturan), `ClubController::formatOfficers` :321 |
| `cancel_reason` acara | **Belum ada kolom**; alasan batal hanya masuk teks notifikasi | `database/migrations/2026_12_13_100300_create_club_activities_table.php` (tidak ada kolom), `app/Services/Community/ClubActivityService.php:119-137` |
| `include_theta` | **Belum ada** di kode mana pun | `grep -rn "include_theta" app/ routes/ pwa/src` kosong |
| Event resmi + check-in QR | **Ada** di backend; PWA belum punya layar event resmi | `routes/api.php:85-86`, `app/Http/Controllers/Api/v1/EventController.php:89`, `app/Http/Controllers/Api/v1/QrScanController.php:233-236`; `pwa/src/router.js` tidak memuat route `event` |
| Akun uji / data contoh | `CommunityDemoSeeder` (4 klub + 1 touring + 1 event untuk Theta Riders) | `database/seeders/CommunityDemoSeeder.php` |

Implikasi: skema sudah lengkap untuk T9 dan T10 (tidak perlu migrasi baru), sisa satu migrasi tambahan kecil untuk T8.1 (`cancel_reason`).

---

## 3. Ruang lingkup & tahapan

Prinsip yang tetap berlaku (dari dokumen utama): tanpa gateway pembayaran, tanpa poin di rilis ini (§11.1 keputusan 9), gate ulasan = peserta acara yang sudah selesai (keputusan 4), moderasi ulasan post-moderation (keputusan 5).

| Tahap | Isi | Hasil yang bisa diuji | Estimasi |
|---|---|---|---|
| **T8.1** | Backpack audit acara & peserta + kolom `cancel_reason/cancelled_at/cancelled_by` | Super admin melihat semua acara, membatalkan dengan alasan, melihat peserta, membuka bukti transfer | 1 hari |
| **T9.1** | API ulasan: `ClubReviewService` (`create/update/moderate/refreshRatings`), `review-options`, `POST`, `PUT`, notifikasi | Anggota peserta acara selesai kirim ulasan → 201; belum ikut → 422; dobel → 409; ubah > 7 hari → 422 | 1,5 hari |
| **T9.2** | PWA: `ReviewSheet.vue` + `Tulis ulasan` di detail klub + tab Rating Kelola | Sheet 5 baris bintang, chip acara, teks bebas, tombol aktif setelah bintang keseluruhan; rata-rata & jumlah ulasan ter-update tanpa reload | 2 hari |
| **T9.3** | Backpack moderasi ulasan: `ClubReviewCrudController` (daftar + filter klub/status, Sembunyikan/Tampilkan) + notifikasi penulis | Ulasan disembunyikan hilang dari publik & rata-rata; penulis dapat notifikasi; tampil status di detail | 0,5 hari |
| **T10.1** | API + service perubahan admin: `POST/GET manage/.../admin-requests` (multipart berita acara) | Pengurus mengajukan Tambah/Ganti/Cabut; admin 3 orang → 422 `Admin sudah 3 orang, pilih Ganti`; riwayat tampil | 1 hari |
| **T10.2** | PWA: `AdminChangeSheet.vue` + panel riwayat krem + panel admin aktif di Kelola | Sheet terkirim, riwayat berubah jadi `Menunggu`, tombol Tambah terkunci di 3 admin | 1,5 hari |
| **T10.3** | Backpack persetujuan: `ClubAdminChangeRequestCrudController` (Approve/Reject → terap ke `club_members` dalam transaksi + notifikasi) | Setujui Ganti Sekretaris → `club_members` berubah, pengaju & admin baru dapat notifikasi; tolak → alasan tampil di riwayat | 1 hari |
| **T11** | Opsional, dipisah per butir (lihat §11.3) | — | di luar estimasi |

Urutan disarankan: **T8.1 → T9.1 → T9.2 → T9.3 → T10.1 → T10.2 → T10.3 → (T11 sesuai kebutuhan)**. T8.1 dulu karena paling kecil dan menutup risiko operasional (membatalkan acara tanpa meminjam akun pengurus); T9 sebelum T10 karena kolom rating di kartu klub sudah menunggu data ulasan.

---

## 4. Skema database

### 4.1 `club_reviews` — sudah ada, **tidak ada migrasi baru (T9)**

Kolom yang dipakai: `club_id, club_activity_id, user_public_id, rating_overall, rating_org, rating_safety, rating_cost, rating_punctuality, body, status, moderated_by, moderated_at, terms_version`. Unik `(club_id, club_activity_id, user_public_id)`.

Yang perlu ditambahkan **hanya** bila T9.3 butuh alasan moderasi (rekomendasi: ya, supaya penulis melihat alasan): migrasi `2026_12_24_100100_add_moderation_note_to_club_reviews_table.php` → `moderation_note` string(255) nullable. Bila tidak ingin migrasi, alasan cukup masuk notifikasi.

### 4.2 `club_admin_change_requests` — sudah ada, **tidak ada migrasi baru (T10)**

Kolom `berita_acara_path` disimpan di disk privat `identity`-style (`storage/app/community-admin-docs/{club_id}/…`), bukan `public/uploads`.

### 4.3 Migrasi T8.1 — `club_activities`

| Kolom | Tipe | Catatan |
|---|---|---|
| `cancel_reason` | string(255) nullable | alasan pembatalan oleh pengurus atau admin Backpack |
| `cancelled_at` | timestamp nullable | |
| `cancelled_by` | FK `user_publics` nullable | null bila dibatalkan admin Backpack (atau simpan `users.id` di `cancelled_by_admin`) |

Nama file: `2026_12_24_100000_add_cancel_fields_to_club_activities_table.php`. `ClubActivityService::cancel()` diubah untuk mengisi tiga kolom itu (alasan tetap dikirim ke notifikasi peserta seperti sekarang).

### 4.4 T11 (belum dibuat, hanya disiapkan kontraknya)

| Perubahan | Tahap | Alasan |
|---|---|---|
| `club_activities.checkin_enabled, checkin_token, checkin_open_at, checkin_close_at` (meniru `events`) | T11 check-in QR | Hanya bila check-in acara klub disetujui |
| `club_activities.fund_report_note`, `fund_report_path` | T11 laporan dana | Bukti penggunaan dana di disk privat |
| Tabel `club_review_reports` (`review_id, reporter_id, reason, status, reviewed_by/at`) | T11 laporkan ulasan | Supaya laporan tidak menimpa ulasan |

---

## 5. Aturan bisnis & validasi server

### 5.1 Ulasan klub (mempertegas §5.5 dokumen utama)

1. Wajib login & **anggota `active`** klub → 403 `Ulasan hanya untuk anggota klub.`
2. Wajib punya baris `club_activity_participants` berstatus `active` pada acara klub itu yang `end_date < hari ini` **dan sudah check-in QR** (`checked_in_at` terisi) → 422 `Kamu belum mengikuti acara klub ini.` / `Kamu belum check-in di acara ini.`. Check-in QR hanya dibuka pada tanggal acara (WIB), hanya peserta aktif, satu kali per peserta.
3. `rating_overall` wajib 1–5; 4 aspek opsional 1–5 bila dikirim; `body` maks 1.000 karakter.
4. Unik per (klub, acara, anggota) → 409 `Kamu sudah mengulas acara ini.`; boleh diubah lewat `PUT` selama **7 hari** sejak `created_at` → 422 `Ulasan hanya bisa diubah dalam 7 hari.`
5. `status` default `approved` (langsung tampil). Admin hanya bisa menyembunyikan/menampilkan lagi (tidak menghapus baris) + `moderation_note`; penulis dapat notifikasi `Komunitas` dan melihat statusnya di detail klub.
6. Setiap create/update/moderate memanggil `Club::refreshRatings()` (rata-rata 5 kolom + `reviews_count` dari baris `approved`).
7. Tidak ada poin untuk ulasan (keputusan 9).

### 5.2 Perubahan admin

1. Pengaju wajib pengurus aktif (`ketua|sekretaris|bendahara` dengan `status=active`) → 403 `Hanya pengurus klub yang bisa mengajukan.`
2. `action` ∈ `add|replace|remove`; `role` ∈ `ketua|sekretaris|bendahara`; `reason` wajib (maks 1.000); checklist persetujuan pengurus wajib.
3. `new_phone` dinormalisasi (`08…` → `62…`) dan **harus sudah punya akun Theta** → 422 `Nomor HP belum punya akun Theta.` (berbeda dari pendaftaran klub yang tidak memblokir).
4. `add` ditolak 422 `Admin sudah 3 orang, pilih Ganti` bila baris pengurus aktif klub sudah 3; `replace`/`remove` wajib `role` yang sedang terisi, `current_user_id` diisi server dari baris aktif (bukan dari klien).
5. Satu klub hanya boleh punya **satu pengajuan `pending`** dalam satu waktu (409 `Masih ada pengajuan yang menunggu persetujuan Tjahaja Baru.`).
6. Persetujuan admin Backpack (`approve`) menerapkan perubahan dalam **satu transaksi** lewat service: `add` → upsert `club_members` role=role status=active joined_at=today; `replace` → admin lama diturunkan jadi `anggota` (`role='anggota'`, `status='active'`), admin baru jadi `role`; `remove` → admin dicabut diturunkan jadi `anggota`. `clubs.proposed_officers` tidak dipakai di Fase C (semua admin baru sudah punya akun).
7. Setujui/tolak selalu mengirim notifikasi `Komunitas`: ke pengaju + ke admin yang ditambah/diganti/dicabut (hanya saat approve). `decision_note` tampil di riwayat Kelola.
8. `ketua` tidak boleh dicabut selama masih ada anggota aktif (minimal 1 pengurus) → 422 `Klub harus punya minimal satu ketua.`

### 5.3 Backpack audit (T8.1)

1. Pembatalan acara dari Backpack memakai `ClubActivityService::cancel()` (satu pintu, notifikasi peserta terkirim) + mengisi `cancelled_by`/`cancelled_at`; bukan `traitUpdate()`.
2. Peserta `approve/reject` dari Backpack memakai `ClubActivityService::approveParticipant()/rejectParticipant()` (menjaga `participants_count`).
3. Bukti transfer dibuka lewat signed URL (`GET /community/proof/{participant}` sudah ada, 403 tanpa tanda tangan); admin Backpack yang login memakai route admin khusus `admin/community-proof/{participant}` yang memeriksa permission `can_manage_menu_mobile`.

### 5.4 Teks Draft yang disesuaikan

| Lokasi | Teks | Rilis ini | Alasan |
|---|---|---|---|
| Tab Rating detail klub | tombol `Balas sebagai pengurus` | tidak dirender | belum ada tabel balasan (keputusan D dokumen utama) |
| Sheet tulis ulasan — pilih acara | chip semua acara klub | hanya acara yang **sudah selesai & diikuti** pengguna | gate §5.1 butir 2: mengulas acara yang tidak diikuti pasti ditolak server |

### 5.5 T11 (belum berlaku)

Tidak ada aturan yang dijalankan sampai butirnya disetujui (§11.3).

---

## 6. Backend — rencana file

### 6.1 Migrasi

| File | Tahap |
|---|---|
| `database/migrations/2026_12_24_100000_add_cancel_fields_to_club_activities_table.php` | T8.1 |
| `database/migrations/2026_12_24_100100_add_moderation_note_to_club_reviews_table.php` | T9.3 (opsional) |

### 6.2 Service (`app/Services/Community/`)

| File | Tugas |
|---|---|
| `ClubReviewService.php` (baru) | `options(UserPublic $user, Club $club)` → acara selesai yang diikuti & belum diulas + ulasan milik pengguna; `create(UserPublic $user, Club $club, array $data)`; `update(UserPublic $user, ClubReview $review, array $data)` (batas 7 hari); `moderate(ClubReview $review, string $status, ?string $note, $admin)`; `refreshRatings(Club $club)` = `Club::refreshRatings()` |
| `ClubAdminChangeService.php` (baru) | `submit(UserPublic $user, Club $club, array $data, ?UploadedFile $doc)`; `history(Club $club)`; `approve(ClubAdminChangeRequest $req, $admin, ?string $note)`; `reject(...)`; `apply(...)` transaksi ke `club_members` |
| `ClubActivityService.php` (ubah) | `cancel()` mengisi `cancel_reason`, `cancelled_at`, `cancelled_by` |
| `ClubActivityService.php` (tambah) | `adminCancel(ClubActivity $a, string $reason, int $adminId)`, expose `approved_count`/`pending_count` untuk CRUD |

### 6.3 Controller API (`app/Http/Controllers/Api/v1/Community/`)

| File | Endpoint |
|---|---|
| `ClubReviewController.php` (baru) | `options()`, `store()`, `update()` |
| `ClubAdminChangeController.php` (baru) | `index()`, `store()` (di bawah `manage/clubs/{id}`) |

### 6.4 Request (`app/Http/Requests/Community/`)

| File | Aturan |
|---|---|
| `StoreClubReviewRequest.php` | `club_activity_id` exists, `rating_overall` required 1–5, 4 aspek nullable 1–5, `body` nullable max 1000, `agree` accepted |
| `UpdateClubReviewRequest.php` | sama tanpa `club_activity_id` |
| `StoreAdminChangeRequest.php` | `action` in add/replace/remove, `role` in ketua/sekretaris/bendahara, `new_name` required_if add|replace, `new_phone` required_if add|replace, `reason` required max 1000, `agree` accepted, `berita_acara` nullable file mimes:pdf,jpg,jpeg,png max 2048 |

### 6.5 Route (`routes/api.php`)

```php
// Publik (sudah ada): GET /community/clubs/{id}, GET /community/clubs/{id}/reviews
// Auth (T9)
Route::get('/community/clubs/{id}/review-options', [ClubReviewController::class, 'options']);
Route::post('/community/clubs/{id}/reviews', [ClubReviewController::class, 'store'])
    ->middleware(['feature:theta_komunitas', 'throttle:10,1,community-review']);
Route::put('/community/clubs/{id}/reviews/{review}', [ClubReviewController::class, 'update'])
    ->middleware(['feature:theta_komunitas', 'throttle:10,1,community-review']);

// Manage (T10, di dalam grup throttle:30,1,community-manage yang sudah ada)
Route::get('/community/manage/clubs/{id}/admin-requests', [ClubAdminChangeController::class, 'index']);
Route::post('/community/manage/clubs/{id}/admin-requests', [ClubAdminChangeController::class, 'store'])
    ->middleware(['feature:theta_komunitas', 'throttle:10,1,community-admin-request']);
```

Route bertanda tangan bukti transfer sudah ada: `GET /community/proof/{participant}`.

### 6.6 Admin Backpack (`app/Http/Controllers/Admin/`)

| File | Isi |
|---|---|
| `ClubActivityCrudController.php` (baru) | daftar acara (filter klub/kind/status/tanggal), `show`, tombol **Batalkan acara** (modal alasan) lewat service; tanpa create/edit |
| `ClubActivityParticipantCrudController.php` (baru) | daftar peserta (+ filter acara/status), `approve`/`reject`, link buka bukti transfer (permission-gated) |
| `ClubReviewCrudController.php` (baru) | daftar ulasan (filter klub/status), `Sembunyikan` / `Tampilkan` dengan catatan → service + notifikasi |
| `ClubAdminChangeRequestCrudController.php` (baru) | daftar pengajuan (filter klub/status), detail (termasuk link berita acara), `Setujui` / `Tolak` (+ `decision_note`) → service |

Sidebar (`resources/views/vendor/backpack/base/inc/sidebar_content.blade.php`, di dalam `@can('can_manage_menu_mobile')`):
- `Komunitas → Klub & Verifikasi` (sudah ada)
- `Komunitas → Acara & Peserta` (T8.1)
- `Komunitas → Ulasan` (T9.3)
- `Komunitas → Perubahan Admin` (T10.3)

`routes/backpack/custom.php`: tambah `Route::crud(...)` untuk keempatnya di grup yang sama dengan `community-club` (:70).

---

## 7. PWA — rencana file & route

| File | Tahap | Isi |
|---|---|---|
| `pwa/src/components/ReviewSheet.vue` (baru) | T9.2 | Bottom sheet: chip acara, 5 baris bintang, textarea, catatan nama depan, tombol `Kirim ulasan` (label progres `Pilih bintang dulu` → `Kirim ulasan`), panel sukses |
| `pwa/src/views/ClubDetailView.vue` (ubah) | T9.2 | Render CTA `Tulis ulasan` bila `can_review`; ulasan milik sendiri menampilkan `Ubah ulasan` (masih dalam 7 hari) + status `Disembunyikan` bila `hidden` |
| `pwa/src/views/MyClubView.vue` (ubah) | T9.2, T10.2 | Tab Rating berisi daftar ulasan nyata (bukan empty state); panel Admin klub menampilkan tombol `Ajukan perubahan admin ke Tjahaja Baru` + riwayat krem |
| `pwa/src/components/AdminChangeSheet.vue` (baru) | T10.2 | Sheet Tambah/Ganti/Cabut + Jabatan + nama/HP + alasan + unggah berita acara + checkbox |
| `pwa/src/lib/community.js` (ubah) | T9–T10 | Fungsi API `reviewOptions`, `submitReview`, `updateReview`, `adminRequests`, `submitAdminChange` |
| `pwa/src/community.css` (ubah) | T9–T10 | `kom-star-row`, `kom-review-sheet`, `kom-admin-history` — tidak menambah stylesheet baru |

Tidak ada route baru: `Tulis ulasan` & `Ajukan perubahan admin` memakai sheet (sesuai Draft), bukan halaman. Route Komunitas yang ada (`/consumer/komunitas`, `/consumer/komunitas/klub/:id`, `/consumer/komunitas/kelola`) dipakai apa adanya.

Aturan PWA yang sudah terbaku di modul ini:
- Setelah kirim ulasan / pengajuan admin, **jangan** biarkan sheet bisa dibuka lagi lewat tombol back: tutup sheet lalu `router.replace`/reload data dengan penanda (`?diulas=1` / `?diajukan=1`) untuk banner hijau singkat.
- Jangan render tombol yang endpoint-nya belum ada; `Balas sebagai pengurus` tetap tidak dirender.
- Setiap layar dengan `.theta-segmented` memerlukan jarak bawah sendiri di CSS view-nya.

---

## 8. Kontrak API (detail)

### 8.1 `GET /api/v1/community/clubs/{id}/review-options` (auth)
Respons `data`:
```json
{
  "activities": [
    { "id": 5, "label": "SIS 13 DES · 19/20 peserta", "date_label": "SAB 13 DES 2026" }
  ],
  "existing": {
    { "id": 12, "activity_id": 5, "rating_overall": 5, "rating_org": 4, "rating_safety": 5,
      "rating_cost": 4, "rating_punctuality": 5, "body": "…", "status": "approved",
      "editable": true, "created_label": "14 Des 2026" }
  }
}
```
`activities` hanya acara klub itu yang `end_date < hari ini`, pengguna berstatus peserta `active`, dan belum diulas. 403 bila bukan anggota aktif.

### 8.2 `POST /api/v1/community/clubs/{id}/reviews` (auth, JSON)
Body: `club_activity_id, rating_overall, rating_org?, rating_safety?, rating_cost?, rating_punctuality?, body?`.
201 `{id, status:'approved', message:'Ulasan terkirim.'}` — 403 bukan anggota; 422 belum ikut acara / bintang belum dipilih; 409 sudah pernah; 404 klub/acara tidak sesuai.

### 8.3 `PUT /api/v1/community/clubs/{id}/reviews/{reviewId}` (auth, JSON)
Body sama tanpa `club_activity_id`. 200 `{id, status, message:'Ulasan diperbarui.'}`; 403 bukan pemilik; 422 lewat 7 hari; 409/404 sewajarnya.

### 8.4 `GET /api/v1/community/manage/clubs/{id}/admin-requests` (auth, pengurus)
Respons `data`: `{ officer_total: 3, officers: [{role, role_label, name}], history: [{id, action, action_label, role, role_label, current_name, new_name, status, status_label, reason, decision_note, created_label, doc_url}] }` — `doc_url` signed 30 menit hanya untuk pengurus.

### 8.5 `POST /api/v1/community/manage/clubs/{id}/admin-requests` (auth, multipart)
Field: `action, role, new_name?, new_phone?, reason, agree=1, berita_acara? (file)`.
201 `{message:'Diajukan: Ganti Sekretaris Budi · menunggu persetujuan Tjahaja Baru'}` (format sama dengan §8.10 dokumen utama).

### 8.6 Backend-only (Backpack, bukan `/api/v1`)
Aksi setujui/tolak perubahan admin, sembunyikan ulasan, dan batalkan acara berjalan lewat controller Backpack → service. Tidak ada endpoint API publik baru untuk moderasi.

---

## 9. Performa, keamanan, privasi

- **Otorisasi**: semua endpoint `manage/*` memeriksa pengurus aktif klub yang sama (`ClubManageService` sudah punya pola); `ClubReviewController` memeriksa `user_public_id = auth` untuk `PUT`.
- **Berita acara rapat = data sensitif**: disk privat `storage/app/community-admin-docs/{club_id}`, nama file `uuid`, hanya bisa dibuka lewat signed URL 30 menit; path tidak pernah diserialisasi ke respons publik.
- **Bukti transfer** tetap memakai route bertanda tangan yang ada; admin Backpack memakai route khusus permission `can_manage_menu_mobile`.
- **Query**: daftar ulasan memakai paginasi existing (`CommunityService::reviews`); tab Rating Kelola memakai query `reviews()` ter-filter `status`; `refreshRatings()` satu agregat SQL (tidak loop baris).
- **Rate limit**: namespace `community-review` (10/menit) dan `community-admin-request` (10/menit) agar tidak menambah bucket `global-api` 240/menit.
- **Notifikasi**: kategori `Komunitas`, `source_type=ClubReview|ClubAdminChangeRequest`; sudah ada filter kategori di `NotificationsView.vue`.
- **Setelah deploy**: `php artisan route:clear` bila route baru tidak muncul (route di-cache).

---

## 10. Kriteria penerimaan

### T8.1 — Backpack audit acara & peserta
- [x] Daftar acara di `/admin/community-activity` bisa difilter klub, jenis, status, dan menampilkan jumlah peserta aktif/menunggu.
- [x] Tombol Batalkan meminta alasan, memanggil service (peserta dapat notifikasi), menyimpan `cancel_reason/cancelled_at/cancelled_by` (dan `cancelled_by_admin` untuk pembatalan admin).
- [x] Halaman peserta per acara menampilkan status + tombol setujui/tolak (via service, kuota ikut benar) + tautan buka bukti transfer yang 403 tanpa izin.
- [x] Menu sidebar `Komunitas → Acara & Peserta` muncul hanya untuk pemilik `can_manage_menu_mobile`.

### T9 — Ulasan klub
- [ ] Anggota aktif peserta acara selesai bisa membuka sheet `Tulis ulasan`, memilih acara, mengisi bintang & teks, dan tombol baru aktif setelah `Penilaian keseluruhan` > 0.
- [ ] Server menolak 403 (bukan anggota), 422 (belum ikut acara / tanpa bintang), 409 (sudah mengulas).
- [ ] Setelah kirim, detail klub menampilkan ulasan baru, rata-rata 4 aspek & `reviews_count` ter-update tanpa reload; tab Rating Kelola menampilkan ulasan yang sama.
- [ ] `PUT` hanya untuk pemilik dalam 7 hari; lewat 7 hari ditolak 422.
- [ ] Admin Backpack `Sembunyikan` → ulasan hilang dari daftar publik & rata-rata turun, penulis dapat notifikasi dan melihat status `Disembunyikan` + alasan di detail.
- [ ] `Balas sebagai pengurus` tidak dirender.

### T10 — Perubahan admin
- [ ] Panel Admin klub di Kelola menampilkan 3 jabatan + tombol `Ajukan perubahan admin ke Tjahaja Baru`; riwayat krem tampil dari API.
- [ ] Sheet menolak Tambah saat pengurus sudah 3 (`Admin sudah 3 orang, pilih Ganti`), memvalidasi HP pengganti harus punya akun Theta (422 `Nomor HP belum punya akun Theta.`).
- [ ] Satu pengajuan `pending` per klub (409 bila dobel).
- [ ] Backpack `Setujui` mengubah `club_members` sesuai aksi (add/replace/remove) dalam satu transaksi; `Tolak` menyimpan `decision_note`; notifikasi `Komunitas` terkirim ke pihak terkait.
- [ ] Berita acara tidak bisa diakses tanpa signed URL / permission admin.

### Lintas tahap
- [ ] `docs/INTEGRASI-PWA-BACKEND.md` diperbarui (tabel §2.x + pemetaan UI) sebelum pengujian Anda.
- [ ] `public/app` + `theta-pwa-build.zip` di-build ulang; `CACHE` di `sw.js` dinaikkan.
- [ ] Data uji (ulasan, pengajuan admin, file berita acara) dihapus setelah pengujian dan `reviews_count`/rata-rata dikembalikan.

---

## 11. Keputusan

### 11.1 Sudah disetujui (dari dokumen utama, tetap berlaku)

| # | Keputusan | Konsekuensi di tahap ini |
|---|---|---|
| 4 | Acara klub tanpa check-in QR; gate ulasan = peserta acara selesai | `ClubReviewService` memeriksa baris `club_activity_participants` aktif & `end_date < hari ini`; tidak ada syarat QR di T9 |
| 5 | Ulasan langsung tampil, admin bisa menyembunyikan | `status` default `approved`; aksi Backpack hanya `Sembunyikan`/`Tampilkan`; tidak ada hapus baris |
| 6 | KTP menyusul, unggahan opsional | Tidak ada gate KTP di T9–T10; KTP opsional di T11 |
| 7 | Event resmi dipisah, pintu masuk disiapkan (`include_theta`) | `include_theta` tidak dipakai di T9–T10; baru di T11 |
| 9 | Tidak ada poin komunitas di rilis ini | T9 tidak memanggil `PointService`; poin kehadiran di T11 |
| D | `Balas sebagai pengurus` tidak dirender | Catatan kaki tetap tampil |
| F | Event resmi di tab Event tampil sebagai **blok terpisah "Dari Tjahaja Baru"** (belum diputuskan vs satu daftar) | Rekomendasi tetap: blok terpisah saat T11 dimulai |

### 11.2 Rekomendasi yang saya jalankan kecuali Anda bilang lain

| # | Hal | Rekomendasi |
|---|---|---|
| **G** | Ulasan bisa diubah? | Ya, lewat `PUT` **7 hari** sejak dikirim (sesuai §5.5 dokumen utama); setelah itu terkunci |
| **H** | Alasan moderasi ulasan | Tambah kolom `moderation_note` (satu migrasi kecil) supaya penulis melihat alasannya, tidak hanya di notifikasi |
| **I** | Admin yang dicabut/diganti | Diturunkan menjadi **anggota biasa** (`role='anggota'`, `status='active'`), bukan dikeluarkan dari klub — supaya keanggotaan & ulasan lamanya tetap |
| **J** | Ketua dicabut | Ditolak 422 bila tidak ada pengurus pengganti yang tersisa (`Klub harus punya minimal satu ketua.`) |
| **K** | Batas pengajuan admin | Satu pengajuan `pending` per klub (409 bila ada yang belum diputus) |
| **L** | Backpack acara | Tidak menyediakan buat/edit acara di admin — hanya lihat, batalkan, kelola peserta |
| **M** | T8.1 dibangun sebelum T9 | Ya: T8.1 kecil, menutup risiko operasional, lalu T9 |

### 11.3 Yang masih terbuka

| # | Pertanyaan | Pilihan |
|---|---|---|
| **N** | T11 dimulai dari butir mana? | (a) Event resmi di tab Event + layar detail + check-in QR, (b) laporan dana acara, (c) KTP opsional, (d) poin kehadiran/check-in QR acara klub, (e) laporkan ulasan. Rekomendasi urutan: **c → b → a → e → d** (KTP opsional & laporan dana paling ringan; poin & QR paling berat) |

---

## 12. Urutan eksekusi yang diusulkan

1. **T8.1**: migrasi `cancel_reason/cancelled_at/cancelled_by` + update `ClubActivityService::cancel()`; `ClubActivityCrudController` + `ClubActivityParticipantCrudController`; sidebar; uji di `/admin` dengan akun admin (pakai hop login lokal sementara, hapus lagi setelahnya).
2. **T9.1**: `ClubReviewService` + `StoreClubReviewRequest`/`UpdateClubReviewRequest` + `ClubReviewController` + 3 route; uji `curl`: 201, 422 belum ikut, 403 bukan anggota, 409 dobel, 422 ubah > 7 hari.
3. **T9.2**: `ReviewSheet.vue` + `ClubDetailView` CTA + tab Rating Kelola; uji 360px (sheet 100% lebar, `hScroll` 0, bintang & tombol progres).
4. **T9.3**: `ClubReviewCrudController` (sembunyikan/tampilkan) + notifikasi + `moderation_note`; uji ulasan hilang dari publik & rata-rata turun.
5. **T10.1**: `ClubAdminChangeService` + request + controller + route; uji 422 admin 3 orang, 422 HP belum punya akun, 409 pending ganda.
6. **T10.2**: `AdminChangeSheet.vue` + panel riwayat & panel admin Kelola; uji 360px.
7. **T10.3**: `ClubAdminChangeRequestCrudController` (Setujui/Tolak → terapkan peran) + notifikasi; uji add/replace/remove.
8. Uji ujung-ke-ujung dengan 2 akun (pengurus + anggota), bersihkan data uji & file berita acara, perbarui `docs/INTEGRASI-PWA-BACKEND.md`, build PWA → `public/app` + `theta-pwa-build.zip`.
9. T11 dimulai hanya setelah Anda memilih butir di §11.3.

---

## 13. Status implementasi

| Tahap | Status | Catatan |
|---|---|---|
| T8.1 — Backpack audit acara & peserta | **Selesai** (28 Des 2026) | Migrasi `2026_12_24_100000_add_cancel_fields_to_club_activities_table` (`club_activities`: `cancel_reason/cancelled_at/cancelled_by/cancelled_by_admin`; `club_activity_participants`: `reviewed_by_admin`). `ClubActivityService`: `cancel()` mengisi jejak pengurus, `adminCancel()` alasan wajib + notifikasi peserta, `approveParticipantByAdmin()/rejectParticipantByAdmin()`. Backpack: `ClubActivityCrudController` (list+show+filter+form batal), `ClubActivityParticipantCrudController` (list+show+approve/reject+proof), route `admin/community-activity*` & `admin/community-proof/{participant}` di grup `can_manage_menu_mobile`, sidebar **Komunitas → Acara & Peserta**. Diuji via curl: filter & halaman 200, batal tanpa alasan ditolak, batal valid → status+jejak+2 notifikasi, approve/reject via service (`participants_count` benar), bukti 200 untuk admin / 302 tamu. Data uji & route login QA sudah dihapus. Tidak ada perubahan PWA di tahap ini. |
| T9.1 — API ulasan | **Belum** | |
| T9.2 — PWA sheet & tab Rating | **Belum** | |
| T9.3 — Backpack moderasi ulasan | **Belum** | |
| T10.1 — API perubahan admin | **Belum** | |
| T10.2 — PWA sheet & riwayat | **Belum** | |
| T10.3 — Backpack persetujuan admin | **Belum** | |
| T11 — Opsional | **Belum** | menunggu pilihan §11.3 |

---

## 12. Status implementasi (31 Des 2026)

- **T9 — Ulasan klub:** selesai. `ClubReviewService`, `ClubReviewController` (`review-options`, `POST/PUT reviews`, `manage reviews`), gate anggota aktif + peserta aktif acara selesai + check-in QR, edit 7 hari, moderasi Backpack **Ulasan Klub** (`hidden/approved` + `moderation_note` + notifikasi), tab Rating Kelola, sheet `ReviewSheet.vue` di detail klub. Kolom baru `club_reviews.moderation_note`.
- **QR check-in acara klub:** selesai. `club_activities.checkin_token` (`CLUB-` + UUID, backfill acara lama) + `club_activity_participants.checked_in_at`; QR tampil di `ActivityOwnerSheet.vue`; scan lewat `POST /qr/consumer-scan` (`type = club_checkin`); peserta pending/ditolak/non-peserta ditolak; hanya pada tanggal acara; satu kali; tanpa Point.
- **T10 — Perubahan pengurus:** selesai. `ClubAdminChangeService`, `ClubAdminChangeController` (`GET/POST manage/.../admin-requests`), validasi Tambah/Ganti/Cabut + HP wajib punya akun Theta + maks. 3 pengurus + satu pending + ketua tidak bisa dicabut, berita acara privat signed URL 30 menit, persetujuan Backpack **Perubahan Admin** menerapkan ke `club_members` dalam transaksi + notifikasi `Komunitas`; `AdminChangeSheet.vue` + panel riwayat krem di Kelola.
- **Belum (T11 lain):** event resmi di tab Event (`include_theta`), KTP opsional pendaftaran klub, laporan dana acara berbayar, poin kehadiran, tombol laporkan ulasan, balasan pengurus pada ulasan.
