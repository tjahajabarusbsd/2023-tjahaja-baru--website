# Perencanaan Fitur Komunitas (PWA THETA)

Sumber acuan tampilan: `261129-ThetaApp-Draft.html` — tab **Komunitas** (Touring / Klub / Event), halaman **Klub**, halaman **Kelola klub saya**, sheet **Gabung**, **Buat touring atau event**, **Daftarkan klub baru**, **Perubahan admin**, **Tulis ulasan**.
Acuan aturan bisnis: `docs/PRD-THETA.md` (event & check-in, Point), `docs/INTEGRASI-PWA-BACKEND.md` (kontrak API PWA).

Status: **belum ada implementasi.** Tab Komunitas di PWA masih `ComingSoonView` (`pwa/src/router.js:81`); belum ada tabel, model, endpoint, maupun CRUD admin untuk klub/touring/event komunitas.

Cara membaca dokumen ini: §1–§3 keputusan produk & tahapan, §4–§8 rancangan teknis, §10 kriteria penerimaan, §11 keputusan (sebagian sudah Anda setujui, sisanya rekomendasi saya).

> **Rencana tahap yang belum dikerjakan (T8.1, T9 ulasan, T10 perubahan admin, T11 opsional)** ada di dokumen terpisah: `docs/PERENCANAAN-KOMUNITAS-LANJUTAN.md`.

---

## 1. Apa yang diminta prototipe

Sumber: hasil dekode Draft (`<sc-if value="{{ isKomunitas }}">`, `renderVals()` bagian `// komunitas`, dan `state` default). Semua teks di bawah adalah teks asli prototipe, bukan parafrase — teks ini yang dipakai di PWA.

### 1.1 Tab Komunitas

| Elemen | Perilaku di prototipe |
|---|---|
| Header `Komunitas` (24px, bold) + tombol `Kelola klub saya` di kanan | Tombol membuka halaman kelola klub (hanya berarti bagi admin klub) |
| Segmen 3: **Klub / Touring / Event** (`.theta-segmented` 3 kolom) | Urutan tab sesuai permintaan Anda: **Klub paling kiri**, Touring tengah, Event kanan. Tab default `Klub` selama Fase B belum ada |
| Tombol `+ Buat touring atau event` | Hanya tampil bila pengguna admin klub terverifikasi; kalau tidak, tombol tidak dirender |
| Catatan kaki tab Touring | "Touring diselenggarakan oleh komunitas masing-masing. Theta hanya menyediakan platform informasi dan pendaftaran." |
| Tombol `+ Daftarkan klub baru` | Selalu tampil |
| Catatan kaki tab Klub | "Nama klub contoh. Klub dikelola pengurusnya sendiri." |
| Tombol `+ Buat event (admin klub)` | Sama seperti tombol buat acara; di tab Event |
| Catatan kaki tab Event | "Event berhadiah undian hanya untuk event berizin Kemensos." |

**Kartu touring** (blok putih radius 20, header 70px bergradasi + siluet pegunungan SVG):
- pojok kiri atas: chip tanggal `SAB 5 DES · 07.00`; pojok kanan atas: chip biaya `Rp 75.000` / `Gratis` (chip gelap `#0F1B2D`).
- judul rute (`Padang – Bukittinggi via Lembah Anai`), meta `± 95 km · 1 hari · oleh Klub Maxi Padang`.
- deretan chip titik singgah (`Sentral Yamaha Padang`, `Lembah Anai`, `Padang Panjang`, `Jam Gadang`).
- baris bawah: `18/30 peserta · perlu persetujuan admin` + tombol kanan (`Ikut` / `Terdaftar ✓` / `Menunggu admin` / `Rencanamu` bila acara milik sendiri).
- bila sudah terdaftar, muncul strip krem: `Persiapan: cek motor H-3` + tombol `Booking servis` (membuka Booking Servis yang sudah ada).

**Kartu klub** (`card` horizontal): inisial 48px berwarna, nama klub, badge status (`✓ TERVERIFIKASI` hijau / `MENUNGGU VERIFIKASI TJAHAJA BARU` krem), meta `NMAX, Aerox, XMAX · Padang · 312 anggota`, baris rating `★ 4,6 · langsung gabung` (+ ` · iuran Rp 20.000` bila beriuran), tombol kanan `Gabung` / `Anggota ✓` / `Menunggu admin`.

**Kartu event** (`card` vertikal): blok tanggal gelap 52px (`7` / `DES`), judul, `Kinol · 19.30 · oleh Theta Riders`, baris `Gratis · langsung gabung`, tombol lebar `Daftar` / `Terdaftar ✓` / `Menunggu admin`.

### 1.2 Halaman detail klub
- Kartu identitas: inisial 56px, nama, meta (`NMAX, Aerox, XMAX · Padang · 312 anggota`), baris keanggotaan `Keanggotaan perlu persetujuan admin · iuran Rp 20.000`.
- Kartu **Ulasan anggota**: rata-rata besar (`★ 4,6 (2 ulasan)`) + 4 bar aspek: **Organisasi acara, Keselamatan, Transparansi biaya, Ketepatan waktu**.
- Daftar ulasan: nama depan, ★, konteks acara (`Touring Lembah Anai, Okt`), isi.
- Dua tombol sejajar: `Tulis ulasan` (outline) dan `Gabung` / `Anggota ✓`.
- Catatan: "Ulasan hanya dari anggota yang tercatat hadir lewat check-in QR di acara klub." → pada rilis 1 teks ini diganti "Ulasan hanya dari anggota yang mengikuti acara klub." (§5.7), karena acara klub tidak memakai check-in QR.

### 1.3 Sheet gabung (dipakai untuk klub dan acara)
- Ringkasan: judul, `Penyelenggara`, `Biaya` (`Gratis`/`Rp …`), `Pendaftaran` (`langsung gabung` / `perlu persetujuan admin`).
- **Syarat dan ketentuan** = 5 butir. Klub: dikelola pengurus sendiri, tunduk AD/ART klub, nama+HP+motor dibagikan ke pengurus, iuran dibayar langsung ke rekening klub (Theta tidak menyimpan/menjamin), pengurus boleh menolak/mengeluarkan anggota. Acara: penyelenggara klub terverifikasi (atau Tjahaja Baru), wajib SIM/STNK/helm SNI/motor layak, patuh lalu lintas & arahan road captain, biaya dibayar ke penyelenggara, nama+HP+kontak darurat dibagikan ke penyelenggara.
- Bila `Biaya > 0`: panel krem "Pembayaran langsung ke penyelenggara" + nomor rekening + tombol `+ Unggah bukti transfer` (berubah `Bukti transfer terunggah ✓`).
- Checkbox: klub = 1 ("Saya sudah membaca dan menyetujui syarat dan ketentuan."); acara = 2 (tambah "Saya memiliki SIM, STNK aktif dan kontak darurat yang bisa dihubungi.").
- Label tombol adalah progres: `Centang persetujuan dulu` → `Unggah bukti transfer dulu` → `Gabung sekarang` / `Kirim permintaan bergabung` / `Daftar sekarang`.
- Layar sukses: `Permintaan terkirim` — "Admin {klub} akan meninjau permintaan dan bukti transfermu. Kamu mendapat notifikasi saat disetujui." atau `Kamu sudah bergabung` — "Selamat datang di {klub}." / "Sampai jumpa di titik kumpul. Check-in QR di lokasi untuk +100 Point."

### 1.4 Halaman "Kelola klub saya"
- Bila admin mengelola >1 klub: baris chip pemilih klub.
- 3 kartu tab: **Anggota** (jumlah), **Menunggu** (jumlah, oranye), **Rating** (`★ 4,6`) — masing-masing `Lihat detail ›`.
- Tab Anggota: pencarian nama + daftar anggota (nama, `Bergabung 3 Mar 2026 · NMAX · hadir 4 acara`, badge peran `KETUA`/`SEKRETARIS`/`BENDAHARA`/`ANGGOTA`) + catatan "Data anggota hanya terlihat oleh admin klub."
- Tab Menunggu: kartu permintaan (nama, `Gabung klub` / nama acara, keterangan biaya) + tombol `Tolak` / `Setujui`; empty state "Tidak ada permintaan baru."
- Tab Rating: 4 bar aspek + daftar ulasan + tautan `Balas sebagai pengurus` + catatan "Ulasan tidak bisa dihapus oleh pengurus. Ulasan yang melanggar ketentuan bisa dilaporkan ke Tjahaja Baru."
- **Acara klub**: kartu judul + `SIS 13 DES · 19/20 peserta` + `Dana masuk ke rekening klub · laporkan penggunaan setelah acara` / `Gratis`, lalu tombol `+ Buat touring atau event untuk klub ini`.
- **Admin klub (ditunjuk Tjahaja Baru, maks. 3)**: daftar peran→nama + tombol `Ajukan perubahan admin ke Tjahaja Baru`.
- Panel riwayat pengajuan perubahan admin (krem) + **Pengaturan klub**: status verifikasi, keanggotaan, rekening klub.

### 1.5 Form buat touring atau event
Urutan kontrol: **Jenis acara** (Touring / Event) → **Penyelenggara** (klub terverifikasi yang dia kelola, chip) → **Tujuan dan rute** (3 rute contoh dari Sentral Yamaha Padang, atau `Atau tulis rute sendiri, misal: Padang – Kerinci`) atau **Nama dan lokasi event** → **Tanggal mulai dan selesai** (kalender bulanan, rentang, label `SAB 5 DES – MIN 6 DES · 2 hari`) → **Jam kumpul / mulai** (`05.30 / 06.30 / 07.00 / 15.00`) → **Kuota peserta** (stepper −/+ kelipatan 5, 5–200) → **Pendaftaran peserta** (`Langsung gabung` / `Persetujuan admin`) → **Biaya pendaftaran** (`Gratis` / `Berbayar`) → bila berbayar: nominal, `Bank dan nomor rekening penerima`, `Nama pemilik rekening (bendahara/klub)`, `Rincian penggunaan: makan, kaos, dokumentasi…`, **Pengembalian dana bila batal** (3 opsi) → **Pernyataan penyelenggara** (4 checkbox, +1 bila berbayar) → tombol `Terbitkan touring` / `Terbitkan event`.
Catatan prototipe: "Peserta mentransfer langsung ke rekening ini. Theta tidak menerima, menyimpan atau menjamin dana pendaftaran. Disarankan rekening atas nama klub atau bendahara, bukan rekening pribadi ketua."

