<?php

namespace App\Services\Store;

use App\Models\AccessoryOrder;
use App\Models\ApparelOrder;
use App\Models\Notification;
use App\Services\Mission\WeeklyMissionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu pintu perubahan pesanan toko (aksesoris & apparel): ubah oleh user,
 * batal oleh user, dan verifikasi/ubah status oleh admin.
 *
 * Transisi status: pending -> confirmed -> completed; pending/confirmed ->
 * cancelled. Stok dipotong saat admin mengonfirmasi dan dikembalikan bila
 * pesanan dibatalkan setelah dipotong. Point 1% (1 Point per Rp1.000, minimal
 * transaksi Rp50.000) diberikan di StoreOrderPointService saat completed.
 */
class StoreOrderService
{
    public function __construct(
        private StoreOrderPointService $points,
        private readonly WeeklyMissionService $weeklyMissions
    ) {
    }

    /** Status yang boleh dicapai dari status saat ini. */
    public const TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function jenis(Model $order): string
    {
        return $order instanceof AccessoryOrder ? 'aksesoris' : 'apparel';
    }

    public function item(Model $order): ?Model
    {
        return $order instanceof AccessoryOrder ? $order->accessory : $order->apparel;
    }

    /** Bentuk pesanan untuk PWA; label & hak aksi ditentukan server. */
    public function present(Model $order): array
    {
        $item = $this->item($order);
        $status = (string) $order->status;

        return [
            'id' => (int) $order->id,
            'order_no' => (string) $order->order_no,
            'jenis' => $this->jenis($order),
            'item_id' => (int) ($order instanceof AccessoryOrder ? $order->accessory_id : $order->apparel_id),
            'item_name' => (string) ($item->name ?? '-'),
            'item_image' => $item?->image ? asset($item->image) : null,
            'qty' => (int) $order->qty,
            'unit_price' => (int) $order->unit_price,
            'total_price' => (int) $order->total_price,
            'note' => $order->note,
            'status' => $status,
            'status_label' => $order::STATUS[$status] ?? $status,
            'status_tone' => $order::STATUS_TONE[$status] ?? 'neutral',
            'can_edit' => $status === 'pending',
            'can_cancel' => $status === 'pending',
            'catatan_admin' => $order->catatan_admin,
            'cancel_reason' => $order->cancel_reason,
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
            'poin' => (int) $order->poin,
            'poin_diberikan' => (bool) $order->poin_diberikan,
            'created_at' => $order->created_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];
    }

    /** Ubah jumlah & catatan oleh user; hanya saat status pending. */
    public function updateByUser(Model $order, int $qty, ?string $note): Model
    {
        return DB::transaction(function () use ($order, $qty, $note) {
            $this->assertPending($order, 'Pesanan sudah diproses, jumlah tidak bisa diubah lagi.');

            $item = $this->item($order);

            if (!$item) {
                throw ValidationException::withMessages([
                    'qty' => 'Produk pesanan ini sudah tidak tersedia.',
                ]);
            }

            $stock = (int) $item->stock;

            if ($qty < 1 || $qty > $stock) {
                throw ValidationException::withMessages([
                    'qty' => 'Jumlah melebihi stok tersedia (' . $stock . ' pcs).',
                ]);
            }

            // Harga bisa berubah antara pesan dan verifikasi admin, jadi total
            // dihitung ulang dari harga produk saat ini, bukan dari kiriman klien.
            $price = (int) $item->price;

            $order->forceFill([
                'qty' => $qty,
                'unit_price' => $price,
                'total_price' => $price * $qty,
                'note' => $note,
            ])->save();

            return $order->refresh();
        });
    }

    /** Batalkan oleh user; hanya saat status pending. */
    public function cancelByUser(Model $order, ?string $reason): Model
    {
        return DB::transaction(function () use ($order, $reason) {
            $this->assertPending($order, 'Pesanan sudah diproses. Hubungi sales untuk pembatalan.');

            $order->forceFill([
                'status' => 'cancelled',
                'cancel_reason' => $reason,
                'cancelled_at' => now(),
            ])->save();

            $this->notifyStatus($order->refresh(), 'cancelled');

            return $order->refresh();
        });
    }

