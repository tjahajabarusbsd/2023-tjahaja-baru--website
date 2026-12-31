<?php

namespace App\Services\Community;

use App\Models\Club;
use App\Models\ClubAdminChangeRequest;
use App\Models\ClubMember;
use App\Models\Notification;
use App\Models\UserPublic;
use App\Services\PhoneNumberService;
use App\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Perubahan pengurus klub (T10).
 *
 * Pengurus mengajukan Tambah/Ganti/Cabut; Tjahaja Baru memutuskan lewat
 * Backpack. Persetujuan menerapkan perubahan ke `club_members` dalam satu
 * transaksi.
 */
class ClubAdminChangeService
{
    /** Pengurus aktif klub (maks. 3). */
    public function officers(Club $club)
    {
        return $club->members()
            ->where('status', ClubMember::STATUS_ACTIVE)
            ->whereIn('role', Club::ADMIN_ROLES)
            ->with('user')
            ->orderByRaw("FIELD(role, 'ketua', 'sekretaris', 'bendahara')")
            ->get()
            ->map(fn (ClubMember $member) => [
                'role' => $member->role,
                'role_label' => $member->role_label,
                'name' => $member->user?->name ?? 'Pengurus',
                'user_public_id' => $member->user_public_id,
                'phone' => $member->user?->phone_number,
            ])
            ->values();
    }

