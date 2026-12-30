<?php

namespace App\Http\Controllers\Api\v1;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBprCreditApplicationRequest;
use App\Models\BprCreditApplication;
use App\Models\BprSetting;
use App\Models\Notification;
use App\Models\UserPublic;
use App\Services\Bpr\BprApplicationService;
use App\Services\Identity\IdentityDocumentService;
use App\Services\Sequence\DocumentNumberService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class BprCreditApplicationController extends Controller
{
    private const DOKUMEN = ['bpkb', 'stnk', 'nota_pajak', 'ktp', 'kk'];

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

        $docService = app(IdentityDocumentService::class);
        $storedPaths = [];

        try {
            $application = DB::transaction(function () use ($request, $user, $amount, $tenor, $monthlyInstallment, $adminFee, $docService, &$storedPaths) {
                // Kunci baris user supaya dua submit bersamaan tidak lolos cek aktif/kuota.
                UserPublic::whereKey($user->id)->lockForUpdate()->first();

                $active = BprCreditApplication::where('user_public_id', $user->id)
                    ->whereIn('status', BprCreditApplication::ACTIVE_STATUSES)
                    ->latest('id')
                    ->first();

                if ($active) {
                    throw ValidationException::withMessages([
                        'application' => "Masih ada pengajuan Dana Tunai yang sedang diproses ({$active->application_no}). Batalkan pengajuan tersebut terlebih dahulu untuk membuat pengajuan baru.",
                    ]);
                }

                $maxMonthly = BprSetting::maxMonthlyApplications();
                $countThisMonth = BprCreditApplication::where('user_public_id', $user->id)
                    ->whereYear('created_at', now()->year)
                    ->whereMonth('created_at', now()->month)
                    ->count();

                if ($countThisMonth >= $maxMonthly) {
                    throw ValidationException::withMessages([
                        'application' => "Batas {$maxMonthly} pengajuan Dana Tunai per bulan sudah tercapai.",
                    ]);
                }

                $period = Carbon::now()->format('ym');
                $applicationNo = app(DocumentNumberService::class)->next(
                    'KDT',
                    $period,
                    function () use ($period) {
                        $max = BprCreditApplication::where('application_no', 'like', 'KDT' . $period . '%')->max('application_no');

                        return $max ? (int) substr((string) $max, -4) : 0;
                    }
                );

                $documents = [];
                foreach (self::DOKUMEN as $jenis) {
                    $file = $request->file('dokumen.' . $jenis);
                    $path = $docService->storeUpload($file, 'bpr/' . $user->id . '/' . $applicationNo);
                    $storedPaths[] = $path;
                    $documents[$jenis] = [
                        'jenis' => $jenis,
                        'path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'mime' => $file->getClientMimeType(),
                        'size' => $file->getSize(),
                        'uploaded_at' => now()->toIso8601String(),
                    ];
                }

                return BprCreditApplication::create([
                    'application_no' => $applicationNo,
                    'user_public_id' => $user->id,
                    'amount' => $amount,
                    'tenor' => $tenor,
                    'monthly_installment' => $monthlyInstallment,
                    'admin_fee' => $adminFee,
                    'collateral_type' => $request->input('collateral_type'),
                    'documents' => $documents,
                    'status' => 'submitted',
                    'submitted_at' => now(),
                ]);
            });
        } catch (ValidationException $e) {
            foreach ($storedPaths as $path) {
                $docService->deleteDocument($path);
            }

            return ApiResponse::error($e->validator->errors()->first(), 422);
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                $docService->deleteDocument($path);
            }

            Log::error('Pengajuan Dana Tunai gagal disimpan', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return ApiResponse::error('Pengajuan Dana Tunai gagal dikirim. Silakan coba lagi nanti.', 500);
        }

        Notification::create([
            'user_public_id' => $user->id,
            'source_type' => BprCreditApplication::class,
            'source_id' => $application->id,
            'category' => 'Dana Tunai',
            'title' => 'Pengajuan Dana Tunai Diterima',
            'description' => "Pengajuan {$application->application_no} sebesar Rp " . number_format($amount, 0, ',', '.') . " sedang diproses PT BPR Tjahaja Baru.",
            'is_read' => false,
        ]);

        try {
            app(\App\Services\StaffNotifier::class)->bprApplicationCreated($application, $user);
        } catch (\Throwable $e) {
            Log::warning('Notifier BPR gagal', ['error' => $e->getMessage()]);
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
                'cancelled_at' => $application->cancelled_at?->toIso8601String(),
                'cancel_reason' => $application->cancel_reason,
                'can_cancel' => in_array($application->status, BprCreditApplication::CANCELLABLE_STATUSES, true),
                'submitted_at' => $application->submitted_at?->toIso8601String(),
                'created_at' => $application->created_at?->toIso8601String(),
            ]);

        return ApiResponse::success('Daftar pengajuan dana tunai', $applications);
    }

    /** POST /bpr/applications/{id}/cancel — batalkan pengajuan yang masih berjalan. */
    public function cancel(Request $request, $id): JsonResponse
    {
        $user = auth()->user();
        $application = BprCreditApplication::where('user_public_id', $user->id)->find($id);

        if (! $application) {
            return ApiResponse::error('Pengajuan tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'alasan' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $updated = app(BprApplicationService::class)->cancelByUser($application, $validated['alasan'] ?? null);
        } catch (ValidationException $e) {
            return ApiResponse::error($e->validator->errors()->first(), 422);
        } catch (\Throwable $e) {
            Log::error('Pembatalan pengajuan Dana Tunai gagal', ['application_id' => $id, 'error' => $e->getMessage()]);

            return ApiResponse::error('Pengajuan gagal dibatalkan. Silakan coba lagi nanti.', 500);
        }

        return ApiResponse::success('Pengajuan berhasil dibatalkan', [
            'id' => $updated->id,
            'application_no' => $updated->application_no,
            'status' => $updated->status,
            'status_label' => $updated->statusLabel(),
        ]);
    }
}
