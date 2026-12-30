<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\RewardRequest;
use App\Models\Reward;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Class RewardCrudController
 * @package App\Http\Controllers\Admin
 * @property-read \Backpack\CRUD\app\Library\CrudPanel\CrudPanel $crud
 */
class RewardCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    /**
     * Configure the CrudPanel object. Apply settings to all operations.
     * 
     * @return void
     */
    public function setup()
    {
        CRUD::setModel(\App\Models\Reward::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/reward');
        CRUD::setEntityNameStrings('reward tukar poin', 'reward tukar poin');
    }

    /**
     * Define what happens when the List operation is loaded.
     * 
     * @see  https://backpackforlaravel.com/docs/crud-operation-list-entries
     * @return void
     */
    protected function setupListOperation()
    {
        CRUD::column('title')->label('Nama Reward');
        CRUD::column('merchant_id')->type('relationship')->label('Merchant');
        CRUD::column('type')->type('select_from_array')->options(Reward::TYPES)->label('Jenis Reward');
        CRUD::column('kind')->type('select_from_array')->options(Reward::KINDS)->label('Tipe Reward');
        CRUD::column('point')->label('Total Poin untuk Ditukar');
        CRUD::column('quantity')->label('Kuantitas');
        CRUD::column('max_per_user')->label('Maks. klaim per pengguna');
        CRUD::column('masa_berlaku_mulai')->type('date')->label('Masa Berlaku Mulai');
        CRUD::column('masa_berlaku_selesai')->type('date')->label('Masa Berlaku Selesai');

        /**
         * Columns can be defined using the fluent syntax or array syntax:
         * - CRUD::column('price')->type('number');
         * - CRUD::addColumn(['name' => 'price', 'type' => 'number']); 
         */
    }

    /**
     * Define what happens when the Create operation is loaded.
     * 
     * @see https://backpackforlaravel.com/docs/crud-operation-create
     * @return void
     */
    protected function setupCreateOperation()
    {
        CRUD::setValidation(RewardRequest::class);

        CRUD::field('merchant_id')->type('relationship')->label('Pilih Merchant');
        CRUD::field('type')
            ->type('select_from_array')
            ->options(Reward::TYPES)
            ->label('Jenis Reward')
            ->hint('Voucher Publik: tampil di katalog Tukar Point dan ditukar sendiri oleh konsumen. Voucher Loyalty: diterbitkan otomatis saat konsumen naik level.')
            ->allows_null(false);
        CRUD::field('kind')
            ->type('select_from_array')
            ->options(Reward::KINDS)
            ->label('Tipe Reward')
            ->hint('Hadiah Langsung: item/hadiah yang langsung diterima (mis. kopi susu). Diskon: potongan harga yang dihitung kasir saat voucher ditukarkan.')
            ->allows_null(false);
        CRUD::field('title')->type('text')->label('Nama Reward');
        CRUD::field('image')->type('image')->upload(true);
        CRUD::field('point')->type('number')->label('Total Poin untuk Ditukar');
        CRUD::field('quantity')->type('number')->label('Kuantitas Reward');
        CRUD::field('max_per_user')
            ->type('number')
            ->label('Maks. klaim per pengguna')
            ->hint('Kosongkan untuk tanpa batas. Default 1 (satu kali klaim per pengguna untuk reward ini).')
            ->attributes(['min' => 1]);
        CRUD::field('discount_type')
            ->type('select_from_array')
            ->options(Reward::DISCOUNT_TYPES)
            ->label('Jenis Diskon');
        CRUD::field('discount_value')
            ->type('number')
            ->label('Nilai Diskon')
            ->hint('Jika jenis diskon Nominal, isi angka tanpa titik. Contoh: 25000');
        CRUD::field('masa_berlaku_mulai')->type('date')->label('Masa Berlaku Mulai');
        CRUD::field('masa_berlaku_selesai')->type('date')->label('Masa Berlaku Selesai');
        CRUD::field('deskripsi')->type('textarea')->label('Deskripsi');
        CRUD::field('terms_conditions')->type('textarea')->label('Syarat & Ketentuan');
        CRUD::field('aktif')->type('checkbox')->label('Aktif?')->default(true);

        $toggleScript = <<<'HTML'
<script>
(function () {
  function applyRewardKind() {
    var kind = document.querySelector('select[name="kind"]');
    if (!kind) return;
    var isDiskon = kind.value === 'diskon';
    ['discount_type', 'discount_value'].forEach(function (name) {
      var field = document.querySelector('[name="' + name + '"]');
      if (!field) return;
      var group = field.closest('.form-group');
      if (group) group.style.display = isDiskon ? '' : 'none';
    });
  }
  document.addEventListener('change', function (event) {
    if (event.target && event.target.name === 'kind') applyRewardKind();
  });
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', applyRewardKind);
  } else {
    applyRewardKind();
  }
})();
</script>
HTML;

        CRUD::addField([
            'name' => 'reward_kind_script',
            'type' => 'custom_html',
            'value' => $toggleScript,
            'wrapper' => false,
        ]);

        /**
         * Fields can be defined using the fluent syntax or array syntax:
         * - CRUD::field('price')->type('number');
         * - CRUD::addField(['name' => 'price', 'type' => 'number'])); 
         */
    }

    /**
     * Define what happens when the Update operation is loaded.
     * 
     * @see https://backpackforlaravel.com/docs/crud-operation-update
     * @return void
     */
    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }
}
