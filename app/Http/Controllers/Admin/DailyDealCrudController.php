<?php

namespace App\Http\Controllers\Admin;

use App\Models\DailyDeal;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

class DailyDealCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup()
    {
        CRUD::setModel(DailyDeal::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/daily-deal');
        CRUD::setEntityNameStrings('deal harian', 'deal harian');
    }

    protected function setupListOperation()
    {
        CRUD::column('image')->type('image')->label('Gambar');
        CRUD::column('title')->label('Judul');
        CRUD::column('merchant')
            ->type('select')
            ->entity('merchant')
            ->attribute('title')
            ->label('Merchant');
        CRUD::addColumn([
            'name' => 'point_cost',
            'type' => 'closure',
            'label' => 'Harga Point',
            'function' => fn ($entry) => $entry->point_cost !== null
                ? number_format((int) $entry->point_cost, 0, ',', '.') . ' Point'
                : 'Belum diisi',
        ]);
        CRUD::addColumn([
            'name' => 'min_level',
            'type' => 'closure',
            'label' => 'Level minimum',
            'function' => fn ($entry) => $entry->min_level_label ?? 'Semua level',
        ]);
        CRUD::addColumn([
            'name' => 'daily_quota',
            'type' => 'closure',
            'label' => 'Kuota/hari',
            'function' => fn ($entry) => $entry->daily_quota !== null ? (string) $entry->daily_quota : 'Tanpa batas',
        ]);
        CRUD::column('max_per_user_per_day')->label('Maks/user/hari');
        CRUD::column('discount_text')->label('Diskon / Penawaran');
        CRUD::column('start_date')->type('date')->label('Mulai');
        CRUD::column('end_date')->type('date')->label('Selesai');
        CRUD::column('aktif')->type('boolean')->label('Aktif?');

        CRUD::filter('aktif')
            ->type('simple')
            ->label('Hanya yang aktif')
            ->whenActive(fn () => CRUD::addClause('where', 'aktif', true));

        CRUD::filter('min_level')
            ->type('dropdown')
            ->label('Level minimum')
            ->values(['semua' => 'Semua level'] + DailyDeal::MIN_LEVELS)
            ->whenActive(function ($value) {
                if ($value === 'semua') {
                    CRUD::addClause('whereNull', 'min_level');
                } else {
                    CRUD::addClause('where', 'min_level', $value);
                }
            });

        CRUD::filter('merchant')
            ->type('dropdown')
            ->label('Merchant')
            ->values(\App\Models\Merchant::orderBy('title')->pluck('title', 'id')->toArray())
            ->whenActive(fn ($value) => CRUD::addClause('where', 'merchant_id', $value));
    }

    protected function setupCreateOperation()
    {
        CRUD::setValidation([
            'title' => 'required|string|max:255',
            'merchant_id' => 'required|exists:merchants,id',
            'point_cost' => 'required|integer|min:1|max:1000000',
            'min_level' => 'nullable|in:' . implode(',', array_keys(DailyDeal::MIN_LEVELS)),
            'daily_quota' => 'nullable|integer|min:1|max:100000',
            'max_per_user_per_day' => 'required|integer|min:1|max:10',
            'discount_text' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'terms' => 'nullable|string',
            'image' => 'nullable',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'aktif' => 'boolean',
        ], [
            'point_cost.required' => 'Harga Point deal wajib diisi.',
            'point_cost.min' => 'Harga Point minimal 1.',
            'merchant_id.required' => 'Merchant wajib dipilih.',
            'max_per_user_per_day.required' => 'Batas penukaran per user per hari wajib diisi.',
        ]);

        CRUD::field('title')->type('text')->label('Judul Deal');
        CRUD::field('merchant_id')
            ->type('relationship')
            ->label('Merchant')
            ->hint('Wajib. Voucher hanya bisa dipakai di merchant ini.');
        CRUD::field('point_cost')
            ->type('number')
            ->label('Harga Point')
            ->attributes(['min' => 1, 'step' => 1])
            ->hint('Jumlah Point yang dipotong saat konsumen menukar deal ini. Contoh: 100.');
        CRUD::field('min_level')
            ->type('select_from_array')
            ->label('Level minimum')
            ->options(DailyDeal::MIN_LEVELS)
            ->allows_null(true)
            ->default(null)
            ->hint('Kosongkan untuk semua level. Deal level Silver/Gold/Platinum tetap tampil ke semua level, tetapi terkunci bagi yang belum memenuhi.');
        CRUD::field('daily_quota')
            ->type('number')
            ->label('Kuota per hari')
            ->attributes(['min' => 1, 'step' => 1])
            ->hint('Opsional. Kosongkan bila tanpa batas kuota harian.');
        CRUD::field('max_per_user_per_day')
            ->type('number')
            ->label('Maks. tukar per user per hari')
            ->default(1)
            ->attributes(['min' => 1, 'max' => 10])
            ->hint('Default 1 kali per user per hari untuk deal ini.');
        CRUD::field('discount_text')->type('text')->label('Diskon / Penawaran')->hint('Contoh: Es krim gratis, Diskon 10%.');
        CRUD::field('description')->type('textarea')->label('Deskripsi')->attributes(['rows' => 3]);
        CRUD::field('terms')->type('textarea')->label('Syarat & Ketentuan')->attributes(['rows' => 3]);
        CRUD::field('image')->type('image')->label('Gambar')->upload(true)->hint('Opsional.');
        CRUD::field('start_date')->type('date')->label('Tanggal Mulai');
        CRUD::field('end_date')->type('date')->label('Tanggal Selesai');
        CRUD::field('aktif')->type('checkbox')->label('Aktif / masuk undian deal harian')->default(false);
    }

    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }
}
