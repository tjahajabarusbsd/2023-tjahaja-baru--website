<?php

namespace App\Http\Controllers\Api\v1\Community;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Community\JoinActivityRequest;
use App\Http\Requests\Community\StoreActivityRequest;
use App\Models\Club;
use App\Models\ClubActivity;
use App\Models\ClubActivityParticipant;
use App\Models\UserPublic;
use App\Services\Community\ClubActivityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Acara klub — touring dan event (T8).
 *
 * Daftar acara publik; membuat acara hanya pengurus klub terverifikasi;
 * mendaftar ikut acara wajib login. Nomor rekening & rincian penggunaan
 * hanya dikirim ke pengguna yang membawa token (dibawa sheet gabung),
 * bukan ke tamu.
 */
class ClubActivityController extends Controller
{
    public function __construct(private ClubActivityService $service)
    {
    }

    /** GET /api/v1/community/activities?kind=tour|event&club_id= */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'kind' => ['required', Rule::in(array_keys(ClubActivity::KIND))],
            'club_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'kind.required' => 'Jenis acara wajib diisi.',
            'kind.in' => 'Jenis acara tidak dikenal.',
        ]);

        $user = $this->currentUser($request);
        $kind = (string) $request->query('kind');

        $rows = $this->service->upcoming(
            $kind,
            $request->query('club_id') ? (int) $request->query('club_id') : null
        );

        $participations = $user
            ? ClubActivityParticipant::query()
                ->where('user_public_id', $user->id)
                ->whereIn('club_activity_id', $rows->pluck('id'))
                ->get()
                ->keyBy('club_activity_id')
            : collect();

        $items = $rows
            ->map(fn (ClubActivity $activity) => $this->formatCard(
                $activity,
                $user,
                $participations->get($activity->id)
            ))
            ->values();

        return ApiResponse::success(
            $kind === 'tour' ? 'Daftar touring berhasil diambil' : 'Daftar event berhasil diambil',
            [
                'items' => $items,
                'meta' => [
                    'total' => $rows->count(),
                    'kind' => $kind,
                ],
                'can_create' => $user ? $this->service->canCreate($user) : false,
            ]
        );
    }

    /** GET /api/v1/community/activity-options — isi form buat acara. */
    public function options(): JsonResponse
    {
        /** @var UserPublic $user */
        $user = auth()->user();

        $routes = collect((array) config('community.routes', []))
            ->values()
            ->map(fn (array $route, int $index) => [
                'index' => $index,
                'title' => $route['title'],
                'distance_km' => isset($route['distance_km']) ? (int) $route['distance_km'] : null,
                'sub' => isset($route['distance_km'])
                    ? '± ' . (int) $route['distance_km'] . ' km'
                    : ($route['sub'] ?? ''),
                'stops' => array_values((array) ($route['stops'] ?? [])),
                'bg' => $route['bg'] ?? '#3F6B5A',
            ])
            ->all();

        return ApiResponse::success('Opsi acara berhasil diambil', [
            'routes' => $routes,
            'meet_times' => array_values((array) config('community.meet_times', [])),
            'quota' => config('community.quota', ['min' => 5, 'max' => 200, 'step' => 5]),
            'refund_policies' => collect((array) config('community.refund_policies', []))
                ->map(fn ($label, $id) => ['id' => $id, 'label' => $label])
                ->values()
                ->all(),
            'organizer_clubs' => $this->service->organizerClubs($user)->values(),
            'today' => now()->toDateString(),
        ]);
    }

    /** POST /api/v1/community/activities */
    public function store(StoreActivityRequest $request): JsonResponse
    {
        /** @var UserPublic $user */
        $user = auth()->user();
        $club = Club::find((int) $request->input('club_id'));

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        if (! $club->isVerified()) {
            return ApiResponse::error('Klub belum diverifikasi Tjahaja Baru.', 403);
        }

        if (! $club->isManagedBy($user)) {
            return ApiResponse::error('Hanya admin klub ini yang boleh membuat acara.', 403);
        }

        $activity = $this->service->create($user, $club, $request->validated());

        return ApiResponse::success(
            $activity->isTour() ? 'Touring diterbitkan.' : 'Event diterbitkan.',
            [
                'id' => $activity->id,
                'kind' => $activity->kind,
                'title' => $activity->route_title,
            ],
            201
        );
    }

    /** POST /api/v1/community/activities/{id}/join */
    public function join(JoinActivityRequest $request, int $id): JsonResponse
    {
        /** @var UserPublic $user */
        $user = auth()->user();

        $activity = ClubActivity::with('club')->find($id);

        if (! $activity) {
            return ApiResponse::error('Acara tidak ditemukan', 404);
        }

        if ($activity->status !== 'published') {
            return ApiResponse::error('Acara sudah dibatalkan penyelenggara.', 422);
        }

        if ($activity->isDone() || $activity->start_date->lt(now()->startOfDay())) {
            return ApiResponse::error('Acara sudah berlangsung.', 422);
        }

        $existing = $activity->participants()->where('user_public_id', $user->id)->first();

        if ($existing && in_array($existing->status, ['active', 'pending'], true)) {
            return ApiResponse::error('Kamu sudah terdaftar di acara ini.', 409);
        }

        if ($activity->isFull()) {
            return ApiResponse::error('Kuota acara sudah penuh.', 409);
        }

        $proof = $request->file('proof');

        if ($activity->needsPayment() && ! $proof) {
            return ApiResponse::error('Unggah bukti transfer dulu', 422);
        }

        $participant = $this->service->join($user, $activity, $proof);
        $activity->refresh();

        $isActive = $participant->status === ClubActivityParticipant::STATUS_ACTIVE;

        return ApiResponse::success(
            $isActive
                ? 'Kamu sudah terdaftar. Sampai jumpa di titik kumpul.'
                : 'Permintaan terkirim. Admin akan meninjau pendaftaranmu.',
            [
                'activity_id' => $activity->id,
                'status' => $participant->status,
                'btn_label' => $this->cardLabel($participant->status, $activity),
                'btn_state' => $this->cardState($participant->status, $activity),
                'participants_count' => (int) $activity->participants_count,
                'participants_text' => $activity->participants_text,
                'is_joined' => $isActive,
                'has_proof' => (bool) $participant->proof_path,
            ],
            201
        );
    }

    /* ---------------------------------------------------------------------
     | Pengelolaan oleh pembuat acara: lihat peserta, ubah, batalkan
     | ------------------------------------------------------------------ */

    /** GET /api/v1/community/activities/{id}/manage */
    public function manage(int $id): JsonResponse
    {
        /** @var UserPublic $user */
        $user = auth()->user();
        $activity = ClubActivity::with('club')->find($id);

        if (! $activity) {
            return ApiResponse::error('Acara tidak ditemukan', 404);
        }

        if ($guard = $this->guardOwner($activity)) {
            return $guard;
        }

        $routes = collect((array) config('community.routes', []))->values();
        $routeIndex = $activity->isTour() && ! $activity->custom_route
            ? $routes->search(fn (array $route) => ($route['title'] ?? null) === $activity->route_name)
            : false;

        $participation = $activity->participants()->where('user_public_id', $user->id)->first();
        $canManage = $activity->status === 'published' && ! $activity->isDone();

        return ApiResponse::success('Detail acara berhasil diambil', [
            'id' => $activity->id,
            'status' => $activity->status,
            'card' => $this->formatCard($activity, $user, $participation),
            'form' => [
                'kind' => $activity->kind,
                'club_id' => $activity->club_id,
                'route_index' => $routeIndex === false ? null : (int) $routeIndex,
                'custom_route' => $activity->custom_route,
                'route_distance_km' => $activity->route_distance_km,
                'title' => $activity->title,
                'location' => $activity->location,
                'start_date' => $activity->start_date?->toDateString(),
                'end_date' => $activity->end_date?->toDateString(),
                'meet_time' => $activity->meet_time,
                'quota' => (int) $activity->quota,
                'registration_mode' => $activity->registration_mode,
                'fee' => (int) $activity->fee,
                'bank_account' => $activity->bank_account,
                'bank_holder' => $activity->bank_holder,
                'fee_usage' => $activity->fee_usage,
                'refund_policy' => $activity->refund_policy,
            ],
            'participants' => $this->service->participants($activity),
            'checkin' => $this->service->checkinPayload($activity),
            'participants_count' => (int) $activity->participants_count,
            'participants_text' => $activity->participants_text,
            'can_edit' => $canManage,
            'can_cancel' => $canManage,
        ]);
    }

    /** PUT /api/v1/community/activities/{id} */
    public function update(StoreActivityRequest $request, int $id): JsonResponse
    {
        $activity = ClubActivity::find($id);

        if (! $activity) {
            return ApiResponse::error('Acara tidak ditemukan', 404);
        }

        if ($guard = $this->guardOwner($activity)) {
            return $guard;
        }

        if ($activity->status !== 'published') {
            return ApiResponse::error('Acara sudah dibatalkan.', 409);
        }

        if ($activity->isDone() || $activity->start_date->lt(now()->startOfDay())) {
            return ApiResponse::error('Acara sudah berlangsung.', 422);
        }

        $club = Club::find((int) $request->input('club_id'));

        if (! $club) {
            return ApiResponse::error('Klub tidak ditemukan', 404);
        }

        if (! $club->isVerified()) {
            return ApiResponse::error('Klub belum diverifikasi Tjahaja Baru.', 403);
        }

        if (! $club->isManagedBy(auth()->user())) {
            return ApiResponse::error('Hanya admin klub ini yang boleh membuat acara.', 403);
        }

        $activity = $this->service->update($activity, $request->validated());

        return ApiResponse::success('Acara diperbarui.', [
            'id' => $activity->id,
            'kind' => $activity->kind,
            'title' => $activity->route_title,
            'date_label' => $activity->date_label,
        ]);
    }

    /** POST /api/v1/community/activities/{id}/cancel */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $activity = ClubActivity::with('club')->find($id);

        if (! $activity) {
            return ApiResponse::error('Acara tidak ditemukan', 404);
        }

        if ($guard = $this->guardOwner($activity)) {
            return $guard;
        }

        if ($activity->status !== 'published') {
            return ApiResponse::error('Acara sudah dibatalkan.', 409);
        }

        if ($activity->isDone() || $activity->end_date->lt(now()->toDateString())) {
            return ApiResponse::error('Acara sudah berlangsung.', 422);
        }

        $reason = trim((string) $request->input('reason', ''));

        $activity = $this->service->cancel($activity, $reason !== '' ? $reason : null, (int) auth()->id());

        return ApiResponse::success('Acara dibatalkan. Peserta sudah diberi tahu.', [
            'id' => $activity->id,
            'status' => $activity->status,
        ]);
    }

    /** Hanya pembuat acara yang boleh mengelola. */
    private function guardOwner(ClubActivity $activity): ?JsonResponse
    {
        if ((int) $activity->created_by !== (int) auth()->id()) {
            return ApiResponse::error('Hanya pembuat acara ini yang boleh mengelola.', 403);
        }

        return null;
    }

    /* ---------------------------------------------------------------------
     | Format kartu
     | ------------------------------------------------------------------ */

    private function formatCard(
        ClubActivity $activity,
        ?UserPublic $user,
        ?ClubActivityParticipant $participation
    ): array {
        $club = $activity->club;
        $preset = $activity->isTour()
            ? collect((array) config('community.routes', []))->firstWhere('title', $activity->route_name)
            : null;

        $routeSub = $activity->route_sub;

        $meta = $activity->isTour()
            ? $routeSub . ' · ' . $activity->duration_text . ' · oleh ' . ($club->name ?? 'Klub')
            : trim(($activity->location ?? '') . ' · oleh ' . ($club->name ?? 'Klub'));

        $status = $participation?->status;
        $isMine = $user && (int) $activity->created_by === (int) $user->id;
        $state = $isMine ? 'mine' : $this->cardState($status, $activity);
        $label = $isMine ? 'Rencanamu' : $this->cardLabel($status, $activity);

        return [
            'id' => $activity->id,
            'kind' => $activity->kind,
            'title' => $activity->isTour()
                ? ($activity->route_title ?: 'Touring')
                : ($activity->title ?: 'Event'),
            'club_id' => $club->id ?? null,
            'club_name' => $club->name ?? null,
            'club_initials' => $club->initials ?? null,
            'club_color' => $club->avatar ?? null,
            'bg' => $preset['bg'] ?? ($activity->isTour() ? '#5B6878' : '#0F1B2D'),
            'date_label' => $activity->date_label,
            'start_label' => $activity->start_label,
            'end_label' => $activity->end_label,
            'day_label' => $activity->day_label,
            'month_label' => $activity->month_label,
            'duration_text' => $activity->duration_text,
            'fee_text' => $activity->fee_text,
            'fee_paid' => $activity->needsPayment(),
            'route_sub' => $routeSub,
            'meta_text' => $meta,
            'stops' => array_values((array) ($activity->route_stops ?? [])),
            'location' => $activity->location,
            'meet_time' => $activity->meet_time,
            'participants_count' => (int) $activity->participants_count,
            'quota' => (int) $activity->quota,
            'participants_text' => $activity->participants_text,
            'mode_text' => $activity->mode_text,
            'btn_label' => $label,
            'btn_state' => $state,
            'is_joined' => $status === ClubActivityParticipant::STATUS_ACTIVE,
            'needs_proof' => $activity->needsPayment(),
            'registrations_open' => $activity->status === 'published' && ! $activity->isDone(),
            // Detail pembayaran hanya untuk pengguna yang login (sheet gabung).
            'bank_account' => $user ? $activity->bank_account : null,
            'bank_holder' => $user ? $activity->bank_holder : null,
            'fee_usage' => $user ? $activity->fee_usage : null,
            'refund_policy_label' => $user ? $activity->refund_policy_label : null,
        ];
    }

    private function cardState(?string $status, ClubActivity $activity): string
    {
        if ($status === ClubActivityParticipant::STATUS_ACTIVE) {
            return 'member';
        }

        if ($status === 'pending') {
            return 'pending';
        }

        return 'join';
    }

    private function cardLabel(?string $status, ClubActivity $activity): string
    {
        if ($status === ClubActivityParticipant::STATUS_ACTIVE) {
            return 'Terdaftar ✓';
        }

        if ($status === 'pending') {
            return 'Menunggu admin';
        }

        return $activity->isTour() ? 'Ikut' : 'Daftar';
    }

    private function currentUser(Request $request): ?UserPublic
    {
        return $request->bearerToken()
            ? Auth::guard('user_public')->user()
            : null;
    }
}
