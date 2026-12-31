<?php

namespace App\Http\Controllers\Admin;

use App\Models\ClubActivity;
use App\Models\ClubActivityParticipant;
use App\Services\Community\ClubActivityService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Prologue\Alerts\Facades\Alert;

/**
 * Peserta acara klub untuk super admin (T8.1): lihat antrean, setujui/tolak
 * lewat ClubActivityService (kuota & notifikasi ikut terjaga), dan buka bukti
 * transfer dari disk privat lewat rute ber-permission.
 */
class ClubActivityParticipantCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup(): void
    {
        CRUD::setModel(ClubActivityParticipant::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/community-activity-participant');
        CRUD::setEntityNameStrings('peserta acara', 'peserta acara');

        CRUD::denyAccess(['create', 'edit', 'update', 'delete']);
    }

    protected function setupListOperation(): void
    {
        CRUD::orderBy('id', 'desc');

        CRUD::column('id')->label('#');
        CRUD::addColumn([
            'name' => 'activity_name',
            'type' => 'closure',
            'label' => 'Acara',
            'function' => function ($entry) {
                $activity = $entry->activity;

                if (! $activity) {
                    return '-';
                }

                $name = $activity->route_title ?: 'Acara klub';
                $date = $activity->start_date?->format('d/m/Y');
                $club = $activity->club?->name;

                return trim($name . ($date ? ' · ' . $date : '') . ($club ? ' · ' . $club : ''));
            },
        ]);
        CRUD::addColumn([
            'name' => 'user_name',
            'type' => 'closure',
            'label' => 'Peserta',
            'function' => fn ($entry) => trim(
                ($entry->user?->name ?? '-') . ' · ' . ($entry->user?->phone_number ?? '-')
            ),
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'escaped' => false,
            'function' => function ($entry) {
                $map = [
                    'pending' => 'badge-warning',
                    'active' => 'badge-success',
                    'rejected' => 'badge-danger',
                    'cancelled' => 'badge-secondary',
                ];

                return '<span class="badge ' . ($map[$entry->status] ?? 'badge-secondary') . '">'
                    . e(ClubActivityParticipant::STATUS[$entry->status] ?? $entry->status) . '</span>';
            },
        ]);
        CRUD::addColumn([
            'name' => 'proof',
            'type' => 'closure',
            'label' => 'Bukti transfer',
            'escaped' => false,
            'function' => function ($entry) {
                if (! $entry->hasProof()) {
                    return '<span class="text-muted">-</span>';
                }

                return '<a class="btn btn-sm btn-link" target="_blank" rel="noopener" href="'
                    . backpack_url('community-proof/' . $entry->id) . '">Buka bukti</a>';
            },
        ]);
        CRUD::addColumn([
            'name' => 'reviewed',
            'type' => 'closure',
            'label' => 'Diperiksa',
            'function' => function ($entry) {
                if (! $entry->reviewed_at) {
                    return '-';
                }

                $by = $entry->reviewerAdmin?->name ?? $entry->reviewer?->name ?? '-';

                return $entry->reviewed_at->translatedFormat('d M Y H:i') . ' · ' . $by;
            },
        ]);
        CRUD::addColumn([
            'name' => 'reject_reason',
            'type' => 'closure',
            'label' => 'Alasan penolakan',
            'visibleInTable' => false,
            'function' => fn ($entry) => $entry->reject_reason ?: '-',
        ]);
        CRUD::addColumn([
            'name' => 'checkin',
            'type' => 'closure',
            'label' => 'Check-in QR',
            'function' => fn ($entry) => $entry->checked_in_at
                ? $entry->checked_in_at->translatedFormat('d M Y H:i')
                : 'Belum check-in',
        ]);
        CRUD::column('created_at')->type('datetime')->label('Mendaftar');
        CRUD::addColumn([
            'name' => 'aksi',
            'type' => 'closure',
            'label' => 'Aksi',
            'escaped' => false,
            'function' => function ($entry) {
                $url = backpack_url('community-activity-participant/' . $entry->id);
                $html = '<a class="btn btn-sm btn-link" href="' . $url . '/show">Detail</a>';

                if ($entry->status === 'pending') {
                    $token = csrf_token();
                    $html .= '<form method="POST" action="' . $url . '/approve" style="display:inline">'
                        . '<input type="hidden" name="_token" value="' . e($token) . '">'
                        . '<button type="submit" class="btn btn-sm btn-success">Setujui</button>'
                        . '</form>';
                    $html .= '<form method="POST" action="' . $url . '/reject" style="display:inline-flex;gap:4px;align-items:center">'
                        . '<input type="hidden" name="_token" value="' . e($token) . '">'
                        . '<input type="text" name="reason" maxlength="255" class="form-control form-control-sm" style="width:130px" placeholder="Alasan (opsional)">'
                        . '<button type="submit" class="btn btn-sm btn-outline-danger">Tolak</button>'
                        . '</form>';
                }

                return $html;
            },
        ]);

        CRUD::filter('status')
            ->type('dropdown')
            ->label('Status')
            ->values(ClubActivityParticipant::STATUS)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'status', $value));

        $activities = ClubActivity::query()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get()
            ->mapWithKeys(function (ClubActivity $activity) {
                $label = ($activity->route_title ?: 'Acara klub')
                    . ' · ' . ($activity->start_date?->format('d/m/Y') ?? '-')
                    . ' · ' . ($activity->club?->name ?? '-');

                return [$activity->id => $label];
            })
            ->toArray();

        CRUD::filter('activity')
            ->type('dropdown')
            ->label('Acara')
            ->values($activities)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'club_activity_id', $value));
    }

    protected function setupShowOperation(): void
    {
        CRUD::addColumn([
            'name' => 'activity_name',
            'type' => 'closure',
            'label' => 'Acara',
            'function' => function ($entry) {
                $activity = $entry->activity;

                if (! $activity) {
                    return '-';
                }

                return trim(
                    ($activity->route_title ?: 'Acara klub')
                    . ' · ' . ($activity->start_date?->format('d/m/Y') ?? '-')
                    . ' · ' . ($activity->club?->name ?? '-')
                );
            },
        ]);
        CRUD::addColumn([
            'name' => 'user_name',
            'type' => 'closure',
            'label' => 'Peserta',
            'function' => fn ($entry) => ($entry->user?->name ?? '-')
                . ' · ' . ($entry->user?->phone_number ?? '-'),
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'function' => fn ($entry) => ClubActivityParticipant::STATUS[$entry->status] ?? $entry->status,
        ]);
        CRUD::addColumn([
            'name' => 'proof',
            'type' => 'closure',
            'label' => 'Bukti transfer',
            'escaped' => false,
            'function' => fn ($entry) => $entry->hasProof()
                ? '<a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="'
                    . backpack_url('community-proof/' . $entry->id) . '">Buka bukti</a>'
                : '-',
        ]);
        CRUD::column('reject_reason')->label('Alasan penolakan');
        CRUD::column('reviewed_at')->type('datetime')->label('Diperiksa pada');
        CRUD::addColumn([
            'name' => 'reviewer',
            'type' => 'closure',
            'label' => 'Diperiksa oleh',
            'function' => fn ($entry) => $entry->reviewerAdmin?->name ?? $entry->reviewer?->name ?? '-',
        ]);
        CRUD::column('created_at')->type('datetime')->label('Mendaftar');
    }

    /** POST: setujui peserta (kuota & notifikasi lewat service). */
    public function approve(int $id)
    {
        $participant = ClubActivityParticipant::findOrFail($id);

        if ($participant->status === ClubActivityParticipant::STATUS_ACTIVE) {
            Alert::info('Peserta sudah terdaftar.')->flash();

            return redirect()->back();
        }

        app(ClubActivityService::class)->approveParticipantByAdmin($participant, (int) backpack_user()->id);

        Alert::success('Peserta disetujui dan sudah diberi notifikasi.')->flash();

        return redirect()->back();
    }

    /** POST: tolak peserta dengan alasan opsional. */
    public function reject(Request $request, int $id)
    {
        $participant = ClubActivityParticipant::findOrFail($id);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = isset($data['reason']) ? trim((string) $data['reason']) : null;

        app(ClubActivityService::class)->rejectParticipantByAdmin(
            $participant,
            (int) backpack_user()->id,
            $reason !== '' ? $reason : null
        );

        Alert::success('Peserta ditolak dan sudah diberi notifikasi.')->flash();

        return redirect()->back();
    }

    /** Buka bukti transfer dari disk privat (hanya admin ber-permission). */
    public function proof(int $participant)
    {
        $row = ClubActivityParticipant::findOrFail($participant);

        abort_unless($row->hasProof(), 404);

        $disk = Storage::disk((string) config('community.proof_disk', 'local'));

        abort_unless($disk->exists($row->proof_path), 404);

        return $disk->response($row->proof_path);
    }
}
