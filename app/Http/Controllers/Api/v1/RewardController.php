<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Reward;
use App\Models\RewardClaim;
use App\Services\PointService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RewardController extends Controller
{
    public function index(): JsonResponse
    {
        $rewards = Reward::with('merchant')
            ->where('aktif', true)
            ->where('quantity', '>', 0)
            ->where('masa_berlaku_selesai', '>=', now())
            ->where(function ($query) {
                $query->whereNull('masa_berlaku_mulai')
                    ->orWhere('masa_berlaku_mulai', '<=', now());
            })
            ->where('type', 'public')
            ->whereHas('merchant', function ($q) {
                $q->where('aktif', true);
            })
            ->get();

        $profile = optional(Auth::guard('user_public')->user())->profile;
        $claimedCounts = $profile
            ? RewardClaim::where('user_profile_id', $profile->id)
                ->selectRaw('reward_id, COUNT(*) as total')
                ->groupBy('reward_id')
                ->pluck('total', 'reward_id')
                ->all()
            : null;

        $formatted = $rewards->map(function ($reward) use ($profile, $claimedCounts) {
            $merchant = $reward->merchant;

            return array_merge([
                'id' => (string) $reward->id,
                'title' => $reward->title,
                'merchant_name' => $merchant?->title,
                'image_url' => $reward->image
                    ? asset($reward->image)
                    : null,
                'merchant_image_url' => $merchant && $merchant->image
                    ? asset($merchant->image)
                    : null,
                'points_required' => (int) $reward->point,
                'quantity' => (int) $reward->quantity,
                'detail' => $reward->deskripsi,
                'description' => $reward->deskripsi,
                'terms_conditions' => $reward->terms_conditions,
                'kind' => $reward->kind,
                'discount_label' => $this->discountLabel($reward),
                'period' => [
                    'start_date' => $reward->masa_berlaku_mulai
                        ? \Carbon\Carbon::parse($reward->masa_berlaku_mulai)->toDateString()
                        : null,
                    'end_date' => $reward->masa_berlaku_selesai
                        ? \Carbon\Carbon::parse($reward->masa_berlaku_selesai)->toDateString()
                        : null,
                ],
            ], $this->claimInfo($reward, $profile, $claimedCounts));
        });

        return ApiResponse::success('List reward berhasil diambil', $formatted);
    }

    public function show(int $id): JsonResponse
    {
        $reward = Reward::with('merchant')
            ->where('aktif', true)
            ->where('id', $id)
            ->where('masa_berlaku_selesai', '>=', now())
            ->whereHas('merchant', function ($q) {
                $q->where('aktif', true);
            })
            ->first();

        if (!$reward) {
            return ApiResponse::error('Reward tidak ditemukan', 404);
        }

        $profile = optional(Auth::guard('user_public')->user())->profile;
        $rewardDetails = array_merge([
            'id' => (string) $reward->id,
            'title' => $reward->title,
            'merchant_name' => $reward->merchant?->title,
            'points_required' => (int) $reward->point,
            'quantity' => (int) $reward->quantity,
            'image_url' => $reward->image
                ? asset($reward->image)
                : null,
            'merchant_image_url' => $reward->merchant && $reward->merchant->image
                ? asset($reward->merchant->image)
                : null,
            'description' => $reward->deskripsi,
            'terms_conditions' => $reward->terms_conditions,
            'kind' => $reward->kind,
            'discount_label' => $this->discountLabel($reward),
            'period' => [
                'start_date' => $reward->masa_berlaku_mulai
                    ? \Carbon\Carbon::parse($reward->masa_berlaku_mulai)->toDateString()
                    : null,
                'end_date' => $reward->masa_berlaku_selesai
                    ? \Carbon\Carbon::parse($reward->masa_berlaku_selesai)->toDateString()
                    : null,
            ],
            'is_redeemable' => true,
        ], $this->claimInfo($reward, $profile));

        return ApiResponse::success('Detail reward berhasil diambil', $rewardDetails);
    }

    /**
     * Label singkat jenis reward untuk ditampilkan di detail voucher konsumen.
     */
    /**
     * Status kuota klaim reward untuk pengguna yang sedang login (opsional).
     *
     * @return array{max_per_user:?int, claimed_count:int, remaining_claim_quota:?int, can_claim:bool}
     */
    private function claimInfo(Reward $reward, $profile, ?array $claimedCounts = null): array
    {
        $max = $reward->max_per_user !== null ? (int) $reward->max_per_user : null;
        $claimed = 0;

        if ($profile) {
            $claimed = $claimedCounts !== null
                ? (int) ($claimedCounts[$reward->id] ?? 0)
                : RewardClaim::where('user_profile_id', $profile->id)
                    ->where('reward_id', $reward->id)
                    ->count();
        }

        return [
            'max_per_user' => $max,
            'claimed_count' => $claimed,
            'remaining_claim_quota' => $max !== null ? max(0, $max - $claimed) : null,
            'can_claim' => $max === null || $claimed < $max,
        ];
    }

    private function discountLabel(Reward $reward): string
    {
        if (! $reward->isDiscount() || $reward->discount_value === null) {
            return 'Hadiah Langsung';
        }

        $value = $reward->discount_value;

        if (in_array((string) $reward->discount_type, ['percentage', 'persen', 'percent'], true)) {
            $formatted = rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');

            return 'Diskon ' . $formatted . '%';
        }

        return 'Potongan Rp ' . number_format((float) $value, 0, ',', '.');
    }

    public function store(Request $request, $id)
    {
        $user = auth()->user();
        $userProfile = $user->profile;

        if (!$userProfile) {
            return ApiResponse::error('User profile tidak ditemukan', 404);
        }

        DB::beginTransaction();

        try {
            /** @var Reward|null $reward */
            $reward = Reward::whereKey($id)->lockForUpdate()->first();

            if (!$reward) {
                DB::rollBack();
                return ApiResponse::error('Reward tidak ditemukan', 404);
            }
            if (!$reward->aktif) {
                DB::rollBack();
                return ApiResponse::error('Reward tidak aktif', 400);
            }
            if ($reward->masa_berlaku_mulai && now()->lt($reward->masa_berlaku_mulai)) {
                DB::rollBack();
                return ApiResponse::error('Reward belum tersedia', 400);
            }
            if ($reward->masa_berlaku_selesai && now()->gt($reward->masa_berlaku_selesai)) {
                DB::rollBack();
                return ApiResponse::error('Reward sudah tidak berlaku', 400);
            }
            if ($reward->quantity <= 0) {
                DB::rollBack();
                return ApiResponse::error('Stok reward habis', 400);
            }

            $limit = $reward->max_per_user !== null ? (int) $reward->max_per_user : null;
            if ($limit !== null) {
                $claimedByUser = RewardClaim::where('user_profile_id', $userProfile->id)
                    ->where('reward_id', $reward->id)
                    ->count();

                if ($claimedByUser >= $limit) {
                    DB::rollBack();
                    return ApiResponse::error('Kamu sudah mencapai batas klaim reward ini.', 422);
                }
            }

            $points = (int) $reward->point;

            if ((int) $userProfile->total_points < $points) {
                DB::rollBack();
                return ApiResponse::error('Poin tidak cukup', 400);
            }

            // Voucher selalu punya kode (termasuk reward loyalty) supaya bisa
            // dipindai kasir, dan berlaku 12 bulan sesuai PRD.
            $claim = RewardClaim::create([
                'user_profile_id' => $userProfile->id,
                'reward_id' => $reward->id,
                'status' => 'aktif',
                'point_used' => $points,
                'kode_voucher' => strtoupper(Str::random(10)),
                'shipping_address' => $request->shipping_address,
                'source' => 'manual',
                'expires_at' => now()->addMonths((int) config('points.expiry_months', 12)),
            ]);

            $spend = app(PointService::class)->spend($user, $points, [
                'source' => $claim,
                'merchant_id' => $reward->merchant_id,
                'idempotency_key' => 'redeem:claim:' . $claim->id,
                'title' => 'Tukar ' . $reward->title,
                'note' => 'Tukar Point menjadi voucher ' . $reward->title,
            ]);

            $claim->update(['point_transaction_id' => $spend['transaction_id']]);
            $reward->decrement('quantity');

            DB::commit();

            return ApiResponse::success('Reward berhasil diklaim', [
                'id' => (string) $reward->id,
                'claim_id' => (string) $claim->id,
                'title' => (string) $reward->title,
                'kode_voucher' => $claim->kode_voucher,
                'expires_at' => $claim->expires_at?->toIso8601String(),
                'points_spent' => $points,
                'points_balance' => $spend['balance'],
            ]);
        } catch (\RuntimeException $e) {
            DB::rollBack();

            $code = (int) $e->getCode();
            if (in_array($code, [400, 422], true)) {
                return ApiResponse::error($e->getMessage(), $code);
            }

            report($e);
            Log::error('Klaim reward gagal', ['error' => $e->getMessage()]);

            return ApiResponse::error('Gagal memproses klaim reward. Silakan coba lagi nanti.', 500);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            Log::error('Klaim reward gagal', ['error' => $e->getMessage()]);

            return ApiResponse::error('Gagal memproses klaim reward. Silakan coba lagi nanti.', 500);
        }
    }
}
