<?php

namespace App\Http\Controllers\Api\v1\Community;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Community\StoreClubRequest;
use App\Http\Requests\Community\UpdateClubRequest;
use App\Models\Club;
use App\Models\ClubMember;
use App\Models\ClubReview;
use App\Models\UserPublic;
use App\Services\Community\ClubRegistrationService;
use App\Services\Community\CommunityService;
use App\Services\Community\MotorFocusGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Klub komunitas — endpoint baca publik (T2) dan pendaftaran klub (T4).
 *
 * Tanpa login pengguna tetap melihat daftar & detail klub terverifikasi;
 * dengan Bearer token respons menambahkan status keanggotaan (`my_status`).
 * Klub yang belum terverifikasi hanya terbuka untuk pembuat/pengurusnya.
 */
class ClubController extends Controller
{
    public function __construct(
        private CommunityService $service,
        private ClubRegistrationService $registration,
        private MotorFocusGate $focusGate,
    ) {
    }

    /** GET /api/v1/community/clubs */
    public function index(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $user = $this->currentUser($request);
        $result = $this->service->clubs($filters);

        [$page, $perPage, $items] = $this->paginate($result['rows'], $request);

        $rows = collect($items)->map(
            fn (Club $club) => $this->formatCard($club, $user)
        );

        return ApiResponse::success('Daftar klub berhasil diambil', [
            'items' => $rows,
            'meta' => [
                'total' => $result['total'],
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => max(1, (int) ceil($result['total'] / $perPage)),
                'sort' => $result['sort'],
            ],
        ]);
    }

    /** GET /api/v1/community/clubs/{id} */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $this->currentUser($request);
        $club = Club::find($id);

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        if (! $this->service->canView($club, $user)) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        $reviews = $this->service->reviews($club);

        $payload = $this->formatCard($club, $user) + [
            'status_label' => $club->status_label,
            'bank_account' => $this->service->canManage($club, $user) ? $club->bank_account : null,
            'aspects' => $this->formatAspects($club),
            'reviews_preview' => $reviews['rows']
                ->take(5)
                ->map(fn (ClubReview $review) => $this->formatReview($review, $user))
                ->values(),
            'my_membership' => $this->formatMembership(
                $this->service->membership($club, $user)
            ),
            'proposed_officers' => $this->formatOfficers($club, $user),
            'created_label' => $club->created_at
                ? $club->created_at->copy()->locale('id')->isoFormat('D MMM YYYY')
                : null,
        ];

