<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\CulinaryReviewRequest;
use App\Models\CulinaryReview;
use App\Services\CulinaryModerationService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Support\Facades\Storage;

/**
 * Antrean moderasi ulasan kuliner berstruk.
 *
 * Admin membuka foto struk (disk privat, lewat route admin), mencocokkan
 * tanggal/nominal/menu, lalu mengubah status:
 * - approved -> menu disambungkan/dibuat, peringkat dihitung ulang,
 *               Point diberikan (sekali per ulasan).
 * - rejected -> pemilik diberi notifikasi + alasan, tanpa Point.
 * Menghapus ulasan yang sudah approved membatalkan Point-nya.
 */
class CulinaryReviewCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation {
        update as protected backpackUpdate;
    }
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;

    public function setup()
    {
        CRUD::setModel(CulinaryReview::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/culinary-review');
        CRUD::setEntityNameStrings('ulasan kuliner', 'ulasan kuliner');
    }

    protected function setupListOperation()
    {
        CRUD::orderBy('created_at', 'desc');

        CRUD::column('id')->label('#');
        CRUD::addColumn([
            'name' => 'place',
            'type' => 'closure',
            'label' => 'Tempat',
            'function' => fn ($entry) => $entry->place?->name ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'user',
            'type' => 'closure',
            'label' => 'Pengguna',
            'function' => fn ($entry) => trim(
                ($entry->user?->name ?? '-') . ' · ' . ($entry->user?->phone_number ?? '')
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
                    'approved' => 'badge-success',
                    'rejected' => 'badge-danger',
                ];

                return '<span class="badge ' . ($map[$entry->status] ?? 'badge-secondary') . '">'
                    . e($entry->statusLabel()) . '</span>';
            },
        ]);
        CRUD::addColumn([
            'name' => 'receipt_total',
            'type' => 'closure',
            'label' => 'Total struk',
            'function' => fn ($entry) => 'Rp ' . number_format((int) $entry->receipt_total, 0, ',', '.'),
        ]);
        CRUD::addColumn([
            'name' => 'receipt_number',
            'type' => 'text',
            'label' => 'No. struk',
            'visibleInTable' => false,
        ]);
        CRUD::column('points_awarded')->type('number')->label('Point');
        CRUD::column('created_at')->type('datetime')->label('Dikirim');
        CRUD::addColumn([
            'name' => 'moderated_at',
            'type' => 'datetime',
            'label' => 'Dimoderasi',
            'visibleInTable' => false,
        ]);

        CRUD::filter('status')
            ->type('dropdown')
            ->label('Status')
            ->values(CulinaryReview::STATUS)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'status', $value));

        CRUD::filter('pending')
            ->type('simple')
            ->label('Hanya yang menunggu')
            ->whenActive(fn () => CRUD::addClause('where', 'status', 'pending'));
    }

    protected function setupUpdateOperation()
    {
        CRUD::setValidation(CulinaryReviewRequest::class);

        CRUD::addField([
            'name' => 'detail_ulasan',
            'type' => 'view',
            'view' => 'admin.culinary_review_detail',
            'label' => false,
        ]);

        CRUD::field('status')
            ->type('select_from_array')
            ->label('Status ulasan')
            ->options(CulinaryReview::STATUS)
            ->hint('Setujui setelah foto struk, tanggal, nominal, dan menu cocok. Point masuk otomatis saat disetujui.');
        CRUD::field('reject_reason')
            ->type('textarea')
            ->label('Alasan penolakan (wajib bila ditolak)')
            ->attributes(['rows' => 3])
            ->hint('Contoh: "Tanggal struk lebih dari 7 hari" atau "Menu tidak ada di struk". Alasan ini terlihat oleh pengguna.');
    }

    protected function setupShowOperation()
    {
        CRUD::addColumn([
            'name' => 'detail_ulasan',
            'type' => 'view',
            'view' => 'admin.culinary_review_detail',
            'label' => false,
        ]);
        CRUD::column('status')->type('closure')->label('Status')->function(
            fn ($entry) => $entry->statusLabel()
        );
        CRUD::column('points_awarded')->label('Point diberikan');
        CRUD::column('moderated_at')->type('datetime')->label('Dimoderasi');
        CRUD::column('reject_reason')->label('Alasan penolakan');
    }

    /**
     * Pastikan ulasan yang sudah disetujui tetapi belum punya Point
     * (mis. sisa kegagalan moderasi sebelumnya) diproses ulang saat disimpan.
     *
     * Catatan: update() berasal dari trait UpdateOperation Backpack, bukan
     * method class induk. Karena itu trait-nya di-alias menjadi backpackUpdate()
     * dan tidak boleh dipanggil lewat parent::update().
     */
    public function update($id = null)
    {
        $response = $this->backpackUpdate();

        $review = $this->crud->entry instanceof CulinaryReview
            ? $this->crud->entry
            : CulinaryReview::find($id ?? $this->crud->getCurrentEntryId());

        if ($review && $review->status === 'approved' && (int) $review->points_awarded <= 0) {
            try {
                app(CulinaryModerationService::class)->approve($review->refresh());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Gagal memproses ulasan kuliner yang disetujui', [
                    'review_id' => $review->id,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return $response;
    }

    /** Menyajikan foto struk dari disk privat. */
    public function receipt($id)
    {
        $review = CulinaryReview::findOrFail($id);
        $disk = Storage::disk(config('culinary.receipt_disk', 'local'));

        abort_unless(
            $review->receipt_path && $disk->exists($review->receipt_path),
            404,
            'Foto struk tidak ditemukan.'
        );

        return $disk->response($review->receipt_path);
    }
}