Opsi pengembalian dana: `Uang kembali penuh bila acara dibatalkan penyelenggara`, `Kembali 50% bila peserta batal H-3`, `Tidak dapat dikembalikan (dijelaskan sejak awal)`.

### 1.6 Form daftarkan klub baru
`Nama klub`, `Kota basis, misal Padang`, **Fokus motor** (`Semua motor / Maxi / Classy / Sport / Daily / Moped`), **Keanggotaan** (`Terbuka` / `Persetujuan admin`), **Iuran anggota** (`Gratis` / `Ada iuran`; bila ada: iuran per bulan + rekening klub), **Calon admin klub (maks. 3)**: ketua = pengguna sendiri, sekretaris + HP, bendahara + HP, **Pernyataan pengurus** (5 checkbox), tombol `Ajukan pendaftaran klub`.
Catatan: "Tjahaja Baru memverifikasi klub dan menunjuk ketiga admin ini. Sebelum terverifikasi, klub tampil dengan label menunggu dan belum bisa membuat acara."

### 1.7 Sheet ajukan perubahan admin
`Jenis perubahan` (Tambah / Ganti / Cabut) → `Jabatan` (Ketua / Sekretaris / Bendahara) → `Saat ini: {nama}` → bila perlu admin baru: nama + nomor HP akun Theta → `Alasan perubahan, misal hasil rapat anggota tanggal …` → `+ Unggah berita acara rapat (opsional)` → checkbox persetujuan pengurus → `Kirim ke Tjahaja Baru`. Tombol menolak tambah bila admin sudah 3: `Admin sudah 3 orang, pilih Ganti`.

### 1.8 Sheet tulis ulasan klub
Pilih **acara yang diulas** (chip), lalu 5 baris bintang: **Penilaian keseluruhan** + 4 aspek yang sama → teks bebas (`Ceritakan pengalamanmu: koordinasi, keselamatan, transparansi biaya…`) → catatan "Ulasan tampil dengan nama depanmu." → `Kirim ulasan` (aktif bila bintang keseluruhan > 0).

---

## 2. Kondisi codebase sekarang (hasil cek)

| Komponen | Status | Bukti |
|---|---|---|
| Route PWA Komunitas | Masih "segera hadir" | `pwa/src/router.js:81` → `ComingSoonView` |
| Bottom nav Komunitas | Sudah ada (tab ke-4, ikon `Users`) | `pwa/src/components/AppShell.vue:31` |
| Tabel/model klub, anggota, touring, ulasan klub | **Belum ada** | `database/migrations`, `app/Models` |
| Tabel `events` (event resmi Tjahaja Baru) | Ada, dipakai mobile | `2025_08_15_092716_create_events_table.php`; kolom `name, description, image, start_date, end_date, type, is_active, views, location` |
| Check-in QR event resmi | Ada (token + layar QR admin + poin) | `2026_11_21_090000_add_checkin_fields_to_events_table.php` (`checkin_enabled, checkin_token, checkin_open_at, checkin_close_at`), `event_checkins`, `app/Services/Event/EventCheckinService.php` |
| API event resmi | Ada, publik | `routes/api.php:76-77` → `EventController@index/show` |
| Mesin Point | Ada, satu pintu | `app/Services/PointService.php` (`award/spend/reverse`) |
| Notifikasi | Ada, per kategori | `app/Models/Notification.php`; kategori yang sudah dipakai: `QR Scan`, `Order Motor`, `Booking Service`, `Service Reminder`, `Nomor Rangka`, `Dana Tunai`, `Kuliner` |
| Feature gate | Middleware ada; key ter-seed: `qr_scan`, `theta_kuliner` | `app/Http/Middleware/CheckFeatureActive.php`, `feature_statuses` |
| Admin Backpack | Grup `can_manage_menu_mobile` memuat event, event-checkin, kuliner | `routes/backpack/custom.php:41-58` |
| Upload file | Disk `uploads` → `public/uploads`; struk kuliner disimpan privat di `storage/app/culinary-receipts` | `config/filesystems.php`, `CulinaryReviewService` |
| Form lama yang bisa dipakai | Booking Servis (`/consumer/booking-service`), halaman SKY | `pwa/src/views/BookingServiceView.vue` |
| Ulasan ber-aspek | Pola sudah dipakai di kuliner (3 aspek) — 4 aspek klub meniru pola yang sama | `culinary_reviews`, `CulinaryPlaceView.vue` |
| Status verifikasi KTP pengguna | **Tidak ada status**; hanya unggahan `user_public_profiles.foto_ktp` saat tambah motor | `2025_07_31_142122_create_user_public_profiles_table.php` |

Implikasi: modul ini dibangun dari nol untuk klub/anggota/touring/ulasan, tetapi **event resmi + check-in + poin sudah ada** dan tidak boleh diduplikasi. Klub memakai pola moderasi + notifikasi + PointService yang sama dengan modul sebelumnya.

---

## 3. Ruang lingkup & tahapan

Prinsip:
1. **Klub dulu, acara kemudian.** Touring dan event selalu terikat ke klub terverifikasi, jadi rilis 1 hanya membangun klub (daftar, verifikasi, gabung, kelola). Segmen Touring dan Event tampil dengan empty state sampai Fase B.
2. **Event resmi tetap di tabel `events`, dipisah dari acara klub.** Event resmi sudah punya Backpack, check-in QR, dan poin yang jalan (`EventCheckinService`), jadi ia tidak dipindahkan ke `club_activities`. Agar event resmi bisa masuk tab Event nanti tanpa mengubah skema, kartu acara memakai **kontrak seragam** (`source`, `join_kind`) dan endpoint acara punya parameter `include_theta` (default mati). Menyalakannya butuh dua hal yang belum ada di PWA: layar detail event resmi dan UI check-in — jadi masuk T11, bukan rilis 1.
3. **Yang boleh ikut acara klub adalah pengguna terdaftar (login).** Tamu boleh melihat daftar klub & acara, tetapi tombol ikut mengarah ke login. Tidak ada check-in QR untuk acara klub pada rilis ini (Draft tidak memintanya).
4. **Tidak ada gateway pembayaran.** Biaya acara & iuran klub ditransfer langsung ke penyelenggara; Theta hanya menampung rekening + bukti transfer (disk privat) dan meneruskan status.
5. **Tidak ada poin di rilis pertama.** Prototipe hanya menyebut +100 Point untuk check-in **event resmi**, yang sudah berjalan. Klub/touring tidak menjanjikan poin, jadi jangan dikarang.
6. **Tanpa unggah foto klub/acara.** Avatar klub = inisial + warna (sesuai Draft), header acara = gradasi + siluet SVG dari rute. Unggahan hanya: bukti transfer, berita acara perubahan admin, dan KTP opsional (menyusul, T11).

Tahapan disusun per fase rilis. T1 tetap membuat keenam tabel sekaligus (supaya deploy migrasi hanya sekali), tetapi tabel acara/ulasan baru dipakai mulai Fase B.

**Fase A — Klub (rilis 1)**

| Tahap | Isi | Hasil yang bisa diuji |
|---|---|---|
| **T1** | Migrasi 6 tabel + 6 model + `config/community.php` + feature flag `theta_komunitas` + `CommunityDemoSeeder` (4 klub) | Migrasi jalan, relasi/cast benar, 4 klub contoh |
| **T2** | API baca klub: daftar + detail (identitas, keanggotaan saya, aspek & ulasan kosong) | `curl` mengembalikan kartu klub sesuai Draft, `my_status` benar dengan/tanpa token |
| **T3** | PWA: tab Komunitas 3 segmen (Klub aktif; Touring & Event empty state + catatan kaki Draft) + halaman detail klub (baca saja) | Layar setara Draft, segmen tersimpan di URL |
| **T4** | API tulis: daftar klub (jadi `pending`), gabung klub (open → aktif, approval → pending) | 201 / 409 dobel / 422 pernyataan belum lengkap / 403 klub belum terverifikasi |
| **T5** | PWA: form **Daftarkan klub baru** (sesuai Draft, 5 pernyataan) + sheet gabung klub + status tombol (`Gabung`/`Menunggu admin`/`Anggota ✓`) | Pendaftaran klub ujung-ke-ujung, klub baru muncul dengan badge menunggu |
| **T6** | Admin Backpack: `ClubCrudController` (cek data + verifikasi/tolak + tunjuk admin) + notifikasi `Komunitas` | Klub pending → terverifikasi, pengurus dapat notifikasi |
| **T7** | PWA: **Kelola klub saya** — tab Anggota, tab Menunggu (setujui/tolak), Pengaturan klub; tab Rating & acara tampil empty state | Admin klub menerima/menolak anggota dari HP |

**Fase B — Acara (rilis 2)**

| Tahap | Isi | Hasil yang bisa diuji |
|---|---|---|
| **T8** | API + PWA touring/event: buat acara (rute, tanggal, kuota, biaya, rekening, refund, pernyataan), daftar acara, ikut acara + bukti transfer, strip `Persiapan: cek motor H-3` → Booking Servis | Klub terverifikasi menerbitkan acara; peserta bisa ikut; kuota penuh ditolak |
| **T9** | Ulasan klub: API + sheet ulasan + 4 bar aspek di detail klub + tab Rating di Kelola + sembunyikan ulasan (Backpack) | Anggota yang ikut acara selesai bisa mengulas; rata-rata ter-update |

