<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\Referral\ReferralService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReferralController extends Controller
{
    public function __construct(private readonly ReferralService $service)
    {
    }

    /** GET /api/v1/referral/me */
    public function me(Request $request)
    {
        return ApiResponse::success('Data referral', $this->service->statsFor($request->user()));
    }

    /** POST /api/v1/referral/apply */
    public function apply(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ], [
            'code.required' => 'Kode referral wajib diisi.',
            'code.max' => 'Kode referral maksimal 20 karakter.',
        ]);

        try {
            $result = $this->service->applyCode($request->user(), (string) $validated['code']);
        } catch (ValidationException $e) {
            return ApiResponse::error($e->validator->errors()->first(), 422);
        }

        return ApiResponse::success($result['message'], $result);
    }
}
