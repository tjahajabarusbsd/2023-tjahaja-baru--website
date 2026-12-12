<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\CulinaryPlaceRequest;
use App\Models\CulinaryPlace;
use App\Models\Merchant;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Katalog tempat kuliner (kurasi Tim Konten + verifikasi usulan pengguna).
 */
class CulinaryPlaceCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup()
    {
        CRUD::setModel(CulinaryPlace::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/culinary-place');
        CRUD::setEntityNameStrings('tempat makan', 'tempat makan');
    }

    protected function setupListOperation()
    {
        CRUD::orderBy('name');

        CRUD::column('name')->label('Nama');
        CRUD::addColumn([
            'name' => 'type',
            'type' => 'closure',
            'label' => 'Jenis',
            'function' => fn ($entry) => $entry->typeLabel(),
        ]);
        CRUD::column('kota')->label('Kota');
        CRUD::addColumn([
            'name' => 'is_group_partner',
            'type' => 'closure',
            'label' => 'Mitra Grup',
            'function' => fn ($entry) => $entry->isGroupPartner() ? 'Ya' : '-',
        ]);
        CRUD::addColumn([
            'name' => 'rating_avg',
            'type' => 'closure',
            'label' => 'Bintang',
            'function' => fn ($entry) => number_format((float) $entry->rating_avg, 2, ',', '.'),
        ]);
        CRUD::column('review_count')->type('number')->label('Ulasan');
        CRUD::column('menu_count')->type('number')->label('Menu');
        CRUD::addColumn([
            'name' => 'is_verified',
            'type' => 'closure',
            'label' => 'Verifikasi',
            'escaped' => false,
            'function' => fn ($entry) => $entry->is_verified
                ? '<span class="badge badge-success">Terverifikasi</span>'
                : '<span class="badge badge-warning">Menunggu</span>',
        ]);
        CRUD::addColumn([
            'name' => 'is_active',
            'type' => 'check',
            'label' => 'Aktif',
        ]);
        CRUD::column('updated_at')->type('datetime')->label('Diperbarui');

        CRUD::filter('type')
            ->type('dropdown')
            ->label('Jenis tempat')
            ->values(config('culinary.types', []))
            ->whenActive(fn ($value) => CRUD::addClause('where', 'type', $value));

        CRUD::filter('is_verified')
            ->type('simple')
            ->label('Hanya yang belum terverifikasi')
            ->whenActive(fn () => CRUD::addClause('where', 'is_verified', false));

        CRUD::filter('source')
            ->type('dropdown')
            ->label('Sumber data')
            ->values(['admin' => 'Tim Konten', 'user' => 'Usulan pengguna'])
            ->whenActive(fn ($value) => CRUD::addClause('where', 'source', $value));
    }

    protected function setupCreateOperation()
    {
        CRUD::setValidation(CulinaryPlaceRequest::class);

        CRUD::field('name')->label('Nama tempat');
        CRUD::field('type')
            ->type('select_from_array')
            ->label('Jenis tempat')
            ->options(config('culinary.types', []));
        CRUD::field('merchant_id')
            ->type('select2')
            ->entity('merchant')
            ->model(Merchant::class)
            ->attribute('title')
            ->label('Merchant grup (opsional)')
            ->allows_null(true)
            ->hint('Isi hanya untuk unit grup (Kinol, Hawker, dst). Label "Mitra Grup" tidak menambah bobot peringkat.');
        CRUD::field('address')
            ->type('textarea')
            ->label('Alamat / patokan')
            ->attributes(['rows' => 2]);
        CRUD::field('kota')->label('Kota');
        CRUD::field('latitude')
            ->type('number')
            ->label('Latitude')
            ->attributes(['step' => '0.0000001'])
            ->hint('Kosongkan bila titik peta belum diketahui; jarak di PWA akan dikosongkan.');
        CRUD::field('longitude')
            ->type('number')
            ->label('Longitude')
            ->attributes(['step' => '0.0000001']);
        CRUD::field('phone')->label('Telepon');
        CRUD::field('price_level')
            ->type('select_from_array')
            ->label('Kisaran harga')
            ->options([1 => 'Murah', 2 => 'Sedang', 3 => 'Premium'])
            ->allows_null(true);
        CRUD::field('is_verified')->type('checkbox')->label('Terverifikasi (tampil di PWA)');
        CRUD::field('is_active')->type('checkbox')->label('Aktif')->default(true);
    }

    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();

        CRUD::field('is_verified')->hint('Centang setelah titik peta dan nama tempat dicek.');
    }

    protected function setupShowOperation()
    {
        $this->setupListOperation();
        CRUD::column('id')->label('ID');
        CRUD::column('address')->label('Alamat');
        CRUD::column('phone')->label('Telepon');
        CRUD::addColumn([
            'name' => 'maps_url',
            'type' => 'closure',
            'label' => 'Link peta',
            'escaped' => false,
            'function' => fn ($entry) => $entry->maps_url
                ? '<a href="' . e($entry->maps_url) . '" target="_blank" rel="noopener">Buka di Maps</a>'
                : '-',
        ]);
        CRUD::addColumn([
            'name' => 'aspects',
            'type' => 'closure',
            'label' => 'Aspek penilaian',
            'function' => fn ($entry) => sprintf(
                'Desain %s · Pelayanan %s · Harga %s',
                $entry->rating_design ?? '-',
                $entry->rating_service ?? '-',
                $entry->rating_price ?? '-'
            ),
        ]);
        CRUD::addColumn([
            'name' => 'source',
            'type' => 'closure',
            'label' => 'Sumber',
            'function' => fn ($entry) => $entry->source === 'user' ? 'Usulan pengguna' : 'Tim Konten',
        ]);
        CRUD::column('created_at')->type('datetime')->label('Dibuat');
    }
}
