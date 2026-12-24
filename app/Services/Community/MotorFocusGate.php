<?php

namespace App\Services\Community;

use App\Models\Category;
use App\Models\Club;
use App\Models\NomorRangka;
use App\Models\UserPublic;

/**
 * Gate fokus motor untuk gabung klub.
 *
 * `nomor_rangkas` tidak punya kolom kategori. Kategori diturunkan dari
 * `nama_model` (terisi setelah admin memverifikasi motor dari database
 * penjualan) memakai `Category::matchCategoryByModelName()` yang juga
 * dipakai fitur Aksesoris, lalu dipetakan ke slug fokus klub lewat
 * `config('community.focus_category_map')` (`daily` = kategori `matic`).
 *
 * Aturan (disetujui 24 Des 2026):
 * - Klub fokus `semua` -> tanpa syarat.
 * - Fokus lain -> pengguna wajib punya minimal satu motor `verified`
 *   yang kategorinya cocok. Belum punya motor / beda kategori / model tidak
 *   dikenali -> ditolak dengan pesan spesifik.
 * - Pengurus yang ditunjuk admin & pembuat klub tidak melewati gate ini.
 */
class MotorFocusGate
{
    /** @var array<int, array<int, array<string, mixed>>> */
    private array $motorsCache = [];

    /** Slug fokus klub (maxi/classy/sport/daily/moped) dari nama model; null bila tak dikenali. */
    public function focusSlugForModel(?string $namaModel): ?string
    {
        $category = $this->categoryForModel($namaModel);

        return $category ? $this->slugForCategory($category) : null;
    }

    /** Kategori katalog untuk nama model; null bila model di luar keyword mapping. */
    public function categoryForModel(?string $namaModel): ?Category
    {
        $namaModel = trim((string) $namaModel);

        if ($namaModel === '') {
            return null;
        }

        return Category::matchCategoryByModelName($namaModel);
    }

    /**
     * Motor terverifikasi milik pengguna + kategori turunannya.
     * Di-cache per pengguna supaya daftar klub tidak menembak query berulang.
     */
    public function motorsFor(?UserPublic $user): array
    {
        if (! $user) {
            return [];
        }

        if (isset($this->motorsCache[$user->id])) {
            return $this->motorsCache[$user->id];
        }

        $motors = NomorRangka::query()
            ->where('user_public_id', $user->id)
            ->where('status_verifikasi', 'verified')
            ->whereNotNull('nama_model')
            ->where('nama_model', '!=', '')
            ->orderBy('id')
            ->get(['id', 'nama_model'])
            ->map(function (NomorRangka $motor) {
                $category = $this->categoryForModel($motor->nama_model);
                $slug = $category ? $this->slugForCategory($category) : null;

                return [
                    'nama_model' => (string) $motor->nama_model,
                    'focus' => $slug,
                    'focus_label' => $slug
                        ? (string) config('community.focus.' . $slug, ucfirst($slug))
                        : null,
                    'category_label' => $category?->name,
                ];
            })
            ->all();

        return $this->motorsCache[$user->id] = $motors;
    }

    /**
     * @return array{required: bool, ok: bool|null, rule_text: string|null, message: string|null, motors: array<int, array<string, mixed>>}
     */
    public function eligibility(Club $club, ?UserPublic $user): array
    {
        $focus = (string) $club->focus;

        if ($focus === 'semua') {
            return [
                'required' => false,
                'ok' => true,
                'rule_text' => null,
                'message' => null,
                'hint' => null,
                'motors' => [],
            ];
        }

        $focusLabel = (string) config('community.focus.' . $focus, ucfirst($focus));
        $ruleText = 'Khusus motor ' . $focusLabel;

        // Tamu: belum bisa dinilai; PWA mengarahkan ke login dulu.
        if (! $user) {
            return [
                'required' => true,
                'ok' => null,
                'rule_text' => $ruleText,
                'message' => null,
                'hint' => null,
                'motors' => [],
            ];
        }

        $rows = array_map(
            fn (array $motor) => $motor + ['cocok' => $motor['focus'] === $focus],
            $this->motorsFor($user)
        );

        $ok = in_array(true, array_column($rows, 'cocok'), true);
        $allUnrecognised = $rows !== [] && array_filter($rows, fn (array $row) => $row['focus'] !== null) === [];

        return [
            'required' => true,
            'ok' => $ok,
            'rule_text' => $ruleText,
            'message' => $ok ? null : $this->blockedMessage($focusLabel, $rows),
            'hint' => (! $ok && $allUnrecognised) ? 'Kategori motor belum dikenali — hubungi admin.' : null,
            'motors' => $rows,
        ];
    }

    private function slugForCategory(Category $category): ?string
    {
        $categoryKey = strtolower((string) $category->name);

        foreach ((array) config('community.focus_category_map', []) as $focus => $mappedCategory) {
            if (strtolower((string) $mappedCategory) === $categoryKey) {
                return (string) $focus;
            }
        }

        return null;
    }

    private function blockedMessage(string $focusLabel, array $rows): string
    {
        $head = 'Klub ini khusus motor ' . $focusLabel . '.';

        if ($rows === []) {
            return $head . ' Daftarkan dan verifikasi motor ' . $focusLabel . ' dulu.';
        }

        $list = array_map(function (array $row) {
            $label = $row['focus_label'] ?? 'kategori belum dikenali';

            return $row['nama_model'] . ' (' . $label . ')';
        }, $rows);

        $message = $head . ' Motor terdaftarmu: ' . implode(', ', $list) . '.';

        return $message;
    }
}
