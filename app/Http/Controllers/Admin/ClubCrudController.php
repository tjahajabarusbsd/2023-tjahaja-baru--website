<?php

namespace App\Http\Controllers\Admin;

use App\Models\Club;
use App\Models\ClubMember;
use App\Services\Community\ClubVerificationService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Verifikasi klub komunitas oleh super admin.
 *
 * Alur: buka klub `pending`, periksa data & calon pengurus, ubah status
 * menjadi `verified` (atau `rejected` + alasan), simpan. Setelah simpan,
 * ClubVerificationService mencatat verifikator, menunjuk pengurus yang
 * akunnya sudah terdaftar, dan mengirim notifikasi `Komunitas`.
 */
class ClubCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation {
        update as protected backpackUpdate;
    }
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;

    public function setup()
    {
        CRUD::setModel(Club::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/community-club');
        CRUD::setEntityNameStrings('klub komunitas', 'klub komunitas');
    }

    protected function setupListOperation()
    {
        CRUD::orderBy('created_at', 'desc');

        CRUD::column('name')->label('Nama klub');
        CRUD::column('city')->label('Kota');
        CRUD::addColumn([
            'name' => 'focus',
            'type' => 'closure',
            'label' => 'Fokus',
            'function' => fn ($entry) => $entry->focus_label,
        ]);
        CRUD::addColumn([
            'name' => 'fee_monthly',
            'type' => 'closure',
            'label' => 'Iuran',
            'function' => fn ($entry) => $entry->fee_text . ($entry->fee_monthly > 0 ? ' / bulan' : ''),
        ]);
        CRUD::addColumn([
            'name' => 'members_count',
            'type' => 'number',
            'label' => 'Anggota',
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
                    'suspended' => 'badge-secondary',
                    default => 'badge-warning',
                };

                return '<span class="badge ' . $class . '">' . e($entry->status_label) . '</span>';
            },
        ]);
        CRUD::addColumn([
            'name' => 'created_by',
            'type' => 'closure',
            'label' => 'Pendaftar',
            'function' => fn ($entry) => $entry->creator?->name ?? '-',
        ]);
        CRUD::column('created_at')->type('datetime')->label('Didaftarkan');

        CRUD::filter('status')
            ->type('dropdown')
            ->label('Status')
            ->values(Club::STATUS)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'status', $value));

        CRUD::filter('focus')
            ->type('dropdown')
            ->label('Fokus motor')
            ->values((array) config('community.focus', []))
            ->whenActive(fn ($value) => CRUD::addClause('where', 'focus', $value));
    }

    protected function setupShowOperation()
    {
        $this->setupListOperation();

        CRUD::addColumn([
            'name' => 'officers',
            'type' => 'closure',
            'label' => 'Calon pengurus',
            'escaped' => false,
            'function' => fn ($entry) => $this->officersHtml($entry),
        ]);
        CRUD::column('bank_account')->label('Rekening');
        CRUD::column('reject_reason')->label('Alasan ditolak');
        CRUD::addColumn([
            'name' => 'verifier',
            'type' => 'closure',
            'label' => 'Diverifikasi oleh',
            'function' => fn ($entry) => $entry->verifier?->name ?? '-',
        ]);
        CRUD::column('verified_at')->type('datetime')->label('Waktu verifikasi');
    }

    protected function setupUpdateOperation()
    {
        CRUD::addField([
            'name' => 'name',
            'type' => 'text',
            'label' => 'Nama klub',
            'attributes' => ['readonly' => 'readonly'],
            'hint' => 'Data pendaftaran tidak diubah admin; ubah status di bawah.',
        ]);
        CRUD::addField([
            'name' => 'city',
            'type' => 'text',
            'label' => 'Kota',
            'attributes' => ['readonly' => 'readonly'],
        ]);

        // Divider + ringkasan data pendaftaran (tidak bisa diubah di sini).
        CRUD::addField([
            'name' => 'data_pendaftaran',
            'type' => 'view',
            'view' => 'admin.community.club-data',
            'label' => 'Data pendaftaran',
        ]);

        CRUD::addField([
            'name' => 'status',
            'type' => 'select_from_array',
            'label' => 'Status verifikasi',
            'options' => Club::STATUS,
            'allows_null' => false,
            'default' => 'pending',
            'hint' => 'Ubah ke <b>Terverifikasi</b> untuk menampilkan klub ke publik dan menunjuk pengurus. '
                . 'Pengurus hanya ditunjuk bila akunnya sudah <b>Terverifikasi identitas</b> (menu Verifikasi Identitas). '
                . 'Pilih <b>Ditolak</b> dan isi alasan bila data tidak memenuhi syarat.',
        ]);

        CRUD::addField([
            'name' => 'reject_reason',
            'type' => 'textarea',
            'label' => 'Alasan penolakan',
            'hint' => 'Dikirim ke pendaftar lewat notifikasi bila status = Ditolak.',
            'attributes' => ['rows' => 3],
        ]);

        CRUD::addField([
            'name' => 'bank_account',
            'type' => 'text',
            'label' => 'Rekening klub (iuran)',
            'attributes' => ['readonly' => 'readonly'],
        ]);

        CRUD::addField([
            'name' => 'fee_monthly',
            'type' => 'number',
            'label' => 'Iuran per bulan',
            'attributes' => ['readonly' => 'readonly'],
        ]);

        CRUD::addField([
            'name' => 'membership_mode',
            'type' => 'select_from_array',
            'label' => 'Mode keanggotaan',
            'options' => (array) config('community.membership_modes', []),
            'allows_null' => false,
        ]);
    }

    /**
     * Setelah simpan: jalankan verifikasi/penolakan bila status berubah.
     * Trait UpdateOperation di-alias karena `parent::update()` tidak tersedia
     * (metode berasal dari trait, bukan class induk).
     */
    public function update($id = null)
    {
        $entryId = $id ?? $this->crud->getCurrentEntryId();
        // Baca status SEBELUM simpan: setelah save() original attribute ikut
        // tersinkron sehingga perbandingannya selalu sama.
        $previousStatus = $entryId ? Club::whereKey($entryId)->value('status') : null;

        $response = $this->backpackUpdate();

        $club = $this->crud->entry instanceof Club
            ? $this->crud->entry
            : Club::find($id ?? $this->crud->getCurrentEntryId());

        if ($club) {
            try {
                app(ClubVerificationService::class)->handle($club->refresh(), $previousStatus);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Gagal memproses verifikasi klub', [
                    'club_id' => $club->id,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return $response;
    }

    /** Tabel kecil calon pengurus + status akunnya. */
    private function officersHtml(Club $club): string
    {
        $rows = collect($club->proposed_officers ?? []);

        if ($rows->isEmpty()) {
            return '<span class="text-muted">Belum ada data pengurus</span>';
        }

        $html = '<table class="table table-sm mb-0"><thead><tr>'
            . '<th>Jabatan</th><th>Nama</th><th>Nomor HP</th><th>Akun Theta</th><th>Verifikasi identitas</th>'
            . '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $role = ClubMember::ROLE[$row['role'] ?? ''] ?? ($row['role'] ?? '-');
            $hasAccount = ! empty($row['user_public_id']);
            $identityStatus = $hasAccount
                ? \App\Models\UserPublicProfile::where('user_public_id', $row['user_public_id'])->value('identity_status')
                : null;
            $identityBadge = ! $hasAccount
                ? '<span class="text-muted">-</span>'
                : ($identityStatus === 'verified'
                    ? '<span class="badge badge-success">Terverifikasi</span>'
                    : '<span class="badge badge-danger">Belum verifikasi</span>');

            $html .= '<tr>'
                . '<td>' . e($role) . '</td>'
                . '<td>' . e($row['name'] ?? '-') . '</td>'
                . '<td>' . e($row['phone'] ?? '-') . '</td>'
                . '<td>' . ($hasAccount
                    ? '<span class="badge badge-success">Terdaftar</span>'
                    : '<span class="badge badge-warning">Belum punya akun</span>')
                . '</td>'
                . '<td>' . $identityBadge . '</td></tr>';
        }

        return $html . '</tbody></table>';
    }
}
