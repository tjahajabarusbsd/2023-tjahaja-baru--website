<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\v1\Concerns\HandlesStoreOrders;
use App\Models\Apparel;
use App\Models\ApparelCategory;
use App\Models\ApparelOrder;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApparelController extends Controller
{
    use HandlesStoreOrders;

    /**
     * GET /api/v1/apparels
     * Parameter opsional: apparel_category_id, q, sort (newest|price_asc|price_desc|name)
     */
    public function index(Request $request): JsonResponse
    {
        $query = Apparel::with('category:id,name')
            ->where('is_active', true);

        if ($request->filled('apparel_category_id')) {
            $query->where('apparel_category_id', (int) $request->input('apparel_category_id'));
        }

        if ($request->filled('q')) {
            $term = trim((string) $request->input('q'));
            $query->where('name', 'like', '%' . $term . '%');
        }

        switch ($request->input('sort')) {
            case 'price_asc':
                $query->orderBy('price');
                break;
            case 'price_desc':
                $query->orderByDesc('price');
                break;
            case 'name':
                $query->orderBy('name');
                break;
            default:
                $query->latest();
        }

        $items = $query->limit(100)->get()
            ->map(fn (Apparel $apparel) => $this->formatApparel($apparel));

        $counts = Apparel::where('is_active', true)
            ->selectRaw('apparel_category_id, count(*) as total')
            ->groupBy('apparel_category_id')
            ->pluck('total', 'apparel_category_id');

        $categories = ApparelCategory::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (ApparelCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'total' => (int) ($counts[$category->id] ?? 0),
            ]);

        return ApiResponse::success('Daftar apparel berhasil diambil', [
            'items' => $items,
            'categories' => $categories,
            'total' => $items->count(),
        ]);
    }

    /**
     * GET /api/v1/apparels/{id}
     */
    public function show(int $id): JsonResponse
    {
        $apparel = Apparel::with('category:id,name')
            ->where('is_active', true)
            ->find($id);

        if (!$apparel) {
            return ApiResponse::error('Apparel tidak ditemukan.', 404);
        }

        return ApiResponse::success('Detail apparel berhasil diambil', $this->formatApparel($apparel));
    }

    /**
     * POST /api/v1/apparels/{id}/order
     * body: { "qty": 1, "note": "opsional" }
     */
    public function order(Request $request, int $id): JsonResponse
    {
        $user = auth()->user();

        if (!$user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        $apparel = Apparel::where('is_active', true)->find($id);

        if (!$apparel) {
            return ApiResponse::error('Apparel tidak ditemukan.', 404);
        }

        $data = $request->validate([
            'qty' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $qty = (int) $data['qty'];

        if ($apparel->stock <= 0) {
            return ApiResponse::error('Stok apparel ini sedang kosong.', 422);
        }

        if ($qty > $apparel->stock) {
            return ApiResponse::error(
                'Jumlah melebihi stok tersedia (' . $apparel->stock . ' pcs).',
                422
            );
        }

        $period = now()->format('ym');
        $orderNo = app(\App\Services\Sequence\DocumentNumberService::class)->next(
            'APR',
            $period,
            function () use ($period) {
                $max = ApparelOrder::where('order_no', 'like', 'APR' . $period . '%')->max('order_no');

                return $max ? (int) substr((string) $max, -4) : 0;
            }
        );

        $order = ApparelOrder::create([
            'order_no' => $orderNo,
            'user_public_id' => $user->id,
            'apparel_id' => $apparel->id,
            'qty' => $qty,
            'unit_price' => (int) $apparel->price,
            'total_price' => (int) $apparel->price * $qty,
            'note' => $data['note'] ?? null,
            'status' => 'pending',
        ]);

        Notification::create([
            'user_public_id' => $user->id,
            'source_type' => ApparelOrder::class,
            'source_id' => $order->id,
            'category' => 'Apparel',
            'title' => 'Pesanan Apparel Diterima',
            'description' => "Pesanan {$orderNo} untuk {$apparel->name} ({$qty} pcs) sedang diproses.",
            'is_read' => false,
        ]);

        return ApiResponse::success('Pesanan apparel berhasil dikirim', [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'apparel_id' => $apparel->id,
            'apparel_name' => $apparel->name,
            'qty' => $order->qty,
            'unit_price' => $order->unit_price,
            'total_price' => $order->total_price,
            'status' => $order->status,
            'created_at' => $order->created_at?->toIso8601String(),
        ]);
    }

    private function formatApparel(Apparel $apparel): array
    {
        return [
            'id' => $apparel->id,
            'name' => $apparel->name,
            'price' => (int) $apparel->price,
            'stock' => (int) $apparel->stock,
            'in_stock' => $apparel->stock > 0,
            'description' => $apparel->description,
            'image' => $apparel->image ? asset($apparel->image) : null,
            'category_id' => $apparel->apparel_category_id,
            'category_name' => $apparel->category?->name,
        ];
    }

    protected function storeOrderModel(): string
    {
        return ApparelOrder::class;
    }

    protected function storeOrderRelation(): string
    {
        return 'apparel';
    }
}
