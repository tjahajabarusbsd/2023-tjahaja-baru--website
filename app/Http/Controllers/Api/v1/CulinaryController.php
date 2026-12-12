<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\CulinaryMenuItem;
use App\Models\CulinaryPlace;
use App\Models\CulinaryReview;
use App\Services\CulinaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Katalog kuliner publik: daftar tempat, peringkat menu, detail tempat,
 * dan ulasan yang sudah disetujui. Semua endpoint di sini tanpa login.
 */
class CulinaryController extends Controller
{
    private const ASPECTS = [
        'design' => 'Desain & suasana',
        'service' => 'Pelayanan',
        'price' => 'Harga',
    ];

    public function __construct(private CulinaryService $service)
    {
    }

    /** GET /api/v1/culinary/places */
    public function index(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $result = $this->service->places($filters);

        [$page, $perPage, $items] = $this->paginate($result['rows'], $request);
        $formatted = collect($items)->map(fn (CulinaryPlace $place) => $this->formatPlace($place));

        return ApiResponse::success('Daftar tempat kuliner berhasil diambil', [
            'items' => $formatted,
            'meta' => $this->meta($result, $page, $perPage),
        ]);
    }

    /** GET /api/v1/culinary/menus */
    public function menus(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $result = $this->service->menus($filters);

        [$page, $perPage, $items] = $this->paginate($result['rows'], $request);
        $formatted = collect($items)->map(fn (CulinaryMenuItem $menu) => $this->formatMenu($menu));

        return ApiResponse::success('Peringkat menu berhasil diambil', [
            'items' => $formatted,
            'meta' => $this->meta($result, $page, $perPage),
        ]);
    }

    /** GET /api/v1/culinary/places/{id} */
    public function show(Request $request, int $id): JsonResponse
    {
        $filters = $this->filters($request, false);
        $place = CulinaryPlace::query()->visible()->find($id);

        if (! $place) {
            return ApiResponse::error('Tempat kuliner tidak ditemukan', 404);
        }

        $place->setAttribute(
            'distance_km',
            $this->service->distanceFor($place, $filters['lat'] ?? null, $filters['lng'] ?? null)
        );
        $place->setAttribute('menus_min_price', $place->menus()->where('is_active', true)->min('price'));

        $menus = $place->menus()
            ->where('is_active', true)
            ->orderByDesc('review_count')
            ->orderByDesc('rating_avg')
            ->get();

        $reviews = $place->reviews()
            ->approved()
            ->with(['menus', 'user'])
            ->latest()
            ->limit(5)
            ->get();

        return ApiResponse::success('Detail tempat kuliner berhasil diambil', [
            'place' => array_merge($this->formatPlace($place), [
                'address' => $place->address,
                'kota' => $place->kota,
                'phone' => $place->phone,
                'latitude' => $place->latitude,
                'longitude' => $place->longitude,
                'price_level' => $place->price_level,
                'opening_hours' => $place->opening_hours,
                'aspects' => $this->formatAspects($place),
            ]),
            'menus' => $menus->map(fn (CulinaryMenuItem $menu) => $this->formatMenu($menu, true))->values(),
            'reviews' => $reviews->map(fn (CulinaryReview $review) => $this->formatReview($review))->values(),
            'reviews_total' => $place->reviews()->approved()->count(),
        ]);
    }

    /** GET /api/v1/culinary/places/{id}/reviews */
    public function placeReviews(Request $request, int $id): JsonResponse
    {
        $place = CulinaryPlace::query()->visible()->find($id);

        if (! $place) {
            return ApiResponse::error('Tempat kuliner tidak ditemukan', 404);
        }

        $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $perPage = (int) $request->query('per_page', 10);
        $reviews = $place->reviews()
            ->approved()
            ->with(['menus', 'user'])
            ->latest()
            ->paginate($perPage);

        return ApiResponse::success('Ulasan tempat berhasil diambil', [
            'items' => collect($reviews->items())
                ->map(fn (CulinaryReview $review) => $this->formatReview($review)),
            'meta' => [
                'total' => $reviews->total(),
                'page' => $reviews->currentPage(),
                'per_page' => $reviews->perPage(),
                'last_page' => $reviews->lastPage(),
            ],
        ]);
    }

