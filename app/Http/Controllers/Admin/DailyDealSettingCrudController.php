<?php

namespace App\Http\Controllers\Admin;

use App\Models\DailyDealSetting;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

class DailyDealSettingCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;

    public function setup()
    {
        CRUD::setModel(DailyDealSetting::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/daily-deal-setting');
        CRUD::setEntityNameStrings('pengaturan deal harian', 'pengaturan deal harian');
        CRUD::denyAccess(['create', 'delete', 'show']);
    }

    protected function setupListOperation()
    {
        CRUD::column('display_limit')->type('number')->label('Jumlah deal tampil per hari');
        CRUD::column('updated_at')->label('Diperbarui');
    }

    protected function setupUpdateOperation()
    {
        CRUD::setValidation([
            'display_limit' => 'required|integer|min:1|max:20',
        ]);

        CRUD::field('display_limit')
            ->type('number')
            ->label('Jumlah deal tampil per hari')
            ->hint('Jumlah deal yang tampil di Beranda per hari (1–20), dipilih acak dari semua deal aktif. Minimal 1 slot diisi teaser deal level tertinggi bila tersedia.');
    }
}
