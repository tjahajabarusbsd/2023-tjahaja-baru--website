<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\MokasAdRequest;
use App\Models\MokasAd;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Moderasi iklan motor bekas dari pengguna.
 * Iklan hanya dibuat lewat form PWA; admin meninjau foto, mengubah status
 * (pending/gagal/sukses), dan memberi catatan. Status "sukses" pada iklan
 * yang meminta taksiran otomatis memberi 1.000 Point ke penjual.
 */
class MokasAdCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;

    public function setup()
    {
        CRUD::setModel(MokasAd::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/mokas-ad');
        CRUD::setEntityNameStrings('iklan motor bekas', 'iklan motor bekas');
    }

    protected function setupListOperation()
    {
        CRUD::column('ad_no')->label('No. iklan');
        CRUD::addColumn([
            'name' => 'user',
            'type' => 'closure',
            'label' => 'Penjual',
            'function' => fn ($entry) => $entry->user?->name ?? '-',
        ]);
        CRUD::column('merek_tipe')->label('Motor');
        CRUD::addColumn([
            'name' => 'tahun',
            'type' => 'closure',
            'label' => 'Tahun',
            'function' => fn ($entry) => (string) $entry->tahun,
        ]);
        CRUD::addColumn([
            'name' => 'harga',
            'type' => 'closure',
            'label' => 'Harga',
            'function' => fn ($entry) => 'Rp ' . number_format($entry->harga, 0, ',', '.'),
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'function' => fn ($entry) => MokasAd::STATUS[$entry->status] ?? $entry->status,
        ]);
        CRUD::addColumn([
            'name' => 'unit_permohonan',
            'type' => 'closure',
            'label' => 'Unit di sistem penjualan',
            'function' => fn ($entry) => $entry->listing
                ? trim(($entry->listing->brand ?? '') . ' ' . ($entry->listing->nama ?? '') . ' · ID ' . $entry->listing->external_id)
                : '-',
            'visibleInTable' => false,
        ]);
        CRUD::addColumn([
            'name' => 'minta_taksiran',
            'type' => 'check',
            'label' => 'Taksiran',
        ]);
        CRUD::addColumn([
            'name' => 'poin_diberikan',
            'type' => 'check',
            'label' => 'Poin',
            'visibleInTable' => false,
        ]);
        CRUD::addColumn([
            'name' => 'lokasi',
            'label' => 'Lokasi',
            'visibleInTable' => false,
        ]);
        CRUD::addColumn([
            'name' => 'created_at',
            'type' => 'datetime',
            'label' => 'Masuk',
            'visibleInTable' => false,
        ]);

        CRUD::orderBy('created_at', 'desc');

        CRUD::filter('status')
            ->type('dropdown')
            ->label('Status')
            ->values(MokasAd::STATUS)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'status', $value));

        CRUD::filter('minta_taksiran')
            ->type('simple')
            ->label('Minta taksiran dealer')
            ->whenActive(fn () => CRUD::addClause('where', 'minta_taksiran', true));
    }

    protected function setupUpdateOperation()
    {
        CRUD::setValidation(MokasAdRequest::class);

        // Ringkasan data yang dikirim user: hanya tampil, tidak bisa diedit.
        CRUD::addField([
            'name' => 'detail_iklan',
            'type' => 'view',
            'view' => 'admin.mokas_ad_readonly',
            'label' => false,
        ]);

        CRUD::field('mokas_listing_id')
            ->type('select_from_array')
            ->label('Unit di sistem penjualan')
            ->allows_null(true)
            ->options($this->listingOptions())
            ->hint('Pilih unit mokas yang sudah masuk sistem penjualan (daftar dari API mokas / menu Harga motor bekas). Bila status "Sukses" dan unit dipilih, penjual melihat tanda "Motor Anda" di daftar Motor Bekas. Harga & foto unit tetap diisi manual di menu Harga motor bekas.');
        CRUD::field('status')
            ->type('select_from_array')
            ->label('Status iklan')
            ->options(MokasAd::STATUS)
            ->hint('Ubah ke "Sukses" untuk menyetujui permohonan. Kalau penjual minta taksiran dealer, 1.000 Point otomatis diberikan sekali.');
        CRUD::field('catatan_admin')
            ->type('textarea')
            ->label('Catatan admin (opsional)')
            ->attributes(['rows' => 4])
            ->hint('Alasan kalau gagal, atau catatan hasil pemeriksaan unit.');
    }

    protected function setupShowOperation()
    {
        $rupiah = fn ($entry) => 'Rp ' . number_format($entry->harga, 0, ',', '.');

        CRUD::column('ad_no')->label('No. iklan');
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'function' => fn ($entry) => MokasAd::STATUS[$entry->status] ?? $entry->status,
        ]);
        CRUD::addColumn([
            'name' => 'user',
            'type' => 'closure',
            'label' => 'Penjual',
            'function' => fn ($entry) => trim(($entry->user?->name ?? '-') . ' · ' . ($entry->user?->phone_number ?? '')),
        ]);
        CRUD::column('merek_tipe')->label('Motor');
        CRUD::addColumn([
            'name' => 'unit_permohonan',
            'type' => 'closure',
            'label' => 'Unit di sistem penjualan',
            'function' => fn ($entry) => $entry->listing
                ? trim(($entry->listing->brand ?? '') . ' ' . ($entry->listing->nama ?? '') . ' · ID ' . $entry->listing->external_id)
                : '-',
        ]);
        CRUD::addColumn([
            'name' => 'tahun',
            'type' => 'closure',
            'label' => 'Tahun',
            'function' => fn ($entry) => (string) $entry->tahun,
        ]);
        CRUD::addColumn([
            'name' => 'km',
            'type' => 'closure',
            'label' => 'Kilometer',
            'function' => fn ($entry) => number_format($entry->km, 0, ',', '.') . ' km',
        ]);
        CRUD::addColumn([
            'name' => 'pajak_stnk',
            'type' => 'closure',
            'label' => 'Pajak STNK s/d',
            'function' => fn ($entry) => $entry->pajak_stnk?->translatedFormat('F Y') ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'harga',
            'type' => 'closure',
            'label' => 'Harga',
            'function' => $rupiah,
        ]);
        CRUD::column('lokasi')->label('Lokasi');
        CRUD::addColumn([
            'name' => 'bpkb_nama_sendiri',
            'type' => 'closure',
            'label' => 'BPKB',
            'function' => fn ($entry) => $entry->bpkb_nama_sendiri ? 'Atas nama sendiri' : 'Atas nama orang lain',
        ]);
        CRUD::addColumn([
            'name' => 'minta_taksiran',
            'type' => 'closure',
            'label' => 'Minta taksiran dealer',
            'function' => fn ($entry) => $entry->minta_taksiran ? 'Ya' : 'Tidak',
        ]);
        CRUD::addColumn([
            'name' => 'blur_plat',
            'type' => 'closure',
            'label' => 'Kaburkan plat nomor',
            'function' => fn ($entry) => $entry->blur_plat ? 'Ya' : 'Tidak',
        ]);

        CRUD::addColumn([
            'name' => 'foto_motor',
            'type' => 'view',
            'view' => 'admin.mokas_ad_photos',
            'label' => 'Foto motor',
        ]);

        CRUD::addColumn([
            'name' => 'poin_diberikan',
            'type' => 'closure',
            'label' => 'Poin 1.000',
            'function' => fn ($entry) => $entry->poin_diberikan ? 'Sudah diberikan' : 'Belum',
        ]);
        CRUD::column('poin_diberikan_at')->type('datetime')->label('Waktu poin');
        CRUD::column('catatan_admin')->label('Catatan admin');
        CRUD::column('created_at')->label('Dikirim');
    }

    /** Pilihan unit dari tabel mokas_listings untuk dipasangkan ke permohonan. */
    private function listingOptions(): array
    {
        return \App\Models\MokasListing::query()
            ->orderByDesc('tersedia')
            ->orderBy('brand')
            ->orderBy('nama')
            ->orderByDesc('tahun')
            ->get()
            ->mapWithKeys(function ($listing) {
                $label = trim(($listing->brand ?? '') . ' ' . ($listing->nama ?? '') . ' ' . ($listing->tahun ?? ''))
                    . ' — ID ' . $listing->external_id
                    . ($listing->tersedia ? '' : ' (tidak tersedia di API)');

                return [$listing->id => $label];
            })
            ->all();
    }
}