        return ApiResponse::success('Detail klub berhasil diambil', $payload);
    }

    /** GET /api/v1/community/clubs/{id}/reviews */
    public function reviews(Request $request, int $id): JsonResponse
    {
        $user = $this->currentUser($request);
        $club = Club::find($id);

        if (! $club || ! $this->service->canView($club, $user)) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        $result = $this->service->reviews($club);
        [$page, $perPage, $items] = $this->paginate($result['rows'], $request);

        return ApiResponse::success('Ulasan klub berhasil diambil', [
            'items' => collect($items)
                ->map(fn (ClubReview $review) => $this->formatReview($review, $user))
                ->values(),
            'meta' => [
                'total' => $result['total'],
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => max(1, (int) ceil($result['total'] / $perPage)),
            ],
        ]);
    }

    /* ---------------------------------------------------------------------
     | Tulis: pendaftaran klub (T4)
     | ------------------------------------------------------------------ */

    /**
     * POST /api/v1/community/clubs
     *
     * Klub baru selalu `pending`; admin Backpack memverifikasi (T6).
     */
    public function store(StoreClubRequest $request): JsonResponse
    {
        /** @var UserPublic $user */
        $user = auth()->user();

        if (! app(\App\Services\Identity\IdentityVerificationService::class)->isVerified($user)) {
            return ApiResponse::error(\App\Services\Identity\IdentityVerificationService::GATE_CLUB_MESSAGE, 403);
        }

        try {
            $club = $this->registration->register($user, $request->validated());
        } catch (ValidationException $exception) {
            return ApiResponse::error($exception->validator->errors()->first(), 422);
        }

        return ApiResponse::success(
            'Pendaftaran klub dikirim. Tjahaja Baru akan memverifikasi.',
            [
                'id' => $club->id,
                'name' => $club->name,
                'status' => $club->status,
                'status_label' => $club->status_label,
                'badge_label' => $this->badgeLabel($club),
                'badge_tone' => $this->badgeTone($club),
            ],
            201
        );
    }

    /** GET /api/v1/community/my-submissions — pengajuan klub milik pengguna. */
    public function mySubmissions(): JsonResponse
    {
        /** @var UserPublic $user */
        $user = auth()->user();

        $items = $this->service->mySubmissions($user)->map(fn (Club $club) => [
            'id' => $club->id,
            'name' => $club->name,
            'city' => $club->city,
            'focus_label' => $club->focus_label,
            'status' => $club->status,
            'status_label' => $club->status_label,
            'badge_label' => $this->badgeLabel($club),
            'badge_tone' => $this->badgeTone($club),
            'reject_reason' => $club->status === 'rejected' ? $club->reject_reason : null,
            'created_label' => $club->created_at
                ? $club->created_at->copy()->locale('id')->isoFormat('D MMM YYYY')
                : null,
            'can_edit' => $club->status === 'pending',
            'can_withdraw' => $club->status === 'pending',
        ]);

        return ApiResponse::success(
            $items->isNotEmpty() ? 'Pengajuan klub kamu' : 'Belum ada pengajuan klub',
            ['items' => $items->values()]
        );
    }

    /** PUT /api/v1/community/clubs/{id} — ubah pengajuan selama pending. */
    public function update(UpdateClubRequest $request, int $id): JsonResponse
    {
        $club = Club::find($id);

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        if ((int) $club->created_by !== (int) auth()->id()) {
            return ApiResponse::error('Hanya pendaftar klub ini yang boleh mengubah pengajuan.', 403);
        }

        if ($club->status !== 'pending') {
            return ApiResponse::error('Pengajuan hanya bisa diubah selama menunggu verifikasi.', 409);
        }

        try {
            $club = $this->registration->updatePending($club, $request->validated());
        } catch (ValidationException $exception) {
            return ApiResponse::error($exception->validator->errors()->first(), 422);
        }

        return ApiResponse::success('Pengajuan klub diperbarui.', [
            'id' => $club->id,
            'name' => $club->name,
            'status' => $club->status,
            'status_label' => $club->status_label,
            'badge_label' => $this->badgeLabel($club),
            'badge_tone' => $this->badgeTone($club),
        ]);
    }

    /** POST /api/v1/community/clubs/{id}/withdraw — tarik pengajuan pending. */
    public function withdraw(int $id): JsonResponse
    {
        $club = Club::find($id);

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        if ((int) $club->created_by !== (int) auth()->id()) {
            return ApiResponse::error('Hanya pendaftar klub ini yang boleh membatalkan pengajuan.', 403);
        }

        if ($club->status !== 'pending') {
            return ApiResponse::error('Pengajuan ini sudah diproses dan tidak bisa dibatalkan.', 409);
        }

        $club = $this->registration->withdraw($club);

        return ApiResponse::success(
            'Pengajuan klub dibatalkan. Kamu bisa mendaftar lagi kapan saja.',
            [
                'id' => $club->id,
                'status' => $club->status,
                'status_label' => $club->status_label,
            ]
        );
    }

    /* ---------------------------------------------------------------------
     | Format
     | ------------------------------------------------------------------ */

    /** Kartu klub — dipakai daftar dan sebagai dasar halaman detail. */
    private function formatCard(Club $club, ?UserPublic $user): array
    {
        $membership = $this->service->membership($club, $user);
        $focusGate = $this->focusGate->eligibility($club, $user);

        return [
            'id' => $club->id,
            'name' => $club->name,
            'initials' => $club->initials,
            'avatar_color' => $club->avatar,
            'city' => $club->city,
            'focus' => $club->focus,
            'focus_label' => $club->focus_label,
            'meta_text' => $club->meta_text,
            'status' => $club->status,
            'badge_label' => $this->badgeLabel($club),
            'badge_tone' => $this->badgeTone($club),
            'members_count' => (int) $club->members_count,
            'membership_mode' => $club->membership_mode,
            'membership_mode_label' => $club->membership_mode_label,
            'mode_text' => $club->mode_text,
            'fee_monthly' => (int) $club->fee_monthly,
            'fee_text' => $club->fee_text,
            'rating' => $club->rating_text,
            'rating_value' => $club->rating_overall,
            'reviews_count' => (int) $club->reviews_count,
            'my_status' => $membership->status ?? null,
            'btn_label' => $membership ? $membership->buttonLabel() : 'Gabung',
            'btn_state' => $membership ? $membership->buttonState() : 'join',
            // Gate fokus motor (hanya klub fokus tertentu). `my_focus_ok` null = tamu.
            'focus_rule_text' => $focusGate['rule_text'],
            'focus_gate_message' => $focusGate['message'],
            'focus_gate_hint' => $focusGate['hint'] ?? null,
            'my_focus_ok' => $focusGate['ok'],
            'my_motors' => collect($focusGate['motors'])
                ->map(fn (array $motor) => [
                    'nama_model' => $motor['nama_model'],
                    'focus_label' => $motor['focus_label'],
                    'category_label' => $motor['category_label'],
                    'cocok' => (bool) ($motor['cocok'] ?? false),
                ])
                ->values()
                ->all(),
            'can_manage' => $this->service->canManage($club, $user),
            'is_creator' => $user && (int) $club->created_by === (int) $user->id,
        ];
    }

    private function formatAspects(Club $club): array
    {
        $aspects = [];

        foreach ((array) config('community.aspects', []) as $key => $label) {
            $column = Club::ASPECT_COLUMNS[$key] ?? null;
            $value = $column ? $club->{$column} : null;

            $aspects[] = [
                'key' => $key,
                'label' => $label,
                'value' => $value === null ? '-' : number_format((float) $value, 1, ',', '.'),
                'width' => (int) round((($value ?? 0) / 5) * 100),
            ];
        }

        return $aspects;
    }

    private function formatMembership(?ClubMember $member): ?array
    {
        if (! $member) {
            return null;
        }

        return [
            'status' => $member->status,
            'status_label' => $member->status_label,
            'role' => $member->role,
            'role_label' => $member->role_label,
            'joined_label' => $member->joined_label,
        ];
    }

    /** Calon pengurus hanya terlihat pembuat & pengurus klub. */
    private function formatOfficers(Club $club, ?UserPublic $user): ?array
    {
        $allowed = $user && (
            (int) $club->created_by === (int) $user->id || $this->service->canManage($club, $user)
        );

        if (! $allowed) {
            return null;
        }

        return collect($club->proposed_officers ?? [])
            ->map(fn (array $row) => [
                'role' => $row['role'] ?? null,
                'role_label' => ClubMember::ROLE[$row['role'] ?? ''] ?? null,
                'name' => $row['name'] ?? null,
                'phone' => $row['phone'] ?? null,
                'user_public_id' => $row['user_public_id'] ?? null,
                'has_account' => ! empty($row['user_public_id']),
            ])
            ->values()
            ->all();
    }

    private function formatReview(ClubReview $review, ?UserPublic $user): array
    {
        return [
            'id' => $review->id,
            'author' => $review->author_first_name,
            'rating' => (int) $review->rating_overall,
            'context' => $review->context_label,
            'body' => $review->body,
            'created_label' => $review->created_at
                ? $review->created_at->copy()->locale('id')->isoFormat('D MMM YYYY')
                : null,
            'is_mine' => $user && (int) $review->user_public_id === (int) $user->id,
        ];
    }

    /* ---------------------------------------------------------------------
     | Label tombol & badge (mengikuti prototipe)
     | ------------------------------------------------------------------ */

    private function badgeLabel(Club $club): string
    {
        return match ($club->status) {
            'verified' => '✓ TERVERIFIKASI',
            'pending' => 'MENUNGGU VERIFIKASI TJAHAJA BARU',
            default => mb_strtoupper($club->status_label),
        };
    }

    private function badgeTone(Club $club): string
    {
        return match ($club->status) {
            'verified' => 'verified',
            'pending' => 'pending',
            default => 'muted',
        };
    }

    /* ---------------------------------------------------------------------
     | Utilitas request
     | ------------------------------------------------------------------ */

    private function currentUser(Request $request): ?UserPublic
    {
        // Route publik: user hanya terisi bila request membawa Bearer token.
        return $request->bearerToken()
            ? Auth::guard('user_public')->user()
            : null;
    }

    private function filters(Request $request): array
    {
        $request->validate([
            'focus' => ['nullable', Rule::in(array_keys((array) config('community.focus', [])))],
            'city' => ['nullable', 'string', 'max:80'],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(CommunityService::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ], [
            'focus.in' => 'Fokus motor tidak dikenal.',
            'sort.in' => 'Pilihan urutan tidak dikenal.',
        ]);

        return [
            'focus' => $request->query('focus'),
            'city' => $request->query('city'),
            'q' => $request->query('q'),
            'sort' => $request->query('sort', CommunityService::DEFAULT_SORT),
        ];
    }

    private function paginate($rows, Request $request): array
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) $request->query('per_page', 20);
        $perPage = min(50, max(1, $perPage));

        return [$page, $perPage, $rows->forPage($page, $perPage)->values()];
    }
}
