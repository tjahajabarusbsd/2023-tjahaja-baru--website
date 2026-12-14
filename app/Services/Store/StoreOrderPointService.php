<?php

namespace App\Services\Store;

use App\Models\AccessoryOrder;
use App\Models\ApparelOrder;
use App\Models\Notification;
use App\Services\PointService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Point 1% dari total pesanan toko, diberikan sekali ketika admin menetapkan
 * status "completed" (Selesai). Mengikuti pola MokasAdPointService: nominal
 * dihitung server, idempotent per pesanan, dan tidak dibatasi cap harian
 * aktivitas karena ini reward transaksi.
 */
class StoreOrderPointService
{
    public const RATE_PERCENT = 1;
    public const RULE_KEY = 'store_order_completed';

    public function __construct(private PointService $points)
    {
    }

    public function pointsFor(int $totalPrice): int
    {
        return intdiv(max(0, $totalPrice) * self::RATE_PERCENT, 100);
    }

    public function awardIfEligible(Model $order): bool
    {
        if ($order->status !== 'completed' || $order->poin_diberikan) {
            return false;
        }

        $user = $order->user;

        if (!$user) {
            Log::warning('Pesanan toko selesai tapi user tidak ditemukan', ['order_id' => $order->id]);

            return false;
        }

        $poin = $this->pointsFor((int) $order->total_price);

        if ($poin <= 0) {
            return false;
        }

        $jenis = $order instanceof AccessoryOrder ? 'aksesoris' : 'apparel';
        $itemName = (string) (($order instanceof AccessoryOrder ? $order->accessory : $order->apparel)?->name ?? 'produk');

        try {
            $this->points->award($user, $poin, self::RULE_KEY, [
                'source' => $order,
                'idempotency_key' => 'store_order:' . $jenis . ':' . $order->id,
                'count_toward_cap' => false,
                'title' => 'Pembelian ' . $itemName . ' selesai',
                'note' => 'Point 1% dari pesanan ' . $order->order_no . '.',
                'activity_type' => 'Belanja',
            ]);
        } catch (Throwable $e) {
            Log::error('Gagal memberi Point pesanan toko', [
                'order_id' => $order->id,
                'message' => $e->getMessage(),
            ]);

            return false;
        }

        $order->forceFill([
            'poin' => $poin,
            'poin_diberikan' => true,
            'poin_diberikan_at' => now(),
        ])->saveQuietly();

        Notification::create([
            'user_public_id' => $order->user_public_id,
            'source_type' => $order instanceof AccessoryOrder ? AccessoryOrder::class : ApparelOrder::class,
            'source_id' => $order->id,
            'category' => $jenis === 'aksesoris' ? 'Aksesoris' : 'Apparel',
            'title' => 'Point pembelian masuk',
            'description' => '+' . number_format($poin, 0, ',', '.') . ' Point dari pesanan '
                . $order->order_no . ' (' . $itemName . ').',
            'is_read' => false,
        ]);

        return true;
    }
}