**Fase C — Lanjutan (rilis 3, opsional)**

| Tahap | Isi | Hasil yang bisa diuji |
|---|---|---|
| **T10** | Perubahan admin: sheet pengajuan + `ClubAdminChangeRequest` + approval Backpack (menerapkan peran) | Tambah/Ganti/Cabut admin dengan persetujuan Tjahaja Baru |
| **T11** | Event resmi masuk tab Event (`include_theta` + layar detail event + check-in), KTP opsional, check-in QR acara klub, laporan dana acara, poin kehadiran, tombol laporkan ulasan | — |

Estimasi kasar (1 developer, pola Backpack/PWA sudah dikuasai): T1 ≈ 1 hari, T2 ≈ 1,5 hari, T3 ≈ 2 hari, T4 ≈ 1,5 hari, T5 ≈ 2 hari, T6 ≈ 1 hari, T7 ≈ 1,5 hari; T8 ≈ 3 hari, T9 ≈ 1,5 hari; T10 ≈ 1,5 hari. T11 dipisah.

---

## 4. Skema database

Semua tabel baru, prefix `club*`, isi kolom berbahasa Inggris (konsisten dengan `accessories`, `culinary_*`), label Indonesia di API & admin. Urutan migrasi mengikuti dependensi FK.

### 4.1 `clubs`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigint PK | |
| `name` | string(120) | unik per `lower(name)` (cek di service, bukan index) |
| `city` | string(80) | mis. `Padang` |
| `focus` | enum `semua,maxi,classy,sport,daily,moped` | 6 chip Draft |
| `membership_mode` | enum `open,approval` default `approval` | `Terbuka` / `Persetujuan admin` |
| `fee_monthly` | unsigned int default 0 | iuran per bulan; >0 memaksa `membership_mode='approval'` |
| `bank_account` | string(120) nullable | rekening iuran (teks bebas, bukan nomor terstruktur) |
| `avatar_color` | string(7) nullable | warna blok inisial (`#1442C8`, `#C25E0A`, …); kosong → ambil dari hash nama |
| `status` | enum `pending,verified,rejected,suspended` default `pending` | hanya `verified` yang tampil publik & bisa membuat acara |
| `verified_by` | FK `users` nullable | admin Backpack |
| `verified_at` | timestamp nullable | |
| `reject_reason` | string(255) nullable | tampil ke pendaftar |
| `members_count` | unsigned int default 0 | cache, dihitung ulang saat approve/kick |
| `reviews_count` | unsigned int default 0 | cache |
| `rating_overall`, `rating_org`, `rating_safety`, `rating_cost`, `rating_punctuality` | decimal(3,2) nullable | rata-rata dari `club_reviews` berstatus tampil |
| `proposed_officers` | json nullable | maks 3 baris `{role, name, phone, user_public_id}` — ketua = `created_by`, plus sekretaris & bendahara yang diisi di form. Baris dengan nomor yang belum terdaftar tersimpan di sini (`user_public_id: null`) sampai akunnya ada; bukan baris `club_members` tanpa akun |
| `created_by` | FK `user_publics` | calon ketua |
| timestamps | | |

Index: `status`, `city`, `focus`.

### 4.2 `club_members`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigint PK | |
| `club_id` | FK `clubs` cascade | |
| `user_public_id` | FK `user_publics` cascade | |
| `role` | enum `ketua,sekretaris,bendahara,anggota` default `anggota` | maks 3 baris per klub dengan role ≠ `anggota` (divalidasi service) |
| `status` | enum `pending,active,rejected,left` default `pending` | `active` = `Anggota ✓` |
| `joined_at` | timestamp nullable | tampil `Bergabung 3 Mar 2026` |
| `approved_by` | FK `user_publics` nullable | admin klub |
| `approved_at` | timestamp nullable | |
| `reject_reason` | string(255) nullable | |
| timestamps | | |

Unik: `(club_id, user_public_id)`. Index: `(user_public_id, status)`. `user_public_id` **NOT NULL**: pengurus yang nomornya belum terdaftar disimpan di `clubs.proposed_officers` sampai akunnya dibuat, lalu ditautkan admin (lihat §5.1 butir 4).

### 4.3 `club_activities`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigint PK | |
| `club_id` | FK `clubs` | penyelenggara (klub terverifikasi) |
| `kind` | enum `tour,event` | `Touring` / `Event` |
| `route_name` | string(120) nullable | touring: nama rute |
| `route_distance_km` | unsigned smallint nullable | `± 95 km` |
| `route_stops` | json nullable | array nama titik singgah |
| `custom_route` | string(120) nullable | bila pengurus menulis rute sendiri |
| `title` | string(120) nullable | event: nama event |
| `location` | string(120) nullable | event: lokasi |
| `start_date`, `end_date` | date | end ≥ start |
| `meet_time` | string(5) | `05.30`, `06.30`, `07.00`, `15.00` |
| `quota` | unsigned smallint | 5–200, kelipatan 5 di UI |
| `fee` | unsigned int default 0 | 0 = `Gratis` |
| `registration_mode` | enum `open,approval` | fee > 0 memaksa `approval` |
| `bank_account`, `bank_holder` | string nullable | hanya bila `fee > 0` |
| `fee_usage` | string(255) nullable | `Makan siang, kaos, dokumentasi` |
| `refund_policy` | enum `full,cancel_50,none` nullable | wajib bila `fee > 0` |
| `status` | enum `published,cancelled,done` default `published` | `done` otomatis bila `end_date` lewat (scope, bukan kolom terpisah) |
| `participants_count` | unsigned smallint default 0 | cache jumlah `active` |
| `created_by` | FK `user_publics` | admin klub pembuat |
| timestamps | | |

Index: `(club_id, start_date)`, `(kind, start_date, status)`.

### 4.4 `club_activity_participants`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigint PK | |
| `club_activity_id` | FK cascade | |
| `user_public_id` | FK cascade | |
| `status` | enum `pending,active,rejected,cancelled` default `pending` | |
| `proof_path` | string nullable | bukti transfer di **disk privat** `storage/app/community-proofs/{user_id}` |
| `proof_uploaded_at` | timestamp nullable | |
| `reviewed_by`, `reviewed_at`, `reject_reason` | | |
| timestamps | | |

Unik: `(club_activity_id, user_public_id)`.

### 4.5 `club_reviews`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigint PK | |
| `club_id` | FK cascade | |
| `club_activity_id` | FK cascade | acara yang diulas (wajib) |
| `user_public_id` | FK cascade | |
| `rating_overall` | tinyint 1–5 | wajib; satu-satunya yang menentukan tombol kirim aktif |
| `rating_org`, `rating_safety`, `rating_cost`, `rating_punctuality` | tinyint 1–5 nullable | 4 aspek |
| `body` | text nullable | |
| `status` | enum `approved,hidden` default `approved` | post-moderation (§11 keputusan B) |
| `moderated_by` | FK `users` nullable | |
| `moderated_at` | timestamp nullable | |
| timestamps | | |

Unik: `(club_id, club_activity_id, user_public_id)` — satu ulasan per acara per anggota. Index: `(club_id, status)`.

### 4.6 `club_admin_change_requests`
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigint PK | |
| `club_id` | FK cascade | |
| `requested_by` | FK `user_publics` | admin klub yang mengajukan |
| `action` | enum `add,replace,remove` | Tambah / Ganti / Cabut |
| `role` | enum `ketua,sekretaris,bendahara` | |
| `current_user_id` | FK `user_publics` nullable | admin yang diganti/dicabut |
| `new_user_id` | FK `user_publics` nullable | admin pengganti (tervalidasi sudah punya akun) |
| `new_name`, `new_phone` | string nullable | isian bebas dari sheet, disimpan apa adanya untuk jejak |
| `reason` | text | wajib |
| `berita_acara_path` | string nullable | disk privat |
| `status` | enum `pending,approved,rejected` default `pending` | |
| `reviewed_by`, `reviewed_at`, `decision_note` | | admin Backpack |
| timestamps | | |

### 4.7 Perubahan tabel lama
| Perubahan | Alasan |
|---|---|
| `feature_statuses`: tambah key `theta_komunitas` (migrasi seed `insertOrIgnore`, pola `2026_12_11_100400_seed_theta_kuliner_feature.php`) | gate tulis (`POST`) saat maintenance |
| Tidak ada perubahan pada `events`, `event_checkins` | event resmi tetap memakai jalur check-in yang sudah ada |
| Tidak ada perubahan pada `user_publics`, `user_public_profiles` | |

---

## 5. Aturan bisnis & validasi server

Semua aturan di bawah ditegakkan di server; teks prototipe hanya copy di klien.

### 5.1 Klub
1. Pendaftar harus akun aktif (`status_akun='aktif'`); 1 pengguna boleh mendaftarkan lebih dari satu klub, tetapi **hanya boleh menjadi ketua pada satu klub** yang belum ditolak (cegah klub ganda).
2. Nama klub unik tanpa membedakan huruf besar/kecil; 422 `Nama klub sudah dipakai.`
3. `fee_monthly > 0` memaksa `membership_mode='approval'` dan wajib `bank_account`.
4. Sekretaris & bendahara diisi nama + nomor HP; nomor dinormalisasi (`08…` → `62…`) dan **dicocokkan otomatis** ke `user_publics`. Cocok → `proposed_officers[].user_public_id` terisi; belum cocok → tetap tersimpan, pendaftaran **tidak diblokir**, dan admin melihat "belum punya akun Theta" (bisa ditautkan setelah pengguna mendaftar). Tidak boleh sama dengan pengguna sendiri atau satu sama lain.
5. **Tidak ada gate KTP di rilis 1.** Form tidak meminta unggah KTP; unggahan KTP opsional menyusul di T11 dan teks pernyataan pertama disesuaikan (§5.7).
6. Klub baru selalu `pending`. Badge `MENUNGGU VERIFIKASI TJAHAJA BARU` hanya terlihat oleh pembuat & pengurusnya di halaman Kelola; publik hanya melihat klub `verified`.
7. **Verifikasi manual super admin** (permission `can_manage_menu_mobile`): cek nama, kota, fokus, keanggotaan, iuran, rekening, dan 3 calon admin, lalu set `verified_by`/`verified_at` dan **tunjuk admin** — ketua = pembuat, sekretaris/bendahara yang akunnya sudah cocok dibuatkan baris `club_members` (`role` + `status=active`). Tolak → `rejected` + `reject_reason` + notifikasi ke pembuat.
8. Hanya klub `verified` yang bisa menerima anggota dan menerbitkan acara.
9. Klub `suspended` hilang dari daftar publik; acara mendatangnya ditandai batal.

