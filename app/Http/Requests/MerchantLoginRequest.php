<?php

namespace App\Http\Requests;

class MerchantLoginRequest extends BaseRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'login' => 'required|string',
            'password' => 'required|string',
        ];
    }

    public function messages()
    {
        return [
            'login.required' => 'Email atau nomor HP kasir wajib diisi',
            'password.required' => 'Password wajib diisi',
        ];
    }
}
