# THETA PWA

Frontend PWA untuk konsumen dan kasir THETA. Memakai API Laravel yang sama dengan aplikasi Flutter.

## Stack

- Vue 3 + Vite
- `qr-scanner` untuk kamera dan decode QR
- `qrcode.vue` untuk menampilkan QR voucher konsumen
- Service worker + manifest PWA

## Menjalankan di lokal

Terminal 1 — backend:

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

Terminal 2 — PWA:

```bash
cd pwa
npm install
npm run dev
```

Buka:

```text
http://localhost:5173/app/#/
```

Halaman pertama adalah beranda. Login dibuka dari tombol **Masuk** atau saat mengakses Scan/Voucher.

Vite mem-proxy `/api` ke `http://127.0.0.1:8000`.

## Build produksi

```bash
cd pwa
npm run build
```

Hasil build masuk ke `public/app`. Setelah itu buka:

```text
http://127.0.0.1:8000/app/
```

Halaman pertama adalah beranda publik. Login tersedia dari tombol **Masuk** di header dan dari guard Scan/Voucher.

Laravel route `/app` sudah disiapkan di `routes/web.php`.

## Kamera

Kamera browser hanya berjalan di:

- `https://`
- `http://localhost`
- `http://127.0.0.1`

Jika dibuka dari HP memakai IP LAN, gunakan HTTPS atau browser yang mengizinkan kamera pada origin tersebut. Jangan memakai `127.0.0.1` dari HP karena itu mengarah ke HP sendiri.

## Akun kasir

Login kasir memakai email atau nomor HP dari tabel `users`, dengan syarat:

- `merchant_id` terisi,
- merchant aktif,
- role `merchant_admin` atau `admin`.

Endpoint baru:

```text
POST /api/v1/auth/merchant-login
Body: { "login": "email-atau-nomor", "password": "..." }
```

## PWA

- `public/manifest.webmanifest`
- `public/sw.js`
- Service worker hanya didaftarkan pada build produksi.
- API `/api/*` tidak di-cache.

## Catatan keamanan

Untuk POC ini token disimpan di `localStorage`. Sebelum produksi, pindahkan autentikasi ke cookie HttpOnly/Sanctum agar tidak rentan XSS.