### 5.2 Keanggotaan
1. `membership_mode='open'` & `fee_monthly=0` → langsung `active` (`Gabung sekarang`).
2. `approval` atau beriuran → `pending` (`Kirim permintaan bergabung`); admin klub menyetujui/menolak dari halaman Kelola.
3. Anggota `active` tidak bisa mendaftar lagi (409 `Kamu sudah anggota klub ini.`); `pending` tidak bisa dobel (409 `Permintaanmu masih ditinjau admin.`).
4. Bukti transfer **tidak wajib di server** untuk iuran klub (dibayar berkala, bukan per pendaftaran) — panel bukti di sheet hanya dirender untuk acara berbiaya. Iuran bulanan ditagih manual oleh pengurus di luar sistem (dicatat di §9 sebagai batasan).
5. Pengurus boleh mengeluarkan anggota (`status='left'`); ulasan lama tetap ada.
6. **Gate fokus motor (disetujui 24 Des 2026):** klub dengan `focus` selain `semua` hanya bisa diikuti pengguna yang punya minimal satu motor `verified` dengan `nama_model` sekategori dengan fokus klub. Kategori diturunkan dari `nama_model` memakai `Category::matchCategoryByModelName()` + `config('community.focus_category_map')` (`daily` = `matic`); model di luar keyword mapping dianggap tidak cocok. Belum punya motor terverifikasi / beda kategori / kategori belum dikenali → 422 dengan pesan spesifik (lihat `MotorFocusGate`). Gate berlaku di `ClubMembershipService::join()`; pembuat klub, pengurus yang ditunjuk admin, dan anggota lama saat fokus klub diubah tidak terdampak.

### 5.3 Acara (touring/event)
1. Pembuat wajib admin (`ketua|sekretaris|bendahara`) dengan `club_members.status='active'` pada klub yang dipilih **dan** klub `verified`; selain itu 403.
2. `start_date ≥ hari ini`; `end_date ≥ start_date`; `meet_time` termasuk 4 opsi; `quota` 5–200.
3. Touring wajib salah satu: rute contoh (dari config) **atau** `custom_route` terisi. Event wajib `title` + `location`.
   - **Rute contoh**: server mengisi `route_name`, `route_stops`, dan `route_distance_km` dari `config('community.routes')`; klien mengirim `route_index` saja.
   - **Rute sendiri**: `custom_route` wajib (teks, maks 120), `route_distance_km` **opsional** (integer 1–3000), `route_stops` = `null`. Tidak ada perhitungan jarak otomatis di server.
   - **Tampilan kartu**: `sub` = `± {route_distance_km} km` bila terisi, selain itu `Rute dari penyelenggara`; meta kartu = `{sub} · {durasi hari} · oleh {nama klub}`; chip titik singgah hanya dirender bila `route_stops` ada.
   - Validasi: `route_distance_km` hanya boleh bila `custom_route` terisi atau `route_index` valid; nilai 0/? ditolak 422 `Jarak rute 1–3000 km.`.
4. `fee > 0` wajib `bank_account`, `bank_holder`, `fee_usage`, `refund_policy` dan memaksa `registration_mode='approval'`. 422 `Lengkapi nominal dan rekening` sesuai label prototipe.
5. Pernyataan penyelenggara: 4 checkbox wajib + 1 tambahan bila berbayar; server memvalidasi `agree_*` boolean, bukan hanya UI.
6. Kuota dihitung dari `participants_count` (`active` saja, `pending` tidak memblokir kursi — dicatat sebagai risiko di §11 keputusan H).
7. Acara `cancelled` tidak bisa didaftari; peserta `pending`/`active` mendapat notifikasi pembatalan.

### 5.4 Keikutsertaan acara
1. Wajib login; acara harus `published` dan `start_date ≥ hari ini` (422 `Acara sudah berlangsung.`).
2. `registration_mode='open'` & `fee=0` → `active`; selain itu `pending`. Berbayar **wajib** `proof` (422 `Unggah bukti transfer dulu`).
3. Wajib 2 checkbox (T&C + SIM/STNK/kontak darurat) — diverifikasi server, bukan hanya tombol.
4. Ditolak 409 bila sudah terdaftar; 409 `Kuota acara sudah penuh.` bila `participants_count ≥ quota`.
5. Bukti transfer hanya boleh diakses admin klub & admin Backpack lewat route bertanda tangan; path tidak pernah muncul di respons API.
6. Tidak ada pembayaran/refund otomatis. `refund_policy` adalah informasi; penyelenggara menangani uang secara langsung.

### 5.5 Ulasan klub

1. Wajib **anggota `active`** klub (403 `Ulasan hanya untuk anggota klub.`).
2. Wajib punya baris `club_activity_participants` berstatus `active` pada acara klub itu yang `end_date`-nya sudah lewat (422 `Kamu belum mengikuti acara klub ini.`). **Tidak ada syarat check-in QR** — acara klub cukup "terdaftar lalu acara selesai", sesuai Draft dan keputusan Anda.
3. `rating_overall` 1–5 wajib; 4 aspek opsional; `body` maks 1.000 karakter.
4. Satu ulasan per (klub, acara, anggota) — 409 bila sudah ada; boleh diperbarui (`PUT`) selama 7 hari.
5. `status` default `approved` (tampil) → post-moderation: admin bisa `hidden` + alasan; penulis melihat status di halaman detail klub, bukan halaman terpisah.
6. Rata-rata aspek & `reviews_count` dihitung ulang server setiap approve/hide (`refreshRatings()` di service, meniru `CulinaryPlace::refreshRatings`).

### 5.6 Perubahan admin
1. Hanya admin klub aktif yang boleh mengajukan; `reason` wajib.
2. `add` ditolak 422 bila jumlah admin sudah 3 (`Admin sudah 3 orang, pilih Ganti`); `replace`/`remove` harus menyebut `role` yang ada.
3. `new_phone` harus akun Theta terdaftar; pengganti tidak boleh sudah menjadi admin di klub lain pada peran yang sama (dicatat, tidak diblokir keras).
4. Disetujui admin Backpack → update `club_members` dalam satu transaksi + notifikasi ke pengaju dan ke admin baru/tercabut.

### 5.7 Teks Draft yang disesuaikan pada rilis 1

Hanya dua teks yang berubah, keduanya karena keputusan Anda (KTP menyusul, tanpa QR acara klub). Sisanya persis Draft.

| Lokasi | Teks Draft | Teks rilis 1 | Alasan |
|---|---|---|---|
| Form daftar klub — pernyataan 1 | "Saya calon ketua klub dan sudah verifikasi KTP di Theta. Sekretaris dan bendahara juga wajib verifikasi KTP." | "Saya calon ketua klub dan bertanggung jawab atas data pengurus yang saya ajukan. Verifikasi KTP menyusul dan unggahannya opsional." | Belum ada status/unggahan KTP wajib (§5.1 butir 5) |
| Detail klub — catatan ulasan | "Ulasan hanya dari anggota yang tercatat hadir lewat check-in QR di acara klub." | "Ulasan hanya dari anggota yang mengikuti acara klub." | Acara klub tidak memakai QR (prinsip 3) |

---

## 6. Backend — rencana file

### 6.1 Migrasi (urutan)
```
2026_12_13_100100_create_clubs_table.php
2026_12_13_100200_create_club_members_table.php
2026_12_13_100300_create_club_activities_table.php
2026_12_13_100400_create_club_activity_participants_table.php
2026_12_13_100500_create_club_reviews_table.php
2026_12_13_100600_create_club_admin_change_requests_table.php
2026_12_13_100700_seed_theta_komunitas_feature.php
```

### 6.2 Model (`app/Models/`)
`Club.php`, `ClubMember.php`, `ClubActivity.php`, `ClubActivityParticipant.php`, `ClubReview.php`, `ClubAdminChangeRequest.php`.

Poin penting:
- `Club`: `scopeVerified()`, `scopeUpcoming()`, relasi `members()`, `activities()`, `reviews()`, `refreshRatings()`, `refreshMembersCount()`, `admins()` (member dengan role ≠ anggota), accessor `initials`, `avatarColor`, `metaText`.
- `ClubActivity`: `scopePublished()`, `scopeUpcoming()`, `scopeKind()`, `isFull()`, accessor `feeText`, `modeText`, `dateLabel`, `stops`, `routeTitle` (rute contoh dari `config/community.php`).
- `ClubMember`: `scopeActive()`, `scopeAdmin()`, `isAdmin()`.
- `ClubReview`: relasi `club()`, `activity()`, `user()`, `moderator()` (FK `users`, jangan ulangi bug `culinary_reviews.moderated_by`).
- Hook `ClubActivityParticipant::saved/deleted` → `refreshParticipantsCount()`.

