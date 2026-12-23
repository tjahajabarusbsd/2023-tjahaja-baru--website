<?php

namespace App\Http\Requests\Admin;

use Backpack\PermissionManager\app\Http\Requests\UserStoreCrudRequest as BackpackUserStoreCrudRequest;

class UserStoreCrudRequest extends BackpackUserStoreCrudRequest
{
    public function rules()
    {
        return array_merge(parent::rules(), [
            'phone_number' => 'nullable|string|max:20',
            'merchant_id' => 'nullable|integer|exists:merchants,id',
        ]);
    }
}
