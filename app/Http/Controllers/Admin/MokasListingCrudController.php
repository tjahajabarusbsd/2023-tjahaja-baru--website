<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\MokasListingRequest;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Harga & info tambahan per unit motor bekas. Data unitnya ditarik dari API
 * penjualan lewat `php artisan mokas:sync`, lalu admin mengisi harga di sini.
 */
class MokasListingCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup()
    {
        CRUD::setModel(\App\Models\MokasListing::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/mokas-listing');
        CRUD::setEntityNameStrings('unit motor bekas', 'harga motor bekas');
    }

    protected function setupListOperation()
    {
        CRUD::column('external_id')->label('ID unit');
        CRUD::column('brand')->label('Brand');
        CRUD::column('nama')->label('Model');
        CRUD::column('tahun')->type('text')->label('Tahun');
        CRUD::column('km')
            ->type('closure')
            ->label('KM')
            ->function(fn ($entry) => $entry->km !== null ? number_format($entry->km, 0, ',', '.') : '-');
        CRUD::column('gambar')->type('image')->label('Gambar');
        CRUD::column('harga')
            ->type('closure')
            ->label('Harga jual')
            ->function(fn ($entry) => $entry->harga !== null ? number_format($entry->harga, 0, ',', '.') : '-');
        CRUD::column('harga_dp')
            ->type('closure')
            ->label('DP')
            ->function(fn ($entry) => $entry->harga_dp !== null ? number_format($entry->harga_dp, 0, ',', '.') : '-');
        CRUD::column('kondisi')->label('Kondisi');
        CRUD::column('is_published')
            ->type('closure')
            ->label('Tampil di PWA')
            ->function(fn ($entry) => $entry->is_published ? 'Ya' : 'Tidak');
        CRUD::column('tersedia')
            ->type('closure')
            ->label('Ada di sumber')
            ->function(fn ($entry) => $entry->tersedia ? 'Ya' : 'Tidak (terjual/hilang)');
        CRUD::column('updated_at')->label('Diperbarui');

        CRUD::filter('is_published')
            ->type('simple')
            ->label('Hanya yang tampil')
            ->whenActive(fn () => CRUD::addClause('where', 'is_published', true));

        CRUD::filter('hilang')
            ->type('simple')
            ->label('Unit tidak ada di sumber')
            ->whenActive(fn () => CRUD::addClause('where', 'tersedia', false));

        CRUD::filter('tanpa_harga')
            ->type('simple')
            ->label('Belum ada harga')
            ->whenActive(fn () => CRUD::addClause('whereNull', 'harga'));
    }

    protected function setupCreateOperation()
    {
        CRUD::setValidation(MokasListingRequest::class);

        CRUD::field('external_id')
            ->type('number')
            ->label('ID unit (a_nomor)')
            ->hint('Diisi otomatis oleh perintah mokas:sync. Isi manual hanya untuk unit yang belum ada.');
        CRUD::field('brand')
            ->label('Brand')
            ->hint('Diisi otomatis oleh mokas:sync dari API penjualan.');
        CRUD::field('nama')
            ->label('Model')
            ->hint('Diisi otomatis oleh mokas:sync; dipakai untuk memudahkan pencarian di admin.');
        CRUD::field('tahun')->type('number')->label('Tahun');
        CRUD::field('km')
            ->type('number')
            ->label('KM (kilometer)')
            ->hint('Odometer unit, angka saja. Kosongkan kalau belum dicatat.');
        CRUD::field('gambar')
            ->type('image')
            ->label('Gambar unit')
            ->upload(true)
            ->aspect_ratio(4 / 3)
            ->hint('Kosongkan untuk memakai ikon motor di PWA.');
        CRUD::field('harga')
            ->type('number')
            ->label('Harga jual (Rp)')
            ->hint('Kosongkan kalau belum ditetapkan — di PWA tampil "Hubungi dealer".');
        CRUD::field('harga_dp')->type('number')->label('DP (Rp, opsional)');
        CRUD::field('kondisi')
            ->type('select_from_array')
            ->label('Kondisi')
            ->options(['Mulus' => 'Mulus', 'Minor' => 'Minor', 'Minus' => 'Minus']);
        CRUD::field('deskripsi')
            ->type('textarea')
            ->label('Catatan kondisi / deskripsi')
            ->attributes(['rows' => 4]);
        CRUD::field('is_published')
            ->type('checkbox')
            ->default(true)
            ->label('Tampilkan di PWA');
    }

    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }
}