### 6.3 Service (`app/Services/Community/`)
| File | Tanggung jawab |
|---|---|
| `CommunityService.php` | daftar klub (filter fokus/kota/cari, urut rating/anggota), detail klub + ulasan berhalaman, daftar touring & event klub, status keanggotaan pengguna |
| `ClubRegistrationService.php` | pendaftaran klub baru: satu-ketua-per-akun, nama unik, iuran wajib rekening, penyusunan `proposed_officers` (nomor HP dinormalisasi & ditautkan ke akun) |
| `ClubMembershipService.php` | gabung klub, setujui/tolak/keluarkan anggota, hitung ulang `members_count`, notifikasi |
| `ClubActivityService.php` | buat/ubah/batalkan acara, validasi rute/kuota/biaya/pernyataan, ikut acara + simpan bukti transfer, hitung kuota |
| `ClubReviewService.php` | gate keanggotaan + partisipasi, simpan/perbarui ulasan, `refreshRatings`, notifikasi saat disembunyikan |
| `ClubAdminChangeService.php` | ajukan/putuskan perubahan admin, terapkan ke `club_members` dalam transaksi |

Fase A memakai `CommunityService` + `ClubMembershipService` saja; `ClubActivityService`, `ClubReviewService`, dan `ClubAdminChangeService` dikerjakan di Fase B/C. `ClubMembershipService` sudah menangani tunjuk pengurus saat verifikasi (dipakai `ClubCrudController` di T6).

### 6.4 Config (`config/community.php`)
- `routes`: 3 rute contoh (judul, jarak, titik singgah, warna) — sama dengan Draft.
- `focus`: peta slug → label (`semua` → `Semua motor`, …).
- `meet_times`: `['05.30','06.30','07.00','15.00']`.
- `refund_policies`: peta enum → teks Indonesia.
- `aspects`: 4 aspek + label.
- `statement_version`: versi teks pernyataan (disimpan agar perubahan teks tidak mengubah makna persetujuan lama — disimpan di kolom `terms_version` bila dipakai, lihat §11 keputusan I).

### 6.5 Controller API (`app/Http/Controllers/Api/v1/`)
`Community/ClubController.php`, `Community/ClubMembershipController.php`, `Community/ClubActivityController.php`, `Community/ClubReviewController.php`, `Community/ClubManageController.php` (anggota, permintaan, rating, perubahan admin).

### 6.6 Request (`app/Http/Requests/Community/`)
`JoinClubRequest`, `StoreClubRequest`, `StoreClubActivityRequest`, `JoinActivityRequest`, `StoreClubReviewRequest`, `StoreAdminChangeRequest`.

### 6.7 Route (`routes/api.php`)
Publik (di grup publik yang sudah ada):
```php
Route::get('/community/clubs', [ClubController::class, 'index']);
Route::get('/community/clubs/{id}', [ClubController::class, 'show'])->whereNumber('id');
Route::get('/community/clubs/{id}/reviews', [ClubController::class, 'reviews'])->whereNumber('id');
Route::get('/community/activities', [ClubActivityController::class, 'index']); // ?kind=tour|event&club_id=
```
Auth `user_public`:
```php
Route::post('/community/clubs', [ClubController::class, 'store'])->middleware(['feature:theta_komunitas','throttle:5,1,community-club']);
Route::get('/community/my-submissions', [ClubController::class, 'mySubmissions']);
Route::put('/community/clubs/{id}', [ClubController::class, 'update'])->middleware(['feature:theta_komunitas','throttle:20,1,community-submission']);
Route::post('/community/clubs/{id}/withdraw', [ClubController::class, 'withdraw'])->middleware(['feature:theta_komunitas','throttle:20,1,community-submission']);
Route::post('/community/clubs/{id}/join', [ClubMembershipController::class, 'join'])->middleware(['feature:theta_komunitas','throttle:20,1,community-join']);
Route::get('/community/activity-options', [ClubActivityController::class, 'options']);
Route::post('/community/activities', [ClubActivityController::class, 'store'])->middleware(['feature:theta_komunitas','throttle:10,1,community-activity']);
Route::post('/community/activities/{id}/join', [ClubActivityController::class, 'join'])->middleware(['feature:theta_komunitas','throttle:20,1,community-join']);
Route::post('/community/clubs/{id}/reviews', [ClubReviewController::class, 'store'])->middleware(['feature:theta_komunitas','throttle:20,1,community-review']);
Route::get('/community/mine', [ClubController::class, 'mine']);
// kelola klub (admin klub)
Route::get('/community/manage/clubs', [ClubManageController::class, 'clubs']);
Route::get('/community/manage/clubs/{id}/members', [ClubManageController::class, 'members']);
Route::get('/community/manage/clubs/{id}/requests', [ClubManageController::class, 'requests']);
Route::post('/community/manage/clubs/{id}/requests/{member}/approve', [ClubManageController::class, 'approve']);
Route::post('/community/manage/clubs/{id}/requests/{member}/reject', [ClubManageController::class, 'reject']);
Route::post('/community/manage/clubs/{id}/participants/{participant}/approve', [ClubManageController::class, 'approveParticipant']);
Route::post('/community/manage/clubs/{id}/participants/{participant}/reject', [ClubManageController::class, 'rejectParticipant']);
Route::post('/community/manage/clubs/{id}/admin-requests', [ClubManageController::class, 'storeAdminRequest']);
// Bukti transfer: route web bertanda tangan `community.proof` (bukan /api, tanpa token)
```

### 6.8 Admin Backpack (`app/Http/Controllers/Admin/` + `routes/backpack/custom.php`)
Grup `can:can_manage_menu_mobile` (sama seperti kuliner), sidebar grup **Komunitas**:
| CRUD | Fungsi |
|---|---|
| `ClubCrudController` | lihat & ubah status (`pending`→`verified`/`rejected`), catat `verified_by/at`, harga iuran, rekening; tombol `Verifikasi` |
| `ClubMemberCrudController` | daftar anggota per klub, ubah peran, keluarkan |
| `ClubActivityCrudController` | audit acara klub, batalkan (`cancelled`) + alasan, lihat peserta |
| `ClubActivityParticipantCrudController` | antrean peserta `pending` + tombol lihat bukti transfer (signed route) |
| `ClubReviewCrudController` | sembunyikan ulasan (`hidden`) + alasan; hitung ulang rating |
| `ClubAdminChangeRequestCrudController` | setujui/tolak perubahan admin; menerapkan ke `club_members` |

Tambahan: notifikasi kategori baru `Komunitas` (klub diverifikasi/ditolak, permintaan gabung disetujui/ditolak, perubahan admin diputuskan, acara dibatalkan) — sekalian menambah `Komunitas` ke daftar filter kategori di `NotificationsView.vue` dan ikon `categoryIcon`.

---

## 7. PWA — rencana file

| File | Isi |
|---|---|
| `src/views/CommunityView.vue` | Tab 3 segmen (Touring/Klub/Event), tombol `Kelola klub saya`, kartu touring/klub/event, tombol buat acara & daftar klub, segmen tersimpan di query (`?seg=klub`) |
| `src/views/ClubDetailView.vue` | Identitas klub, 4 bar aspek, daftar ulasan, CTA `Tulis ulasan` + `Gabung` (`hide-nav`) |
| `src/views/MyClubView.vue` | Kelola klub: chip pemilih klub, 3 kartu tab (Anggota/Menunggu/Rating), acara klub, admin, riwayat pengajuan, pengaturan (`hide-nav`) |
| `src/views/CreateClubView.vue` | Form daftarkan klub baru (`meta.role: 'consumer'`, `hide-nav`) |
| `src/views/CreateActivityView.vue` | Form buat touring/event (`meta.role: 'consumer'`, `hide-nav`) |
| `src/components/JoinClubSheet.vue` | Sheet gabung klub: ringkasan, 5 butir T&C Draft, 1 checkbox, label progres, layar sukses (`JoinSheet` versi acara menyusul di T8) |
| `src/components/ClubReviewSheet.vue` | Sheet ulasan: pilih acara, 5 baris bintang, teks, kirim |
| `src/components/AdminChangeSheet.vue` | Sheet ajukan perubahan admin |
| `src/components/MonthCalendar.vue` | Kalender rentang tanggal untuk form acara (dipakai ulang bila modul lain butuh) |
| `src/lib/community.js` | `feeText`, `modeText`, `stateBtn`, `initialsOf`, `colorFor(name)`, `formatDateLong` — satu sumber label supaya PWA dan server tidak berbeda |
| `src/router.js` | 5 route baru + hapus `ComingSoonView` untuk `/consumer/komunitas` |
| `src/views/NotificationsView.vue` | tambah kategori `Komunitas` |
| `src/theta-theme.css` | kelas baru berprefix `kom-*` (kartu touring/klub/event, bar aspek, sheet) — **jangan** memakai ulang `.store-*` (itu katalog toko) dan jangan menimpa `.theta-motor-card` |

Pembagian per fase: **Fase A** = `CommunityView.vue` (hanya segmen Klub berisi data; Touring & Event empty state), `ClubDetailView.vue`, `CreateClubView.vue`, `JoinSheet.vue` (varian klub), `MyClubView.vue` (Anggota, Menunggu, Pengaturan), `lib/community.js`, route + CSS. **Fase B** = `CreateActivityView.vue`, `MonthCalendar.vue`, `JoinSheet.vue` (varian acara + bukti transfer), `ClubReviewSheet.vue`. **Fase C** = `AdminChangeSheet.vue`.

Route:
```js
{ path: '/consumer/komunitas', component: CommunityView, meta: { title: 'Komunitas' } },
{ path: '/consumer/komunitas/klub/:id', component: ClubDetailView },
{ path: '/consumer/komunitas/kelola', component: MyClubView, meta: { role: 'consumer' } },
{ path: '/consumer/komunitas/klub-baru', component: CreateClubView, meta: { role: 'consumer' } },
{ path: '/consumer/komunitas/acara-baru', component: CreateActivityView, meta: { role: 'consumer' } },
```

