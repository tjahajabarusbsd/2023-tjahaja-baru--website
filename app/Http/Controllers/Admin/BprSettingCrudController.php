<?php

namespace App\Http\Controllers\Admin;

use App\Models\BprSetting;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Pengaturan pengajuan Kredit Dana Tunai dari panel admin.
 * Saat ini mengatur batas pengajuan baru per pengguna per bulan.
 */
class BprSettingCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation {
        update as protected backpackUpdate;
    }

    public function setup(): void
    {
        CRUD::setModel(BprSetting::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/bpr-setting');
        CRUD::setEntityNameStrings('pengaturan dana tunai', 'pengaturan dana tunai');
        CRUD::denyAccess(['create', 'delete', 'show']);
    }

    protected function setupListOperation(): void
    {
        CRUD::column('max_monthly_applications')->type('number')->label('Maks. pengajuan baru per bulan');
        CRUD::column('updated_at')->label('Diperbarui');
    }

    protected function setupUpdateOperation(): void
    {
        CRUD::setValidation([
            'max_monthly_applications' => 'required|integer|min:1|max:100',
        ]);

        CRUD::field('max_monthly_applications')
            ->type('number')
            ->label('Maks. pengajuan baru per pengguna per bulan')
            ->hint('Jumlah pengajuan baru yang boleh dibuat satu pengguna dalam satu bulan kalender (termasuk yang kemudian dibatalkan/ditolak). Default 3.')
            ->attributes(['min' => 1]);
    }

    public function update()
    {
        // Pastikan baris pengaturan ada (production lama bisa belum punya).
        if (! BprSetting::query()->exists()) {
            BprSetting::query()->create(['max_monthly_applications' => 3]);
        }

        return $this->backpackUpdate();
    }
}
