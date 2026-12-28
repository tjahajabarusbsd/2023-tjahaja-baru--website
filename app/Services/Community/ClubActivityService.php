<?php

namespace App\Services\Community;

use App\Models\Club;
use App\Models\ClubActivity;
use App\Models\ClubActivityParticipant;
use App\Models\ClubMember;
use App\Models\Notification;
use App\Models\UserPublic;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Acara klub: touring dan event (T8).
 *
 * Aturan (lihat docs/PERENCANAAN-KOMUNITAS.md §5.3–5.4):
 * - Pembuat wajib pengurus aktif klub terverifikasi.
 * - Touring memakai rute contoh dari config atau rute ketik-sendiri dengan
 *   jarak opsional yang diisi penyelenggara (keputusan §11 no. 10).
 * - Biaya > 0 memaksa persetujuan admin, wajib rekening & bukti transfer.
 * - Kuota dihitung dari peserta `active`; `pending` tidak memblokir kursi.
 * - Bukti transfer disimpan di disk privat, tidak pernah masuk respons API.
 */
class ClubActivityService
{
    public function __construct(private ClubMembershipService $membership)
    {
    }

    /** Klub terverifikasi yang dikelola pengguna (chip penyelenggara). */
    public function organizerClubs(UserPublic $user): Collection
    {
        return Club::query()
            ->verified()
            ->whereHas('members', function ($query) use ($user) {
                $query->where('user_public_id', $user->id)
                    ->where('status', ClubMember::STATUS_ACTIVE)
                    ->whereIn('role', Club::ADMIN_ROLES);
            })
            ->orderBy('name')
            ->get()
            ->map(fn (Club $club) => [
                'id' => $club->id,
                'name' => $club->name,
                'initials' => $club->initials,
                'avatar_color' => $club->avatar,
            ])
            ->values();
    }

    public function canCreate(UserPublic $user): bool
    {
        return $this->organizerClubs($user)->isNotEmpty();
    }

    /** Acara terbit yang belum selesai, diurutkan tanggal mulai. */
    public function upcoming(string $kind, ?int $clubId = null): Collection
    {
        return ClubActivity::query()
            ->published()
            ->ofKind($kind)
            ->whereDate('end_date', '>=', now()->toDateString())
            ->when($clubId, fn ($query) => $query->where('club_id', $clubId))
            ->with('club')
            ->orderBy('start_date')
            ->orderBy('meet_time')
            ->orderBy('id')
            ->get();
    }

    public function create(UserPublic $user, Club $club, array $data): ClubActivity
    {
        $kind = $data['kind'];

        $attributes = array_merge([
            'club_id' => $club->id,
            'kind' => $kind,
            'title' => $kind === 'event' ? trim((string) $data['title']) : null,
            'location' => $kind === 'event' ? trim((string) $data['location']) : null,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'meet_time' => $data['meet_time'],
            'quota' => (int) $data['quota'],
            'status' => 'published',
            'participants_count' => 0,
            'created_by' => $user->id,
        ], $this->payload($data));

        return ClubActivity::create($attributes);
    }

    /** Ubah acara milik pengguna (creator) selama belum dibatalkan/selesai. */
    public function update(ClubActivity $activity, array $data): ClubActivity
    {
        $kind = $data['kind'];

        $activity->fill(array_merge([
            'kind' => $kind,
            'title' => $kind === 'event' ? trim((string) $data['title']) : null,
            'location' => $kind === 'event' ? trim((string) $data['location']) : null,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'meet_time' => $data['meet_time'],
            'quota' => (int) $data['quota'],
        ], $this->payload($data)))->save();

        return $activity->refresh();
    }

    /**
     * Batalkan acara: status `cancelled`, peserta aktif & menunggu diberi tahu.
     * Baris tidak dihapus supaya riwayat peserta tetap ada.
     */
    public function cancel(ClubActivity $activity, ?string $reason = null, ?int $cancelledBy = null): ClubActivity
    {
        return $this->markCancelled($activity, $reason, $cancelledBy, null, false);
    }