Perbedaan dari Draft yang disengaja (dan alasannya):
- Form daftar klub & form buat acara dibuka sebagai **halaman**, bukan sheet. Di 390×844 sheet berisi 8–10 kontrol + 5 checkbox memaksa scroll ganda dan keyboard menutup setengah layar; sheet tetap dipakai untuk gabung (pendek) dan ulasan.
- Detail acara tidak dibuat sebagai halaman terpisah: Draft memang tidak punya, dan semua informasi (rute, tanggal, biaya, T&C, bukti) sudah ada di sheet gabung.
- `Balas sebagai pengurus` (tab Rating) tidak dirender di rilis pertama — fitur balasan butuh tabel & moderasi sendiri; catatan kakinya tetap ditampilkan (§11 keputusan J).

---

## 8. Kontrak API (detail)

### 8.1 `GET /api/v1/community/clubs?focus=&city=&q=&sort=rating|anggota|baru&page=`
```json
{ "status": "success", "code": 200, "message": "Daftar klub berhasil diambil",
  "data": { "items": [{
      "id": 2, "name": "Theta Riders", "initials": "TR", "avatar_color": "#C25E0A",
      "city": "Padang", "focus": "semua", "focus_label": "Semua motor",
      "meta_text": "Semua motor · Padang · 1 anggota",
      "status": "verified", "badge_label": "✓ TERVERIFIKASI", "badge_tone": "verified",
      "members_count": 1,
      "membership_mode": "open", "mode_text": "langsung gabung",
      "fee_monthly": 0, "fee_text": "Gratis",
      "rating": "baru", "rating_value": null, "reviews_count": 0,
      "my_status": "active", "btn_label": "Anggota ✓", "btn_state": "member",
      "can_manage": true, "is_creator": true
    }], "meta": { "total": 4, "page": 1, "per_page": 20, "last_page": 1, "sort": "rating" } } }
```
Bentuk respons mengikuti modul lain di repo (`items` + `meta`), bukan paginator Laravel langsung. `my_status`/`btn_*`/`can_manage` terisi hanya bila request membawa Bearer token.

### 8.2 `GET /api/v1/community/clubs/{id}`
Identitas klub + `aspects` (`[{key,label,value,width}]`) + `reviews` (maks 5 terbaru, semua berhalaman di `/reviews`) + `my_membership` + `can_manage` (true bila pengguna admin klub) + `rating`, `reviews_count`, `mode_text`, `fee_text`.

### 8.3 `GET /api/v1/community/activities?kind=tour|event&club_id=&include_theta=0&page=`
Kartu: `id, source ('club'|'theta'), join_kind ('activity'|'checkin'), kind, route_title, route_distance_km, stops[], date_label ('SAB 5 DES · 07.00'), duration_text ('1 hari'), organizer ('Klub Maxi Padang'), fee_text, mode_text, quota, participants_count, participants_text ('18/30 peserta'), joined (bool), btn_label, is_mine`. Hanya `published` dan `start_date >= today`.

`source`/`join_kind` ada sejak rilis 1 walau semua baris saat ini `club`/`activity`: ini yang membuat event resmi (`events`) bisa masuk tab Event nanti tanpa mengubah bentuk kartu di PWA. `include_theta=1` mengembalikan blok `theta_events` terpisah dari tabel `events` (default mati sampai layar detail event + UI check-in ada di T11).

### 8.4 `POST /api/v1/community/clubs/{id}/join`
Body `{ agree_terms: true }`. Respons 201 `{status:'active'|'pending', message}`; 409 dobel/penuh; 403 klub belum terverifikasi.

### 8.5 `POST /api/v1/community/activities/{id}/join` (multipart)
Field: `agree_terms`, `agree_safety`, `proof` (file, wajib bila `fee>0`, maks 4 MB, jpg/png/pdf). Respons 201 `{status:'active'|'pending', participants_count}`.

### 8.6 `POST /api/v1/community/clubs` (JSON — tidak ada unggahan di rilis 1)
Field: `name, city, focus, membership_mode, fee_monthly, bank_account, secretary_name, secretary_phone, treasurer_name, treasurer_phone, agree_1..agree_5`. Respons 201 `{id, name, status, status_label, badge_label, badge_tone}` dengan pesan `Pendaftaran klub dikirim. Tjahaja Baru akan memverifikasi.` Error 422 yang sudah dipakai: `Nama klub sudah dipakai.`, `Kamu masih tercatat sebagai ketua {klub}.`, `Isi rekening klub untuk iuran bulanan.`, `Nomor HP {peran} tidak boleh sama dengan nomormu.`, `Nomor HP sekretaris dan bendahara harus berbeda.`, `Centang semua pernyataan pengurus dulu.`

### 8.7 `POST /api/v1/community/activities`
Field: `club_id, kind, route_index|custom_route, title, location, start_date (Y-m-d), end_date, meet_time, quota, registration_mode, fee, bank_account, bank_holder, fee_usage, refund_policy, agree_1..agree_4[, agree_5]`. Respons 201 `{id, date_label, status:'published'}`.

### 8.8 `POST /api/v1/community/clubs/{id}/reviews`
Field: `club_activity_id, rating_overall, rating_org, rating_safety, rating_cost, rating_punctuality, body`. 201 `{id, status:'approved'}`; 403 bukan anggota; 422 belum ikut acara; 409 sudah pernah.

### 8.9 `GET /api/v1/community/manage/clubs` / `.../{id}/members|requests` / `POST .../approve|reject`
`members`: paginator `{name, initials, role, role_label, status, joined_label, motor, attended_count}`.
`requests`: `{member_id, name, what ('Gabung klub'|nama acara), pay_text, has_proof, proof_url (signed, hanya admin), created_label}`.

### 8.10 `POST /api/v1/community/manage/clubs/{id}/admin-requests` (multipart)
Field: `action, role, new_name, new_phone, reason, berita_acara`. Respons 201 `{message:'Diajukan: Ganti Sekretaris Budi · menunggu persetujuan Tjahaja Baru'}`.

Catatan umum: semua respons memakai `ApiResponse` (`status/code/message/data`), semua teks Indonesia dari server (bukan dikarang di klien), dan setiap endpoint tulis membaca `feature:theta_komunitas` supaya bisa dimatikan saat maintenance.

---

## 9. Performa, keamanan, privasi

- **Kuota & keanggotaan:** hitung dengan query agregat, bukan `Collection::count()` penuh; `participants_count`/`members_count` disimpan sebagai cache dan diperbarui di hook.
- **Daftar klub** maks 4–50 baris: satu query + `withCount`, tanpa N+1 untuk rating (kolom cache di `clubs`).
- **Bukti transfer = data sensitif.** Simpan di `storage/app/community-proofs/{user_id}` (disk privat, bukan `public/uploads`), akses lewat route bertanda tangan `temporaryUrl(…, 10 menit)`; `proof_path` tidak pernah diserialisasi ke respons publik.
- **Berita acara perubahan admin** juga privat (memuat nama & tanda tangan pengurus).
- **Otorisasi:** setiap endpoint `manage/*` memeriksa `ClubMember::where(club_id, auth id)->admin()->active()`; jangan percaya `club_id` dari klien.
- **Rate limit:** namespace sendiri (`community-club`, `community-activity`, `community-join`, `community-review`) supaya tidak menambah bucket `global-api` yang sudah 240/menit per user.
- **Privasi anggota:** daftar anggota hanya untuk admin klub (sesuai catatan Draft); API publik tidak mengembalikan nomor HP anggota. Nomor HP hanya dibagikan ke pengurus saat bergabung (sudah dinyatakan di T&C).
- **Notifikasi** memakai `source_type`/`source_id` model terkait, kategori `Komunitas`.
- **Tanpa poin** di rilis pertama: tidak ada `PointService` di alur klub. Bila nanti ditambahkan, pakai `idempotency_key = community_review:{id}`.

---

## 10. Kriteria penerimaan

**Fase A — Klub (T1–T7)**

- [ ] Tab Komunitas menggantikan "segera hadir" dan menampilkan tiga segmen Touring/Klub/Event; segmen aktif tersimpan di URL dan bertahan saat kembali dari detail.
- [ ] Segmen Touring & Event menampilkan empty state + catatan kaki Draft ("Touring diselenggarakan oleh komunitas masing-masing…", "Event berhadiah undian hanya untuk event berizin Kemensos.") sampai Fase B.
- [ ] Kartu klub menampilkan inisial berwarna, badge verifikasi, meta `fokus · kota · N anggota`, rating, iuran bila ada, dan tombol status keanggotaan (`Gabung`/`Menunggu admin`/`Anggota ✓`).
- [ ] Form daftar klub mengikuti urutan & teks Draft (nama, kota, fokus 6 chip, keanggotaan, iuran + rekening, sekretaris & bendahara nama+HP, 5 pernyataan) dan membuat klub `pending`.
- [ ] Klub `pending` hanya terlihat oleh pembuat/pengurusnya dengan badge `MENUNGGU VERIFIKASI TJAHAJA BARU`; publik hanya melihat klub `verified`.
- [ ] Pengurus dengan nomor yang belum terdaftar tidak memblokir pendaftaran; admin melihatnya sebagai "belum punya akun" dan bisa menautkan.
- [ ] Admin Backpack memverifikasi klub dengan cek data manual → klub muncul untuk publik, pengurus ditunjuk, notifikasi `Komunitas` terkirim; tolak → alasan tampil ke pendaftar.
- [ ] Detail klub menampilkan identitas, keanggotaan, 4 bar aspek (kosong sebelum ada ulasan), dan tombol `Gabung`/`Anggota ✓`.
- [ ] Sheet gabung klub menampilkan 5 butir T&C asli Draft + 1 checkbox; `open` langsung `active`, `approval`/beriuran menjadi `pending`.
- [ ] Halaman Kelola klub: tab Anggota (pencarian + peran), tab Menunggu (setujui/tolak), Pengaturan; tab Rating & acara empty state dengan catatan yang jelas.
- [ ] Klub belum terverifikasi → tombol `+ Buat touring atau event` tidak dirender dan API menolak 403.

