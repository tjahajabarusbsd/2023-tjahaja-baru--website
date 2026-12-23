<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Reward;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MerchantVoucherController extends Controller
{
    /**
     * Voucher yang sedang berjalan milik merchant (diambil dari tabel rewards):
     * aktif = true dan periode berlaku mencakup hari ini.
     */
    public function index(Request $request): JsonResponse
    {
        $merchant = $request->user()->merchant;
        $now = now();

        $rewards = Reward::query()
            ->where('merchant_id', $merchant->id)
            ->where('aktif', true)
            ->where(function ($query) use ($now) {
                $query->whereNull('masa_berlaku_mulai')
                    ->orWhere('masa_berlaku_mulai', '<=', $now->toDateString());
            })
            ->where(function ($query) use ($now) {
                $query->whereNull('masa_berlaku_selesai')
                    ->orWhere('masa_berlaku_selesai', '>=', $now);
            })
            ->orderByDesc('id')
            ->get();

        $items = $rewards->map(function (Reward $reward) {
            $start = $reward->masa_berlaku_mulai
                ? Carbon::parse($reward->masa_berlaku_mulai)->toDateString()
                : null;
            $end = $reward->masa_berlaku_selesai
                ? Carbon::parse($reward->masa_berlaku_selesai)->toDateString()
                : null;

            return [
                'id' => (string) $reward->id,
                'title' => (string) $reward->title,
                'description' => $reward->deskripsi,
                'terms_conditions' => $reward->terms_conditions,
                'image_url' => $reward->image ? asset($reward->image) : null,
                'point' => (int) $reward->point,
                'quantity' => (int) $reward->quantity,
                'discount_type' => $reward->discount_type,
                'discount_value' => $reward->discount_value !== null ? (float) $reward->discount_value : null,
                'discount_label' => $this->discountLabel($reward),
                'type' => $reward->type,
                'period' => [
                    'start_date' => $start,
                    'end_date' => $end,
                ],
            ];
        })->values()->all();

        return ApiResponse::success('Daftar voucher berjalan berhasil diambil', [
            'items' => $items,
            'total' => count($items),
        ]);
    }

    private function discountLabel(Reward $reward): string
    {
        $value = $reward->discount_value;

        if ($value === null) {
            return 'Voucher';
        }

        if (in_array((string) $reward->discount_type, ['percentage', 'persen', 'percent'], true)) {
            $formatted = rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');

            return 'Diskon ' . $formatted . '%';
        }

        return 'Potongan Rp ' . number_format((float) $value, 0, ',', '.');
    }
}
