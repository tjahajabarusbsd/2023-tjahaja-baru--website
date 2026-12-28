<?php

namespace App\Http\Controllers\Admin;

use App\Models\Club;
use App\Models\ClubActivity;
use App\Models\ClubActivityParticipant;
use App\Services\Community\ClubActivityService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Prologue\Alerts\Facades\Alert;

/**
 * Audit acara klub (touring/event) lintas klub untuk super admin (T8.1).
 *
 * Admin hanya melihat, membatalkan acara (alasan wajib, lewat
 * ClubActivityService::adminCancel agar peserta diberi notifikasi), dan
 * membuka halaman peserta. Tidak ada create/edit di sini.
 */
class ClubActivityCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup(): void
    {
        CRUD::setModel(ClubActivity::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/community-activity');
        CRUD::setEntityNameStrings('acara klub', 'acara klub');

        // Acara dibuat dari PWA; admin hanya mengawasi, membatalkan, & melihat peserta.
        CRUD::denyAccess(['create', 'edit', 'update', 'delete']);
    }

    protected function setupListOperation(): void
    {
        CRUD::orderBy('start_date', 'desc')->orderBy('id', 'desc');

        CRUD::column('id')->label('#');
        CRUD::addColumn([
            'name' => 'club',
            'type' => 'closure',
            'label' => 'Klub',
            'function' => fn ($entry) => $entry->club?->name ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'kind',
            'type' => 'closure',
            'label' => 'Jenis',
            'function' => fn ($entry) => ClubActivity::KIND[$entry->kind] ?? $entry->kind,
        ]);
        CRUD::addColumn([
            'name' => 'activity_name',
            'type' => 'closure',
            'label' => 'Acara',
            'function' => fn ($entry) => trim($entry->route_title . ($entry->location ? ' · ' . $entry->location : '')) ?: '-',
        ]);
        CRUD::addColumn([
            'name' => 'tanggal',
            'type' => 'closure',
            'label' => 'Tanggal',
            'function' => fn ($entry) => trim(
                ($entry->start_label ?: '-')
                . ($entry->end_date && $entry->start_date && ! $entry->start_date->equalTo($entry->end_date)
                    ? ' – ' . $entry->end_label
                    : '')
            ),
        ]);
        CRUD::addColumn([
            'name' => 'peserta',
            'type' => 'closure',
            'label' => 'Peserta',
            'function' => function ($entry) {
                $pending = $entry->participants()->where('status', 'pending')->count();

                return $entry->participants_count . '/' . $entry->quota . ' aktif'
                    . ($pending ? ' · ' . $pending . ' menunggu' : '');
            },
        ]);
        CRUD::addColumn([
            'name' => 'fee',
            'type' => 'closure',
            'label' => 'Biaya',
            'function' => fn ($entry) => $entry->fee_text,
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'escaped' => false,
            'function' => function ($entry) {
                $class = $entry->status === 'cancelled' ? 'badge-danger' : 'badge-success';
                $html = '<span class="badge ' . $class . '">'
                    . e(ClubActivity::STATUS[$entry->status] ?? $entry->status) . '</span>';

                if ($entry->status === 'cancelled' && $entry->cancel_reason) {
                    $html .= '<br><small class="text-muted">' . e($entry->cancel_reason) . '</small>';
                }

                return $html;
            },
        ]);
        CRUD::addColumn([
            'name' => 'aksi',
            'type' => 'closure',
            'label' => 'Aksi',
            'escaped' => false,
            'function' => function ($entry) {
                $links = [
                    '<a class="btn btn-sm btn-link" href="' . backpack_url('community-activity/' . $entry->id . '/show') . '">Detail</a>',
                    '<a class="btn btn-sm btn-link" href="' . backpack_url('community-activity-participant') . '?activity=' . $entry->id . '">Peserta</a>',
                ];

                if ($entry->status !== 'cancelled') {
                    $links[] = '<a class="btn btn-sm btn-link text-danger" href="' . backpack_url('community-activity/' . $entry->id . '/cancel') . '">Batalkan acara</a>';
                }

                return implode(' ', $links);
            },
        ]);

        CRUD::filter('club')
            ->type('dropdown')
            ->label('Klub')
            ->values(Club::orderBy('name')->pluck('name', 'id')->toArray())
            ->whenActive(fn ($value) => CRUD::addClause('where', 'club_id', $value));

        CRUD::filter('kind')
            ->type('dropdown')
            ->label('Jenis acara')
            ->values(ClubActivity::KIND)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'kind', $value));

        CRUD::filter('status')
            ->type('dropdown')
            ->label('Status')
            ->values(ClubActivity::STATUS)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'status', $value));

        CRUD::filter('tanggal')
            ->type('date_range')
            ->label('Tanggal mulai')
            ->whenActive(function ($value) {
                if (is_array($value) && count($value) === 2 && $value[0] && $value[1]) {
                    CRUD::addClause('whereBetween', 'start_date', [$value[0], $value[1]]);
                }
            });
    }

    protected function setupShowOperation(): void
    {
        CRUD::addColumn([
            'name' => 'club',
            'type' => 'closure',
            'label' => 'Klub',
            'function' => fn ($entry) => $entry->club?->name ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'kind',
            'type' => 'closure',
            'label' => 'Jenis',
            'function' => fn ($entry) => ClubActivity::KIND[$entry->kind] ?? $entry->kind,
        ]);
        CRUD::addColumn([
            'name' => 'route_title',
            'type' => 'closure',
            'label' => 'Nama acara',
            'function' => fn ($entry) => $entry->route_title ?: '-',
        ]);
        CRUD::addColumn([
            'name' => 'location',
            'type' => 'closure',
            'label' => 'Lokasi',
            'function' => fn ($entry) => $entry->location ?: '-',
        ]);
        CRUD::addColumn([
            'name' => 'tanggal',
            'type' => 'closure',
            'label' => 'Tanggal',
            'function' => fn ($entry) => ($entry->start_label ?: '-') . ' s.d. ' . ($entry->end_label ?: '-')
                . ($entry->meet_time ? ' · ' . $entry->meet_time : ''),
        ]);
        CRUD::addColumn([
            'name' => 'peserta',
            'type' => 'closure',
            'label' => 'Peserta',
            'escaped' => false,
            'function' => function ($entry) {
                $active = $entry->participants_count;
                $pending = $entry->participants()->where('status', 'pending')->count();
                $link = backpack_url('community-activity-participant') . '?activity=' . $entry->id;

                return $active . '/' . $entry->quota . ' aktif · ' . $pending . ' menunggu '
                    . '<a class="btn btn-sm btn-link" href="' . $link . '">Lihat peserta</a>';
            },
        ]);
        CRUD::addColumn([
            'name' => 'fee',
            'type' => 'closure',
            'label' => 'Biaya',
            'function' => fn ($entry) => $entry->fee_text . ' · ' . $entry->mode_text,
        ]);
        CRUD::addColumn([
            'name' => 'bank_account',
            'type' => 'closure',
            'label' => 'Rekening',
            'function' => fn ($entry) => $entry->bank_account
                ? $entry->bank_account . ' a.n. ' . ($entry->bank_holder ?: '-')
                : '-',
        ]);
        CRUD::addColumn([
            'name' => 'fee_usage',
            'type' => 'closure',
            'label' => 'Penggunaan dana',
            'function' => fn ($entry) => $entry->fee_usage ?: '-',
        ]);
        CRUD::addColumn([
            'name' => 'refund_policy',
            'type' => 'closure',
            'label' => 'Kebijakan refund',
            'function' => fn ($entry) => $entry->refund_policy_label ?: '-',
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'escaped' => false,
            'function' => function ($entry) {
                $class = $entry->status === 'cancelled' ? 'badge-danger' : 'badge-success';
                $html = '<span class="badge ' . $class . '">'
                    . e(ClubActivity::STATUS[$entry->status] ?? $entry->status) . '</span>';

                if ($entry->status === 'cancelled' && $entry->cancel_reason) {
                    $html .= '<div class="small mt-1"><strong>Alasan:</strong> ' . e($entry->cancel_reason) . '</div>';
                }

                return $html;
            },
        ]);
        CRUD::addColumn([
            'name' => 'cancelled_at',
            'type' => 'closure',
            'label' => 'Dibatalkan',
            'function' => function ($entry) {
                if (! $entry->cancelled_at) {
                    return '-';
                }

                $by = $entry->cancelledByAdmin?->name
                    ?? $entry->cancelledByUser?->name
                    ?? '-';

                return $entry->cancelled_at->translatedFormat('d F Y H:i') . ' oleh ' . $by;
            },
        ]);
        CRUD::addColumn([
            'name' => 'creator',
            'type' => 'closure',
            'label' => 'Dibuat oleh',
            'function' => fn ($entry) => $entry->creator?->name ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'cancel_action',
            'type' => 'closure',
            'label' => 'Tindakan',
            'escaped' => false,
            'function' => function ($entry) {
                $links = '<a class="btn btn-sm btn-outline-primary" href="' . backpack_url('community-activity-participant') . '?activity=' . $entry->id . '">Lihat peserta</a>';

                if ($entry->status !== 'cancelled') {
                    $links .= ' <a class="btn btn-sm btn-outline-danger" href="' . backpack_url('community-activity/' . $entry->id . '/cancel') . '">Batalkan acara</a>';
                }

                return $links;
            },
        ]);

        CRUD::orderBy('start_date', 'desc');
    }

    /** Form konfirmasi pembatalan acara (alasan wajib). */
    public function cancelForm(int $id)
    {
        $activity = ClubActivity::with('club')->findOrFail($id);

        return view('admin.community.activity_cancel', [
            'activity' => $activity,
            'activeCount' => $activity->participants()->where('status', ClubActivityParticipant::STATUS_ACTIVE)->count(),
            'pendingCount' => $activity->participants()->where('status', 'pending')->count(),
        ]);
    }

    /** Simpan pembatalan acara lewat service (notifikasi peserta + jejak admin). */
    public function adminCancel(Request $request, int $id)
    {
        $activity = ClubActivity::findOrFail($id);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.max' => 'Alasan pembatalan maksimal 255 karakter.',
        ]);

        try {
            app(ClubActivityService::class)->adminCancel(
                $activity,
                (string) $data['reason'],
                (int) backpack_user()->id
            );
        } catch (ValidationException $e) {
            Alert::error($e->validator->errors()->first())->flash();

            return redirect()->back()->withInput();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal membatalkan acara klub dari admin', [
                'activity_id' => $id,
                'message' => $e->getMessage(),
            ]);

            Alert::error('Acara gagal dibatalkan. Cek log aplikasi.')->flash();

            return redirect()->back()->withInput();
        }

        Alert::success('Acara dibatalkan. Peserta sudah diberi notifikasi.')->flash();

        return redirect()->to(backpack_url('community-activity/' . $activity->id . '/show'));
    }
}
