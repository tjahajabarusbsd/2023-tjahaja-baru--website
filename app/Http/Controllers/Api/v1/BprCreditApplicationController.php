<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBprCreditApplicationRequest;
use App\Models\BprCreditApplication;
use App\Models\Notification;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class BprCreditApplicationController extends Controller
{
    public function store(StoreBprCreditApplicationRequest $request): JsonResponse
    {
        $user = auth()->user();

        if (! app(\App\Services\Identity\IdentityVerificationService::class)->isVerified($user)) {
            return ApiResponse::error(\App\Services\Identity\IdentityVerificationService::GATE_BPR_MESSAGE, 403);
        }

        $amount = (int) $request->input('amount');
        $tenor = (int) $request->input('tenor');

        // Rumus simulasi yang sama dengan draft aplikasi.
        $monthlyInstallment = round(($amount / $tenor + $amount * 0.20 / 12) / 100) * 100;
        $adminFee = 150000 * (int) ceil($tenor / 12);

        $period = Carbon::now()->format('ym');
        $applicationNo = app(\App\Services\Sequence\DocumentNumberService::class)->next(
            'KDT',
            $period,
            function () use ($period) {
                $max = BprCreditApplication::where('application_no', 'like', 'KDT' . $period . '%')->max('application_no');

                return $max ? (int) substr((string) $max, -4) : 0;
            }
        );

        $application = BprCreditApplication::create([
            'application_no' => $applicationNo,
            'user_public_id' => $user->id,
            'amount' => $amount,
            'tenor' => $tenor,
            'monthly_installment' => $monthlyInstallment,
            'admin_fee' => $adminFee,
            'collateral_type' => $request->input('collateral_type'),
            'documents' => [],
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        Notification::create([
            'user_public_id' => $user->id,
            'source_type' => BprCreditApplication::class,
            'source_id' => $application->id,
            'category' => 'Dana Tunai',
            'title' => 'Pengajuan Dana Tunai Diterima',
            'description' => "Pengajuan {$applicationNo} sebesar Rp " . number_format($amount, 0, ',', '.') . " sedang diproses PT BPR Tjahaja Baru.",
            'is_read' => false,
        ]);

        try {
            app(\App\Services\StaffNotifier::class)->bprApplicationCreated($application, $user);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Notifier BPR gagal', ['error' => $e->getMessage()]);
        }

        return ApiResponse::success('Pengajuan dana tunai berhasil dikirim', $application);
    }

    public function mine(): JsonResponse
    {
        $user = auth()->user();

        $applications = BprCreditApplication::where('user_public_id', $user->id)
            ->latest()
            ->get()
            ->map(fn (BprCreditApplication $application) => [
                'id' => $application->id,
                'application_no' => $application->application_no,
                'amount' => (float) $application->amount,
                'tenor' => $application->tenor,
                'monthly_installment' => (float) $application->monthly_installment,
                'admin_fee' => (float) $application->admin_fee,
                'collateral_type' => $application->collateral_type,
                'status' => $application->status,
                'status_label' => $application->statusLabel(),
                'progress_step' => (int) $application->progress_step,
                'steps' => $application->stepsProgress(),
                'is_rejected' => $application->status === 'rejected',
                'notes' => $application->notes,
                'status_updated_at' => $application->status_updated_at?->toIso8601String(),
                'submitted_at' => $application->submitted_at?->toIso8601String(),
                'created_at' => $application->created_at?->toIso8601String(),
            ]);

        return ApiResponse::success('Daftar pengajuan dana tunai', $applications);
    }
}
