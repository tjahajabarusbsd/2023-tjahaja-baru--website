<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\CulinaryMenuItemRequest;
use App\Models\CulinaryMenuItem;
use App\Models\CulinaryPlace;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Menu & harga terverifikasi per tempat kuliner.
 */
class CulinaryMenuItemCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup()
    {
        CRUD::setModel(CulinaryMenuItem::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/culinary-menu');
        CRUD::setEntityNameStrings('menu kuliner', 'menu kuliner');
    }

    protected function setupListOperation()
    {
        CRUD::addColumn([
            'name' => 'place',
            'type' => 'closure',
            'label' => 'Tempat',
            'function' => fn ($entry) => $entry->place?->name ?? '-',
        ]);
        CRUD::column('name')->label('Menu');
        CRUD::addColumn([
            'name' => 'price',
            'type' => 'closure',
            'label' => 'Harga',
            'function' => fn ($entry) => $entry->price !== null
                ? 'Rp ' . number_format((int) $entry->price, 0, ',', '.')
                : '-',
        ]);
        CRUD::addColumn([
            'name' => 'price_verified_at',
            'type' => 'closure',
            'label' => 'Harga per',
            'function' => fn ($entry) => $entry->price_verified_at?->format('d/m/Y') ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'rating_avg',
            'type' => 'closure',
            'label' => 'Bintang',
            'function' => fn ($entry) => number_format((float) $entry->rating_avg, 2, ',', '.'),
        ]);
        CRUD::column('review_count')->type('number')->label('Ulasan');
        CRUD::addColumn([
            'name' => 'is_verified',
            'type' => 'check',
            'label' => 'Terverifikasi',
        ]);
        CRUD::addColumn([
            'name' => 'is_active',
            'type' => 'check',
            'label' => 'Aktif',
        ]);

        CRUD::filter('place_id')
            ->type('dropdown')
            ->label('Tempat')
            ->values(CulinaryPlace::orderBy('name')->pluck('name', 'id')->toArray())
            ->whenActive(fn ($value) => CRUD::addClause('where', 'place_id', $value));

        CRUD::orderBy('place_id')->orderBy('name');
    }

    protected function setupCreateOperation()
    {
        CRUD::setValidation(CulinaryMenuItemRequest::class);

        CRUD::field('place_id')
            ->type('select2')
            ->entity('place')
            ->model(CulinaryPlace::class)
            ->attribute('name')
            ->label('Tempat makan');
        CRUD::field('name')->label('Nama menu');
        CRUD::field('price')
            ->type('number')
            ->label('Harga terverifikasi (Rp)')
            ->hint('Kosongkan bila harga belum diketahui. Harga dari struk akan mengisi otomatis saat ulasan disetujui.');
        CRUD::field('price_verified_at')
            ->type('datetime')
            ->label('Harga berlaku sejak');
        CRUD::field('is_verified')->type('checkbox')->label('Menu terverifikasi');
        CRUD::field('is_active')->type('checkbox')->default(true)->label('Aktif');
    }

    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }

    protected function setupShowOperation()
    {
        $this->setupListOperation();
        CRUD::addColumn([
            'name' => 'photo_path',
            'type' => 'closure',
            'label' => 'Foto menu',
            'escaped' => false,
            'function' => fn ($entry) => $entry->photo_path
                ? '<img src="' . e(asset($entry->photo_path)) . '" alt="" style="max-width:160px;border-radius:8px">'
                : '-',
        ]);
        CRUD::column('created_at')->type('datetime')->label('Dibuat');
    }
}
