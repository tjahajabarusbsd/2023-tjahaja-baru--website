<?php

namespace App\Services\Community;

use App\Models\Club;
use App\Models\ClubActivity;
use App\Models\ClubActivityParticipant;
use App\Models\ClubMember;
use App\Models\ClubReview;
use App\Models\Notification;
use App\Models\UserPublic;
use App\User;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Ulasan klub (T9).
 *
 * Gate (Draft): anggota aktif klub, peserta aktif acara klub yang sudah
 * selesai, dan sudah tercatat hadir lewat check-in QR acara klub.
 * Ulasan langsung tampil (approved); admin Backpack hanya bisa
 * menyembunyikan/menampilkan kembali + catatan, tidak menghapus.
 */
class ClubReviewService
{
    public const EDIT_DAYS = 7;

    /** Apakah pengguna anggota aktif klub. */
    public function isActiveMember(Club $club, UserPublic $user): bool
    {
        return ClubMember::query()
            ->where('club_id', $club->id)
            ->where('user_public_id', $user->id)
            ->where('status', ClubMember::STATUS_ACTIVE)
            ->exists();
    }

    /** Acara selesai yang diikuti & sudah check-in QR oleh pengguna. */
    public function eligibleActivities(Club $club, UserPublic $user): Collection
    {
        return ClubActivity::query()
            ->where('club_id', $club->id)
            ->where('status', 'published')
            ->whereDate('end_date', '<', now()->toDateString())
            ->whereHas('participants', function ($query) use ($user) {
                $query->where('user_public_id', $user->id)
                    ->where('status', ClubActivityParticipant::STATUS_ACTIVE)
                    ->whereNotNull('checked_in_at');
            })
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();
    }

