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
        CRUD::column('audience')
            ->type('select_from_array')
            ->options(DailyDeal::AUDIENCES)
            ->label('Audiens');
        CRUD::column('discount_text')->label('Diskon / Penawaran');
        CRUD::column('merchant')
            ->type('select')
            ->entity('merchant')
            ->attribute('title')
            ->label('Merchant');
        CRUD::column('start_date')->type('date')->label('Mulai');
        CRUD::column('end_date')->type('date')->label('Selesai');
        CRUD::column('aktif')->type('boolean')->label('Aktif?');
        CRUD::column('sort_order')->label('Urutan');

        CRUD::filter('aktif')
            ->type('simple')
            ->label('Hanya yang aktif')
            ->whenActive(fn () => CRUD::addClause('where', 'aktif', true));

        CRUD::filter('audience')
            ->type('dropdown')
            ->label('Audiens')
            ->values(DailyDeal::AUDIENCES)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'audience', $value));
    }

    protected function setupCreateOperation()
    {
        CRUD::setValidation([
            'title' => 'required|string|max:255',
            'audience' => 'required|in:' . implode(',', array_keys(DailyDeal::AUDIENCES)),
            'merchant_id' => 'nullable|exists:merchants,id',
            'discount_text' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'terms' => 'nullable|string',
            'image' => 'nullable',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'aktif' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        CRUD::field('title')->type('text')->label('Judul Deal');
        CRUD::field('audience')
            ->type('select_from_array')
            ->options(DailyDeal::AUDIENCES)
            ->label('Audiens')
            ->allows_null(false)
            ->hint('Umum tampil untuk semua user. Khusus Silver tampil untuk level Silver ke atas.');
        CRUD::field('merchant_id')
            ->type('relationship')
            ->label('Merchant (opsional)')
            ->hint('Kosongkan bila deal tidak terkait merchant tertentu.');
        CRUD::field('discount_text')->type('text')->label('Diskon / Penawaran')->hint('Contoh: Diskon 10%, Gratis es teh.');
        CRUD::field('description')->type('textarea')->label('Deskripsi')->attributes(['rows' => 3]);
        CRUD::field('terms')->type('textarea')->label('Syarat & Ketentuan')->attributes(['rows' => 3]);
        CRUD::field('image')->type('image')->label('Gambar')->upload(true)->hint('Opsional.');
        CRUD::field('start_date')->type('date')->label('Tanggal Mulai');
        CRUD::field('end_date')->type('date')->label('Tanggal Selesai');
        CRUD::field('aktif')->type('checkbox')->label('Aktif / tampil di Beranda')->default(false);
        CRUD::field('sort_order')->type('number')->label('Urutan')->default(0);
    }

    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }
}