    /** GET /api/v1/culinary/types */
    public function types(): JsonResponse
    {
        return ApiResponse::success(
            'Jenis tempat kuliner berhasil diambil',
            $this->service->types()
        );
    }

    /**
     * GET /api/v1/culinary/map-resolve?url=...
     *
     * Mengubah link Google Maps (termasuk link pendek maps.app.goo.gl)
     * atau teks "lat, lng" menjadi koordinat. Dipakai form ulasan untuk
     * tempat lokal yang belum terdaftar di OpenStreetMap.
     */
    public function resolveMapLink(Request $request): JsonResponse
    {
        $request->validate([
            'url' => ['required', 'string', 'max:500'],
        ], [
            'url.required' => 'Tempel link Google Maps atau koordinat terlebih dahulu.',
        ]);

        $input = trim((string) $request->query('url'));

        // Terima teks hasil "Bagikan": "Nama Tempat https://maps.app.goo.gl/..."
        if (preg_match('#https?://\S+#i', $input, $urlMatch)) {
            $input = rtrim($urlMatch[0], ').,;]}');
        }

        $parsed = $this->parseMapCoordinates($input);
        if ($parsed) {
            return ApiResponse::success('Koordinat ditemukan', $parsed + [
                'maps_url' => CulinaryPlace::mapsUrlFor($parsed['lat'], $parsed['lng']),
            ]);
        }

        $url = str_starts_with($input, 'http') ? $input : 'https://' . $input;
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        $allowed = in_array($host, [
            'maps.app.goo.gl', 'goo.gl', 'maps.google.com', 'www.google.com',
            'google.com', 'maps.google.co.id', 'www.google.co.id', 'google.co.id',
        ], true) || str_ends_with($host, '.google.com') || str_ends_with($host, '.google.co.id');

        if (! $allowed) {
            return ApiResponse::error(
                'Tautan harus berupa link Google Maps atau teks "lat, lng".',
                422
            );
        }

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(8)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
                    'Accept-Language' => 'id-ID,id;q=0.9,en;q=0.8',
                ])
                ->withOptions([
                    'allow_redirects' => [
                        'max' => 5,
                        'strict' => false,
                        'referer' => false,
                        'protocols' => ['https'],
                    ],
                ])
                ->get($url);

            $finalUrl = (string) ($response->effectiveUri() ?? $url);
            $parsed = $this->parseMapCoordinates($finalUrl)
                ?? $this->parseMapCoordinates($response->body());

            // Halaman consent Google menyimpan tujuan asli di ?continue=...
            if (! $parsed) {
                parse_str((string) parse_url($finalUrl, PHP_URL_QUERY), $query);
                foreach (['continue', 'q', 'query', 'destination'] as $key) {
                    if (! empty($query[$key]) && is_string($query[$key])) {
                        $parsed = $this->parseMapCoordinates($query[$key]);
                        if ($parsed) {
                            break;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            return ApiResponse::error('Tautan tidak bisa dibuka. Salin koordinat dari Google Maps.', 422);
        }

        $finalHost = strtolower((string) parse_url($finalUrl, PHP_URL_HOST));
        if ($parsed && ! (str_ends_with($finalHost, 'google.com') || str_ends_with($finalHost, 'google.co.id') || $finalHost === 'goo.gl')) {
            return ApiResponse::error('Tautan tidak valid.', 422);
        }

        if (! $parsed) {
            return ApiResponse::error(
                'Tautan tidak memuat koordinat. Buka link di Google Maps, lalu salin angka "lat, lng".',
                422
            );
        }

        return ApiResponse::success('Koordinat ditemukan', $parsed + [
            'maps_url' => CulinaryPlace::mapsUrlFor($parsed['lat'], $parsed['lng']),
        ]);
    }

    /**
     * @return array{lat: float, lng: float, name: ?string}|null
     */
    private function parseMapCoordinates(string $text): ?array
    {
        $patterns = [
            '/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/',
            '/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/',
            '/[?&](?:q|ll|query|destination)=(-?\d{1,2}\.\d+),\s*(-?\d{1,3}\.\d+)/i',
            '/^\s*(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/',
        ];

        // Halaman Google kadang mengembalikan URL ter-encode (%21, %2C, ...).
        $decoded = urldecode($text);
        $candidates = $decoded === $text ? [$text] : [$text, $decoded];

        foreach ($candidates as $candidate) {
            foreach ($patterns as $pattern) {
                if (! preg_match($pattern, $candidate, $matches)) {
                    continue;
                }

                $lat = (float) $matches[1];
                $lng = (float) $matches[2];

                if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                    continue;
                }

                $name = null;
                if (preg_match('#/place/([^/@?]+)#', $candidate, $nameMatch)) {
                    $name = trim(urldecode(str_replace('+', ' ', $nameMatch[1])));
                }

                return ['lat' => $lat, 'lng' => $lng, 'name' => $name];
            }
        }

        return null;
    }

    private function filters(Request $request, bool $withSearch = true): array
    {
        $rules = [
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'radius' => ['nullable', 'numeric', 'min:1', 'max:' . $this->service->maxRadius()],
            'type' => ['nullable', Rule::in(array_keys(config('culinary.types', [])))],
            'sort' => ['nullable', Rule::in(CulinaryService::SORTS)],
        ];

        if ($withSearch) {
            $rules['q'] = ['nullable', 'string', 'max:100'];
        }

        $request->validate($rules, [
            'lat.required_with' => 'Lokasi tidak lengkap: latitude dan longitude harus dikirim bersamaan.',
            'lng.required_with' => 'Lokasi tidak lengkap: latitude dan longitude harus dikirim bersamaan.',
            'lat.between' => 'Latitude tidak valid.',
            'lng.between' => 'Longitude tidak valid.',
            'radius.max' => 'Radius maksimal ' . $this->service->maxRadius() . ' km.',
            'type.in' => 'Jenis tempat tidak dikenal.',
            'sort.in' => 'Pilihan urutan tidak dikenal.',
        ]);

        return [
            'lat' => $request->filled('lat') ? (float) $request->query('lat') : null,
            'lng' => $request->filled('lng') ? (float) $request->query('lng') : null,
            'radius' => $request->filled('radius') ? (float) $request->query('radius') : null,
            'type' => $request->query('type'),
            'sort' => $request->query('sort'),
            'q' => $withSearch ? $request->query('q') : null,
        ];
    }

    /**
     * @return array{0: int, 1: int, 2: \Illuminate\Support\Collection}
     */
    private function paginate($rows, Request $request): array
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) $request->query('per_page', 20);
        $perPage = min(50, max(1, $perPage));

        return [$page, $perPage, $rows->forPage($page, $perPage)->values()];
    }

    private function meta(array $result, int $page, int $perPage): array
    {
        return [
            'total' => $result['total'],
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => max(1, (int) ceil($result['total'] / $perPage)),
            'radius_km' => $result['radius'],
            'sort' => $result['sort'],
            'location_source' => $result['has_location'] ? 'device' : 'none',
        ];
    }

    private function formatPlace(CulinaryPlace $place): array
    {
        $priceFrom = $place->menus_min_price !== null ? (int) $place->menus_min_price : null;

        return [
            'id' => $place->id,
            'name' => $place->name,
            'type' => $place->type,
            'type_label' => $place->typeLabel(),
            'initial' => $place->initial(),
            'color' => $place->color(),
            'is_group_partner' => $place->isGroupPartner(),
            'distance_km' => $place->distance_km,
            'rating' => round((float) $place->rating_avg, 2),
            'review_count' => $place->review_count,
            'menu_count' => $place->menu_count,
            'price_from' => $priceFrom,
            'price_from_text' => $priceFrom !== null ? $this->rupiah($priceFrom) : null,
            'kota' => $place->kota,
            'maps_url' => $place->maps_url ?: CulinaryPlace::mapsUrlFor(
                $place->latitude !== null ? (float) $place->latitude : null,
                $place->longitude !== null ? (float) $place->longitude : null
            ),
        ];
    }

    private function formatMenu(CulinaryMenuItem $menu, bool $withPriceNote = false): array
    {
        $place = $menu->place;

        $data = [
            'id' => $menu->id,
            'menu_name' => $menu->name,
            'place' => $place ? [
                'id' => $place->id,
                'name' => $place->name,
                'type' => $place->type,
                'type_label' => $place->typeLabel(),
                'color' => $place->color(),
                'initial' => $place->initial(),
                'distance_km' => $menu->distance_km,
                'maps_url' => $place->maps_url,
            ] : null,
            'price' => $menu->price,
            'price_text' => $menu->price !== null ? $this->rupiah((int) $menu->price) : null,
            'price_verified_at' => $menu->price_verified_at?->format('d/m/Y'),
            'rating' => round((float) $menu->rating_avg, 2),
            'review_count' => $menu->review_count,
            'photo' => $menu->photo_path ? asset($menu->photo_path) : null,
        ];

        if ($withPriceNote) {
            $data['price_note'] = $menu->price !== null
                ? 'Harga terakhir dari struk'
                : 'Belum ada harga';
        }

        return $data;
    }

    private function formatAspects(CulinaryPlace $place): array
    {
        $values = [
            'design' => $place->rating_design,
            'service' => $place->rating_service,
            'price' => $place->rating_price,
        ];

        $aspects = [];
        foreach (self::ASPECTS as $key => $label) {
            $value = $values[$key] !== null ? round((float) $values[$key], 2) : null;
            $aspects[] = [
                'key' => $key,
                'label' => $label,
                'value' => $value,
                'percent' => $value !== null ? (int) round($value / 5 * 100) : null,
            ];
        }

        return $aspects;
    }

    private function formatReview(CulinaryReview $review): array
    {
        $ratings = $review->place_ratings ?: [];
        $menuRatings = $review->menus->pluck('rating')->filter();

        $rating = count($ratings) > 0
            ? round(array_sum($ratings) / count($ratings), 1)
            : ($menuRatings->isNotEmpty() ? round($menuRatings->avg(), 1) : null);

        return [
            'id' => $review->id,
            'user' => $this->maskName($review->user?->name),
            'rating' => $rating,
            'place_ratings' => [
                'design' => $ratings['design'] ?? null,
                'service' => $ratings['service'] ?? null,
                'price' => $ratings['price'] ?? null,
            ],
            'comment' => $review->comment,
            'date' => $review->created_at?->format('d/m/Y'),
            'menus' => $review->menus->map(fn ($row) => [
                'name' => $row->menu_name,
                'rating' => $row->rating,
                'price' => $row->price !== null ? $this->rupiah((int) $row->price) : null,
                'photo' => $row->photo_path ? asset($row->photo_path) : null,
            ])->values(),
        ];
    }

    private function maskName(?string $name): string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return 'Pengguna THETA';
        }

        $parts = array_values(array_filter(preg_split('/\s+/u', $name) ?: []));

        if (count($parts) === 1) {
            return $parts[0];
        }

        return $parts[0] . ' ' . mb_strtoupper(mb_substr($parts[1], 0, 1)) . '.';
    }

    private function rupiah(int $value): string
    {
        return 'Rp ' . number_format($value, 0, ',', '.');
    }
}