    /**
     * Batalkan acara dari panel admin Backpack (T8.1). Alasan wajib,
     * jejak admin tercatat di `cancelled_by_admin`, peserta tetap dapat notifikasi.
     */
    public function adminCancel(ClubActivity $activity, string $reason, int $adminId): ClubActivity
    {
        if ($activity->status === 'cancelled') {
            throw ValidationException::withMessages([
                'reason' => 'Acara sudah dibatalkan.',
            ]);
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan pembatalan wajib diisi.',
            ]);
        }

        return $this->markCancelled($activity, $reason, null, $adminId, true);
    }

    private function markCancelled(
        ClubActivity $activity,
        ?string $reason,
        ?int $cancelledBy,
        ?int $adminId,
        bool $byAdmin
    ): ClubActivity {
        $activity->fill([
            'status' => 'cancelled',
            'cancel_reason' => $reason !== null ? trim($reason) : null,
            'cancelled_at' => now(),
            'cancelled_by' => $cancelledBy,
            'cancelled_by_admin' => $adminId,
        ])->save();

        $participants = $activity->participants()
            ->whereIn('status', [ClubActivityParticipant::STATUS_ACTIVE, 'pending'])
            ->get();

        foreach ($participants as $participant) {
            $this->notify($participant->user_public_id, $activity, 'Acara dibatalkan', sprintf(
                '%s dibatalkan %s.%s',
                $activity->route_title ?: 'Acara klub',
                $byAdmin ? 'admin Tjahaja Baru' : 'penyelenggara',
                $reason ? ' Alasan: ' . $reason : ''
            ));
        }

        return $activity->refresh();
    }

    /** Daftar peserta (nama + status) untuk pembuat acara. */
    public function participants(ClubActivity $activity): Collection
    {
        return $activity->participants()
            ->with('user')
            ->orderByRaw("FIELD(status, 'active', 'pending', 'rejected', 'cancelled')")
            ->orderBy('id')
            ->get()
            ->map(fn (ClubActivityParticipant $participant) => [
                'id' => $participant->id,
                'name' => $participant->user?->name ?? 'Peserta',
                'status' => $participant->status,
                'status_label' => ClubActivityParticipant::STATUS[$participant->status] ?? $participant->status,
                'has_proof' => (bool) $participant->proof_path,
                'created_label' => $participant->created_at
                    ? $participant->created_at->copy()->locale('id')->isoFormat('D MMM YYYY')
                    : null,
            ])
            ->values();
    }

    /**
     * Atribut rute, biaya, rekening, refund, dan mode pendaftaran yang sama
     * untuk create & update (aturan §5.3: biaya > 0 memaksa persetujuan admin).
     */
    private function payload(array $data): array
    {
        $kind = $data['kind'];
        $fee = max(0, (int) ($data['fee'] ?? 0));
        $route = [
            'route_name' => null,
            'custom_route' => null,
            'route_stops' => null,
            'route_distance_km' => null,
        ];

        if ($kind === 'tour') {
            $custom = trim((string) ($data['custom_route'] ?? ''));

            if ($custom !== '') {
                $route = [
                    'route_name' => $custom,
                    'custom_route' => $custom,
                    'route_stops' => null,
                    'route_distance_km' => isset($data['route_distance_km']) && $data['route_distance_km'] !== null
                        ? (int) $data['route_distance_km']
                        : null,
                ];
            } else {
                $routes = array_values((array) config('community.routes', []));
                $preset = $routes[(int) ($data['route_index'] ?? -1)] ?? null;

                if (! $preset) {
                    throw ValidationException::withMessages([
                        'route_index' => 'Pilih rute atau tulis rute sendiri.',
                    ]);
                }

                $route = [
                    'route_name' => $preset['title'],
                    'custom_route' => null,
                    'route_stops' => array_values((array) ($preset['stops'] ?? [])),
                    'route_distance_km' => (int) ($preset['distance_km'] ?? 0) ?: null,
                ];
            }
        }

        return array_merge($route, [
            'fee' => $fee,
            'registration_mode' => $fee > 0 ? 'approval' : ($data['registration_mode'] ?? 'open'),
            'bank_account' => $fee > 0 ? ($data['bank_account'] ?? null) : null,
            'bank_holder' => $fee > 0 ? ($data['bank_holder'] ?? null) : null,
            'fee_usage' => $fee > 0 ? ($data['fee_usage'] ?? null) : null,
            'refund_policy' => $fee > 0 ? ($data['refund_policy'] ?? null) : null,
        ]);
    }

    public function join(UserPublic $user, ClubActivity $activity, ?UploadedFile $proof = null): ClubActivityParticipant
    {
        $proofPath = null;

        if ($proof) {
            $dir = trim((string) config('community.proof_dir', 'community-proofs'), '/') . '/' . $activity->id;
            $name = $user->id . '-' . now()->format('YmdHis') . '-' . Str::lower(Str::random(6))
                . '.' . ($proof->getClientOriginalExtension() ?: 'jpg');

            $proofPath = Storage::disk((string) config('community.proof_disk', 'local'))
                ->putFileAs($dir, $proof, $name);
        }

        $isOpen = $activity->registration_mode === 'open' && ! $activity->needsPayment();
        $status = $isOpen ? ClubActivityParticipant::STATUS_ACTIVE : 'pending';

        $participant = DB::transaction(function () use ($user, $activity, $status, $proofPath) {
            $participant = $activity->participants()->firstOrNew(['user_public_id' => $user->id]);

            $participant->fill([
                'status' => $status,
                'proof_path' => $proofPath ?: $participant->proof_path,
                'proof_uploaded_at' => $proofPath ? now() : $participant->proof_uploaded_at,
                'reviewed_by' => $status === ClubActivityParticipant::STATUS_ACTIVE ? $user->id : null,
                'reviewed_at' => $status === ClubActivityParticipant::STATUS_ACTIVE ? now() : null,
                'reject_reason' => null,
                'terms_version' => (string) config('community.terms_version', 'v1'),
            ]);

            $participant->save();

            return $participant;
        });

        if ($status === ClubActivityParticipant::STATUS_ACTIVE) {
            $activity->refreshParticipantsCount();
        } else {
            $this->notifyAdmins($activity, $user);
        }

        return $participant->refresh();
    }

    public function approveParticipant(ClubActivityParticipant $participant, UserPublic $actor): ClubActivityParticipant
    {
        return $this->applyApproval($participant, $actor->id, null);
    }

    public function rejectParticipant(ClubActivityParticipant $participant, UserPublic $actor, ?string $reason = null): ClubActivityParticipant
    {
        return $this->applyRejection($participant, $actor->id, null, $reason);
    }

    /** Setujui peserta dari panel admin Backpack (T8.1). */
    public function approveParticipantByAdmin(ClubActivityParticipant $participant, int $adminId): ClubActivityParticipant
    {
        return $this->applyApproval($participant, null, $adminId);
    }

    /** Tolak peserta dari panel admin Backpack (T8.1). */
    public function rejectParticipantByAdmin(ClubActivityParticipant $participant, int $adminId, ?string $reason = null): ClubActivityParticipant
    {
        return $this->applyRejection($participant, null, $adminId, $reason);
    }

    private function applyApproval(
        ClubActivityParticipant $participant,
        ?int $userActorId,
        ?int $adminId
    ): ClubActivityParticipant {
        $wasActive = $participant->status === ClubActivityParticipant::STATUS_ACTIVE;

        $participant->fill([
            'status' => ClubActivityParticipant::STATUS_ACTIVE,
            'reviewed_by' => $userActorId,
            'reviewed_by_admin' => $adminId,
            'reviewed_at' => now(),
            'reject_reason' => null,
        ])->save();

        $activity = $participant->activity;
        $activity?->refreshParticipantsCount();

        if (! $wasActive) {
            $this->notify($participant->user_public_id, $activity, 'Pendaftaran acara disetujui', sprintf(
                'Kamu terdaftar di %s. Sampai jumpa di titik kumpul.',
                $activity?->route_title ?: 'acara klub'
            ));
        }

        return $participant->refresh();
    }

    private function applyRejection(
        ClubActivityParticipant $participant,
        ?int $userActorId,
        ?int $adminId,
        ?string $reason
    ): ClubActivityParticipant {
        $participant->fill([
            'status' => 'rejected',
            'reviewed_by' => $userActorId,
            'reviewed_by_admin' => $adminId,
            'reviewed_at' => now(),
            'reject_reason' => $reason,
        ])->save();

        $activity = $participant->activity;
        $activity?->refreshParticipantsCount();

        $this->notify($participant->user_public_id, $activity, 'Pendaftaran acara ditolak', sprintf(
            'Pendaftaranmu di %s ditolak.%s',
            $activity?->route_title ?: 'acara klub',
            $reason ? ' Alasan: ' . $reason : ''
        ));

        return $participant->refresh();
    }

    private function notifyAdmins(ClubActivity $activity, UserPublic $requester): void
    {
        $club = $activity->club;

        if (! $club) {
            return;
        }

        $recipients = $this->membership->adminIds($club);

        if (! in_array((int) $activity->created_by, array_map('intval', $recipients), true)) {
            $recipients[] = (int) $activity->created_by;
        }

        foreach (array_unique($recipients) as $id) {
            if ((int) $id === (int) $requester->id) {
                continue;
            }

            $this->notify((int) $id, $activity, 'Pendaftaran acara klub', sprintf(
                '%s mendaftar %s. Tinjau di Kelola klub.',
                $requester->name,
                $activity->route_title ?: 'acara klub'
            ));
        }
    }

    private function notify(int $userId, ?ClubActivity $activity, string $title, string $description): void
    {
        if (! $activity) {
            return;
        }

        Notification::create([
            'user_public_id' => $userId,
            'source_type' => ClubActivity::class,
            'source_id' => $activity->id,
            'category' => 'Komunitas',
            'title' => $title,
            'description' => $description,
            'is_read' => false,
        ]);
    }
}
