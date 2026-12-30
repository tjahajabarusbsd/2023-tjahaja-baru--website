<?php

namespace App\Services;

use App\Models\CulinaryMenuItem;
use App\Models\CulinaryPlace;
use App\Models\CulinaryReview;
use App\Models\CulinaryReviewMenu;
use App\Models\Notification;
use App\Models\UserPublic;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Penerimaan ulasan kuliner berstruk.
 *
 * Prinsip:
 * - Struk disimpan di disk privat; hanya admin yang membukanya (signed route).
 * - Satu struk = satu akun, dicek lewat receipt_hash unik.
 * - Menu belum dibuat di katalog saat submit; pembuatan/penyambungan menu
 *   dilakukan saat admin menyetujui (Tahap T5).
 * - Point dihitung saat approve, bukan saat submit.
 */
class CulinaryReviewService
{
    /**
     * @param  array<int, UploadedFile|null>  $menuPhotos  foto per indeks menu
     * @return array{review: CulinaryReview, estimated_points: int}
     */
    public function submit(UserPublic $user, array $data, UploadedFile $receipt, array $menuPhotos = []): array
    {
        $this->guardDailyLimit($user);

        $place = null;
        if (! empty($data['place_id'])) {
            $place = CulinaryPlace::query()->visible()->find($data['place_id']);

            if (! $place) {
                throw new \RuntimeException('Tempat kuliner tidak ditemukan.', 404);
            }

            if ($place->created_by_user_id && (int) $place->created_by_user_id === (int) $user->id) {
                throw new \RuntimeException('Anda tidak bisa mengulas tempat yang Anda daftarkan sendiri.', 403);
            }
        }

        $placeRatings = $this->normalizePlaceRatings($data['place_ratings'] ?? null);
        $menuRows = $this->resolveMenus($place, $data['menus'] ?? []);

        $merchant = trim((string) ($data['receipt_merchant'] ?? ''))
            ?: ($place?->name ?? (string) ($data['place_name'] ?? ''));

        $receiptDate = (string) $data['receipt_date'];
        $receiptTotal = (int) $data['receipt_total'];
        $receiptNumber = $this->normalizeReceiptNumber($data['receipt_number'] ?? null);
        $receiptPhash = $this->perceptualHash($receipt);
        $hash = $this->receiptHash($receipt, $merchant, $receiptDate, $receiptTotal);

        if (CulinaryReview::where('receipt_hash', $hash)->exists()) {
            throw new \RuntimeException('Struk sudah pernah digunakan.', 409);
        }

        if ($receiptPhash !== null && $this->hasSimilarPhash($receiptPhash)) {
            throw new \RuntimeException('Struk sudah pernah digunakan.', 409);
        }

        if ($receiptNumber !== null && $this->hasDuplicateReceiptNumber($receiptNumber, $merchant)) {
            throw new \RuntimeException('Struk sudah pernah digunakan.', 409);
        }

        $receiptDisk = config('culinary.receipt_disk', 'local');
        $receiptPath = $receipt->store('culinary-receipts/' . $user->id, $receiptDisk);

        if (! $receiptPath) {
            throw new \RuntimeException('Foto struk gagal disimpan. Coba lagi.', 422);
        }

        $storedPhotos = [];

        try {
            $review = DB::transaction(function () use (
                $user,
                $data,
                $place,
                $placeRatings,
                $menuRows,
                $menuPhotos,
                $merchant,
                $receiptDate,
                $receiptTotal,
                $receiptNumber,
                $receiptPhash,
                $hash,
                $receiptPath,
                &$storedPhotos
            ) {
                if (! $place) {
                    $lat = isset($data['place_lat']) ? (float) $data['place_lat'] : null;
                    $lng = isset($data['place_lng']) ? (float) $data['place_lng'] : null;

                    $place = CulinaryPlace::create([
                        'name' => trim((string) $data['place_name']),
                        'type' => $data['place_type'],
                        'address' => $data['place_address'] ?? null,
                        'latitude' => $lat,
                        'longitude' => $lng,
                        'maps_url' => CulinaryPlace::mapsUrlFor($lat, $lng),
                        'source' => 'user',
                        'is_active' => true,
                        'is_verified' => false,
                        'created_by_user_id' => $user->id,
                    ]);
                }

                $review = CulinaryReview::create([
                    'user_public_id' => $user->id,
                    'place_id' => $place->id,
                    'receipt_path' => $receiptPath,
                    'receipt_hash' => $hash,
                    'receipt_date' => $receiptDate,
                    'receipt_total' => $receiptTotal,
                    'receipt_merchant_name' => $merchant,
                    'receipt_number' => $receiptNumber,
                    'receipt_phash' => $receiptPhash,
                    'place_ratings' => $placeRatings,
                    'comment' => $data['comment'] ?? null,
                    'status' => 'pending',
                    'ocr_status' => 'none',
                    'agreed_at' => now(),
                    'terms_version' => config('culinary.terms_version', 'v1'),
                ]);

                foreach ($menuRows as $index => $row) {
                    $photoPath = null;
                    $photo = $menuPhotos[$index] ?? null;

                    if ($photo) {
                        $stored = $photo->store('culinary/' . $user->id, 'uploads');

                        if ($stored) {
                            $photoPath = 'uploads/' . $stored;
                            $storedPhotos[] = $photoPath;
                        }
                    }

                    CulinaryReviewMenu::create([
                        'review_id' => $review->id,
                        'menu_item_id' => $row['menu_item_id'],
                        'menu_name' => $row['menu_name'],
                        'menu_name_key' => $row['menu_name_key'],
                        'price' => $row['price'],
                        'rating' => $row['rating'],
                        'photo_path' => $photoPath,
                        'price_changed' => $row['price_changed'],
                    ]);
                }

                return $review;
            });
        } catch (\Throwable $e) {
            Storage::disk($receiptDisk)->delete($receiptPath);

            foreach ($storedPhotos as $path) {
                Storage::disk('uploads')->delete(Str::replaceFirst('uploads/', '', $path));
            }

            throw $e;
        }

        Notification::create([
            'user_public_id' => $user->id,
            'source_type' => CulinaryReview::class,
            'source_id' => $review->id,
            'category' => 'Kuliner',
            'title' => 'Ulasan kuliner diterima',
            'description' => 'Ulasan di ' . $review->place?->name
                . ' sedang dicek. Point masuk setelah disetujui.',
            'is_read' => false,
        ]);

        $review->load(['menus', 'place']);

        return [
            'review' => $review,
            'estimated_points' => $review->pointEstimate(),
        ];
    }

