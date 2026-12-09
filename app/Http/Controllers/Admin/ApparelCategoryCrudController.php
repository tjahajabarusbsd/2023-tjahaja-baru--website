<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\ApparelCategoryRequest;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * CRUD kategori apparel (Pakaian, Pelindung, Jas Hujan, ...).
 */
class ApparelCategoryCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup()
    {
        CRUD::setModel(\App\Models\ApparelCategory::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/apparel-category');
        CRUD::setEntityNameStrings('kategori apparel', 'kategori apparel');
    }

    protected function setupListOperation()
    {
        CRUD::column('name')->label('Nama kategori');
        CRUD::column('sort_order')->type('number')->label('Urutan');
        CRUD::column('is_active')
            ->type('closure')
            ->label('Status')
            ->function(fn ($entry) => $entry->is_active ? 'Aktif' : 'Nonaktif');
        CRUD::column('apparels_count')
            ->type('closure')
            ->label('Jumlah apparel')
            ->function(fn ($entry) => $entry->apparels()->count());
        CRUD::column('updated_at')->label('Diperbarui');
    }

    protected function setupCreateOperation()
    {
        CRUD::setValidation(ApparelCategoryRequest::class);

        CRUD::field('name')->label('Nama kategori');
        CRUD::field('sort_order')
            ->type('number')
            ->label('Urutan tampil')
            ->hint('Angka kecil tampil lebih dulu di filter PWA.');
        CRUD::field('is_active')->type('checkbox')->default(true)->label('Aktif');
    }

    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }
}
