<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\MerchantRequest;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Class MerchantCrudController
 * @package App\Http\Controllers\Admin
 * @property-read \Backpack\CRUD\app\Library\CrudPanel\CrudPanel $crud
 */
class MerchantCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    /**
     * Configure the CrudPanel object. Apply settings to all operations.
     * 
     * @return void
     */
    public function setup()
    {
        CRUD::setModel(\App\Models\Merchant::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/merchant');
        CRUD::setEntityNameStrings('merchant', 'merchants');
    }

    /**
     * Define what happens when the List operation is loaded.
     * 
     * @see  https://backpackforlaravel.com/docs/crud-operation-list-entries
     * @return void
     */
    protected function setupListOperation()
    {
        CRUD::column('title')->label('Nama');
        // CRUD::column('thumbnail')->type('image')->label('Thumbnail');
        CRUD::column('aktif')->type('boolean')->label('Aktif?');
        CRUD::column('is_internal')->type('boolean')->label('Merchant Grup?');

        /**
         * Columns can be defined using the fluent syntax or array syntax:
         * - CRUD::column('price')->type('number');
         * - CRUD::addColumn(['name' => 'price', 'type' => 'number']); 
         */
    }

    /**
     * Define what happens when the Create operation is loaded.
     * 
     * @see https://backpackforlaravel.com/docs/crud-operation-create
     * @return void
     */
    protected function setupCreateOperation()
    {
        CRUD::setValidation(MerchantRequest::class);

        CRUD::field('title')->type('text')->label('Nama');
        CRUD::field('image')->type('image')->upload(true)->label('Gambar');
        CRUD::field('thumbnail')->type('image')->upload(true)->label('Thumbnail');
        CRUD::field('deskripsi')->type('textarea');
        CRUD::field('lokasi')->type('textarea');
        CRUD::field('merchant_phone')->type('text')->label('Nomor Telepon');
        CRUD::field('bank_accounts')->type('textarea')->label('Rekening Bank (format: Nama Bank - No. Rekening)');
        CRUD::field('aktif')->type('checkbox')->label('Apakah ini Aktif?');
        CRUD::field('is_internal')->type('checkbox')->label('Merchant Grup (internal)')->hint('Centang bila merchant ini unit grup Tjahaja Baru/Theta; dipakai untuk syarat transaksi terverifikasi.');

        /**
         * Fields can be defined using the fluent syntax or array syntax:
         * - CRUD::field('price')->type('number');
         * - CRUD::addField(['name' => 'price', 'type' => 'number'])); 
         */
    }

    /**
     * Define what happens when the Update operation is loaded.
     * 
     * @see https://backpackforlaravel.com/docs/crud-operation-update
     * @return void
     */
    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }
}
