<?php

namespace App\Services\Community;

use App\Models\Club;
use App\Models\ClubMember;
use App\Models\ClubReview;
use App\Models\UserPublic;
use Illuminate\Support\Collection;

/**
 * Pembacaan data klub komunitas untuk API publik.
 *
 * Aturan:
 * - Daftar hanya berisi klub `verified`.
 * - Detail klub yang belum terverifikasi hanya boleh dilihat pembuat dan
 *   pengurusnya (dipakai halaman Kelola); pengguna lain mendapat 404.
 * - Ulasan selalu difilter `approved` (post-moderation).
 */
class CommunityService
{
    public const SORTS = ['rating', 'anggota', 'baru'];

    public const DEFAULT_SORT = 'rating';

    /**
     * @return array{rows: Collection, total: int, sort: string}
     */
    public function clubs(array $filters): array
    {
        $sort = $filters['sort'] ?? self::DEFAULT_SORT;

        $query = Club::query()
            ->verified()
            ->ofFocus($filters['focus'] ?? null)
            ->inCity($filters['city'] ?? null)
            ->search($filters['q'] ?? null);

        match ($sort) {
            'anggota' => $query->orderByDesc('members_count')->orderBy('name'),
            'baru' => $query->orderByDesc('created_at')->orderByDesc('id'),
            // Klub tanpa ulasan diletakkan di belakang, lalu jumlah anggota.
            default => $query
                ->orderByRaw('rating_overall IS NULL')
                ->orderByDesc('rating_overall')
                ->orderByDesc('members_count')
                ->orderBy('name'),
        };

        // Hitung total sebelum `get()` supaya tidak memakai limit apa pun.
        $total = (clone $query)->count();

        return [
            'rows' => $query->get(),
            'total' => $total,
            'sort' => $sort,
        ];
    }

    /**
     * Ulasan yang tampil di halaman detail klub.
     *
     * @return array{rows: Collection, total: int}
     */
    public function reviews(Club $club, ?UserPublic $user = null): array
    {
        $query = $club->reviews()
            ->where(function ($outer) use ($user) {
                $outer->where('status', ClubReview::STATUS_APPROVED);

                if ($user) {
                    // Penulis tetap bisa melihat ulasannya sendiri walau disembunyikan.
                    $outer->orWhere(function ($mine) use ($user) {
                        $mine->where('user_public_id', $user->id)
                            ->where('status', 'hidden');
                    });
                }
            })
            ->with(['user', 'activity'])
            ->latest();

        return [
            'rows' => $query->get(),
            'total' => (clone $query)->count(),
        ];
    }

    /** Keanggotaan pengguna pada klub ini (null bila tamu/bukan anggota). */
    public function membership(Club $club, ?UserPublic $user): ?ClubMember
    {
        if (! $user) {
            return null;
        }

        return $club->members()
            ->where('user_public_id', $user->id)
            ->first();
    }

    public function canManage(Club $club, ?UserPublic $user): bool
    {
        return $club->isManagedBy($user);
    }

    /**
     * Klub yang diajukan pengguna (T7.1) — termasuk yang masih pending,
     * ditolak, atau ditarik, supaya statusnya tetap bisa dilihat.
     *
     * @return Collection<int, Club>
     */
    public function mySubmissions(UserPublic $user): Collection
    {
        return Club::query()
            ->where('created_by', $user->id)
            ->orderByDesc('id')
            ->get();
    }

    /** Pembuat klub atau pengurus boleh melihat klub yang belum verified. */
    public function canView(Club $club, ?UserPublic $user): bool
    {
        if ($club->isVerified()) {
            return true;
        }

        if (! $user) {
            return false;
        }

        return (int) $club->created_by === (int) $user->id || $this->canManage($club, $user);
    }
}
