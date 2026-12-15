<?php

namespace App\Services\Identity;

use App\Models\NomorRangka;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManagerStatic as Image;

/**
 * Satu pintu penyimpanan dokumen identitas (KTP, KK, swafoto).
 *
 * Semua berkas berada di disk privat `identity` (storage/app/identity) supaya
 * tidak bisa dibuka lewat URL. Baris lama masih memakai disk `uploads` publik;
 * helper di sini membaca keduanya agar migrasi bisa bertahap.
 */
class IdentityDocumentService
{
    public function diskName(): string
    {
        return (string) config('identity.disk', 'identity');
    }

    public function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    /**
     * Mutator untuk foto KTP/KK motor. Menerima data URI base64 dari form
     * pendaftaran motor, menyimpan ke disk privat, dan mengembalikan path
     * relatif (atau null bila dikosongkan).
     */
    public function syncMotorDocument($value, string $jenis, ?string $current): ?string
    {
        $folder = 'motor/' . $jenis;

        if ($value === null || $value === '') {
            $this->deleteDocument($current);

            return null;
        }

        if (!is_string($value) || !Str::startsWith($value, 'data:image')) {
            // Path yang sudah tersimpan (dipakai admin/migrasi), bukan unggahan baru.
            return $value === '' ? null : $value;
        }

        $path = $this->storeDataUri($value, $folder);

        if ($path === null) {
            return $current;
        }

        if ($path !== $current) {
            $this->deleteDocument($current);
        }

        return $path;
    }

    /** Simpan unggahan (UploadedFile) ke disk privat; mengembalikan path relatif. */
    public function storeUpload(UploadedFile $file, string $folder): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $path = trim($folder, '/') . '/' . Str::uuid() . '.' . $extension;

        $this->disk()->put($path, file_get_contents($file->getRealPath()));

        return $path;
    }

    /**
     * Path absolut berkas lama (`uploads/...`) mengikuti disk `uploads` yang
     * dikonfigurasi. Di cPanel disk itu menunjuk ke public_html/uploads, bukan
     * public_path('uploads'), jadi jangan hardcode public_path().
     */
    public function legacyAbsolutePath(?string $value): ?string
    {
        if (!$value || !Str::startsWith($value, 'uploads/')) {
            return null;
        }

        $relative = Str::replaceFirst('uploads/', '', $value);
        $absolute = Storage::disk('uploads')->path($relative);

        return is_file($absolute) ? $absolute : null;
    }

    /** Hapus berkas dokumen; aman untuk path lama di disk publik maupun baru. */
    public function deleteDocument(?string $value): void
    {
        if (!$value) {
            return;
        }

        if (Str::startsWith($value, 'uploads/')) {
            $absolute = $this->legacyAbsolutePath($value);

            if ($absolute !== null) {
                @unlink($absolute);
            }

            return;
        }

        if ($this->disk()->exists($value)) {
            $this->disk()->delete($value);
        }
    }

    /**
     * Lokasi dokumen motor untuk dibaca admin.
     *
     * @return array{legacy: bool, absolute: string|null, path: string, disk: string|null}|null
     */
    public function motorDocument(NomorRangka $motor, string $jenis): ?array
    {
        $value = $jenis === 'kk' ? $motor->kk : $motor->ktp;

        if (!$value) {
            return null;
        }

        if (Str::startsWith($value, 'uploads/')) {
            $absolute = $this->legacyAbsolutePath($value);

            return $absolute !== null
                ? ['legacy' => true, 'absolute' => $absolute, 'path' => $value, 'disk' => null]
                : null;
        }

        return $this->disk()->exists($value)
            ? ['legacy' => false, 'absolute' => null, 'path' => $value, 'disk' => $this->diskName()]
            : null;
    }

    /** Stream dokumen motor ke response admin. */
    public function motorDocumentResponse(NomorRangka $motor, string $jenis)
    {
        $doc = $this->motorDocument($motor, $jenis);

        abort_if($doc === null, 404, 'Dokumen tidak ditemukan.');

        if ($doc['legacy']) {
            return response()->file($doc['absolute']);
        }

        return $this->disk()->response($doc['path']);
    }

    /** Simpan data URI base64 ke disk privat dan kembalikan path relatif. */
    public function storeDataUri(string $value, string $folder): ?string
    {
        $payload = explode(',', $value, 2)[1] ?? '';
        $binary = base64_decode($payload, true);

        if ($binary === false) {
            return null;
        }

        $image = Image::make($binary);

        $mime = explode(';', substr($value, 5, strpos($value, ';') - 5))[0] ?? 'image/jpeg';
        $extension = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $path = trim($folder, '/') . '/' . Str::uuid() . '.' . $extension;
        $this->disk()->put($path, (string) $image->stream($extension, 90));

        return $path;
    }
}
