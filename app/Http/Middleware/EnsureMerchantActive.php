<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use Closure;
use Illuminate\Http\Request;

class EnsureMerchantActive
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        $user->loadMissing('merchant');

        if (! $user->merchant_id || ! $user->merchant || ! $user->merchant->aktif) {
            return ApiResponse::error('Akun ini belum terhubung ke merchant aktif', 403);
        }

        if (! $user->hasAnyRole(['merchant_admin', 'admin'])) {
            return ApiResponse::error('Akun ini tidak memiliki akses merchant', 403);
        }

        return $next($request);
    }
}
