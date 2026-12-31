<?php

namespace App\Http\Controllers\Admin;

use App\Models\Club;
use App\Models\ClubAdminChangeRequest;
use App\Services\Community\ClubAdminChangeService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Prologue\Alerts\Facades\Alert;
use RuntimeException;

/**
 * Persetujuan perubahan pengurus klub (T10.3).
 */
class ClubAdminChangeRequestCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup(): void
    {
        CRUD::setModel(ClubAdminChangeRequest::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/community-admin-request');
        CRUD::setEntityNameStrings('perubahan admin klub', 'perubahan admin klub');

        CRUD::denyAccess(['create', 'edit', 'update', 'delete']);
    }

    protected function setupListOperation(): void
    {
        CRUD::orderBy('created_at', 'desc')->orderBy('id', 'desc');

        CRUD::column('id')->label('#');
        CRUD::addColumn([
            'name' => 'club_name',
            'type' => 'closure',
            'label' => 'Klub',
            'function' => fn ($entry) => $entry->club?->name ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'change',
            'type' => 'closure',
            'label' => 'Perubahan',
            'function' => function ($entry) {
                $text = $entry->action_label . ' ' . $entry->role_label;

                if ($entry->action === 'add') {
                    return $text . ': ' . ($entry->newUser?->name ?? $entry->new_name ?? '-');
                }

                if ($entry->action === 'replace') {
                    return $text . ': ' . ($entry->currentUser?->name ?? '-')
                        . ' → ' . ($entry->newUser?->name ?? $entry->new_name ?? '-');
                }

                return $text . ': ' . ($entry->currentUser?->name ?? '-');
            },
        ]);
        CRUD::addColumn([
            'name' => 'requester_name',
            'type' => 'closure',
            'label' => 'Pengaju',
            'function' => fn ($entry) => $entry->requester?->name ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'reason',
            'type' => 'closure',
            'label' => 'Alasan',
            'function' => fn ($entry) => \Illuminate\Support\Str::limit((string) $entry->reason, 100) ?: '-',
        ]);
        CRUD::addColumn([
            'name' => 'doc',
            'type' => 'closure',
            'label' => 'Berita acara',
            'escaped' => false,
            'function' => function ($entry) {
                if (! $entry->berita_acara_path) {
                    return '-';
                }

                return '<a target="_blank" rel="noopener" class="btn btn-sm btn-link" href="'
                    . backpack_url('community-admin-change-doc/' . $entry->id) . '">Buka</a>';
            },
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'escaped' => false,
            'function' => function ($entry) {
                $class = match ($entry->status) {
                    'approved' => 'badge-success',
                    'rejected' => 'badge-danger',
                    default => 'badge-warning',
                };
                $html = '<span class="badge ' . $class . '">' . e($entry->status_label) . '</span>';

                if ($entry->decision_note) {
                    $html .= '<br><small class="text-muted">' . e($entry->decision_note) . '</small>';
                }

                return $html;
            },
        ]);
        CRUD::column('created_at')->type('datetime')->label('Diajukan');
        CRUD::addColumn([
            'name' => 'aksi',
            'type' => 'closure',
            'label' => 'Aksi',
            'escaped' => false,
            'function' => function ($entry) {
                if ($entry->status !== 'pending') {
                    return '<a class="btn btn-sm btn-link" href="' . backpack_url('community-admin-request/' . $entry->id . '/show') . '">Detail</a>';
                }

                $base = backpack_url('community-admin-request/' . $entry->id);
                $token = csrf_token();

                return '<form method="POST" action="' . $base . '/approve" style="display:inline-flex;gap:4px;align-items:center">'
                    . '<input type="hidden" name="_token" value="' . e($token) . '">'
                    . '<input type="text" name="note" maxlength="255" class="form-control form-control-sm" style="width:130px" placeholder="Catatan (opsional)">'
                    . '<button type="submit" class="btn btn-sm btn-success">Setujui</button>'
                    . '</form> '
                    . '<form method="POST" action="' . $base . '/reject" style="display:inline-flex;gap:4px;align-items:center">'
                    . '<input type="hidden" name="_token" value="' . e($token) . '">'
                    . '<input type="text" name="note" maxlength="255" class="form-control form-control-sm" style="width:130px" placeholder="Alasan tolak">'
                    . '<button type="submit" class="btn btn-sm btn-outline-danger">Tolak</button>'
                    . '</form>';
            },
        ]);

        CRUD::filter('club')
            ->type('dropdown')
            ->label('Klub')
            ->values(Club::orderBy('name')->pluck('name', 'id')->toArray())
            ->whenActive(fn ($value) => CRUD::addClause('where', 'club_id', $value));

        CRUD::filter('status')
            ->type('dropdown')
            ->label('Status')
            ->values(ClubAdminChangeRequest::STATUS)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'status', $value));

        CRUD::filter('action')
            ->type('dropdown')
            ->label('Jenis')
            ->values(ClubAdminChangeRequest::ACTION)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'action', $value));
    }

    protected function setupShowOperation(): void
    {
        $this->setupListOperation();

        CRUD::addColumn([
            'name' => 'officers_detail',
            'type' => 'closure',
            'label' => 'Admin terkait',
            'function' => function ($entry) {
                return 'Saat ini: ' . ($entry->currentUser?->name ?? '-')
                    . ' · Baru: ' . ($entry->newUser?->name ?? $entry->new_name ?? '-')
                    . ' · HP: ' . ($entry->new_phone ?? '-');
            },
        ]);
        CRUD::column('reviewed_at')->type('datetime')->label('Diputuskan pada');
        CRUD::addColumn([
            'name' => 'reviewer',
            'type' => 'closure',
            'label' => 'Diputuskan oleh',
            'function' => fn ($entry) => $entry->reviewer?->name ?? '-',
        ]);
    }

    public function approve(Request $request, int $id)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $row = ClubAdminChangeRequest::findOrFail($id);

        try {
            app(ClubAdminChangeService::class)->approve($row, backpack_user(), $data['note'] ?? null);
        } catch (RuntimeException $e) {
            Alert::error($e->getMessage())->flash();

            return redirect()->back();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal menyetujui perubahan admin klub', [
                'request_id' => $id,
                'message' => $e->getMessage(),
            ]);
            Alert::error('Perubahan gagal disetujui. Cek log aplikasi.')->flash();

            return redirect()->back();
        }

        Alert::success('Perubahan admin disetujui dan sudah diterapkan.')->flash();

        return redirect()->back();
    }

    public function reject(Request $request, int $id)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $row = ClubAdminChangeRequest::findOrFail($id);

        try {
            app(ClubAdminChangeService::class)->reject($row, backpack_user(), $data['note'] ?? null);
        } catch (RuntimeException $e) {
            Alert::error($e->getMessage())->flash();

            return redirect()->back();
        }

        Alert::success('Pengajuan ditolak dan pengaju sudah diberi notifikasi.')->flash();

        return redirect()->back();
    }

    public function document(int $id)
    {
        $row = ClubAdminChangeRequest::findOrFail($id);

        abort_unless($row->berita_acara_path, 404);

        $disk = Storage::disk((string) config('community.proof_disk', 'local'));

        abort_unless($disk->exists($row->berita_acara_path), 404);

        return $disk->response($row->berita_acara_path);
    }
}