    private function guardDailyLimit(UserPublic $user): void
    {
        $limit = (int) config('culinary.max_reviews_per_day', 5);

        $today = CulinaryReview::where('user_public_id', $user->id)
            ->whereDate('created_at', now()->toDateString())
            ->count();

        if ($today >= $limit) {
            throw new \RuntimeException("Batas {$limit} ulasan per hari sudah tercapai. Coba lagi besok.", 429);
        }
    }

    /**
     * Aspek tempat harus lengkap (3) atau kosong sama sekali.
     *
     * @return array{design:int,service:int,price:int}|null
     */
    private function normalizePlaceRatings($ratings): ?array
    {
        if (! is_array($ratings) || $ratings === []) {
            return null;
        }

        $normalized = [];
        foreach (['design', 'service', 'price'] as $key) {
            $value = $ratings[$key] ?? null;

            if ($value === null || $value === '') {
                throw new \RuntimeException('Lengkapi ketiga aspek ulasan tempat, atau kosongkan semuanya.', 422);
            }

            $value = (int) $value;
            if ($value < 1 || $value > 5) {
                throw new \RuntimeException('Nilai aspek tempat harus 1 sampai 5.', 422);
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }

    /**
     * @return array<int, array{menu_item_id:?int, menu_name:string, menu_name_key:string, price:?int, rating:int, price_changed:bool}>
     */
    private function resolveMenus(?CulinaryPlace $place, array $menus): array
    {
        if (count($menus) < 1 || count($menus) > (int) config('culinary.max_menu_per_review', 5)) {
            throw new \RuntimeException(
                'Jumlah menu harus 1 sampai ' . config('culinary.max_menu_per_review', 5) . '.',
                422
            );
        }

        $rows = [];
        $seen = [];

        foreach ($menus as $menu) {
            $item = null;
            $itemId = isset($menu['menu_item_id']) ? (int) $menu['menu_item_id'] : null;

            if ($itemId) {
                $item = CulinaryMenuItem::query()
                    ->where('place_id', $place?->id)
                    ->find($itemId);

                if (! $item) {
                    throw new \RuntimeException('Menu yang dipilih tidak ada di tempat ini.', 422);
                }
            }

            $name = $item ? $item->name : trim((string) ($menu['name'] ?? ''));

            if ($name === '') {
                throw new \RuntimeException('Nama menu wajib diisi.', 422);
            }

            $key = CulinaryMenuItem::normalizeName($name);
            if (isset($seen[$key])) {
                throw new \RuntimeException('Menu yang sama tidak boleh diulas dua kali dalam satu struk.', 422);
            }
            $seen[$key] = true;

            $rating = (int) ($menu['rating'] ?? 0);
            if ($rating < 1 || $rating > 5) {
                throw new \RuntimeException('Setiap menu wajib diberi bintang 1 sampai 5.', 422);
            }

            $price = isset($menu['price']) && $menu['price'] !== '' ? (int) $menu['price'] : null;

            $rows[] = [
                'menu_item_id' => $item?->id,
                'menu_name' => $name,
                'menu_name_key' => $key,
                'price' => $price,
                'rating' => $rating,
                'price_changed' => $item !== null
                    && $price !== null
                    && $item->price !== null
                    && (int) $item->price !== $price,
            ];
        }

        return $rows;
    }

    /** Gabungan isi file + data struk agar struk yang sama tidak bisa dipakai dua kali. */
    private function receiptHash(UploadedFile $receipt, string $merchant, string $date, int $total): string
    {
        return hash('sha256', implode('|', [
            hash_file('sha256', $receipt->getRealPath()),
            $this->merchantKey($merchant),
            $date,
            (string) $total,
        ]));
    }

    private function merchantKey(?string $merchant): string
    {
        $key = mb_strtolower(trim((string) $merchant));
        $key = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $key) ?? $key;
        $key = preg_replace('/\s+/u', ' ', $key) ?? $key;

        return trim($key);
    }

    public function normalizeReceiptNumber(?string $number): ?string
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $number));

        return $normalized === '' ? null : substr($normalized, 0, 60);
    }

    /** dHash 64-bit (9x8 grayscale) menjadi 16 karakter hex. */
    public function perceptualHash(UploadedFile $receipt): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        try {
            $bytes = file_get_contents($receipt->getRealPath());
            $src = $bytes !== false ? @imagecreatefromstring($bytes) : false;

            if (! $src) {
                return null;
            }

            $width = 9;
            $height = 8;
            $dst = imagecreatetruecolor($width, $height);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, imagesx($src), imagesy($src));

            $hex = '';
            for ($y = 0; $y < 8; $y++) {
                $bits = '';
                for ($x = 0; $x < 8; $x++) {
                    $bits .= $this->grayAt($dst, $x, $y) > $this->grayAt($dst, $x + 1, $y) ? '1' : '0';
                }
                $hex .= str_pad(dechex((int) bindec($bits)), 2, '0', STR_PAD_LEFT);
            }

            imagedestroy($src);
            imagedestroy($dst);

            return strtolower($hex);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function grayAt($image, int $x, int $y): int
    {
        $rgb = imagecolorat($image, $x, $y);
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;

        return (int) round(0.299 * $r + 0.587 * $g + 0.114 * $b);
    }

    public function hammingPhash(string $a, string $b): int
    {
        $len = min(strlen($a), strlen($b));
        $lookup = [0, 1, 1, 2, 1, 2, 2, 3, 1, 2, 2, 3, 2, 3, 3, 4];
        $distance = 0;

        for ($i = 0; $i < $len; $i++) {
            $xa = @hexdec($a[$i]);
            $xb = @hexdec($b[$i]);
            if ($xa === false || $xb === false) {
                return 64;
            }
            $distance += $lookup[((int) $xa) ^ ((int) $xb)] ?? 4;
        }

        return $distance;
    }

    private function hasSimilarPhash(string $phash): bool
    {
        $rows = CulinaryReview::whereNotNull('receipt_phash')->pluck('receipt_phash');

        foreach ($rows as $existing) {
            if ($this->hammingPhash($phash, (string) $existing) <= 5) {
                return true;
            }
        }

        return false;
    }

    private function hasDuplicateReceiptNumber(string $receiptNumber, string $merchant): bool
    {
        $merchantKey = $this->merchantKey($merchant);
        $rows = CulinaryReview::where('receipt_number', $receiptNumber)->get(['receipt_merchant_name']);

        foreach ($rows as $row) {
            if ($this->merchantKey($row->receipt_merchant_name) === $merchantKey) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kandidat duplikat untuk ditampilkan sebagai peringatan di layar admin.
     * Keputusan akhir tetap manual tanpa OCR.
     */
    public function possibleDuplicates(CulinaryReview $review)
    {
        $merchantKey = $this->merchantKey($review->receipt_merchant_name);
        $date = $review->receipt_date?->toDateString();
        $rows = CulinaryReview::where('id', '!=', $review->id)
            ->latest('id')
            ->limit(300)
            ->get(['id', 'status', 'receipt_number', 'receipt_phash', 'receipt_merchant_name', 'receipt_date', 'receipt_total']);

        return $rows->filter(function ($row) use ($review, $merchantKey, $date) {
            if ($review->receipt_number && $row->receipt_number
                && $row->receipt_number === $review->receipt_number
                && $this->merchantKey($row->receipt_merchant_name) === $merchantKey) {
                return true;
            }

            if ($review->receipt_phash && $row->receipt_phash
                && $this->hammingPhash((string) $review->receipt_phash, (string) $row->receipt_phash) <= 5) {
                return true;
            }

            return $date && $row->receipt_date
                && $row->receipt_date->toDateString() === $date
                && (int) $row->receipt_total === (int) $review->receipt_total
                && $this->merchantKey($row->receipt_merchant_name) === $merchantKey;
        })->values();
    }
}
