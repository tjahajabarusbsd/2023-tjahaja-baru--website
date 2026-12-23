<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MerchantProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $merchant = $user->merchant;

        return ApiResponse::success('Profil merchant berhasil diambil', [
            'id' => (string) $merchant->id,
            'name' => (string) $merchant->title,
            'image_url' => $merchant->image ? asset($merchant->image) : null,
            'phone' => $merchant->merchant_phone,
            'address' => $merchant->lokasi,
            'aktif' => (bool) $merchant->aktif,
            'user' => [
                'id' => (string) $user->id,
                'name' => (string) $user->name,
                'email' => (string) $user->email,
                'phone_number' => (string) $user->phone_number,
            ],
        ]);
    }
}
