<?php

namespace App\Http\Controllers\Admin;

use App\Models\DailyDeal;
use App\Models\DailyDealRedemption;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Riwayat penukaran Deal Hari Ini (read-only) untuk operasional admin.
 */
class DailyDealRedemptionCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup(): void
    {
        CRUD::setModel(DailyDealRedemption::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/daily-deal-redemption');
        CRUD::setEntityNameStrings('penukaran deal harian', 'penukaran deal harian');

        CRUD::denyAccess(['create', 'edit', 'update', 'delete']);
    }

    protected function setupListOperation(): void
    {
        CRUD::orderBy('created_at', 'desc')->orderBy('id', 'desc');

        CRUD::column('id')->label('#');
        CRUD::addColumn([
            'name' => 'deal_title',
            'type' => 'closure',
            'label' => 'Deal',
            'function' => fn ($entry) => optional($entry->dailyDeal)->title ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'merchant',
            'type' => 'closure',
            'label' => 'Merchant',
            'function' => fn ($entry) => optional(optional($entry->dailyDeal)->merchant)->title ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'user_name',
            'type' => 'closure',
            'label' => 'Konsumen',
            'function' => fn ($entry) => trim(
                ($entry->userPublic?->name ?? '-') . ' · ' . ($entry->userPublic?->phone_number ?? '-')
            ),
        ]);
        CRUD::addColumn([
            'name' => 'deal_date',
            'type' => 'closure',
            'label' => 'Tanggal deal',
            'function' => fn ($entry) => optional($entry->deal_date)->format('d/m/Y') ?? '-',
        ]);
        CRUD::column('point_used')->label('Point');
        CRUD::addColumn([
            'name' => 'kode_voucher',
            'type' => 'closure',
            'label' => 'Kode voucher',
            'function' => fn ($entry) => '<code>' . e($entry->kode_voucher) . '</code>',
            'escaped' => false,
        ]);
        CRUD::addColumn([
            'name' => 'status',
            'type' => 'closure',
            'label' => 'Status',
            'escaped' => false,
            'function' => function ($entry) {
                $label = $entry->status_label;
                $class = match ($label) {
                    'aktif' => 'badge-success',
                    'terpakai' => 'badge-primary',
                    default => 'badge-secondary',
                };

                return '<span class="badge ' . $class . '">' . e(ucfirst($label)) . '</span>';
            },
        ]);
        CRUD::addColumn([
            'name' => 'expires_at',
            'type' => 'closure',
            'label' => 'Kedaluwarsa',
            'function' => fn ($entry) => $entry->expires_at?->translatedFormat('d M Y H:i') ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'used_at',
            'type' => 'closure',
            'label' => 'Dipakai',
            'function' => fn ($entry) => $entry->used_at?->translatedFormat('d M Y H:i') ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'used_merchant',
            'type' => 'closure',
            'label' => 'Dipakai di',
            'function' => fn ($entry) => optional($entry->usedMerchant)->title ?? '-',
        ]);

        CRUD::filter('status')
            ->type('dropdown')
            ->label('Status')
            ->values(DailyDealRedemption::STATUS)
            ->whenActive(fn ($value) => CRUD::addClause('where', 'status', $value));

        CRUD::filter('deal')
            ->type('dropdown')
            ->label('Deal')
            ->values(DailyDeal::orderByDesc('id')->pluck('title', 'id')->toArray())
            ->whenActive(fn ($value) => CRUD::addClause('where', 'daily_deal_id', $value));
    }

    protected function setupShowOperation(): void
    {
        $this->setupListOperation();

        CRUD::addColumn([
            'name' => 'point_tx',
            'type' => 'closure',
            'label' => 'Transaksi Point',
            'function' => fn ($entry) => $entry->point_transaction_id
                ? '#' . $entry->point_transaction_id
                : '-',
        ]);
        CRUD::column('created_at')->type('datetime')->label('Ditukar pada');
    }
}
