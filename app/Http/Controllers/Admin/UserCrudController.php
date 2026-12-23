<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\UserStoreCrudRequest;
use App\Http\Requests\Admin\UserUpdateCrudRequest;
use App\Models\Merchant;
use Backpack\PermissionManager\app\Http\Controllers\UserCrudController as BackpackUserCrudController;

class UserCrudController extends BackpackUserCrudController
{
    public function setupListOperation()
    {
        parent::setupListOperation();

        $this->crud->addColumn([
            'name' => 'merchant_id',
            'label' => 'Merchant',
            'type' => 'relationship',
            'entity' => 'merchant',
            'attribute' => 'title',
            'model' => Merchant::class,
        ]);

        $this->crud->addColumn([
            'name' => 'phone_number',
            'label' => 'Nomor HP',
            'type' => 'text',
        ]);
    }

    public function setupCreateOperation()
    {
        $this->addUserFields();
        $this->crud->setValidation(UserStoreCrudRequest::class);
    }

    public function setupUpdateOperation()
    {
        $this->addUserFields();
        $this->crud->setValidation(UserUpdateCrudRequest::class);
    }

    protected function addUserFields()
    {
        parent::addUserFields();

        $this->crud->addField([
            'name' => 'phone_number',
            'label' => 'Nomor HP',
            'type' => 'text',
            'hint' => 'Opsional. Bisa dipakai akun merchant untuk login selain email.',
        ]);

        $this->crud->addField([
            'name' => 'merchant_id',
            'label' => 'Merchant',
            'type' => 'relationship',
            'entity' => 'merchant',
            'attribute' => 'title',
            'model' => Merchant::class,
            'allows_null' => true,
            'placeholder' => '— Pilih merchant —',
            'hint' => 'Pilih merchant untuk akun merchant (role merchant_admin). Kosongkan untuk akun admin/konsumen website.',
        ]);
    }
}
