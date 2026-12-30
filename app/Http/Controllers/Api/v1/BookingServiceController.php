<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Services\BookingServiceCreator;
use App\Services\Booking\ActiveBookingException;
use App\Services\Booking\BookingCancelPolicy;
use App\Services\Booking\BookingServiceWorkflow;
use App\Services\Booking\BookingStatusNotifier;
use App\Services\Booking\ServiceReminderService;
use App\Services\BookingStatusSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Helpers\ApiResponse;
use App\Models\BookingService;
use App\Models\NomorRangka;
use App\Models\Notification;
use App\Http\Requests\BookingServiceRequest;
use App\Models\Dealer;
use App\Services\N8n\N8nWebhookClient;
use App\Services\SkyVisitFeeService;
use Illuminate\Validation\ValidationException;
use GuzzleHttp\Cookie\CookieJar;

class BookingServiceController extends Controller
{
    public function index(BookingStatusSyncService $syncService, BookingCancelPolicy $policy)
    {
        $user = Auth::user();

        // 🔁 SYNC STATUS SAAT MENU DIBUKA
        if (config('services.n8n.enabled')) {
            $syncService->syncLatestForUser($user->id);
        }

        // 🔽 AMBIL DATA TERBARU
        $bookings = BookingService::with('dealer', 'motor')
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        $formatted = $bookings->getCollection()->map(function ($booking) use ($policy) {
            $deadline = $policy->deadline($booking);

            return [
                'id' => $booking->id,
                'booking_id' => $booking->booking_id,
                'dealer' => $booking->type === 'sky'
                    ? 'SKY · Service Kunjung Yamaha'
                    : optional($booking->dealer)->name_dealer,
                'dealer_name' => optional($booking->dealer)->name_dealer,
                'motor' => optional($booking->motor)->nomor_rangka,
                'model' => optional($booking->motor)->nama_model,
                'plat' => optional($booking->motor)->nomor_plat,
                'tanggal' => $booking->tanggal,
                'jam' => $booking->jam,
                'menu_layanan' => $booking->menu_layanan,
                'permintaan_khusus' => $booking->permintaan_khusus,
                'status' => $booking->status,
                'external_status' => $booking->external_status,
                'type' => $booking->type ?? 'dealer',
                'visit_fee' => $booking->visit_fee,
                'distance_km' => $booking->distance_km,
                'address' => $booking->address,
                'address_note' => $booking->address_note,
                'location_lat' => $booking->location_lat,
                'location_lng' => $booking->location_lng,
                // Hak batal & alasannya ditentukan backend (BookingCancelPolicy),
                // app tidak menebak dari string status.
                'can_cancel' => $policy->canCancel($booking),
                'cancel_deadline' => $deadline?->toIso8601String(),
                'cancel_reason' => $policy->reason($booking),
                'created_at' => $booking->created_at->toDateTimeString(),
            ];
        });

        $bookings->setCollection($formatted);

        return ApiResponse::success(
            'Daftar booking servis berhasil diambil',
            $bookings
        );
    }

    /**
     * Jadwal pengingat servis untuk user yang login.
     *
     * Menampilkan tahap 60/30/15 menit beserta status sudah terkirim
     * atau belum untuk setiap booking berstatus "confirmed".
     */
    public function reminder(Request $request, ServiceReminderService $reminderService)
    {
        $user = Auth::user();
        $now = Carbon::now();

        $bookings = BookingService::with(['dealer', 'motor'])
            ->where('user_id', $user->id)
            ->where('status', 'confirmed')
            ->whereDate('tanggal', '>=', $now->toDateString())
            ->orderBy('tanggal')
            ->orderBy('jam')
            ->get();

        $data = $bookings->map(function (BookingService $booking) use ($reminderService, $now) {
            $bookingAt = $reminderService->bookingDateTime($booking);

            $stages = collect(ServiceReminderService::STAGES)
                ->map(function (int $stage) use ($booking, $bookingAt, $reminderService, $now) {
                    $remindAt = $bookingAt?->copy()->subMinutes($stage);

                    return [
                        'stage_minutes' => $stage,
                        'remind_at' => $remindAt?->toIso8601String(),
                        'is_sent' => $reminderService->alreadySent($booking, $stage),
                        'is_due' => $remindAt
                            ? $now->betweenIncluded(
                                $remindAt,
                                $remindAt->copy()->addMinutes(ServiceReminderService::GRACE_MINUTES)
                            )
                            : false,
                    ];
                })
                ->values();

            return [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_id,
                'dealer' => optional($booking->dealer)->name_dealer,
                'motor' => optional($booking->motor)->nomor_rangka,
                'model' => optional($booking->motor)->nama_model,
                'plat' => optional($booking->motor)->nomor_plat,
                'tanggal' => $booking->tanggal,
                'jam' => $booking->jam,
                'status' => $booking->status,
                'booking_at' => $bookingAt?->toIso8601String(),
                'reminders' => $stages,
            ];
        })->values();

        return ApiResponse::success(
            'Jadwal pengingat servis berhasil diambil',
            $data
        );
    }

