<?php

namespace App\Http\Controllers\Admin;

use App\Services\Store\StoreOrderService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Prologue\Alerts\Facades\Alert;

/**
 * Dasar layar admin untuk pesanan toko (aksesoris & apparel): daftar,
 * filter status, dan verifikasi/ubah status. Perubahan status dijalankan
 * lewat StoreOrderService supaya stok dan Point ikut terjaga.
 */
abstract class StoreOrderCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    /** @return class-string */
    abstract protected function orderModel(): string;

    abstract protected function routeSlug(): string;

    abstract protected function entityLabel(): string;

    /** Nama relasi produk di model pesanan (accessory / apparel). */
    abstract protected function itemRelation(): string;

    public function setup(): void
    {
        $model = $this->orderModel();

        CRUD::setModel($model);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/' . $this->routeSlug());
        CRUD::setEntityNameStrings($this->entityLabel(), $this->entityLabel());

        // Pesanan dibuat dari PWA; admin hanya meninjau dan mengubah status.
        CRUD::denyAccess(['create', 'delete']);
    }

    protected function setupListOperation(): void
    {
        $model = $this->orderModel();

        CRUD::column('order_no')->label('No. pesanan');
        CRUD::addColumn([
            'name' => 'user',
            'type' => 'closure',
            'label' => 'Pemesan',
            'function' => fn ($entry) => trim(($entry->user?->name ?? '-') . ' · ' . ($entry->user?->phone_number ?? '')),
        ]);
        CRUD::addColumn([
            'name' => 'item',
            'type' => 'closure',
            'label' => 'Item',
            'function' => fn ($entry) => $entry->{$this->itemRelation()}?->name ?? '-',
        ]);
        CRUD::column('qty')->label('Qty');
        CRUD::addColumn([
            'name' => 'total_price',
            'type' => 'closure',
            'label' => 'Total',
            'function' => fn ($entry) => 'Rp ' . number_format((int) $entry->total_price, 0, ',', '.'),
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'function' => fn ($entry) => $model::STATUS[$entry->status] ?? $entry->status,
        ]);
        CRUD::addColumn([
            'name' => 'catatan_admin',
            'type' => 'closure',
            'label' => 'Catatan',
            'visibleInTable' => false,
            'function' => fn ($entry) => $entry->catatan_admin ?: '-',
        ]);
        CRUD::addColumn([
            'name' => 'poin',
            'type' => 'closure',
            'label' => 'Point',
            'function' => fn ($entry) => (int) $entry->poin > 0
                ? number_format((int) $entry->poin, 0, ',', '.')
                : '-',
        ]);
        CRUD::addColumn([
            'name' => 'note',
            'type' => 'closure',
            'label' => 'Catatan pembeli',
            'visibleInTable' => false,
            'function' => fn ($entry) => $entry->note ?: '-',
        ]);
        CRUD::column('created_at')->type('datetime')->label('Masuk');

        CRUD::orderBy('created_at', 'desc');

        CRUD::filter('status')
            ->type('dropdown')
            ->label('Status')
            ->values($model::STATUS)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'status', $value));
    }

    protected function setupUpdateOperation(): void
    {
        $model = $this->orderModel();
        $entry = $this->crud->getCurrentEntry();

        CRUD::addField([
            'name' => 'ringkasan_pesanan',
            'type' => 'custom_html',
            'value' => view('admin.store_order_summary', [
                'order' => $entry,
                'item' => $entry ? $entry->{$this->itemRelation()} : null,
                'statusLabel' => $entry ? ($model::STATUS[$entry->status] ?? $entry->status) : '-',
            ])->render(),
        ]);

        CRUD::field('status')
            ->type('select_from_array')
            ->label('Status pesanan')
            ->options($model::STATUS)
            ->hint('Menunggu verifikasi → Dikonfirmasi (stok dipotong) → Selesai (Point 1% masuk). Dibatalkan setelah dikonfirmasi akan mengembalikan stok.');

        CRUD::field('catatan_admin')
            ->type('textarea')
            ->label('Catatan admin (opsional)')
            ->attributes(['rows' => 3])
            ->hint('Alasan pembatalan atau catatan verifikasi; ikut tampil di halaman status pesanan pengguna.');
    }

    protected function setupShowOperation(): void
    {
        $model = $this->orderModel();

        CRUD::column('order_no')->label('No. pesanan');
        CRUD::addColumn([
            'name' => 'user',
            'type' => 'closure',
            'label' => 'Pemesan',
            'function' => fn ($entry) => trim(($entry->user?->name ?? '-') . ' · ' . ($entry->user?->phone_number ?? '')),
        ]);
        CRUD::addColumn([
            'name' => 'item',
            'type' => 'closure',
            'label' => 'Item',
            'function' => fn ($entry) => $entry->{$this->itemRelation()}?->name ?? '-',
        ]);
        CRUD::column('qty')->label('Qty');
        CRUD::addColumn([
            'name' => 'total_price',
            'type' => 'closure',
            'label' => 'Total',
            'function' => fn ($entry) => 'Rp ' . number_format((int) $entry->total_price, 0, ',', '.'),
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'function' => fn ($entry) => $model::STATUS[$entry->status] ?? $entry->status,
        ]);
        CRUD::column('note')->label('Catatan pembeli');
        CRUD::column('catatan_admin')->label('Catatan admin');
        CRUD::addColumn([
            'name' => 'poin',
            'type' => 'closure',
            'label' => 'Point diberikan',
            'function' => fn ($entry) => (int) $entry->poin > 0
                ? number_format((int) $entry->poin, 0, ',', '.') . ' Point'
                : 'Belum',
        ]);
        CRUD::column('created_at')->type('datetime')->label('Dibuat');
        CRUD::column('updated_at')->type('datetime')->label('Diperbarui');
    }

    public function update()
    {
        $id = $this->crud->getCurrentEntryId();
        $model = $this->orderModel();
        $order = $model::findOrFail($id);

        $data = request()->validate([
            'status' => ['required', 'string', Rule::in(array_keys($model::STATUS))],
            'catatan_admin' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            app(StoreOrderService::class)->adminTransition(
                $order,
                (string) $data['status'],
                $data['catatan_admin'] ?? null,
            );
        } catch (ValidationException $e) {
            Alert::error($e->validator->errors()->first())->flash();

            throw $e;
        } catch (\Throwable $e) {
            Log::error('Gagal mengubah status pesanan toko', [
                'order_id' => $id,
                'message' => $e->getMessage(),
            ]);

            Alert::error('Status pesanan gagal diubah. Cek log aplikasi.')->flash();

            throw $e;
        }

        Alert::success('Status pesanan diperbarui.')->flash();

        return redirect()->to($this->crud->route . '/' . $id . '/edit');
    }
}
