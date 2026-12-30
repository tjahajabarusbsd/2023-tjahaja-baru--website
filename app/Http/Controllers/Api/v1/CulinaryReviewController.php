<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\CulinaryReview;
use App\Services\CulinaryReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ulasan kuliner dari pengguna.
 *
 * POST /culinary/reviews  (multipart, wajib login)
 * GET  /culinary/reviews/mine
 *
 * Semua ulasan masuk sebagai `pending`; Point dan peringkat baru berubah
 * setelah admin menyetujui.
 */
class CulinaryReviewController extends Controller
{
    public function __construct(private CulinaryReviewService $service)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $user = auth()->user();

        if (! $user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        $maxAgeDays = max(0, (int) config('culinary.receipt_max_age_days', 7));
        $maxMenus = (int) config('culinary.max_menu_per_review', 5);

        $request->validate([
            'place_id' => ['nullable', 'integer', 'exists:culinary_places,id'],
            'place_name' => ['nullable', 'string', 'max:150', 'required_without:place_id'],
            'place_address' => ['nullable', 'string', 'max:255'],
            'place_type' => [
                'nullable', 'string',
                Rule::in(array_keys(config('culinary.types', []))),
                'required_without:place_id',
            ],
            'place_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:place_lng'],
            'place_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:place_lat'],

            'receipt' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'receipt_date' => [
                'required', 'date',
                'after_or_equal:' . now()->subDays($maxAgeDays)->toDateString(),
                'before_or_equal:today',
            ],
            'receipt_total' => ['required', 'integer', 'min:1', 'max:100000000'],
            'receipt_merchant' => ['nullable', 'string', 'max:150'],
            'receipt_number' => ['nullable', 'string', 'max:60'],

            'place_ratings' => ['nullable', 'array'],
            'place_ratings.design' => ['nullable', 'integer', 'between:1,5'],
            'place_ratings.service' => ['nullable', 'integer', 'between:1,5'],
            'place_ratings.price' => ['nullable', 'integer', 'between:1,5'],

            'comment' => ['nullable', 'string', 'max:500'],

            'menus' => ['required', 'array', 'min:1', 'max:' . $maxMenus],
            'menus.*.menu_item_id' => ['nullable', 'integer'],
            'menus.*.name' => ['nullable', 'string', 'max:150'],
            'menus.*.rating' => ['required', 'integer', 'between:1,5'],
            'menus.*.price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'menus.*.photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],

            'agree' => ['accepted'],
        ], [
            'place_name.required_without' => 'Pilih tempat makan atau isi nama tempat baru.',
            'place_type.required_without' => 'Pilih jenis tempat makan.',
            'place_lat.required_with' => 'Lokasi tempat tidak lengkap: latitude dan longitude harus dikirim bersamaan.',
            'place_lng.required_with' => 'Lokasi tempat tidak lengkap: latitude dan longitude harus dikirim bersamaan.',
            'receipt.required' => 'Foto struk wajib diunggah.',
            'receipt.image' => 'Foto struk harus berupa gambar.',
            'receipt.max' => 'Ukuran foto struk maksimal 5 MB.',
            'receipt_date.required' => 'Tanggal struk wajib diisi.',
            'receipt_date.after_or_equal' => "Tanggal struk maksimal {$maxAgeDays} hari terakhir.",
            'receipt_date.before_or_equal' => 'Tanggal struk tidak boleh melewati hari ini.',
            'receipt_total.required' => 'Total belanja di struk wajib diisi.',
            'receipt_number.max' => 'Nomor struk maksimal 60 karakter.',
            'menus.required' => 'Minimal satu menu wajib diulas.',
            'menus.min' => 'Minimal satu menu wajib diulas.',
            'menus.max' => "Maksimal {$maxMenus} menu per struk.",
            'menus.*.rating.required' => 'Setiap menu wajib diberi bintang.',
            'menus.*.rating.between' => 'Bintang menu harus 1 sampai 5.',
            'menus.*.photo.max' => 'Ukuran foto makanan maksimal 3 MB.',
            'agree.accepted' => 'Centang pernyataan kejujuran ulasan sebelum mengirim.',
        ]);

        $menuPhotos = [];
        foreach ((array) $request->file('menus', []) as $index => $row) {
            if (is_array($row) && ! empty($row['photo'])) {
                $menuPhotos[$index] = $row['photo'];
            }
        }

        try {
            $result = $this->service->submit($user, $request->all(), $request->file('receipt'), $menuPhotos);
        } catch (\RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), $e->getCode() ?: 422, null);
        }

        $review = $result['review'];

        return ApiResponse::success('Ulasan diterima dan menunggu pengecekan admin.', [
            'review_id' => $review->id,
            'status' => $review->status,
            'status_label' => $review->statusLabel(),
            'estimated_points' => $result['estimated_points'],
            'points_release_note' => 'Point masuk setelah ulasan disetujui admin.',
            'place' => [
                'id' => $review->place->id,
                'name' => $review->place->name,
                'is_verified' => (bool) $review->place->is_verified,
            ],
            'menus' => $review->menus->map(fn ($row) => [
                'name' => $row->menu_name,
                'rating' => $row->rating,
                'price' => $row->price !== null ? $this->rupiah((int) $row->price) : null,
            ])->values(),
        ], 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $user = auth()->user();

        if (! $user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        $perPage = min(20, max(1, (int) $request->query('per_page', 10)));

        $reviews = CulinaryReview::query()
            ->where('user_public_id', $user->id)
            ->with(['place', 'menus'])
            ->latest()
            ->paginate($perPage);

        return ApiResponse::success('Ulasan kuliner Anda berhasil diambil', [
            'items' => collect($reviews->items())->map(fn (CulinaryReview $review) => $this->formatMine($review)),
            'meta' => [
                'total' => $reviews->total(),
                'page' => $reviews->currentPage(),
                'per_page' => $reviews->perPage(),
                'last_page' => $reviews->lastPage(),
            ],
        ]);
    }

    private function formatMine(CulinaryReview $review): array
    {
        $place = $review->place;

        return [
            'id' => $review->id,
            'status' => $review->status,
            'status_label' => $review->statusLabel(),
            'reject_reason' => $review->reject_reason,
            'points_awarded' => $review->points_awarded,
            'points_estimate' => $review->points_awarded > 0
                ? $review->points_awarded
                : $review->pointEstimate(),
            'comment' => $review->comment,
            'receipt_date' => $review->receipt_date?->format('d/m/Y'),
            'created_at' => $review->created_at?->format('d/m/Y H:i'),
            'place' => $place ? [
                'id' => $place->id,
                'name' => $place->name,
                'type' => $place->type,
                'type_label' => $place->typeLabel(),
                'initial' => $place->initial(),
                'color' => $place->color(),
                'is_verified' => (bool) $place->is_verified,
            ] : null,
            'menus' => $review->menus->map(fn ($row) => [
                'name' => $row->menu_name,
                'rating' => $row->rating,
                'price' => $row->price !== null ? $this->rupiah((int) $row->price) : null,
                'photo' => $row->photo_path ? asset($row->photo_path) : null,
            ])->values(),
        ];
    }

    private function rupiah(int $value): string
    {
        return 'Rp ' . number_format($value, 0, ',', '.');
    }
}
