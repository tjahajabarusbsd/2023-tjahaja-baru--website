<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreIdentityVerificationRequest;
use App\Services\Identity\IdentityVerificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class IdentityVerificationController extends Controller
{
    public function __construct(private readonly IdentityVerificationService $service)
    {
    }

    /** GET /api/v1/identity */
    public function show(Request $request)
    {
        return ApiResponse::success('Status verifikasi identitas', $this->service->statusFor($request->user()));
    }

    /** POST /api/v1/identity (multipart) */
    public function store(StoreIdentityVerificationRequest $request)
    {
        try {
            $summary = $this->service->submit(
                $request->user(),
                $request->validated(),
                $request->file('foto_ktp'),
                $request->file('foto_selfie')
            );
        } catch (ValidationException $e) {
            return ApiResponse::error($e->validator->errors()->first(), 422);
        }

        return ApiResponse::success('Pengajuan verifikasi berhasil dikirim. Menunggu pemeriksaan admin.', $summary);
    }

    /** DELETE /api/v1/identity/documents */
    public function destroyDocuments(Request $request)
    {
        $result = $this->service->deleteDocuments($request->user());

        return ApiResponse::success('Dokumen verifikasi berhasil dihapus.', $result);
    }
}
