<?php

namespace App\Services\Store;

use App\Models\AccessoryOrder;
use App\Models\ApparelOrder;
use App\Models\Notification;
use App\Services\Loyalty\LoyaltyLevelService;
use App\Services\PointService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Point 1% dari nilai transaksi toko (1 Point per Rp1.000), diberikan sekali
 * ketika admin menetapkan status "completed" (Selesai). Transaksi di bawah
 * Rp50.000 tidak dapat Point. Nominal dihitung server dari total_price yang
 * tersimpan, bukan dari input klien; idempotent per pesanan dan tidak
 * dibatasi cap harian aktivitas karena ini reward transaksi.
 */
class StoreOrderPointService
{
    public const MIN_PURCHASE_FOR_POINTS = 50_000;
    public const POINTS_PER_RUPIAH = 1_000;
    public const RULE_KEY = 'store_order_completed';

    public function __construct(private PointService $points)
    {
    }

    public function pointsFor(int $totalPrice, ?string $tierSlug = null): int
    {
        if ($totalPrice < self::MIN_PURCHASE_FOR_POINTS) {
            return 0;
        }

        $base = intdiv($totalPrice, self::POINTS_PER_RUPIAH);

        return (int) floor($base * $this->multiplierFor($tierSlug));
    }

    public function multiplierFor(?string $tierSlug): float
    {
        if (! $tierSlug) {
            return 1.0;
        }

        $tier = collect(config('loyalty.tiers', []))->firstWhere('slug', $tierSlug);

        return max(1.0, (float) ($tier['shop_multiplier'] ?? 1.0));
    }

    public function awardIfEligible(Model $order): bool
    {
        // Kunci baris pesanan agar dua proses admin tidak memberi Point dua
        // kali. Kegagalan dilepas ke pemanggil agar transisi status dibatalkan,
        // bukan menyisakan pesanan Selesai tanpa Point.
        return DB::transaction(function () use ($order) {
            $locked = $order->newQuery()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->first();

            if (!$locked) {
                return false;
            }

            if ($locked->status !== 'completed' || $locked->poin_diberikan) {
                return false;
            }

            $user = $locked->user;

            if (!$user) {
                Log::warning('Pesanan toko selesai tapi user tidak ditemukan', ['order_id' => $locked->id]);

                return false;
            }

            $tierSlug = null;
            if ((int) $locked->total_price >= self::MIN_PURCHASE_FOR_POINTS) {
                try {
                    $tierSlug = app(LoyaltyLevelService::class)->evaluate($user)['state']->level_slug ?: null;
                } catch (Throwable $e) {
                    Log::warning('Gagal membaca level untuk multiplier Point toko', [
                        'user_id' => $user->id,
                        'order_id' => $locked->id,
                        'message' => $e->getMessage(),
                    ]);
                }
            }

            $poin = $this->pointsFor((int) $locked->total_price, $tierSlug);

            if ($poin <= 0) {
                return false;
            }

            $jenis = $locked instanceof AccessoryOrder ? 'aksesoris' : 'apparel';
            $itemName = (string) (($locked instanceof AccessoryOrder ? $locked->accessory : $locked->apparel)?->name ?? 'produk');

            try {
                $this->points->award($user, $poin, self::RULE_KEY, [
                    'source' => $locked,
                    'idempotency_key' => 'store_order:' . $jenis . ':' . $locked->id,
                    'count_toward_cap' => false,
                    'title' => 'Pembelian ' . $itemName . ' selesai',
                    'note' => 'Point 1% dari pesanan ' . $locked->order_no . '.',
                    'activity_type' => 'Belanja',
                ]);
            } catch (Throwable $e) {
                Log::error('Gagal memberi Point pesanan toko', [
                    'order_id' => $locked->id,
                    'message' => $e->getMessage(),
                ]);

                throw $e;
            }

            $locked->forceFill([
                'poin' => $poin,
                'poin_diberikan' => true,
                'poin_diberikan_at' => now(),
            ])->saveQuietly();

            Notification::create([
                'user_public_id' => $locked->user_public_id,
                'source_type' => $locked instanceof AccessoryOrder ? AccessoryOrder::class : ApparelOrder::class,
                'source_id' => $locked->id,
                'category' => $jenis === 'aksesoris' ? 'Aksesoris' : 'Apparel',
                'title' => 'Point pembelian masuk',
                'description' => '+' . number_format($poin, 0, ',', '.') . ' Point dari pesanan '
                    . $locked->order_no . ' (' . $itemName . ').',
                'is_read' => false,
            ]);

            return true;
        });
    }
}
