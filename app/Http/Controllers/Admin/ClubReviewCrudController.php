<?php

namespace App\Http\Controllers\Admin;

use App\Models\Club;
use App\Models\ClubReview;
use App\Services\Community\ClubReviewService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;
use Prologue\Alerts\Facades\Alert;
use RuntimeException;

/**
 * Moderasi ulasan klub (T9.3): admin hanya bisa menyembunyikan atau
 * menampilkan kembali ulasan + catatan; baris tidak pernah dihapus.
 */
class ClubReviewCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup(): void
    {
        CRUD::setModel(ClubReview::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/community-review');
        CRUD::setEntityNameStrings('ulasan klub', 'ulasan klub');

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
            'name' => 'activity_name',
            'type' => 'closure',
            'label' => 'Acara',
            'function' => fn ($entry) => $entry->activity?->route_title ?: '-',
        ]);
        CRUD::addColumn([
            'name' => 'author',
            'type' => 'closure',
            'label' => 'Penulis',
            'function' => fn ($entry) => ($entry->user?->name ?? '-') . ' · ' . ($entry->user?->phone_number ?? '-'),
        ]);
        CRUD::addColumn([
            'name' => 'rating_html',
            'type' => 'closure',
            'label' => 'Bintang',
            'escaped' => false,
            'function' => function ($entry) {
                $parts = ['S' => $entry->rating_overall];
                foreach (['O' => $entry->rating_org, 'KS' => $entry->rating_safety, 'B' => $entry->rating_cost, 'W' => $entry->rating_punctuality] as $key => $value) {
                    if ($value !== null) {
                        $parts[] = $key . ':' . $value;
                    }
                }

                return implode(' ', $parts);
            },
        ]);
        CRUD::addColumn([
            'name' => 'body',
            'type' => 'closure',
            'label' => 'Ulasan',
            'function' => fn ($entry) => \Illuminate\Support\Str::limit((string) $entry->body, 120) ?: '-',
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'escaped' => false,
            'function' => function ($entry) {
                $class = $entry->status === 'approved' ? 'badge-success' : 'badge-secondary';
                $html = '<span class="badge ' . $class . '">' . e($entry->status_label) . '</span>';

                if ($entry->moderation_note) {
                    $html .= '<br><small class="text-muted">' . e($entry->moderation_note) . '</small>';
                }

                return $html;
            },
        ]);
        CRUD::column('created_at')->type('datetime')->label('Dibuat');
        CRUD::addColumn([
            'name' => 'aksi',
            'type' => 'closure',
            'label' => 'Aksi',
            'escaped' => false,
            'function' => function ($entry) {
                $url = backpack_url('community-review/' . $entry->id . '/moderate');
                $next = $entry->status === 'approved' ? 'hidden' : 'approved';
                $label = $entry->status === 'approved' ? 'Sembunyikan' : 'Tampilkan';
                $class = $entry->status === 'approved' ? 'btn-outline-warning' : 'btn-outline-success';

                return '<form method="POST" action="' . $url . '" style="display:inline-flex;gap:4px;align-items:center">'
                    . '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">'
                    . '<input type="hidden" name="status" value="' . e($next) . '">'
                    . '<input type="text" name="note" maxlength="255" class="form-control form-control-sm" style="width:140px" placeholder="Catatan (opsional)">'
                    . '<button type="submit" class="btn btn-sm ' . $class . '">' . e($label) . '</button>'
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
            ->values(ClubReview::STATUS)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'status', $value));
    }

    protected function setupShowOperation(): void
    {
        $this->setupListOperation();

        CRUD::addColumn([
            'name' => 'ratings_detail',
            'type' => 'closure',
            'label' => 'Rincian bintang',
            'function' => function ($entry) {
                return 'Keseluruhan ' . $entry->rating_overall
                    . ' · Koordinasi ' . ($entry->rating_org ?? '-')
                    . ' · Keselamatan ' . ($entry->rating_safety ?? '-')
                    . ' · Biaya ' . ($entry->rating_cost ?? '-')
                    . ' · Waktu ' . ($entry->rating_punctuality ?? '-');
            },
        ]);
        CRUD::column('moderated_at')->type('datetime')->label('Dimoderasi pada');
        CRUD::addColumn([
            'name' => 'moderator',
            'type' => 'closure',
            'label' => 'Dimoderasi oleh',
            'function' => fn ($entry) => $entry->moderator?->name ?? '-',
        ]);
    }

    /** POST: sembunyikan / tampilkan ulasan lewat service (+ notifikasi penulis). */
    public function moderate(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => ['required', 'in:approved,hidden'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $review = ClubReview::findOrFail($id);

        try {
            app(ClubReviewService::class)->moderate(
                $review,
                (string) $data['status'],
                $data['note'] ?? null,
                backpack_user()
            );
        } catch (RuntimeException $e) {
            Alert::error($e->getMessage())->flash();

            return redirect()->back();
        }

        Alert::success($data['status'] === 'hidden'
            ? 'Ulasan disembunyikan dari publik dan penulis sudah diberi notifikasi.'
            : 'Ulasan ditampilkan kembali dan penulis sudah diberi notifikasi.')->flash();

        return redirect()->back();
    }
}
