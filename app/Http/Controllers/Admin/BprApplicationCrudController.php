<?php

namespace App\Http\Controllers\Admin;

use App\Models\BprCreditApplication;
use App\Services\Bpr\BprApplicationService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Prologue\Alerts\Facades\Alert;

/**
 * Layar admin PT BPR Tjahaja Baru untuk pengajuan Kredit Dana Tunai:
 * daftar pengajuan, detail, dan perubahan status + catatan petugas.
 * Perubahan status selalu lewat BprApplicationService (notifikasi + progres).
 */
class BprApplicationCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup(): void
    {
        CRUD::setModel(BprCreditApplication::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/bpr-application');
        CRUD::setEntityNameStrings('pengajuan dana tunai', 'pengajuan dana tunai');

        // Pengajuan dibuat dari PWA; admin hanya meninjau dan mengubah status.
        CRUD::denyAccess(['create', 'delete']);
    }

    protected function setupListOperation(): void
    {
        CRUD::column('application_no')->label('No. pengajuan');
        CRUD::addColumn([
            'name' => 'user',
            'type' => 'closure',
            'label' => 'Pemohon',
            'function' => fn ($entry) => trim(($entry->user?->name ?? '-') . ' · ' . ($entry->user?->phone_number ?? '')),
        ]);
        CRUD::addColumn([
            'name' => 'amount',
            'type' => 'closure',
            'label' => 'Jumlah pinjaman',
            'function' => fn ($entry) => $this->rupiah($entry->amount),
        ]);
        CRUD::addColumn([
            'name' => 'tenor',
            'type' => 'closure',
            'label' => 'Tenor',
            'function' => fn ($entry) => (int) $entry->tenor . ' bulan',
        ]);
        CRUD::addColumn([
            'name' => 'monthly_installment',
            'type' => 'closure',
            'label' => 'Angsuran/bulan',
            'function' => fn ($entry) => $this->rupiah($entry->monthly_installment),
        ]);
        CRUD::addColumn([
            'name' => 'collateral_type',
            'type' => 'closure',
            'label' => 'Jaminan',
            'function' => fn ($entry) => 'BPKB ' . ($entry->collateral_type === 'mobil' ? 'mobil' : 'motor'),
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'function' => fn ($entry) => $entry->statusLabel(),
        ]);
        CRUD::column('submitted_at')->type('datetime')->label('Diajukan');
        CRUD::column('status_updated_at')->type('datetime')->label('Status diperbarui');
        CRUD::addColumn([
            'name' => 'notes',
            'type' => 'closure',
            'label' => 'Catatan petugas',
            'visibleInTable' => false,
            'function' => fn ($entry) => $entry->notes ?: '-',
        ]);

        CRUD::orderBy('created_at', 'desc');

        CRUD::filter('status')
            ->type('dropdown')
            ->label('Status')
            ->values(BprCreditApplication::STATUS)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'status', $value));
    }

    protected function setupShowOperation(): void
    {
        $this->setupListOperation();
        CRUD::addColumn([
            'name' => 'admin_fee',
            'type' => 'closure',
            'label' => 'Biaya administrasi',
            'function' => fn ($entry) => $this->rupiah($entry->admin_fee),
        ]);
        CRUD::addColumn([
            'name' => 'handler',
            'type' => 'closure',
            'label' => 'Ditangani oleh',
            'function' => fn ($entry) => $entry->handler?->name ?? '-',
        ]);
    }

    protected function setupUpdateOperation(): void
    {
        $entry = $this->crud->getCurrentEntry();
        $service = app(BprApplicationService::class);

        CRUD::addField([
            'name' => 'ringkasan_pengajuan',
            'type' => 'custom_html',
            'value' => view('admin.bpr_application_summary', [
                'application' => $entry,
                'statusLabel' => $entry ? $entry->statusLabel() : '-',
            ])->render(),
        ]);

        CRUD::field('status')
            ->type('select_from_array')
            ->label('Status pengajuan')
            ->options($entry ? $service->allowedOptions($entry) : BprCreditApplication::STATUS)
            ->allows_null(false)
            ->hint('Alur: Diajukan → Dihubungi → Survei Jaminan → Disetujui → Dicairkan. Ditolak bisa dipilih sebelum disetujui. Perubahan status mengirim notifikasi ke pengguna.');

        CRUD::field('notes')
            ->type('textarea')
            ->label('Catatan petugas (tampil ke pengguna)')
            ->attributes(['rows' => 3])
            ->hint('Opsional. Contoh: jadwal survei, dokumen yang perlu disiapkan, atau alasan penolakan.');

        if ($entry) {
            CRUD::addField([
                'name' => 'handler_info',
                'type' => 'custom_html',
                'value' => '<p class="text-muted mb-0"><strong>Ditangani oleh:</strong> '
                    . e($entry->handler?->name ?? '-')
                    . ' · <strong>Status diperbarui:</strong> '
                    . e($entry->status_updated_at?->translatedFormat('d F Y H:i') ?? '-')
                    . '</p>',
            ]);
        }
    }

    public function update()
    {
        $id = $this->crud->getCurrentEntryId();
        $application = BprCreditApplication::findOrFail($id);

        $data = request()->validate([
            'status' => ['required', 'string', Rule::in(array_keys(BprCreditApplication::STATUS))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;
        if ($notes === '') {
            $notes = null;
        }

        try {
            app(BprApplicationService::class)->updateStatus(
                $application,
                (string) $data['status'],
                $notes,
                backpack_user()?->id,
            );
        } catch (ValidationException $e) {
            Alert::error($e->validator->errors()->first())->flash();

            throw $e;
        } catch (\Throwable $e) {
            Log::error('Gagal mengubah status pengajuan Dana Tunai', [
                'application_id' => $id,
                'message' => $e->getMessage(),
            ]);

            Alert::error('Status pengajuan gagal diubah. Cek log aplikasi.')->flash();

            throw $e;
        }

        Alert::success('Status pengajuan diperbarui.')->flash();

        return redirect()->to($this->crud->route . '/' . $id . '/edit');
    }

    private function rupiah($value): string
    {
        return 'Rp ' . number_format((int) $value, 0, ',', '.');
    }
}
