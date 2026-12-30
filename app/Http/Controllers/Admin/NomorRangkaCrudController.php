<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\NomorRangkaRequest;
use App\Models\NomorRangka;
use App\Models\Notification;
use App\Services\Notification\FcmService;
use App\Models\IdentityDocumentAccessLog;
use App\Services\Identity\IdentityDocumentService;
use App\Services\Account\ProfileCompletionPointService;
use Illuminate\Support\Facades\Log;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;

/**
 * Class NomorRangkaCrudController
 * @package App\Http\Controllers\Admin
 * @property-read \Backpack\CRUD\app\Library\CrudPanel\CrudPanel $crud
 */
class NomorRangkaCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation {
        update as traitUpdate;
    }

    /**
     * Configure the CrudPanel object. Apply settings to all operations.
     * 
     * @return void
     */
    public function setup()
    {
        CRUD::setModel(\App\Models\NomorRangka::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/nomor-rangka');
        CRUD::setEntityNameStrings('nomor rangka', 'nomor rangka');
    }

    /**
     * Define what happens when the List operation is loaded.
     * 
     * @see  https://backpackforlaravel.com/docs/crud-operation-list-entries
     * @return void
     */
    protected function setupListOperation()
    {
        CRUD::addColumn([
            'label' => 'Nama',
            'entity' => 'user',
            'attribute' => 'name',
            'model' => "App\Models\UserPublic",
        ]);
        CRUD::column('nomor_rangka');
        CRUD::column('status_verifikasi')->type('enum')->options([
            'pending' => 'Pending',
            'verified' => 'Verified',
            'rejected' => 'Rejected'
        ]);

        // Hilangkan tombol preview
        CRUD::denyAccess(['show']);
        CRUD::denyAccess(['create']);
        CRUD::denyAccess(['delete']);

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
        CRUD::setValidation(NomorRangkaRequest::class);

        CRUD::addField([
            'name' => 'user_public_id',
            'type' => 'custom_html',
            'value' => '<p style="margin-bottom:0"><strong>Nama: </strong>' . optional($this->crud->getCurrentEntry()->user)->name . '</p>',
        ]);

        CRUD::addField([
            'name' => 'phone_numbers',
            'type' => 'custom_html',
            'value' => '<p style="margin-bottom:0"><strong>Nomor Handphone yang terdaftar di aplikasi: </strong>' . optional($this->crud->getCurrentEntry()->user)->phone_number . '</p>',
        ]);

        CRUD::addField([
            'name' => 'nomor_rangka',
            'type' => 'custom_html',
            'value' => '<p style="margin-bottom:0"><strong>Nomor Rangka: </strong>' . $this->crud->getCurrentEntry()->nomor_rangka . '</p>',
        ]);

        CRUD::addField([
            'name' => 'phone_number',
            'type' => 'custom_html',
            'value' => '<p style="margin-bottom:0"><strong>Nomor Handphone yang tercatat saat pembelian: </strong>' . $this->crud->getCurrentEntry()->phone_number . '</p>',
        ]);

        $this->addDocumentFields();

        CRUD::field('warna')
            ->type('text')
            ->label('Warna motor')
            ->attributes(['placeholder' => 'mis. Ceramic Grey'])
            ->hint('Dipakai di kartu Motor Saya bila diisi.');
        CRUD::field('tahun')
            ->type('number')
            ->label('Tahun motor')
            ->attributes(['min' => 1950, 'max' => 2100]);
        CRUD::field('pajak_stnk')
            ->type('date')
            ->label('Pajak STNK berlaku sampai');
        CRUD::field('servis_gratis_kuota')
            ->type('number')
            ->label('Kuota servis gratis (KSG)')
            ->default(4)
            ->attributes(['min' => 0, 'max' => 20]);
        CRUD::field('servis_gratis_terpakai')
            ->type('number')
            ->label('Servis gratis sudah terpakai')
            ->default(0)
            ->attributes(['min' => 0, 'max' => 20]);

        CRUD::field('status_verifikasi')->type('enum')->options([
            'pending' => 'Pending',
            'verified' => 'Verified',
            'rejected' => 'Rejected'
        ]);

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
    public function update()
    {
        $this->crud->hasAccessOrFail('update');

        $request = $this->crud->validateRequest();
        $entry = $this->crud->getEntry($this->crud->getCurrentEntryId());

        $oldStatus = $entry->status_verifikasi;
        $newStatus = $request->input('status_verifikasi');

        $allowedTransitions = [
            'pending' => ['verified', 'rejected'],
            'verified' => ['verified'], // tidak boleh berubah
            'rejected' => ['rejected'], // tidak boleh berubah
        ];

        if (!in_array($newStatus, $allowedTransitions[$oldStatus] ?? [])) {
            \Alert::error('Perubahan status tidak diizinkan.')->flash();
            return redirect()->back();
        }

        // Jika status berubah dari pending → verified
        if ($oldStatus === 'pending' && $newStatus === 'verified') {
            // dapatkan nomor rangka 
            $nomorRangka = $entry->nomor_rangka;
            $url_services = config('services.riwayat_service.url');
            $apiUrl = $url_services . "?id=" . $nomorRangka;
            $secret = config('services.riwayat_service.secret');
            $now = date('Y_m_d');
            $token = md5($now . $secret);

            // Request ke API eksternal
            $response = Http::withoutVerifying()->withHeaders([
                'X-XSRF-TOKEN' => $token
            ])->get($apiUrl);
            $data = $response->json();

            // cek kalau response gagal
            if (!$response->successful() || isset($data['error'])) {
                \Alert::error($data['error'] ?? 'Terjadi kesalahan.')->flash();
                return redirect()->back();
            }

            $entry->nomor_plat = $data[0]['plat'] ?? null;
            $entry->nama_model = $data[0]['prod_nm'] ?? null;
            $entry->save();

            app(FcmService::class)->sendToUser(
                $entry->user,
                'Verifikasi Nomor Rangka Berhasil',
                'Nomor rangka Anda telah berhasil diverifikasi.'
            );

            Notification::create([
                'user_public_id' => $entry->user_public_id,
                'source_type' => NomorRangka::class,
                'source_id' => $entry->id,
                'category' => 'Nomor Rangka',
                'title' => 'Verifikasi Nomor Rangka Berhasil',
                'description' => 'Nomor rangka Anda telah berhasil diverifikasi.',
                'is_read' => false,
            ]);

            // 200 Point misi "Lengkapi profil + tambah motor" baru cair setelah motor verified.
            try {
                if ($entry->user) {
                    app(ProfileCompletionPointService::class)->awardIfEligible($entry->user);
                }
            } catch (\Throwable $e) {
                Log::warning('Gagal memberi Point misi profil setelah verifikasi motor', [
                    'nomor_rangka_id' => $entry->id,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        if ($oldStatus === 'pending' && $newStatus === 'rejected') {
            app(FcmService::class)->sendToUser(
                $entry->user,
                'Verifikasi Nomor Rangka Ditolak',
                'Nomor rangka Anda gagal diverifikasi. Silakan periksa kembali dokumen yang diunggah.'
            );

            Notification::create([
                'user_public_id' => $entry->user_public_id,
                'source_type' => NomorRangka::class,
                'source_id' => $entry->id,
                'category' => 'Nomor Rangka',
                'title' => 'Verifikasi Nomor Rangka Ditolak',
                'description' => 'Nomor rangka Anda gagal diverifikasi. Silakan periksa kembali dokumen yang diunggah.',
                'is_read' => false,
            ]);
        }

        $response = $this->traitUpdate();
        return $response;
    }

    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }

    /**
     * Tampilkan foto KTP/KK lewat rute terlindungi, atau catatan bila
     * berkasnya memang tidak tersedia (mis. sudah dihapus).
     */
    private function addDocumentFields(): void
    {
        $entry = $this->crud->getCurrentEntry();

        if (!$entry) {
            return;
        }

        $documents = app(IdentityDocumentService::class);

        foreach (['ktp' => 'KTP', 'kk' => 'KK'] as $jenis => $label) {
            $url = backpack_url('motor-document/' . $entry->id . '/' . $jenis);

            $value = $documents->motorDocument($entry, $jenis) !== null
                ? sprintf(
                    '<p style="margin-bottom:0"><strong>%s: </strong><br/><a href="%s" target="_blank" rel="noopener"><img src="%s" style="max-width:520px;border-radius:8px"></a></p>',
                    $label,
                    $url,
                    $url
                )
                : sprintf('<p style="margin-bottom:0"><strong>%s: </strong><br/><em>Dokumen tidak tersedia.</em></p>', $label);

            $this->crud->addField([
                'name' => $jenis,
                'type' => 'custom_html',
                'value' => $value,
            ]);
        }
    }

    /**
     * Stream foto KTP/KK dari disk privat. Setiap pembukaan dicatat.
     */
    public function document(int $id, string $jenis)
    {
        abort_unless(in_array($jenis, ['ktp', 'kk'], true), 404);

        $motor = NomorRangka::findOrFail($id);

        IdentityDocumentAccessLog::create([
            'admin_user_id' => backpack_user()?->id,
            'subject_type' => NomorRangka::class,
            'subject_id' => $motor->id,
            'jenis' => $jenis,
            'ip' => request()->ip(),
            'created_at' => now(),
        ]);

        return app(IdentityDocumentService::class)->motorDocumentResponse($motor, $jenis);
    }
}