    /**
     * Kirim pengingat servis yang jatuh tempo untuk user yang login.
     *
     * Idempotent: pengingat yang sudah pernah terkirim tidak dikirim ulang.
     * Dipakai untuk trigger manual / testing; pengiriman otomatis
     * dijalankan scheduler `booking:service-reminder` tiap menit.
     */
    public function sendReminder(Request $request, ServiceReminderService $reminderService)
    {
        $sent = $reminderService->sendDueReminders(Auth::user()->id);

        return ApiResponse::success(
            empty($sent)
                ? 'Tidak ada pengingat servis yang jatuh tempo'
                : 'Pengingat servis berhasil dikirim',
            $sent
        );
    }

    public function estimateSky(Request $request, SkyVisitFeeService $service)
    {
        $data = $request->validate([
            'location_lat' => 'required|numeric|between:-90,90',
            'location_lng' => 'required|numeric|between:-180,180',
        ]);

        $estimate = $service->estimate(
            (float) $data['location_lat'],
            (float) $data['location_lng'],
        );

        return ApiResponse::success($estimate['message'], $estimate);
    }

    // ✅ FUNGSI STORE AKTIF - MENYIMPAN KE DB LALU KIRIM KE N8N WEBHOOK
    /**
     * Create a booking through the booking workflow service.
     *
     * @param BookingServiceRequest $request
     * @param BookingServiceWorkflow $workflow
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(
        BookingServiceRequest $request,
        BookingServiceWorkflow $workflow
    ) {
        try {
            $user = Auth::user();
            $booking = $workflow->create($user, $request->validated());

            return ApiResponse::success(
                'Booking servis berhasil dibuat',
                [
                    'id' => $booking->id,
                    'user_id' => $booking->user_id,
                    'motor_id' => $booking->motor_id,
                    'booking_id' => $booking->booking_id,
                    'dealer_id' => $booking->dealer_id,
                    'tanggal' => $booking->tanggal,
                    'menu_layanan' => $booking->menu_layanan,
                    'permintaan_khusus' => $booking->permintaan_khusus,
                    'jam' => $booking->jam,
                    'status' => $booking->status,
                    'type' => $booking->type ?? 'dealer',
                    'visit_fee' => $booking->visit_fee,
                    'distance_km' => $booking->distance_km,
                    'address' => $booking->address,
                    'address_note' => $booking->address_note,
                    'location_lat' => $booking->location_lat,
                    'location_lng' => $booking->location_lng,
                ]
            );
        } catch (ValidationException $e) {
            return ApiResponse::error(
                $e->validator->errors()->first(),
                422
            );
        } catch (ActiveBookingException $e) {
            return ApiResponse::error(
                'Anda masih memiliki booking servis yang belum selesai (' . $e->booking->booking_id . ' · status: ' . $e->booking->status . '). Selesaikan atau batalkan booking tersebut terlebih dahulu sebelum membuat booking baru.',
                422
            );
        } catch (\Exception $e) {
            Log::error('Exception in booking store function', [
                'error_message' => $e->getMessage(),
                'error_file' => $e->getFile(),
                'error_line' => $e->getLine(),
                'user_id' => Auth::id(),
            ]);

            return ApiResponse::error(
                'Kesalahan pada server',
                500
            );
        }
    }

    // ❌ FUNGSI STORE BARU (YAMAHA DEPACK) - SEMENTARA DI-COMMENT
    // Memakai // per baris (bukan /* ... */) karena kode ini mengandung
    // string '*/*' pada header Accept yang akan menutup block comment lebih awal.
    //
    // /**
    //  * Store booking service dan kirim ke API Yamaha Motor
    //  *
    //  * @param Request $request
    //  * @param BookingServiceCreator $creator
    //  * @return \Illuminate\Http\JsonResponse
    //  */
    // public function store(Request $request, BookingServiceCreator $creator)
    // {
    //     try {
    //         $user = Auth::user();
    //
    //         // 🚫 CEK STATUS BOOKING TERAKHIR USER
    //         // User tidak boleh booking baru jika booking terakhirnya
    //         // masih berstatus pending, confirmed, atau progress
    //         $blockedStatuses = ['pending', 'confirmed', 'progress'];
    //
    //         $lastBooking = BookingService::where('user_id', $user->id)
    //             ->latest('id') // pastikan urut berdasarkan yang paling baru, sesuaikan kolom jika perlu (created_at/id)
    //             ->first();
    //
    //         if ($lastBooking && in_array($lastBooking->status, $blockedStatuses)) {
    //             Log::info('Booking rejected - user still has active booking', [
    //                 'user_id' => $user->id,
    //                 'last_booking_id' => $lastBooking->id,
    //                 'last_booking_status' => $lastBooking->status,
    //             ]);
    //
    //             return ApiResponse::error(
    //                 'Anda masih memiliki booking servis yang belum selesai (status: ' . $lastBooking->status . '). Selesaikan atau batalkan booking tersebut terlebih dahulu sebelum membuat booking baru.',
    //                 422
    //             );
    //         }
    //
    //         $cookieJar = new CookieJar();
    //
    //         // 🔑 AMBIL CSRF TOKEN DARI API YAMAHA
    //         $csrfResponse = Http::withOptions([
    //             'cookies' => $cookieJar,
    //         ])->get(
    //             'https://www.yamaha-motor.co.id/ajax/com/csrf-token'
    //         );
    //
    //         if (!$csrfResponse->successful()) {
    //             Log::error('Failed to get CSRF token', [
    //                 'status' => $csrfResponse->status(),
    //                 'user_id' => $user->id,
    //             ]);
    //             return ApiResponse::error('Kesalahan pada server', 500);
    //         }
    //
    //         $csrfToken = $csrfResponse->json('token');
    //
    //         Log::info('CSRF Token obtained', [
    //             'token_length' => strlen($csrfToken),
    //             'token_preview' => substr($csrfToken, 0, 30) . '...',
    //             'user_id' => $user->id,
    //         ]);
    //
    //         // 📤 SIAPKAN DATA UNTUK DIKIRIM KE YAMAHA (BELUM SIMPAN KE DB)
    //         // Buat booking object sementara untuk mempersiapkan payload
    //         $bookingData = $request->all();
    //         $bookingData['user_id'] = $user->id;
    //         $motor = NomorRangka::find($bookingData['motor_id']);
    //         $dealer = Dealer::find($bookingData['dealer_id']);
    //
    //         $yamahaPayload = [
    //             'dealerCode' => $dealer->kode_dealer ?? '9FP002',
    //             'targetDate' => Carbon::parse($bookingData['tanggal'])->format('Ymd'),
    //             'targetTime' => str_replace(':', '', $bookingData['jam']),
    //             'customerName' => $user->name,
    //             'mobilePhone' => $user->phone_number ?? '',
    //             'modelName' => $motor->nama_model ?? '',
    //             'plateNo' => $motor->nomor_plat ?? '',
    //             'serviceType' => $bookingData['menu_layanan'] ?? 'KSB',
    //             'memo' => $bookingData['permintaan_khusus'] ?? '',
    //         ];
    //
    //         Log::info('Yamaha payload prepared', [
    //             'payload' => $yamahaPayload,
    //             'user_id' => $user->id,
    //         ]);
    //
    //         // 🚀 KIRIM KE API YAMAHA DEPACK TERLEBIH DAHULU
    //         Log::info('Attempting to send booking to Yamaha', [
    //             'url' => 'https://www.yamaha-motor.co.id/ajax/com/dpack/send-booking',
    //             'csrf_token_length' => strlen($csrfToken),
    //             'payload' => $yamahaPayload,
    //             'user_id' => $user->id,
    //         ]);
    //
    //         $dpackResponse = Http::withOptions([
    //             'cookies' => $cookieJar,
    //         ])->withHeaders([
    //             'Accept' => 'application/json, text/javascript, */*; q=0.01',
    //             'x-csrf-token' => $csrfToken,
    //         ])->post(
    //             'https://www.yamaha-motor.co.id/ajax/com/dpack/send-booking',
    //             $yamahaPayload
    //         );
    //
    //         $responseStatus = $dpackResponse->status();
    //         $isSuccessful = $dpackResponse->successful();
    //         $responseBody = $dpackResponse->json();
    //
    //         Log::info('Yamaha API response', [
    //             'status' => $responseStatus,
    //             'successful' => $isSuccessful,
    //             'response_body' => $responseBody,
    //             'user_id' => $user->id,
    //         ]);
    //
    //         // ✅ KONDISI SUKSES: Status 2xx (200-299)
    //         // BARU SIMPAN KE DATABASE JIKA YAMAHA API BERHASIL
    //         if ($isSuccessful && $responseStatus >= 200 && $responseStatus < 300) {
    //             // 🔍 Decode nested data (Yamaha mengirim data sebagai JSON string di dalam JSON)
    //             $innerData = null;
    //             if (isset($responseBody['data']) && is_string($responseBody['data'])) {
    //                 $innerData = json_decode($responseBody['data'], true);
    //             }
    //
    //             // Tentukan business-level success. Sesuaikan kondisi ini dengan
    //             // dokumentasi resmi Yamaha kalau ada (misal code === 0 / code === 200 dianggap sukses)
    //             $innerCode = $innerData['code'] ?? null;
    //             $innerMsg  = $innerData['msg'] ?? ($responseBody['message'] ?? null);
    //             $successCodes = [200];
    //             $knownErrorCodes = [2924, 2915];
    //
    //             $isBusinessSuccess = is_null($innerCode) || in_array($innerCode, $successCodes, true);
    //
    //             if (!is_null($innerCode) && !in_array($innerCode, $successCodes, true) && !in_array($innerCode, $knownErrorCodes, true)) {
    //                 Log::warning('Unrecognized Yamaha inner_code encountered', [
    //                     'inner_code' => $innerCode,
    //                     'inner_message' => $innerMsg,
    //                     'user_id' => $user->id,
    //                 ]);
    //             }
    //
    //             if (!$isBusinessSuccess) {
    //                 Log::error('Yamaha booking rejected at business level - booking NOT saved', [
    //                     'inner_code' => $innerCode,
    //                     'inner_message' => $innerMsg,
    //                     'full_response' => $responseBody,
    //                     'user_id' => $user->id,
    //                     'payload_sent' => $yamahaPayload,
    //                 ]);
    //
    //                 // Mapping pesan error spesifik biar user paham, bukan cuma "Kesalahan pada server"
    //                 $userMessage = match ($innerCode) {
    //                     2924 => 'Kuota reservasi untuk jadwal ini sudah penuh, silakan pilih tanggal/jam lain',
    //                     2915 => 'Data booking Anda sudah terdaftar sebelumnya di sistem Yamaha',
    //                     default => $innerMsg ?? 'Booking gagal diproses oleh Yamaha',
    //                 };
    //
    //                 return ApiResponse::error($userMessage, 422);
    //             }
    //
    //             $booking = $creator->handle($request->all(), $user);
    //
    //             $booking->update([
    //                 'status' => 'pending',
    //                 'external_status' => $responseBody['status'] ?? 'Waiting',
    //             ]);
    //
    //             Log::info('Booking saved to database after successful Yamaha API response', [
    //                 'booking_id' => $booking->id,
    //                 'user_id' => $booking->user_id,
    //             ]);
    //
    //             return ApiResponse::success(
    //                 'Booking servis berhasil dibuat dan dikirim ke Yamaha Motor',
    //                 [
    //                     'id' => $booking->id,
    //                     'user_id' => $booking->user_id,
    //                     'motor_id' => $booking->motor_id,
    //                     'booking_id' => $booking->booking_id,
    //                     'dealer_id' => $booking->dealer_id,
    //                     'tanggal' => $booking->tanggal,
    //                     'menu_layanan' => $booking->menu_layanan,
    //                     'permintaan_khusus' => $booking->permintaan_khusus,
    //                     'jam' => $booking->jam,
    //                     'status' => $booking->status,
    //                     'yamaha_response' => $responseBody,
    //                 ]
    //             );
    //         }
    //
    //         // ❌ KONDISI GAGAL: Status 4xx atau 5xx
    //         // JANGAN SIMPAN KE DATABASE, HANYA LOG DETAIL ERROR
    //         if (!$isSuccessful || $responseStatus >= 400) {
    //             // Ekstrak error message dari berbagai format respons
    //             $errorMessage = null;
    //
    //             if (is_array($responseBody)) {
    //                 $errorMessage = $responseBody['error'] ?? $responseBody['message'] ?? $responseBody['msg'] ?? null;
    //             } elseif (is_string($responseBody)) {
    //                 $errorMessage = $responseBody;
    //             }
    //
    //             $errorMessage = $errorMessage ?? 'Unknown error from Yamaha API';
    //
    //             Log::error('Yamaha API request failed - booking NOT saved to database', [
    //                 'status' => $responseStatus,
    //                 'error_message' => $errorMessage,
    //                 'full_response' => $responseBody,
    //                 'user_id' => $user->id,
    //                 'payload_sent' => $yamahaPayload,
    //             ]);
    //
    //             return ApiResponse::error(
    //                 'Kesalahan pada server',
    //                 500
    //             );
    //         }
    //
    //         // ⚠️ KONDISI TIDAK TERDUGA (Fallback)
    //         Log::warning('Yamaha API response in undefined state - booking NOT saved', [
    //             'status' => $responseStatus,
    //             'successful' => $isSuccessful,
    //             'response_body' => $responseBody,
    //             'user_id' => $user->id,
    //         ]);
    //
    //         return ApiResponse::error(
    //             'Kesalahan pada server',
    //             500
    //         );
    //     } catch (\Exception $e) {
    //         Log::error('Exception in booking store function - booking NOT saved', [
    //             'error_message' => $e->getMessage(),
    //             'error_file' => $e->getFile(),
    //             'error_line' => $e->getLine(),
    //             'user_id' => Auth::id(),
    //         ]);
    //
    //         return ApiResponse::error(
    //             'Kesalahan pada server',
    //             500
    //         );
    //     }
    // }

    public function batal(Request $request)
    {
        $request->validate([
            'booking_id' => 'required|integer',
        ]);

        $user = Auth::user();

        // Cari booking milik user tanpa memfilter status, supaya pesan error
        // bisa membedakan "tidak ditemukan" vs "status tidak bisa dibatalkan".
        $booking = BookingService::where('id', $request->booking_id)
            ->where('user_id', $user->id)
            ->first();

        if (!$booking) {
            return ApiResponse::error('Booking tidak ditemukan.', 404);
        }

        // Aturan batas waktu: batal ditutup N jam sebelum jam servis.
        $policy = app(BookingCancelPolicy::class);

        if (!$policy->canCancel($booking)) {
            return ApiResponse::error(
                $policy->reason($booking) ?? 'Booking ini tidak dapat dibatalkan.',
                422,
                [
                    'id' => $booking->id,
                    'booking_id' => $booking->booking_id,
                    'status' => $booking->status,
                    'cancel_deadline' => $policy->deadline($booking)?->toIso8601String(),
                ]
            );
        }

        // SKY tidak melalui DPACK/N8N. Pembatalan cukup di database lokal
        // dan notifikasi in-app tetap dibuat.
        if (($booking->type ?? 'dealer') === 'sky') {
            $oldStatus = $booking->status;
            $booking->update(['status' => 'cancelled']);

            app(BookingStatusNotifier::class)->notify(
                $booking,
                $oldStatus,
                'cancelled'
            );

            return ApiResponse::success('Booking SKY berhasil dibatalkan', [
                'id' => $booking->id,
                'booking_id' => $booking->booking_id,
                'status' => $booking->status,
                'type' => 'sky',
            ]);
        }

        $result = app(N8nWebhookClient::class)->cancel($booking);

        // Pembatalan gagal: booking TIDAK diubah statusnya, karena slot di
        // DPACK kemungkinan masih aktif. Respons tetap membawa detail dari
        // DPACK supaya bisa dipakai saat uji coba.
        if (!$result['success']) {
            return ApiResponse::error(
                $result['n8n_message']
                    ? 'Sistem DPACK menolak pembatalan: ' . $result['n8n_message']
                    : 'Gagal membatalkan booking ke sistem DPACK. Coba lagi beberapa saat atau hubungi dealer.',
                422,
                [
                    'id' => $booking->id,
                    'booking_id' => $booking->booking_id,
                    'status' => $booking->status,
                    'external_status' => $booking->external_status,
                    'dpack' => [
                        'http_status' => $result['http_status'],
                        'body' => $result['body'],
                        'error' => $result['error'],
                    ],
                ]
            );
        }

        $booking->refresh();

        return ApiResponse::success('Booking berhasil dibatalkan', [
            'id' => $booking->id,
            'booking_id' => $booking->booking_id,
            'status' => $booking->status,
            'external_status' => $booking->external_status,
            'dpack' => [
                'http_status' => $result['http_status'],
                'body' => $result['body'],
            ],
        ]);
    }
}
