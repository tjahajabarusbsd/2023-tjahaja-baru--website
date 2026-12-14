<?php

namespace App\Http\Controllers\Api\v1\Concerns;

use App\Helpers\ApiResponse;
use App\Services\Store\StoreOrderService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint "Pesanan Saya" untuk dua katalog toko (aksesoris & apparel).
 * Controller pemakai cukup menyebut model dan relasi produknya.
 */
trait HandlesStoreOrders
{
    /** @return class-string<Model> */
    abstract protected function storeOrderModel(): string;

    /** Nama relasi produk di model pesanan (accessory / apparel). */
    abstract protected function storeOrderRelation(): string;

    public function orders(Request $request): JsonResponse
    {
        $user = auth()->user();

        if (!$user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        $model = $this->storeOrderModel();
        $service = app(StoreOrderService::class);

        $query = $model::with($this->storeOrderRelation())
            ->where('user_public_id', $user->id)
            ->latest();

        $status = (string) $request->input('status', '');
        if ($status !== '' && array_key_exists($status, $model::STATUS)) {
            $query->where('status', $status);
        }

        $paginator = $query->paginate(10);

        return ApiResponse::success('Daftar pesanan berhasil diambil', [
            'data' => $paginator->getCollection()
                ->map(fn (Model $order) => $service->present($order))
                ->values()
                ->all(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'statuses' => collect($model::STATUS)
                ->map(fn ($label, $key) => ['value' => $key, 'label' => $label])
                ->values()
                ->all(),
        ]);
    }

    public function showOrder(int $id): JsonResponse
    {
        $order = $this->findOwnOrder($id);

        if (!$order) {
            return ApiResponse::error('Pesanan tidak ditemukan.', 404);
        }

        return ApiResponse::success('Detail pesanan berhasil diambil', [
            'order' => app(StoreOrderService::class)->present($order),
        ]);
    }

    public function updateOrder(Request $request, int $id): JsonResponse
    {
        $order = $this->findOwnOrder($id);

        if (!$order) {
            return ApiResponse::error('Pesanan tidak ditemukan.', 404);
        }

        $data = $request->validate([
            'qty' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $service = app(StoreOrderService::class);
        $order = $service->updateByUser($order, (int) $data['qty'], $data['note'] ?? null);

        return ApiResponse::success('Pesanan berhasil diperbarui', [
            'order' => $service->present($order),
        ]);
    }

    public function cancelOrder(Request $request, int $id): JsonResponse
    {
        $order = $this->findOwnOrder($id);

        if (!$order) {
            return ApiResponse::error('Pesanan tidak ditemukan.', 404);
        }

        $data = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $service = app(StoreOrderService::class);
        $order = $service->cancelByUser($order, $data['cancel_reason'] ?? null);

        return ApiResponse::success('Pesanan berhasil dibatalkan', [
            'order' => $service->present($order),
        ]);
    }

    private function findOwnOrder(int $id): ?Model
    {
        $user = auth()->user();

        if (!$user) {
            return null;
        }

        $model = $this->storeOrderModel();

        return $model::with($this->storeOrderRelation())
            ->where('user_public_id', $user->id)
            ->find($id);
    }
}
