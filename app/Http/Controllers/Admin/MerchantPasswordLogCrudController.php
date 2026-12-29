<?php

namespace App\Http\Controllers\Admin;

use App\Models\Merchant;
use App\Models\MerchantPasswordLog;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Log perubahan password akun merchant (read-only) untuk admin.
 *
 * Hanya metadata: akun, merchant, waktu, IP, perangkat — tidak pernah password.
 */
class MerchantPasswordLogCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup(): void
    {
        CRUD::setModel(MerchantPasswordLog::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/merchant-password-log');
        CRUD::setEntityNameStrings('log password merchant', 'log password merchant');

        CRUD::denyAccess(['create', 'edit', 'update', 'delete']);
    }

    protected function setupListOperation(): void
    {
        CRUD::orderBy('changed_at', 'desc')->orderBy('id', 'desc');

        CRUD::column('id')->label('#');
        CRUD::column('changed_at')->type('datetime')->label('Waktu perubahan');
        CRUD::addColumn([
            'name' => 'merchant',
            'type' => 'closure',
            'label' => 'Merchant',
            'function' => fn ($entry) => $entry->merchant?->title ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'user',
            'type' => 'closure',
            'label' => 'Akun',
            'function' => fn ($entry) => trim(
                ($entry->user?->name ?? '-')
                . ' · ' . ($entry->user?->email ?: ($entry->user?->phone_number ?? '-'))
            ),
        ]);
        CRUD::column('ip_address')->label('Alamat IP');
        CRUD::addColumn([
            'name' => 'user_agent',
            'type' => 'closure',
            'label' => 'Perangkat / Browser',
            'function' => fn ($entry) => $entry->user_agent ?: '-',
        ]);

        CRUD::filter('merchant')
            ->type('dropdown')
            ->label('Merchant')
            ->values(Merchant::orderBy('title')->pluck('title', 'id')->toArray())
            ->whenActive(fn ($value) => CRUD::addClause('where', 'merchant_id', $value));

        CRUD::filter('changed_at')
            ->type('date_range')
            ->label('Tanggal perubahan')
            ->whenActive(function ($value) {
                if (is_array($value) && count($value) === 2 && $value[0] && $value[1]) {
                    CRUD::addClause('whereBetween', 'changed_at', [$value[0] . ' 00:00:00', $value[1] . ' 23:59:59']);
                }
            });
    }

    protected function setupShowOperation(): void
    {
        CRUD::column('id')->label('#');
        CRUD::column('changed_at')->type('datetime')->label('Waktu perubahan');
        CRUD::addColumn([
            'name' => 'merchant',
            'type' => 'closure',
            'label' => 'Merchant',
            'function' => fn ($entry) => $entry->merchant?->title ?? '-',
        ]);
        CRUD::addColumn([
            'name' => 'user',
            'type' => 'closure',
            'label' => 'Akun',
            'function' => fn ($entry) => trim(
                ($entry->user?->name ?? '-')
                . ' · ' . ($entry->user?->email ?: ($entry->user?->phone_number ?? '-'))
            ),
        ]);
        CRUD::column('ip_address')->label('Alamat IP');
        CRUD::column('user_agent')->label('Perangkat / Browser');
        CRUD::column('created_at')->type('datetime')->label('Dicatat pada');
    }
}