    /** Verifikasi / ubah status oleh admin. */
    public function adminTransition(Model $order, string $status, ?string $catatanAdmin = null): Model
    {
        $old = (string) $order->status;

        if (!array_key_exists($status, $order::STATUS)) {
            throw ValidationException::withMessages([
                'status' => 'Status pesanan tidak dikenal.',
            ]);
        }

        if ($status === $old) {
            if ($catatanAdmin !== null) {
                $order->forceFill(['catatan_admin' => $catatanAdmin])->save();
            }

            return $order->refresh();
        }

        $allowed = self::TRANSITIONS[$old] ?? [];

        if (!in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => 'Status tidak bisa diubah dari ' . ($order::STATUS[$old] ?? $old)
                    . ' ke ' . ($order::STATUS[$status] ?? $status) . '.',
            ]);
        }

        return DB::transaction(function () use ($order, $status, $catatanAdmin) {
            $payload = ['status' => $status, 'catatan_admin' => $catatanAdmin];

            if ($status === 'completed') {
                $payload['completed_at'] = now();
            }

            if ($status === 'confirmed' && !$order->stok_dipotong) {
                $this->deductStock($order);
                $payload['stok_dipotong'] = true;
            }

            if ($status === 'cancelled') {
                if ($order->stok_dipotong) {
                    $this->restoreStock($order);
                    $payload['stok_dipotong'] = false;
                }

                $payload['cancelled_at'] = now();
            }

            $order->forceFill($payload)->save();

            if ($status === 'completed') {
                $this->points->awardIfEligible($order->refresh());
                $order->refresh();

                try {
                    if ($order->user) {
                        $this->weeklyMissions->awardIfEligible($order->user);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Gagal memberi Point misi mingguan dari pesanan toko', [
                        'order_id' => $order->id,
                        'message' => $e->getMessage(),
                    ]);
                }

                try {
                    if ($order->user) {
                        app(\App\Services\Loyalty\LoyaltyLevelService::class)->evaluate($order->user);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Gagal mengevaluasi level dari pesanan toko', [
                        'order_id' => $order->id,
                        'message' => $e->getMessage(),
                    ]);
                }
            }

            $this->notifyStatus($order->refresh(), $status);

            return $order->refresh();
        });
    }

    private function assertPending(Model $order, string $message): void
    {
        if ($order->status !== 'pending') {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    private function deductStock(Model $order): void
    {
        $item = $this->item($order);

        if (!$item) {
            throw ValidationException::withMessages([
                'status' => 'Produk pesanan tidak ditemukan, stok tidak bisa dipotong.',
            ]);
        }

        $locked = $item->newQuery()->whereKey($item->getKey())->lockForUpdate()->first();
        $stock = (int) ($locked->stock ?? 0);
        $qty = (int) $order->qty;

        if ($stock < $qty) {
            throw ValidationException::withMessages([
                'status' => 'Stok tidak cukup untuk konfirmasi (sisa ' . $stock . ' pcs, butuh ' . $qty . ' pcs).',
            ]);
        }

        $locked->decrement('stock', $qty);
    }

    private function restoreStock(Model $order): void
    {
        $item = $this->item($order);

        if (!$item) {
            return;
        }

        $item->newQuery()->whereKey($item->getKey())->increment('stock', (int) $order->qty);
    }

    private function notifyStatus(Model $order, string $status): void
    {
        $label = $order::STATUS[$status] ?? $status;
        $itemName = (string) ($this->item($order)?->name ?? 'produk');

        $title = match ($status) {
            'confirmed' => 'Pesanan dikonfirmasi',
            'completed' => 'Pesanan selesai',
            'cancelled' => 'Pesanan dibatalkan',
            default => 'Status pesanan diperbarui',
        };

        Notification::create([
            'user_public_id' => $order->user_public_id,
            'source_type' => $order::class,
            'source_id' => $order->id,
            'category' => $this->jenis($order) === 'aksesoris' ? 'Aksesoris' : 'Apparel',
            'title' => $title,
            'description' => 'Pesanan ' . $order->order_no . ' (' . $itemName . ') sekarang berstatus ' . $label . '.',
            'is_read' => false,
        ]);
    }
}
