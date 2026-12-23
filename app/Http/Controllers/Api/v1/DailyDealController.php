<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\Loyalty\DailyDealService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class DailyDealController extends Controller
{
    public function __construct(private readonly DailyDealService $deals)
    {
    }

    public function index(): JsonResponse
    {
        $user = Auth::guard('user_public')->user();

        return ApiResponse::success(
            'Deal harian berhasil diambil',
            $this->deals->dealsFor($user)
        );
    }
}
