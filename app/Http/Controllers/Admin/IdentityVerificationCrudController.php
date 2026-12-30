<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\IdentityVerificationRequest;
use App\Models\IdentityDocumentAccessLog;
use App\Models\UserIdentityVerification;
use App\Services\Identity\IdentityVerificationService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Antrean moderasi verifikasi identitas (KTP + swafoto memegang KTP).
 *
 * Admin membuka foto lewat rute ber-permission (setiap pembukaan tercatat
 * di identity_document_access_logs), lalu menyetujui (status verified,
 * cache profil, 200 Point sekali) atau menolak dengan catatan (foto dihapus
 * otomatis setelah masa retensi oleh perintah identity:cleanup-rejected).
 */
class IdentityVerificationCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation {
        update as protected backpackUpdate;
    }
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup()
    {
        CRUD::setModel(UserIdentityVerification::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/identity-verification');
        CRUD::setEntityNameStrings('verifikasi identitas', 'verifikasi identitas');
    }

    protected function setupListOperation()
    {
        CRUD::orderBy('created_at', 'desc');

        CRUD::column('id')->label('#');
        CRUD::addColumn([
            'name' => 'user',
            'type' => 'closure',
            'label' => 'Pengguna',
            'function' => fn ($entry) => trim(
                ($entry->user?->name ?? '-') . ' · ' . ($entry->user?->phone_number ?? '')
            ),
        ]);
        CRUD::column('nama_ktp')->label('Nama sesuai KTP');
        CRUD::addColumn([
            'name' => 'nik_masked',
            'type' => 'closure',
            'label' => 'NIK',
            'function' => fn ($entry) => $entry->maskedNik() ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'escaped' => false,
            'function' => function ($entry) {
                $class = match ($entry->status) {
                    'verified' => 'badge-success',
                    'rejected' => 'badge-danger',
                    default => 'badge-warning',
                };

                return '<span class="badge ' . $class . '">'
                    . e(UserIdentityVerification::STATUS[$entry->status] ?? $entry->status) . '</span>';
            },
        ]);
        CRUD::column('created_at')->type('datetime')->label('Dikirim');
        CRUD::column('reviewed_at')->type('datetime')->label('Diperiksa')->visibleInTable(false);

        CRUD::filter('status')
            ->type('dropdown')
            ->label('Status')
            ->values(UserIdentityVerification::STATUS)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'status', $value));

        CRUD::filter('pending')
            ->type('simple')
            ->label('Hanya yang menunggu')
            ->whenActive(fn () => CRUD::addClause('where', 'status', 'pending'));

        CRUD::denyAccess(['create']);
        CRUD::denyAccess(['delete']);
    }

    protected function setupUpdateOperation()
    {
        CRUD::setValidation(IdentityVerificationRequest::class);

        CRUD::addField([
            'name' => 'detail_verifikasi',
            'type' => 'view',
            'view' => 'admin.identity_verification_detail',
            'label' => false,
        ]);

        CRUD::field('status')
            ->type('select_from_array')
            ->label('Status verifikasi')
            ->options([
                'verified' => 'Terverifikasi',
                'rejected' => 'Ditolak',
            ])
            ->allows_null(false)
            ->hint('Setujui setelah foto KTP & swafoto sesuai. Status Terverifikasi memberi 200 Point sekali ke pengguna.');

        CRUD::field('catatan_admin')
            ->type('textarea')
            ->label('Catatan admin (wajib bila ditolak)')
            ->attributes(['rows' => 3])
            ->hint('Alasan penolakan terlihat oleh pengguna, mis. "Foto KTP terpotong, unggah ulang seluruh KTP."');
    }

    protected function setupShowOperation()
    {
        CRUD::addColumn([
            'name' => 'detail_verifikasi',
            'type' => 'view',
            'view' => 'admin.identity_verification_detail',
            'label' => false,
        ]);
    }

    public function update($id = null)
    {
        $entryId = $id ?? $this->crud->getCurrentEntryId();
        $before = $entryId ? UserIdentityVerification::find($entryId) : null;

        if ($before && $before->status === 'verified' && request('status') !== 'verified') {
            \Alert::error('Pengajuan yang sudah terverifikasi tidak dapat diubah.')->flash();

            return redirect()->back();
        }

        $response = $this->backpackUpdate();

        $verification = $this->crud->entry instanceof UserIdentityVerification
            ? $this->crud->entry->fresh()
            : UserIdentityVerification::find($entryId);

        if ($verification) {
            try {
                $service = app(IdentityVerificationService::class);
                $admin = backpack_user();

                if ($verification->status === 'verified') {
                    $service->approve($verification, $admin);
                } elseif ($verification->status === 'rejected') {
                    $service->reject($verification, (string) $verification->catatan_admin, $admin);
                }
            } catch (ValidationException $e) {
                \Alert::error($e->validator->errors()->first())->flash();
                Log::warning('Validasi moderasi verifikasi identitas gagal', [
                    'verification_id' => $verification->id,
                    'message' => $e->validator->errors()->first(),
                ]);
            } catch (\Throwable $e) {
                \Alert::error('Status tersimpan, tetapi pemrosesan lanjutan gagal. Simpan ulang untuk mencoba lagi.')->flash();
                Log::error('Gagal memproses moderasi verifikasi identitas', [
                    'verification_id' => $verification->id,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return $response;
    }

    /** Stream foto verifikasi dari disk privat; setiap pembukaan dicatat. */
    public function document(int $id, string $jenis)
    {
        abort_unless(in_array($jenis, ['ktp', 'selfie'], true), 404);

        $verification = UserIdentityVerification::findOrFail($id);
        $path = $jenis === 'ktp' ? $verification->foto_ktp_path : $verification->foto_selfie_path;
        $disk = Storage::disk((string) config('identity.disk', 'identity'));

        abort_unless($path && $disk->exists($path), 404, 'Dokumen tidak ditemukan.');

        IdentityDocumentAccessLog::create([
            'admin_user_id' => backpack_user()?->id,
            'subject_type' => UserIdentityVerification::class,
            'subject_id' => $verification->id,
            'jenis' => $jenis,
            'ip' => request()->ip(),
            'created_at' => now(),
        ]);

        return $disk->response($path);
    }
}
