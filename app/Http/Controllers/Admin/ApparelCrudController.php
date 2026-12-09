<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\ApparelRequest;
use App\Models\ApparelCategory;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * CRUD apparel (katalog toko PWA).
 */
class ApparelCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup()
    {
        CRUD::setModel(\App\Models\Apparel::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/apparel');
        CRUD::setEntityNameStrings('apparel', 'apparel');
    }

    protected function setupListOperation()
    {
        CRUD::column('image')
            ->type('image')
            ->label('Gambar');
        CRUD::column('name')->label('Nama');
        CRUD::column('category')
            ->type('select')
            ->entity('category')
            ->attribute('name')
            ->label('Kategori apparel');
        CRUD::column('price')->type('number')->label('Harga');
        CRUD::column('stock')->type('number')->label('Stok');
        CRUD::column('is_active')
            ->type('closure')
            ->label('Status')
            ->function(fn ($entry) => $entry->is_active ? 'Tampil' : 'Disembunyikan');
        CRUD::column('updated_at')->label('Diperbarui');

        CRUD::filter('apparel_category_id')
            ->type('dropdown')
            ->label('Kategori apparel')
            ->values(ApparelCategory::orderBy('sort_order')->orderBy('name')->get()->pluck('name', 'id')->toArray())
            ->whenActive(fn ($value) => CRUD::addClause('where', 'apparel_category_id', $value));

        CRUD::filter('is_active')
            ->type('simple')
            ->label('Hanya yang tampil')
            ->whenActive(fn () => CRUD::addClause('where', 'is_active', true));
    }

    protected function setupCreateOperation()
    {
        CRUD::setValidation(ApparelRequest::class);

        CRUD::field('name')->label('Nama apparel');
        CRUD::field('apparel_category_id')
            ->type('select')
            ->entity('category')
            ->model(ApparelCategory::class)
            ->attribute('name')
            ->label('Kategori apparel')
            ->hint('Contoh: Pakaian, Pelindung, Jas Hujan.');
        CRUD::field('price')->type('number')->label('Harga (Rp)');
        CRUD::field('stock')->type('number')->label('Stok');
        CRUD::field('description')
            ->type('textarea')
            ->label('Deskripsi')
            ->attributes(['rows' => 4]);
        CRUD::field('image')
            ->type('image')
            ->label('Gambar')
            ->upload(true)
            ->aspect_ratio(1)
            ->hint('Kosongkan untuk memakai placeholder ikon di PWA.');
        CRUD::field('is_active')->type('checkbox')->default(true)->label('Tampilkan di PWA');
    }

    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }
}
