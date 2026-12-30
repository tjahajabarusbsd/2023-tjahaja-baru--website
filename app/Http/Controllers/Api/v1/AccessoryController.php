<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\v1\Concerns\HandlesStoreOrders;
use App\Models\Accessory;
use App\Models\AccessoryOrder;
use App\Models\Category;
use App\Models\NomorRangka;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccessoryController extends Controller
{
    use HandlesStoreOrders;

    /**
     * GET /api/v1/accessories
     * Parameter opsional: category_id, q, sort (newest|price_asc|price_desc|name)
     */
    public function index(Request $request): JsonResponse
    {
        $query = Accessory::with('category:id,name')
            ->where('is_active', true);

        if ($request->filled('category_id')) {
            $query->where('category_id', (int) $request->input('category_id'));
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
            ->map(fn (Accessory $accessory) => $this->formatAccessory($accessory));

        $counts = Accessory::where('is_active', true)
            ->selectRaw('category_id, count(*) as total')
            ->groupBy('category_id')
            ->pluck('total', 'category_id');

        $categories = Category::orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'total' => (int) ($counts[$category->id] ?? 0),
            ]);

        return ApiResponse::success('Daftar aksesoris berhasil diambil', [
            'items' => $items,
            'categories' => $categories,
            'total' => $items->count(),
        ]);
    }

    /**
     * GET /api/v1/accessories/{id}
     */
    public function show(int $id): JsonResponse
    {
        $accessory = Accessory::with('category:id,name')
            ->where('is_active', true)
            ->find($id);

        if (!$accessory) {
            return ApiResponse::error('Aksesoris tidak ditemukan.', 404);
        }

        return ApiResponse::success(
            'Detail aksesoris berhasil diambil',
            $this->formatAccessory($accessory)
        );
    }

    /**
     * GET /api/v1/accessories/motor-context
     * Motor milik user + kategori motor hasil pencocokan nama model.
     */
    public function motorContext(): JsonResponse
    {
        $user = auth()->user();

        if (!$user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        $motors = NomorRangka::where('user_public_id', $user->id)
            ->get(['id', 'nama_model', 'nomor_plat', 'status_verifikasi'])
            ->map(function (NomorRangka $motor) {
                $category = $motor->nama_model
                    ? Category::matchCategoryByModelName($motor->nama_model)
                    : null;

                return [
                    'motor_id' => (string) $motor->id,
                    'nama_model' => (string) $motor->nama_model,
                    'nomor_plat' => (string) $motor->nomor_plat,
                    'status_verifikasi' => $motor->status_verifikasi,
                    'category_id' => $category?->id,
                    'category_name' => $category?->name,
                ];
            })
            ->values();

        // Prioritaskan motor terverifikasi yang kategorinya berhasil dikenali.
        $default = $motors->first(fn (array $motor) => $motor['category_id'] && $motor['status_verifikasi'] === 'verified')
            ?: $motors->first(fn (array $motor) => (bool) $motor['category_id']);

        return ApiResponse::success('Konteks motor berhasil diambil', [
            'motors' => $motors,
            'default_category_id' => $default['category_id'] ?? null,
            'default_category_name' => $default['category_name'] ?? null,
            'default_motor_name' => $default['nama_model'] ?? null,
        ]);
    }

    /**
     * POST /api/v1/accessories/{id}/order
     * body: { "qty": 1, "note": "opsional" }
     */
    public function order(Request $request, int $id): JsonResponse
    {
        $user = auth()->user();

        if (!$user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        $accessory = Accessory::where('is_active', true)->find($id);

        if (!$accessory) {
            return ApiResponse::error('Aksesoris tidak ditemukan.', 404);
        }

        $data = $request->validate([
            'qty' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $qty = (int) $data['qty'];

        if ($accessory->stock <= 0) {
            return ApiResponse::error('Stok aksesoris ini sedang kosong.', 422);
        }

        if ($qty > $accessory->stock) {
            return ApiResponse::error(
                'Jumlah melebihi stok tersedia (' . $accessory->stock . ' pcs).',
                422
            );
        }

        $period = now()->format('ym');
        $orderNo = app(\App\Services\Sequence\DocumentNumberService::class)->next(
            'ACC',
            $period,
            function () use ($period) {
                $max = AccessoryOrder::where('order_no', 'like', 'ACC' . $period . '%')->max('order_no');

                return $max ? (int) substr((string) $max, -4) : 0;
            }
        );

        $order = AccessoryOrder::create([
            'order_no' => $orderNo,
            'user_public_id' => $user->id,
            'accessory_id' => $accessory->id,
            'qty' => $qty,
            'unit_price' => (int) $accessory->price,
            'total_price' => (int) $accessory->price * $qty,
            'note' => $data['note'] ?? null,
            'status' => 'pending',
        ]);

        Notification::create([
            'user_public_id' => $user->id,
            'source_type' => AccessoryOrder::class,
            'source_id' => $order->id,
            'category' => 'Aksesoris',
            'title' => 'Pesanan Aksesoris Diterima',
            'description' => "Pesanan {$orderNo} untuk {$accessory->name} ({$qty} pcs) sedang diproses.",
            'is_read' => false,
        ]);

        return ApiResponse::success('Pesanan aksesoris berhasil dikirim', [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'accessory_id' => $accessory->id,
            'accessory_name' => $accessory->name,
            'qty' => $order->qty,
            'unit_price' => $order->unit_price,
            'total_price' => $order->total_price,
            'status' => $order->status,
            'created_at' => $order->created_at?->toIso8601String(),
        ]);
    }

    private function formatAccessory(Accessory $accessory): array
    {
        return [
            'id' => $accessory->id,
            'name' => $accessory->name,
            'price' => (int) $accessory->price,
            'stock' => (int) $accessory->stock,
            'in_stock' => $accessory->stock > 0,
            'description' => $accessory->description,
            'image' => $accessory->image ? asset($accessory->image) : null,
            'category_id' => $accessory->category_id,
            'category_name' => $accessory->category?->name,
        ];
    }

    protected function storeOrderModel(): string
    {
        return AccessoryOrder::class;
    }

    protected function storeOrderRelation(): string
    {
        return 'accessory';
    }
}
