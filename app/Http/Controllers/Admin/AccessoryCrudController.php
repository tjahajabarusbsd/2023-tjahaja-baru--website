<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\AccessoryRequest;
use App\Models\Category;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * CRUD aksesoris (katalog toko PWA).
 */
class AccessoryCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup()
    {
        CRUD::setModel(\App\Models\Accessory::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/accessory');
        CRUD::setEntityNameStrings('aksesoris', 'aksesoris');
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
            ->label('Kategori motor');
        CRUD::column('price')->type('number')->label('Harga');
        CRUD::column('stock')->type('number')->label('Stok');
        CRUD::column('is_active')
            ->type('closure')
            ->label('Status')
            ->function(fn ($entry) => $entry->is_active ? 'Tampil' : 'Disembunyikan');
        CRUD::column('updated_at')->label('Diperbarui');

        CRUD::filter('category_id')
            ->type('dropdown')
            ->label('Kategori motor')
            ->values(Category::orderBy('name')->get()->pluck('name', 'id')->toArray())
            ->whenActive(fn ($value) => CRUD::addClause('where', 'category_id', $value));

        CRUD::filter('is_active')
            ->type('simple')
            ->label('Hanya yang tampil')
            ->whenActive(fn () => CRUD::addClause('where', 'is_active', true));
    }

    protected function setupCreateOperation()
    {
        CRUD::setValidation(AccessoryRequest::class);

        CRUD::field('name')->label('Nama aksesoris');
        CRUD::field('category_id')
            ->type('select')
            ->entity('category')
            ->model(Category::class)
            ->attribute('name')
            ->label('Kategori motor')
            ->hint('Menentukan filter otomatis untuk user yang punya motor di kategori tersebut.');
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