    /** Apakah pengguna masih punya acara selesai yang bisa diulas. */
    public function canReview(Club $club, ?UserPublic $user): bool
    {
        if (! $user || ! $this->isActiveMember($club, $user)) {
            return false;
        }

        $reviewed = ClubReview::query()
            ->where('club_id', $club->id)
            ->where('user_public_id', $user->id)
            ->pluck('club_activity_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->eligibleActivities($club, $user)
            ->reject(fn (ClubActivity $activity) => in_array((int) $activity->id, $reviewed, true))
            ->isNotEmpty();
    }

    /** Apakah pengguna punya ulasan yang masih bisa diubah (≤ 7 hari). */
    public function myReviewEditable(Club $club, ?UserPublic $user): bool
    {
        if (! $user) {
            return false;
        }

        return ClubReview::query()
            ->where('club_id', $club->id)
            ->where('user_public_id', $user->id)
            ->where('created_at', '>=', now()->subDays(self::EDIT_DAYS))
            ->exists();
    }

    /**
     * Opsi sheet tulis ulasan: acara selesai yang belum diulas + ulasan
     * milik pengguna (termasuk yang sedang disembunyikan).
     *
     * @throws RuntimeException
     */
    public function options(Club $club, UserPublic $user): array
    {
        if (! $this->isActiveMember($club, $user)) {
            throw new RuntimeException('Ulasan hanya untuk anggota klub.', 403);
        }

        $reviews = ClubReview::query()
            ->where('club_id', $club->id)
            ->where('user_public_id', $user->id)
            ->with('activity')
            ->orderByDesc('id')
            ->get();

        $reviewedIds = $reviews->pluck('club_activity_id')->map(fn ($id) => (int) $id)->all();

        $activities = $this->eligibleActivities($club, $user)
            ->reject(fn (ClubActivity $activity) => in_array((int) $activity->id, $reviewedIds, true))
            ->map(function (ClubActivity $activity) {
                $title = $activity->route_title ?: 'Acara klub';
                $dateLabel = $activity->start_date
                    ? mb_strtoupper($activity->start_date->copy()->locale('id')->isoFormat('ddd D MMM'))
                    : '';

                return [
                    'id' => $activity->id,
                    'title' => $title,
                    'date_label' => $dateLabel,
                    'participants_text' => $activity->participants_text,
                    'label' => trim(($dateLabel ? $dateLabel . ' · ' : '') . $activity->participants_text),
                ];
            })
            ->values()
            ->all();

        return [
            'club' => [
                'id' => $club->id,
                'name' => $club->name,
            ],
            'activities' => $activities,
            'existing' => $reviews->map(fn (ClubReview $review) => $this->formatExisting($review))->values()->all(),
        ];
    }

    /**
     * @throws RuntimeException
     */
    public function create(UserPublic $user, Club $club, array $data): ClubReview
    {
        if (! $this->isActiveMember($club, $user)) {
            throw new RuntimeException('Ulasan hanya untuk anggota klub.', 403);
        }

        $activity = ClubActivity::query()
            ->where('id', (int) ($data['club_activity_id'] ?? 0))
            ->where('club_id', $club->id)
            ->first();

        if (! $activity) {
            throw new RuntimeException('Acara klub tidak ditemukan.', 404);
        }

        if ($activity->status !== 'published' || ! $activity->end_date || $activity->end_date->toDateString() >= now()->toDateString()) {
            throw new RuntimeException('Ulasan hanya bisa ditulis setelah acara selesai.', 422);
        }

        $participant = ClubActivityParticipant::query()
            ->where('club_activity_id', $activity->id)
            ->where('user_public_id', $user->id)
            ->first();

        if (! $participant || $participant->status !== ClubActivityParticipant::STATUS_ACTIVE) {
            throw new RuntimeException('Kamu belum mengikuti acara klub ini.', 422);
        }

        if (! $participant->checked_in_at) {
            throw new RuntimeException('Kamu belum check-in di acara ini.', 422);
        }

        $exists = ClubReview::query()
            ->where('club_id', $club->id)
            ->where('club_activity_id', $activity->id)
            ->where('user_public_id', $user->id)
            ->exists();

        if ($exists) {
            throw new RuntimeException('Kamu sudah mengulas acara ini.', 409);
        }

        $review = ClubReview::create([
            'club_id' => $club->id,
            'club_activity_id' => $activity->id,
            'user_public_id' => $user->id,
            'rating_overall' => (int) $data['rating_overall'],
            'rating_org' => isset($data['rating_org']) ? (int) $data['rating_org'] : null,
            'rating_safety' => isset($data['rating_safety']) ? (int) $data['rating_safety'] : null,
            'rating_cost' => isset($data['rating_cost']) ? (int) $data['rating_cost'] : null,
            'rating_punctuality' => isset($data['rating_punctuality']) ? (int) $data['rating_punctuality'] : null,
            'body' => $this->cleanBody($data['body'] ?? null),
            'status' => ClubReview::STATUS_APPROVED,
            'terms_version' => (string) config('community.terms_version', 'v1'),
        ]);

        $club->refreshRatings();

        return $review->fresh(['activity', 'user']);
    }

    /**
     * @throws RuntimeException
     */
    public function update(UserPublic $user, Club $club, ClubReview $review, array $data): ClubReview
    {
        if ((int) $review->club_id !== (int) $club->id) {
            throw new RuntimeException('Ulasan tidak ditemukan.', 404);
        }

        if ((int) $review->user_public_id !== (int) $user->id) {
            throw new RuntimeException('Hanya penulis yang bisa mengubah ulasan.', 403);
        }

        if ($review->created_at && $review->created_at->lt(now()->subDays(self::EDIT_DAYS))) {
            throw new RuntimeException('Ulasan hanya bisa diubah dalam 7 hari.', 422);
        }

        $review->fill([
            'rating_overall' => (int) $data['rating_overall'],
            'rating_org' => isset($data['rating_org']) ? (int) $data['rating_org'] : null,
            'rating_safety' => isset($data['rating_safety']) ? (int) $data['rating_safety'] : null,
            'rating_cost' => isset($data['rating_cost']) ? (int) $data['rating_cost'] : null,
            'rating_punctuality' => isset($data['rating_punctuality']) ? (int) $data['rating_punctuality'] : null,
            'body' => $this->cleanBody($data['body'] ?? null),
        ])->save();

        $club->refreshRatings();

        return $review->fresh(['activity', 'user']);
    }

    /**
     * Sembunyikan / tampilkan ulasan dari Backpack + notifikasi penulis.
     */
    public function moderate(ClubReview $review, string $status, ?string $note, ?User $admin): ClubReview
    {
        if (! in_array($status, [ClubReview::STATUS_APPROVED, 'hidden'], true)) {
            throw new RuntimeException('Status ulasan tidak dikenal.', 422);
        }

        $review->forceFill([
            'status' => $status,
            'moderation_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'moderated_by' => $admin?->id,
            'moderated_at' => now(),
        ])->save();

        $review->loadMissing(['club', 'activity', 'user']);
        $club = $review->club;
        $club?->refreshRatings();

        if ($review->user_public_id) {
            $context = $review->context_label ?: 'acara klub';
            $hidden = $status === 'hidden';
            $noteText = $review->moderation_note ? ' Catatan: ' . $review->moderation_note : '';

            Notification::create([
                'user_public_id' => $review->user_public_id,
                'source_type' => ClubReview::class,
                'source_id' => $review->id,
                'category' => 'Komunitas',
                'title' => $hidden ? 'Ulasan klub disembunyikan' : 'Ulasan klub ditampilkan kembali',
                'description' => $hidden
                    ? 'Ulasanmu untuk ' . $context . ' di ' . ($club?->name ?: 'klub') . ' disembunyikan admin Tjahaja Baru.' . $noteText
                    : 'Ulasanmu untuk ' . $context . ' di ' . ($club?->name ?: 'klub') . ' ditampilkan kembali oleh admin Tjahaja Baru.',
                'is_read' => false,
            ]);
        }

        return $review->fresh();
    }

    /** Daftar ulasan untuk tab Rating pengurus (hanya yang tampil). */
    public function reviewsForManage(Club $club): Collection
    {
        return ClubReview::query()
            ->where('club_id', $club->id)
            ->where('status', ClubReview::STATUS_APPROVED)
            ->with(['user', 'activity'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ClubReview $review) => $this->formatReview($review, null))
            ->values();
    }

    public function formatExisting(ClubReview $review): array
    {
        return array_merge($this->formatReview($review, $review->user), [
            'activity_id' => (int) $review->club_activity_id,
            'rating_org' => $review->rating_org,
            'rating_safety' => $review->rating_safety,
            'rating_cost' => $review->rating_cost,
            'rating_punctuality' => $review->rating_punctuality,
        ]);
    }

    public function formatReview(ClubReview $review, ?UserPublic $user): array
    {
        $isMine = $user && (int) $review->user_public_id === (int) $user->id;
        $editable = $isMine && $review->created_at
            && $review->created_at->gte(now()->subDays(self::EDIT_DAYS));

        return [
            'id' => $review->id,
            'author' => $review->author_first_name,
            'rating' => (int) $review->rating_overall,
            'ratings' => [
                'overall' => $review->rating_overall,
                'org' => $review->rating_org,
                'safety' => $review->rating_safety,
                'cost' => $review->rating_cost,
                'punctuality' => $review->rating_punctuality,
            ],
            'context' => $review->context_label,
            'body' => $review->body,
            'status' => $review->status,
            'status_label' => $review->status_label,
            'moderation_note' => $isMine ? $review->moderation_note : null,
            'is_mine' => $isMine,
            'editable' => $editable,
            'created_label' => $review->created_at
                ? $review->created_at->copy()->locale('id')->isoFormat('D MMM YYYY')
                : null,
        ];
    }

    private function cleanBody(?string $body): ?string
    {
        $text = trim((string) $body);

        return $text === '' ? null : $text;
    }
}
