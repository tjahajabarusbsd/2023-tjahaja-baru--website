<?php

namespace App\Services;

use App\Models\CulinaryMenuItem;
use App\Models\CulinaryPlace;
use App\Support\Geo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Pengambilan daftar tempat & menu kuliner untuk API publik.
 *
 * Aturan jarak:
 * - Koordinat pengguna tersedia -> bounding box + haversine, filter radius.
 * - Tempat tanpa koordinat -> distance_km null, hanya ikut saat pencarian
 *   nama (q) dan tidak pernah masuk filter radius.
 */
class CulinaryService
{
    public const SORTS = ['dekat', 'jauh', 'banyak', 'sedikit', 'tinggi', 'rendah'];

    public function defaultRadius(): float
    {
        return (float) config('culinary.radius_default', 20);
    }

    public function maxRadius(): float
    {
        return (float) config('culinary.radius_max', 50);
    }

    /**
     * @return array{rows: Collection, total: int, radius: float, sort: string, has_location: bool}
     */
    public function places(array $filters): array
    {
        $lat = $filters['lat'] ?? null;
        $lng = $filters['lng'] ?? null;
        $q = trim((string) ($filters['q'] ?? ''));
        $hasLocation = $lat !== null && $lng !== null;
        $hasQuery = $q !== '';
        $radius = min((float) ($filters['radius'] ?? $this->defaultRadius()), $this->maxRadius());

        $query = CulinaryPlace::query()
            ->visible()
            ->withMin('menus', 'price');

        if (filled($filters['type'] ?? null)) {
            $query->where('type', $filters['type']);
        }

        if ($hasQuery) {
            $like = '%' . $q . '%';
            $query->where(function (Builder $sub) use ($like) {
                $sub->where('name', 'like', $like)
                    ->orWhere('address', 'like', $like)
                    ->orWhere('kota', 'like', $like);
            });
        }

        if ($hasLocation) {
            $box = Geo::boundingBox((float) $lat, (float) $lng, $radius);

            $query->where(function (Builder $sub) use ($box, $hasQuery) {
                $sub->where(function (Builder $in) use ($box) {
                    $in->whereBetween('latitude', [$box['min_lat'], $box['max_lat']])
                        ->whereBetween('longitude', [$box['min_lng'], $box['max_lng']]);
                });

                // Tempat tanpa titik peta tetap bisa ditemukan lewat nama.
                if ($hasQuery) {
                    $sub->orWhereNull('latitude');
                }
            });
        }

        $rows = $query->get()->map(function (CulinaryPlace $place) use ($lat, $lng) {
            $place->setAttribute('distance_km', $this->distanceFor($place, $lat, $lng));

            return $place;
        });

        if ($hasLocation) {
            $rows = $rows->filter(function (CulinaryPlace $place) use ($radius, $hasQuery) {
                if ($place->distance_km === null) {
                    return $hasQuery;
                }

                return $place->distance_km <= $radius;
            });
        }

        $sort = $this->normalizeSort($filters['sort'] ?? null, $hasLocation);
        $rows = $this->sortPlaces($rows, $sort)->values();

        return [
            'rows' => $rows,
            'total' => $rows->count(),
            'radius' => $radius,
            'sort' => $sort,
            'has_location' => $hasLocation,
        ];
    }