**Fase B — Acara & ulasan (T8–T9)**

- [ ] Kartu touring menampilkan tanggal, biaya (`Gratis`/`Rp …`), judul rute, `jarak · durasi · oleh klub`, chip titik singgah, `N/Q peserta · mode`, dan tombol sesuai status (`Ikut`/`Terdaftar ✓`/`Menunggu admin`/`Rencanamu`).
- [ ] Form acara memaksa rekening + pemilik + rincian + kebijakan refund saat `Berbayar`, dan tombol menolak terbit sebelum semua pernyataan dicentang.
- [ ] Gabung acara ditolak 409 saat kuota penuh dan saat sudah terdaftar; acara berbayar tanpa bukti ditolak 422; tamu diarahkan ke login.
- [ ] Anggota yang ikut acara selesai bisa mengirim ulasan; yang belum ikut ditolak 422; satu ulasan per acara per anggota (409).
- [ ] Rata-rata 4 aspek & `reviews_count` ter-update setelah ulasan masuk atau disembunyikan.
- [ ] Ulasan yang disembunyikan admin hilang dari rata-rata dan daftar publik; penulis melihat statusnya.

**Lintas fase**

- [ ] Tidak ada nomor rekening/bukti transfer yang bocor di endpoint publik; bukti hanya bisa dibuka lewat signed URL.
- [ ] Event resmi Tjahaja Baru tetap tampil lewat `/events` dan check-in QR-nya tidak berubah.
- [ ] `docs/INTEGRASI-PWA-BACKEND.md` diperbarui (tabel §2.x + pemetaan UI) sebelum Anda menguji.

---

## 11. Keputusan

### 11.1 Sudah disetujui

| # | Keputusan | Konsekuensi teknis |
|---|---|---|
| 1 | **Klub dulu, acara menyusul.** Touring & event butuh klub terverifikasi | Fase A = klub (T1–T7), Fase B = acara & ulasan (T8–T9) |
| 2 | Form **Daftarkan klub baru** + 5 pernyataan pengurus persis Draft | `CreateClubView.vue` mengikuti urutan & teks §1.6 |
| 3 | Verifikasi klub oleh **super admin di Backpack** dengan pengecekan data manual | `ClubCrudController` + tombol verifikasi; teks Draft dipertahankan apa adanya — "Tjahaja Baru memverifikasi klub dan menunjuk ketiga admin ini. Sebelum terverifikasi, klub tampil dengan label menunggu dan belum bisa membuat acara." |
| 4 | Acara klub **tidak memakai check-in QR**; yang boleh ikut adalah pengguna yang mendaftar/berakun di aplikasi | Join wajib login; gate ulasan = peserta acara yang sudah selesai, bukan QR |
| 5 | Ulasan klub: langsung tampil, admin bisa menyembunyikan | `club_reviews.status` default `approved`, aksi `hidden` di Backpack |
| 6 | KTP menyusul; unggahan opsional | Tidak ada field KTP di form klub rilis 1; teks pernyataan 1 disesuaikan (§5.7); unggahan opsional masuk T11 |
| 7 | **Event resmi dipisah** dari acara klub; pintu masuknya disiapkan, tidak dibangun sekarang | Kartu acara memakai kontrak seragam (`source`, `join_kind`), endpoint punya `include_theta` (default mati). Menyalakan butuh layar detail event + UI check-in → T11 |
| 8 | Iuran & biaya acara: transfer manual ke penyelenggara | Rekening sebagai teks + bukti transfer di disk privat; tanpa gateway/invoice/refund otomatis |
| 9 | Tidak ada poin komunitas di rilis 1 | Tidak ada pemanggilan `PointService` di alur klub/acara |
| 10 | **Jarak rute touring (T8): opsi A** — rute contoh berjarak dari config; rute ketik-sendiri pakai kolom `Jarak (km)` opsional yang diisi penyelenggara, tanpa hitung otomatis | `route_distance_km` nullable (1–3000); preset mengisi dari `config('community.routes')`; rute sendiri kosong → kartu menampilkan `Rute dari penyelenggara` (persis Draft). Tidak ada panggilan OSRM/ORS saat runtime, tidak ada API key. Angka referensi OSRM (Padang–Bukittinggi 97 km, Singkarak 78 km, Mandeh 61 km) hanya jadi acuan saat mengisi config |

### 11.2 Rekomendasi yang saya jalankan kecuali Anda bilang lain

| # | Hal | Rekomendasi |
|---|---|---|
| **A** | Pengurus yang nomornya belum punya akun Theta | Pendaftaran **tidak diblokir**: nama+HP disimpan di `clubs.proposed_officers` (`user_public_id: null`), admin melihat badge "belum punya akun" dan bisa menautkan setelah pengguna mendaftar. Ketua selalu = pembuat |
| **B** | Kuota: peserta `pending` memblokir kursi? | **Tidak** — hanya `active` yang menghitung. Risiko over-book sesaat pada acara `approval`; bisa diubah saat T8 bila Anda mau lebih aman |
| **C** | Versi teks pernyataan/T&C | Simpan `terms_version` (mis. `2026-12-1`) di `club_members`, `club_activity_participants`, `club_reviews` agar persetujuan lama tetap terbaca saat teks berubah |
| **D** | `Balas sebagai pengurus` (tab Rating) | Tidak dirender sampai ada tabel balasan; catatan kaki tetap tampil |
| **E** | Data contoh | `CommunityDemoSeeder`: 4 klub seperti Draft + 1 akun uji sebagai ketua Theta Riders; acara contoh ditambahkan di T8. Semua ditandai contoh dan dihapus setelah uji bila Anda minta |

### 11.3 Satu hal yang belum diputuskan

| # | Pertanyaan | Pilihan |
|---|---|---|
| **F** | Setelah event resmi bisa masuk tab Event (T11), tampil sebagai **blok terpisah "Dari Tjahaja Baru"** atau **satu daftar campuran** yang diurutkan tanggal? | **Blok terpisah** (aman: kartu & aksi berbeda, event resmi pakai detail + check-in). Satu daftar campuran bisa dibuat setelah layar detail event ada |

---

## 12. Urutan eksekusi yang diusulkan

1. **T1**: 7 migrasi (6 tabel + seed feature) + 6 model + `config/community.php` + `CommunityDemoSeeder` (4 klub, 1 akun uji ketua).
2. **T2**: `CommunityService` + endpoint baca klub; uji `curl` dengan dan tanpa token.
3. **T3**: `CommunityView.vue` (segmen Klub aktif, Touring/Event empty state) + `ClubDetailView.vue` + CSS `kom-*`; cek di `http://127.0.0.1:8000/app/#/consumer/komunitas` pada lebar 360 dan 390.
4. **T4**: `POST /community/clubs` + `POST /community/clubs/{id}/join` + request & notifikasi; uji 201/403/409/422.
5. **T5**: `CreateClubView.vue` + `JoinSheet.vue` (varian klub) + status tombol di kartu & detail.
6. **T6**: `ClubCrudController` (verifikasi + tunjuk admin) + notifikasi `Komunitas` + filter kategori di `NotificationsView.vue`.
7. **T7**: `MyClubView.vue` (Anggota, Menunggu, Pengaturan; Rating & acara empty state).
8. Uji ujung-ke-ujung Fase A dengan 2 akun nyata (pembuat klub + anggota), bersihkan data uji, perbarui `docs/INTEGRASI-PWA-BACKEND.md`, build PWA → `public/app` + `theta-pwa-build.zip`.
9. Setelah Fase A Anda setujui, lanjut **T8** (acara) lalu **T9** (ulasan); T10–T11 sesuai kebutuhan.

Catatan pengujian: jangan membuat klub/acara uji di data pengguna; pakai `CommunityDemoSeeder` + akun uji, lalu hapus barisnya (termasuk file bukti transfer di disk) dan kembalikan `members_count`/`participants_count` ke 0.

---

## 13. Status implementasi

