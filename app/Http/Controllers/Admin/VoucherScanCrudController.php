<?php

namespace App\Http\Controllers\Admin;

use App\Models\Merchant;
use App\Models\VoucherScanLog;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Log scan voucher (voucher_scan_logs) untuk dashboard admin.
 * merchant_admin hanya melihat log milik merchant-nya sendiri.
 */
class VoucherScanCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;

    public function setup()
    {
        $user = backpack_user();

        abort_unless($user && $user->hasAnyRole(['merchant_admin', 'admin']), 403);

        CRUD::setModel(VoucherScanLog::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/voucher-scan-log');
        CRUD::setEntityNameStrings('voucher scan log', 'voucher scan logs');

        CRUD::denyAccess(['create', 'update', 'delete', 'show']);

        if ($user->hasRole('merchant_admin') && ! $user->hasRole('admin')) {
            abort_unless($user->merchant_id, 403);
            CRUD::addClause('where', 'scanned_by_merchant_id', $user->merchant_id);
        }

        CRUD::addClause('with', ['rewardClaim.reward', 'rewardClaim.userProfile.userPublic', 'merchant']);
    }

    protected function setupListOperation()
    {
        CRUD::column('scan_time')->type('datetime')->label('Waktu Scan');

        CRUD::column('voucher_title')
            ->type('closure')
            ->label('Voucher')
            ->function(function ($entry) {
                return optional(optional($entry->rewardClaim)->reward)->title ?? '-';
            });

        CRUD::column('consumer_name')
            ->type('closure')
            ->label('Konsumen')
            ->function(function ($entry) {
                return optional(optional(optional($entry->rewardClaim)->userProfile)->userPublic)->name ?? '-';
            });

        CRUD::column('merchant_name')
            ->type('closure')
            ->label('Merchant')
            ->function(function ($entry) {
                return optional($entry->merchant)->title ?? '-';
            });

        CRUD::column('scan_mode')
            ->type('closure')
            ->label('Mode')
            ->function(function ($entry) {
                return match ($entry->scan_mode) {
                    'cashier' => 'Kasir',
                    'consumer_self' => 'Konsumen',
                    'auto_receipt' => 'Otomatis (QR Struk)',
                    default => '-',
                };
            });

        CRUD::column('result_status')
            ->type('closure')
            ->label('Status')
            ->function(function ($entry) {
                return $this->statusLabel($entry->result_status);
            });

        CRUD::filter('result_status')
            ->type('dropdown')
            ->label('Status')
            ->values($this->statusOptions())
            ->whenActive(function ($value) {
                CRUD::addClause('where', 'result_status', $value);
            });

        if (backpack_user()->hasRole('admin')) {
            CRUD::filter('merchant_id')
                ->type('dropdown')
                ->label('Merchant')
                ->values(Merchant::orderBy('title')->pluck('title', 'id')->toArray())
                ->whenActive(function ($value) {
                    CRUD::addClause('where', 'scanned_by_merchant_id', $value);
                });
        }

        CRUD::filter('scan_time_range')
            ->type('date_range')
            ->label('Tanggal Scan')
            ->whenActive(function ($value) {
                $dates = json_decode($value);

                if (! empty($dates->from)) {
                    CRUD::addClause('where', 'scan_time', '>=', $dates->from);
                }

                if (! empty($dates->to)) {
                    CRUD::addClause('where', 'scan_time', '<=', $dates->to . ' 23:59:59');
                }
            });
    }

    private function statusLabel(?string $status): string
    {
        return match ($status) {
            'valid' => 'Valid',
            'expired' => 'Kadaluarsa',
            'invalid_merchant' => 'Merchant tidak sesuai',
            'used' => 'Sudah terpakai',
            'inactive' => 'Tidak aktif',
            'not_found' => 'Tidak ditemukan',
            'not_owner' => 'Bukan milik akun',
            'reverted' => 'Dibatalkan (dikembalikan)',
            default => 'Tidak Valid',
        };
    }

    /**
     * @return array<string, string>
     */
    private function statusOptions(): array
    {
        return [
            'valid' => 'Valid',
            'expired' => 'Kadaluarsa',
            'invalid_merchant' => 'Merchant tidak sesuai',
            'used' => 'Sudah terpakai',
            'inactive' => 'Tidak aktif',
            'not_found' => 'Tidak ditemukan',
            'not_owner' => 'Bukan milik akun',
            'reverted' => 'Dibatalkan (dikembalikan)',
        ];
    }
}