    /** Panel admin klub + riwayat pengajuan untuk halaman Kelola. */
    public function history(Club $club): array
    {
        $officers = $this->officers($club);

        $history = ClubAdminChangeRequest::query()
            ->where('club_id', $club->id)
            ->with(['requester', 'currentUser', 'newUser', 'reviewer'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (ClubAdminChangeRequest $row) {
                $hasDoc = (bool) $row->berita_acara_path;

                return [
                    'id' => $row->id,
                    'action' => $row->action,
                    'action_label' => $row->action_label,
                    'role' => $row->role,
                    'role_label' => $row->role_label,
                    'current_name' => $row->currentUser?->name,
                    'new_name' => $row->newUser?->name ?? $row->new_name,
                    'new_phone' => $row->new_phone,
                    'status' => $row->status,
                    'status_label' => $row->status_label,
                    'reason' => $row->reason,
                    'decision_note' => $row->decision_note,
                    'created_label' => $row->created_at
                        ? $row->created_at->copy()->locale('id')->isoFormat('D MMM YYYY')
                        : null,
                    'reviewed_label' => $row->reviewed_at
                        ? $row->reviewed_at->copy()->locale('id')->isoFormat('D MMM YYYY HH:mm')
                        : null,
                    'reviewer_name' => $row->reviewer?->name,
                    'has_doc' => $hasDoc,
                    'doc_url' => $hasDoc
                        ? URL::temporarySignedRoute('community.admin-change-document', now()->addMinutes(30), [
                            'adminChange' => $row->id,
                        ])
                        : null,
                ];
            })
            ->values()
            ->all();

        return [
            'club_id' => $club->id,
            'club_name' => $club->name,
            'officers' => $officers->all(),
            'officer_total' => $officers->count(),
            'max_officers' => 3,
            'history' => $history,
        ];
    }

    /**
     * @throws RuntimeException
     */
    public function submit(UserPublic $user, Club $club, array $data, ?UploadedFile $doc = null): ClubAdminChangeRequest
    {
        if (! $club->isManagedBy($user)) {
            throw new RuntimeException('Hanya pengurus klub yang bisa mengajukan.', 403);
        }

        $pending = ClubAdminChangeRequest::query()
            ->where('club_id', $club->id)
            ->where('status', 'pending')
            ->exists();

        if ($pending) {
            throw new RuntimeException('Masih ada pengajuan yang menunggu persetujuan Tjahaja Baru.', 409);
        }

        $action = (string) $data['action'];
        $role = (string) $data['role'];
        $roleLabel = ClubAdminChangeRequest::ROLE[$role] ?? $role;

        $officers = ClubMember::query()
            ->where('club_id', $club->id)
            ->where('status', ClubMember::STATUS_ACTIVE)
            ->whereIn('role', Club::ADMIN_ROLES)
            ->get()
            ->keyBy('role');

        $current = $officers->get($role);

        if ($action === 'add') {
            if ($officers->count() >= 3) {
                throw new RuntimeException('Admin sudah 3 orang, pilih Ganti.', 422);
            }

            if ($current) {
                throw new RuntimeException('Jabatan ' . $roleLabel . ' sudah terisi. Pilih Ganti.', 422);
            }
        } elseif (in_array($action, ['replace', 'remove'], true)) {
            if (! $current) {
                throw new RuntimeException('Belum ada admin untuk jabatan ' . $roleLabel . '.', 422);
            }

            if ($action === 'remove' && $role === 'ketua') {
                throw new RuntimeException('Klub harus punya minimal satu ketua. Pilih Ganti untuk mengganti ketua.', 422);
            }
        } else {
            throw new RuntimeException('Jenis perubahan tidak dikenal.', 422);
        }

        $newUser = null;
        $normalizedPhone = null;

        if (in_array($action, ['add', 'replace'], true)) {
            $normalizedPhone = PhoneNumberService::normalize((string) ($data['new_phone'] ?? ''));
            $newUser = UserPublic::where('phone_number', $normalizedPhone)->first();

            if (! $newUser) {
                throw new RuntimeException('Nomor HP belum punya akun Theta.', 422);
            }

            if ($current && (int) $newUser->id === (int) $current->user_public_id) {
                throw new RuntimeException('Admin baru harus berbeda dari admin saat ini.', 422);
            }

            $alreadyAdmin = ClubMember::query()
                ->where('club_id', $club->id)
                ->where('status', ClubMember::STATUS_ACTIVE)
                ->whereIn('role', Club::ADMIN_ROLES)
                ->where('user_public_id', $newUser->id)
                ->exists();

            if ($alreadyAdmin) {
                throw new RuntimeException('Pengguna ini sudah menjadi pengurus klub.', 422);
            }
        }

        $docPath = null;

        if ($doc) {
            $dir = trim((string) config('community.berita_acara_dir', 'community-berita-acara'), '/') . '/' . $club->id;
            $filename = Str::uuid()->toString() . '.' . ($doc->getClientOriginalExtension() ?: 'pdf');
            $docPath = Storage::disk((string) config('community.proof_disk', 'local'))
                ->putFileAs($dir, $doc, $filename);
        }

        try {
            $requestRow = ClubAdminChangeRequest::create([
                'club_id' => $club->id,
                'requested_by' => $user->id,
                'action' => $action,
                'role' => $role,
                'current_user_id' => $current?->user_public_id,
                'new_user_id' => $newUser?->id,
                'new_name' => in_array($action, ['add', 'replace'], true)
                    ? trim((string) ($data['new_name'] ?? $newUser->name))
                    : null,
                'new_phone' => $newUser ? $normalizedPhone : null,
                'reason' => trim((string) $data['reason']),
                'berita_acara_path' => $docPath,
                'status' => 'pending',
            ]);
        } catch (\Throwable $e) {
            if ($docPath) {
                Storage::disk((string) config('community.proof_disk', 'local'))->delete($docPath);
            }

            throw $e;
        }

        return $requestRow->fresh(['requester', 'currentUser', 'newUser']);
    }

    /**
     * @throws RuntimeException
     */
    public function approve(ClubAdminChangeRequest $requestRow, User $admin, ?string $note = null): ClubAdminChangeRequest
    {
        $requestRow = DB::transaction(function () use ($requestRow, $admin, $note) {
            /** @var ClubAdminChangeRequest $locked */
            $locked = ClubAdminChangeRequest::whereKey($requestRow->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw new RuntimeException('Pengajuan ini sudah diputuskan.', 409);
            }

            $club = Club::findOrFail($locked->club_id);

            $officers = ClubMember::query()
                ->where('club_id', $club->id)
                ->where('status', ClubMember::STATUS_ACTIVE)
                ->whereIn('role', Club::ADMIN_ROLES)
                ->lockForUpdate()
                ->get();

            $current = $officers->firstWhere('role', $locked->role);
            $roleLabel = ClubAdminChangeRequest::ROLE[$locked->role] ?? $locked->role;

            if ($locked->action === 'add') {
                if ($officers->count() >= 3) {
                    throw new RuntimeException('Admin sudah 3 orang, pilih Ganti.', 422);
                }

                if ($current) {
                    throw new RuntimeException('Jabatan ' . $roleLabel . ' sudah terisi.', 422);
                }

                $this->upsertMember($club, (int) $locked->new_user_id, $locked->role);
            } elseif ($locked->action === 'replace') {
                if (! $current) {
                    throw new RuntimeException('Admin yang akan diganti tidak ditemukan.', 422);
                }

                if ((int) $locked->new_user_id === (int) $current->user_public_id) {
                    throw new RuntimeException('Admin baru harus berbeda dari admin saat ini.', 422);
                }

                $current->forceFill(['role' => 'anggota', 'status' => ClubMember::STATUS_ACTIVE])->save();
                $this->upsertMember($club, (int) $locked->new_user_id, $locked->role);
            } elseif ($locked->action === 'remove') {
                if (! $current) {
                    throw new RuntimeException('Admin yang akan dicabut tidak ditemukan.', 422);
                }

                if ($locked->role === 'ketua') {
                    throw new RuntimeException('Klub harus punya minimal satu ketua.', 422);
                }

                $current->forceFill(['role' => 'anggota', 'status' => ClubMember::STATUS_ACTIVE])->save();
            } else {
                throw new RuntimeException('Jenis perubahan tidak dikenal.', 422);
            }

            $locked->forceFill([
                'status' => 'approved',
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'decision_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ])->save();

            $club->refreshMembersCount();

            return $locked->fresh(['club', 'requester', 'currentUser', 'newUser']);
        });

        $this->notifyApproved($requestRow);

        return $requestRow;
    }

    /**
     * @throws RuntimeException
     */
    public function reject(ClubAdminChangeRequest $requestRow, User $admin, ?string $note = null): ClubAdminChangeRequest
    {
        $requestRow = DB::transaction(function () use ($requestRow, $admin, $note) {
            /** @var ClubAdminChangeRequest $locked */
            $locked = ClubAdminChangeRequest::whereKey($requestRow->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw new RuntimeException('Pengajuan ini sudah diputuskan.', 409);
            }

            $locked->forceFill([
                'status' => 'rejected',
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'decision_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ])->save();

            return $locked->fresh(['club', 'requester', 'newUser']);
        });

        $noteText = $requestRow->decision_note ? ' Catatan: ' . $requestRow->decision_note : '';

        $this->notifyUser(
            (int) $requestRow->requested_by,
            $requestRow,
            'Perubahan admin klub ditolak',
            'Pengajuan ' . $requestRow->action_label . ' ' . $requestRow->role_label
                . ' di klub ' . ($requestRow->club?->name ?: '-') . ' ditolak Tjahaja Baru.' . $noteText
        );

        return $requestRow;
    }

    private function upsertMember(Club $club, int $userId, string $role): ClubMember
    {
        $member = ClubMember::firstOrNew([
            'club_id' => $club->id,
            'user_public_id' => $userId,
        ]);

        $member->fill([
            'role' => $role,
            'status' => ClubMember::STATUS_ACTIVE,
            'joined_at' => $member->joined_at ?: now(),
            'reject_reason' => null,
            'terms_version' => (string) config('community.terms_version', 'v1'),
        ])->save();

        return $member;
    }

    private function notifyApproved(ClubAdminChangeRequest $row): void
    {
        $clubName = $row->club?->name ?: 'klub';
        $roleLabel = $row->role_label;
        $action = $row->action;

        if ($action === 'add') {
            $detail = 'Penambahan ' . $roleLabel . ' ' . ($row->newUser?->name ?? $row->new_name);
        } elseif ($action === 'replace') {
            $detail = 'Pergantian ' . $roleLabel . ' ' . ($row->currentUser?->name ?? '-')
                . ' → ' . ($row->newUser?->name ?? $row->new_name);
        } else {
            $detail = 'Pencabutan ' . $roleLabel . ' ' . ($row->currentUser?->name ?? '-');
        }

        $noteText = $row->decision_note ? ' Catatan: ' . $row->decision_note : '';

        $recipients = array_unique(array_filter([
            (int) $row->requested_by,
            $row->new_user_id ? (int) $row->new_user_id : null,
            $row->current_user_id ? (int) $row->current_user_id : null,
        ]));

        foreach ($recipients as $userId) {
            $this->notifyUser(
                $userId,
                $row,
                'Perubahan admin klub disetujui',
                $detail . ' di klub ' . $clubName . ' disetujui Tjahaja Baru.' . $noteText
            );
        }
    }

    private function notifyUser(int $userId, ClubAdminChangeRequest $row, string $title, string $description): void
    {
        Notification::create([
            'user_public_id' => $userId,
            'source_type' => ClubAdminChangeRequest::class,
            'source_id' => $row->id,
            'category' => 'Komunitas',
            'title' => $title,
            'description' => $description,
            'is_read' => false,
        ]);
    }
}