| Tahap | Status | Catatan |
|---|---|---|
| **Fase A — Klub (rilis 1)** | | |
| T1 — skema, model, config, feature flag, seeder | **Selesai** | Migrasi `2026_12_13_100100`–`100700` (6 tabel + seed `theta_komunitas`), model `Club/ClubMember/ClubActivity/ClubActivityParticipant/ClubReview/ClubAdminChangeRequest`, `config/community.php`, `CommunityDemoSeeder` |
| T2 — API baca klub | **Selesai** | `Services\Community\CommunityService` + `Api\v1\Community\ClubController` (index/show/reviews) + 3 route publik di `routes/api.php`. Teruji: daftar 4 klub, `focus=maxi` → 1, `q=bugis` → 0, detail + 4 aspek kosong, `/reviews` kosong, 404 id tak ada, token → `my_status=active`/`can_manage`, klub `pending` 404 untuk tamu & 200 untuk pembuat |
| T3 — PWA tab Komunitas + detail klub | **Selesai** | `CommunityView.vue` (3 segmen, `?seg=` di URL, kartu klub persis Draft), `ClubDetailView.vue` (identitas, 4 bar aspek, ulasan, `hide-nav`), `lib/community.js`, `community.css`. Terverifikasi 360px: `hScroll` 0, meta tidak terpotong, chip `Anggota ✓` muncul saat login, klub `pending` tampil badge krem untuk pembuat, tamu tidak melihat chip. Tombol `Kelola klub saya` (T7), `+ Daftarkan klub baru` (T5), CTA gabung (T5), `Tulis ulasan` (T9) sengaja belum dirender. Segmen awal dibuka di **Klub** (tab paling kiri, sesuai permintaan Anda) |
| T4 — API daftar klub + gabung klub | **Selesai** | `ClubRegistrationService`, `ClubMembershipService`, `Requests\Community\{StoreClubRequest,JoinClubRequest}`, `ClubController@store`, `ClubMembershipController@join`, 2 route auth (`throttle:5,1` / `20,1`). Teruji: 401 tamu, 422 iuran tanpa rekening / pernyataan kurang / nama duplikat / ketua kedua / nomor HP kembar / HP sendiri, 201 klub `pending` dengan `proposed_officers` (sekretaris tertaut ke akun, bendahara belum), gabung `open` → `active` (count naik, ulang → 409), gabung `approval` → `pending` (count tetap) + notifikasi admin, approve → `active` + notifikasi, klub belum verified → 403, id tak ada → 404. Data uji dibersihkan (`clubs=4`, `members=1`, notifikasi Komunitas 0) |
| T5 — PWA form daftar klub + sheet gabung klub | **Selesai** | `CreateClubView.vue` (klub+kota, 6 chip fokus, keanggotaan, iuran + rekening, ketua = pengguna, sekretaris/bendahara nama+HP, 5 pernyataan, label tombol progres, panel sukses + `Lihat klub`), `JoinClubSheet.vue` (ringkasan, 5 butir T&C Draft, 1 checkbox, label `Centang persetujuan dulu` → `Gabung sekarang`/`Kirim permintaan bergabung`, layar sukses, error server apa adanya), `CommunityView` tombol `+ Daftarkan klub baru` + chip gabung per kartu, `ClubDetailView` CTA gabung + chip `Menunggu verifikasi` untuk klub belum verified, redirect login untuk tamu. Uji 360px: form submit 201 `pending`, gabung `open` → `Anggota ✓` dan `members_count` langsung 2, sheet 360×100% tanpa h-scroll |
| T6 — Backpack verifikasi klub | **Selesai** | `Admin\ClubCrudController` (daftar + filter status/fokus, form edit dengan panel "Data pendaftaran" berisi calon pengurus + status akun, pilihan status, alasan tolak) + `ClubVerificationService` (catat `verified_by/at`, tunjuk pengurus dari `proposed_officers`, notifikasi `Komunitas`) + sidebar "Komunitas → Klub & Verifikasi". **Teruji lewat UI admin sungguhan**: pending → verified menghasilkan `verified_by=58`, 2 baris `club_members` (ketua & sekretaris; bendahara belum punya akun dilewati), `members_count=2`, notifikasi "Klub diverifikasi" + "Kamu ditunjuk sebagai pengurus", klub langsung muncul di daftar publik PWA; pending → rejected menyimpan alasan dan mengirim notifikasi penolakan. Bug yang ketemu: `handle()` membaca `getOriginal('status')` setelah `save()` (selalu sama) — status lama sekarang dibaca controller sebelum simpan |
| T7 — PWA Kelola klub (anggota & menunggu) | **Selesai** | `ClubManageService` + `Api\v1\Community\ClubManageController` (5 endpoint: klub yang dikelola, anggota + cari, permintaan, approve, reject; non-pengurus 403), `MyClubView.vue` (chip pemilih klub, 3 kartu tab Anggota/Menunggu/Rating, daftar anggota + pencarian, setujui/tolak langsung, panel acara & admin & pengaturan), tombol header `Kelola klub saya` di `CommunityView`. Teruji 360px: stats 2/1/★ baru → setujui → 3/0, anggota tampil peran & `hadir 0 acara`, pencarian "Tes" menyaring nama, non-pengurus dapat empty state "Kamu belum mengelola klub", `hScroll` 0, bottom nav hilang |
| T7.1 — pengajuan: lihat status, ubah, batalkan | **Selesai** | `GET /community/my-submissions`, `PUT /community/clubs/{id}`, `POST /community/clubs/{id}/withdraw` (+ `UpdateClubRequest`, status baru `withdrawn`, `guardUniqueName` mengabaikan klub sendiri). PWA: seksi **Pengajuan klub saya** di Kelola (badge status, alasan tolak, `Ubah`/`Batalkan` dengan konfirmasi inline), mode ubah pada `CreateClubView` (`?id=`, pernyataan tidak diulang), banner sukses di detail. **Perbaikan history**: setelah simpan, form diganti `router.replace` ke detail (`?baru=1`/`?diubah=1`) sehingga tombol kembali mendarat di halaman sebelumnya, bukan membuka form lagi. Teruji: ubah kota → detail `?diubah=1` → back ke Kelola; buat klub → detail `?baru=1` → back ke daftar Komunitas; batalkan → status `Ditarik pendaftar` dan boleh daftar lagi |
| **Fase B — Acara (rilis 2)** | | |
| T8 — Acara touring/event + ikut acara | **Selesai** | Backend: `ClubActivityService` + `Api\v1\Community\ClubActivityController` (daftar, opsi form, terbitkan, ikut) + `StoreActivityRequest`/`JoinActivityRequest` + `ClubActivity::route_sub` + `config('community.routes').distance_km`; route publik `GET /community/activities`, auth `GET /community/activity-options`, `POST /community/activities`, `POST /community/activities/{id}/join`; kelola: `requests` kini menggabungkan permintaan gabung klub + pendaftar acara (`type: member|activity`, `proof_url` signed 30 mnt), endpoint `participants/{id}/approve|reject`, `clubs.activities[]` untuk panel Acara klub; route bertanda tangan `GET /community/proof/{participant}` (disk privat, tanpa tanda tangan 403). **Jarak (keputusan §11 no. 10 / opsi A)**: rute contoh mengisi `route_distance_km` dari config; rute sendiri punya kolom `Jarak (km)` opsional; kosong → kartu `Rute dari penyelenggara`. PWA: `CommunityView` tab Touring & Event berisi kartu nyata (kartu touring dengan chip tanggal/biaya/titik singgah, chip status `Ikut`/`Menunggu admin`/`Terdaftar ✓`/`Rencanamu`, strip `Persiapan: cek motor H-3` + `Booking servis`), `+ Buat touring atau event` hanya untuk pengurus klub terverifikasi, `CreateActivityView` (9 seksi Draft, `MonthCalendar` rentang tanggal, stepper kuota ±5, blok berbayar + refund + 5 pernyataan), `JoinActivitySheet` (5 T&C, 2 checkbox, panel pembayaran + unggah bukti, label progres), `MyClubView` panel Acara klub + tombol buat. Setelah terbit form diganti `router.replace` ke daftar `?baru=1` (banner), tombol back tidak membuka form lagi. Teruji 360px: `hScroll` 0, guest → tombol Ikut mengarah login, gabung gratis → `Terdaftar ✓`, gabung berbayar tanpa bukti → 422 `Unggah bukti transfer dulu`, upload bukti via CDP → `Kirim permintaan bergabung` → `Permintaan terkirim`, Kelola setujui → `1/30 peserta`, bukti signed 200 / tanpa tanda tangan 403, non-admin buat acara 403, kuota bukan kelipatan 5 → 422, tamu tidak menerima `bank_account` (hanya pengguna login) dan tidak ada `proof_path` di respons |
| T8.1 — Backpack audit acara & peserta | Belum | `ClubActivityCrudController` + `ClubActivityParticipantCrudController` (lihat daftar acara, batalkan + alasan, antrean peserta, buka bukti transfer) |
| T8.2 — tanggal lengkap, ubah/batal acara, daftar peserta | **Selesai** | **Tanggal**: `ClubActivity::date_label` kini `SEN 22 DES 2026 · 07.00` (kartu touring, kartu event, panel Kelola), `start_label`/`end_label` (`Sen, 22 Des 2026`) di sheet gabung & sheet acara (baris Dari / Sampai). **Form**: blok form dibungkus `.kom-form` (flex kolom, `gap: 10px`) sehingga tombol rute, input rute sendiri, input jarak, label & catatan tidak lagi menempel; semua `.kom-opt`/`.kom-input` lebar penuh sama (290 px di 360). **Ubah/batal/peserta**: `GET /community/activities/{id}/manage` (pembuat saja; `form` untuk prefill, `participants[]` nama + status, `can_edit`, `can_cancel`), `PUT /community/activities/{id}` (validasi sama dengan terbitkan; 409 bila dibatalkan, 422 bila sudah berlangsung), `POST /community/activities/{id}/cancel` (status `cancelled`, peserta `active`/`pending` dapat notifikasi). PWA: `ActivityOwnerSheet` dibuka dari tombol `Rencanamu` (kartu) atau `Kelola` (panel Acara klub): ringkasan Dari/Sampai/Penyelenggara/Biaya/Peserta, daftar nama peserta + status, tombol `Ubah acara` → `CreateActivityView?id=` (terisi otomatis, judul `Ubah acara`, tombol `Simpan perubahan`) dan `Batalkan acara` dengan konfirmasi inline; setelah simpan `router.replace` ke daftar `?diubah=1` (banner "Acara diperbarui"). Teruji: manage acara orang lain 403, update 200 + kartu `0/40 peserta` + banner, update/cancel ulang 409, batal dari UI → peserta dihapus dari daftar & notifikasi terkirim, `hScroll` 0 |
| T9 — Ulasan klub | Belum | |
| **Fase C — Lanjutan** | | |
| T10 — Perubahan admin | Belum | |
| T11 — Event resmi di tab Event, KTP opsional, check-in QR, laporan dana, poin | Belum | opsional |

Data contoh lokal: `php artisan db:seed --class=CommunityDemoSeeder` (4 klub sesuai Draft: Klub Maxi Padang, Theta Riders, Fazzio Ladies Sumbar, Gear Ultima Pekerja, plus 1 touring rute contoh dan 1 event "Kopdar akhir tahun" untuk Theta Riders sejak T8 — tanggal selalu di depan). Ketua Theta Riders memakai `COMMUNITY_DEMO_PHONE` bila diset, kalau tidak pengguna aktif pertama. Jumlah anggota dihitung dari `club_members` dan rating dibiarkan kosong ("baru") — angka 312/540/186/95 dan bintang di prototipe **tidak** disalin karena belum ada acara/ulasan nyata.
