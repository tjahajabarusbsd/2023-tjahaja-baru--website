<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\Loyalty\DailyDealService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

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

    /** POST /api/v1/daily-deals/{id}/redeem */
    public function redeem(Request $request, int $id): JsonResponse
    {
        try {
            $result = $this->deals->redeem($request->user(), $id);
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();

            return ApiResponse::error($e->getMessage(), in_array($code, [400, 403, 404, 409, 422], true) ? $code : 422);
        }

        return ApiResponse::success($result['message'], $result['redemption'], 201);
    }
}