    /**
     * Peringkat menu gabungan dari semua tempat.
     *
     * @return array{rows: Collection, total: int, radius: float, sort: string, has_location: bool}
     */
    public function menus(array $filters): array
    {
        $lat = $filters['lat'] ?? null;
        $lng = $filters['lng'] ?? null;
        $hasLocation = $lat !== null && $lng !== null;
        $radius = min((float) ($filters['radius'] ?? $this->defaultRadius()), $this->maxRadius());

        $query = CulinaryMenuItem::query()
            ->where('is_active', true)
            ->whereHas('place', function (Builder $place) {
                $place->visible();
            })
            ->with('place');

        if (filled($filters['type'] ?? null)) {
            $query->whereHas('place', function (Builder $place) use ($filters) {
                $place->where('type', $filters['type']);
            });
        }

        $rows = $query->get()->map(function (CulinaryMenuItem $menu) use ($lat, $lng) {
            $menu->setAttribute('distance_km', $menu->place
                ? $this->distanceFor($menu->place, $lat, $lng)
                : null);

            return $menu;
        });

        if ($hasLocation) {
            $rows = $rows->filter(fn (CulinaryMenuItem $menu) => $menu->distance_km !== null
                && $menu->distance_km <= $radius);
        }

        $sort = $this->normalizeSort($filters['sort'] ?? null, $hasLocation);
        $rows = $this->sortMenus($rows, $sort)->values();

        return [
            'rows' => $rows,
            'total' => $rows->count(),
            'radius' => $radius,
            'sort' => $sort,
            'has_location' => $hasLocation,
        ];
    }

    /** Urutan jenis tempat + jumlah tempat aktif per jenis. */
    public function types(): array
    {
        $counts = CulinaryPlace::query()
            ->visible()
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $types = collect(config('culinary.types', []))
            ->map(fn (string $label, string $value) => [
                'value' => $value,
                'label' => $label,
                'count' => (int) ($counts[$value] ?? 0),
            ])
            ->values()
            ->all();

        return array_merge([[
            'value' => 'semua',
            'label' => 'Semua',
            'count' => (int) $counts->sum(),
        ]], $types);
    }

    public function distanceFor(CulinaryPlace $place, ?float $lat, ?float $lng): ?float
    {
        if ($lat === null || $lng === null || $place->latitude === null || $place->longitude === null) {
            return null;
        }

        return round(Geo::distanceKm($lat, $lng, (float) $place->latitude, (float) $place->longitude), 2);
    }

    private function normalizeSort(?string $sort, bool $hasLocation): string
    {
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'banyak';

        // Tanpa koordinat pengguna, urutan jarak tidak bermakna.
        if (! $hasLocation && in_array($sort, ['dekat', 'jauh'], true)) {
            return 'banyak';
        }

        return $sort;
    }

    private function sortPlaces(Collection $rows, string $sort): Collection
    {
        return match ($sort) {
            'dekat' => $rows->sortBy(fn (CulinaryPlace $p) => $p->distance_km ?? PHP_INT_MAX),
            'jauh' => $rows->sortByDesc(fn (CulinaryPlace $p) => $p->distance_km ?? -1),
            'sedikit' => $rows->sortBy(fn (CulinaryPlace $p) => [$p->review_count, -(float) $p->rating_avg]),
            'tinggi' => $rows->sortByDesc(fn (CulinaryPlace $p) => [(float) $p->rating_avg, $p->review_count]),
            'rendah' => $rows->sortBy(fn (CulinaryPlace $p) => [(float) $p->rating_avg, -$p->review_count]),
            default => $rows->sortByDesc(fn (CulinaryPlace $p) => [$p->review_count, (float) $p->rating_avg]),
        };
    }

    private function sortMenus(Collection $rows, string $sort): Collection
    {
        return match ($sort) {
            'dekat' => $rows->sortBy(fn (CulinaryMenuItem $m) => $m->distance_km ?? PHP_INT_MAX),
            'jauh' => $rows->sortByDesc(fn (CulinaryMenuItem $m) => $m->distance_km ?? -1),
            'sedikit' => $rows->sortBy(fn (CulinaryMenuItem $m) => [$m->review_count, -(float) $m->rating_avg]),
            'tinggi' => $rows->sortByDesc(fn (CulinaryMenuItem $m) => [(float) $m->rating_avg, $m->review_count]),
            'rendah' => $rows->sortBy(fn (CulinaryMenuItem $m) => [(float) $m->rating_avg, -$m->review_count]),
            default => $rows->sortByDesc(fn (CulinaryMenuItem $m) => [$m->review_count, (float) $m->rating_avg]),
        };
    }
}
