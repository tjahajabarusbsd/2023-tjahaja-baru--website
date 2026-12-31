<?php

use App\Http\Controllers\Api\v1\OrderMotorController;
use App\Http\Controllers\Api\v1\DailyDealController;
use App\Http\Controllers\Api\v1\ActivityController;
use App\Http\Controllers\Api\v1\AccessoryController;
use App\Http\Controllers\Api\v1\ApparelController;
use App\Http\Controllers\Api\v1\AppConfigController;
use App\Http\Controllers\Api\v1\PasswordController;
use App\Http\Controllers\Api\v1\PromoController;
use App\Http\Controllers\Api\v1\ConsumerScanController;
use App\Http\Controllers\Api\v1\QrScanController;
use App\Http\Controllers\Api\v1\QrScanLogController;
use App\Http\Controllers\Api\v1\RewardClaimController;
use App\Http\Controllers\VoucherScanLogController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\v1\ProductController;
use App\Http\Controllers\Api\v1\AuthController;
use App\Http\Controllers\Api\v1\MokasController;
use App\Http\Controllers\Api\v1\MokasAdController;
use App\Http\Controllers\Api\v1\BookingServiceController;
use App\Http\Controllers\Api\v1\BprCreditApplicationController;
use App\Http\Controllers\Api\v1\CheckinController;
use App\Http\Controllers\Api\v1\CreditSimulationController;
use App\Http\Controllers\Api\v1\CulinaryController;
use App\Http\Controllers\Api\v1\CulinaryReviewController;
use App\Http\Controllers\Api\v1\Community\ClubController as CommunityClubController;
use App\Http\Controllers\Api\v1\Community\ClubActivityController as CommunityClubActivityController;
use App\Http\Controllers\Api\v1\Community\ClubAdminChangeController as CommunityClubAdminChangeController;
use App\Http\Controllers\Api\v1\Community\ClubReviewController as CommunityClubReviewController;
use App\Http\Controllers\Api\v1\Community\ClubMembershipController as CommunityClubMembershipController;
use App\Http\Controllers\Api\v1\Community\ClubManageController as CommunityClubManageController;
use App\Http\Controllers\Api\v1\DealerController;
use App\Http\Controllers\Api\v1\EventController;
use App\Http\Controllers\Api\v1\LoyaltyTierController;
use App\Http\Controllers\Api\v1\MerchantController;
use App\Http\Controllers\Api\v1\MerchantProfileController;
use App\Http\Controllers\Api\v1\MerchantReceiptController;
use App\Http\Controllers\Api\v1\MerchantReportController;
use App\Http\Controllers\Api\v1\MerchantVoucherController;
use App\Http\Controllers\Api\v1\MissionController;
use App\Http\Controllers\Api\v1\MyMotorController;
use App\Http\Controllers\Api\v1\IdentityVerificationController;
use App\Http\Controllers\Api\v1\ReferralController;
use App\Http\Controllers\Api\v1\NotificationController;
use App\Http\Controllers\Api\v1\OnboardingController;
use App\Http\Controllers\Api\v1\OtpController;
use App\Http\Controllers\Api\v1\RewardController;
use App\Http\Controllers\Api\v1\UserController;
use App\Http\Controllers\Api\v1\VoucherController;
use App\Http\Controllers\Api\v1\VoucherRedeemController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('v1')->group(function () {
    Route::get('/app-config', [AppConfigController::class, 'index']);
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware(\App\Http\Middleware\ValidateReferralCode::class);
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1,login');
    Route::post('/auth/merchant-login', [AuthController::class, 'merchantLogin'])->middleware('throttle:10,1,merchant-login');
    Route::post('/auth/verify-otp-register', [AuthController::class, 'verifyOtpRegister'])->middleware('throttle:otp-verify');
    Route::post('/auth/forgot-password', [PasswordController::class, 'forgotPassword'])->middleware('throttle:otp-send');
    Route::post('/auth/verify-otp-forgot-password', [PasswordController::class, 'verifyOtpForgotPassword'])->middleware('throttle:otp-verify');
    Route::post('/auth/reset-password', [PasswordController::class, 'resetPassword'])->middleware('throttle:10,1,reset-password');
    Route::post('/resend-otp-register', [OtpController::class, 'resendOtpRegister'])->middleware('throttle:otp-send');
    Route::post('/resend-otp-forgot-password', [OtpController::class, 'resendOtpForgotPassword'])->middleware('throttle:otp-send');

    // Katalog publik: limit memakai limiter global-api di Kernel
    // (per user bila ada token, per IP untuk tamu) agar banyak pengguna
    // di satu IP/NAT tidak saling menghabiskan kuota.
    Route::middleware([])->group(function () {
        Route::get('/onboarding', [OnboardingController::class, 'index']);
        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/products/{id}', [ProductController::class, 'show']);
        Route::get('/merchants', [MerchantController::class, 'index']);
        Route::get('/merchant/{id}', [MerchantController::class, 'show'])->whereNumber('id');
        Route::get('/rewards', [RewardController::class, 'index']);
        Route::get('/reward/{id}', [RewardController::class, 'show']);
        Route::get('/events', [EventController::class, 'index']);
        Route::get('/events/{id}', [EventController::class, 'show']);
        Route::get('/dealers', [DealerController::class, 'index']);
        Route::get('/promos/banner', [PromoController::class, 'index']);

        // Deal harian: umum untuk semua, khusus Silver untuk user Silver ke atas.
        Route::get('/daily-deals', [DailyDealController::class, 'index']);

        // Motor bekas (mokas) dari database penjualan -- URL tanpa parameter
        Route::get('/mokas', [MokasController::class, 'index']);
        Route::get('/mokas/{id}', [MokasController::class, 'show'])->whereNumber('id');

        // Aksesoris (katalog publik)
        Route::get('/accessories', [AccessoryController::class, 'index']);
        Route::get('/accessories/{id}', [AccessoryController::class, 'show'])->whereNumber('id');

        // Apparel (katalog publik, tidak terkait motor user)
        Route::get('/apparels', [ApparelController::class, 'index']);
        Route::get('/apparels/{id}', [ApparelController::class, 'show'])->whereNumber('id');

        // Kuliner (katalog publik: tempat, peringkat menu, ulasan terverifikasi)
        Route::get('/culinary/places', [CulinaryController::class, 'index']);
        Route::get('/culinary/places/{id}', [CulinaryController::class, 'show'])->whereNumber('id');
        Route::get('/culinary/places/{id}/reviews', [CulinaryController::class, 'placeReviews'])->whereNumber('id');
        Route::get('/culinary/menus', [CulinaryController::class, 'menus']);
        Route::get('/culinary/types', [CulinaryController::class, 'types']);
        Route::get('/culinary/map-resolve', [CulinaryController::class, 'resolveMapLink'])
            ->middleware('throttle:20,1,culinary-map-resolve');

        // Komunitas (publik): klub terverifikasi. Klub pending hanya terbuka
        // untuk pembuat/pengurusnya lewat token.
        Route::get('/community/clubs', [CommunityClubController::class, 'index']);
        Route::get('/community/clubs/{id}', [CommunityClubController::class, 'show'])->whereNumber('id');
        Route::get('/community/clubs/{id}/reviews', [CommunityClubController::class, 'reviews'])->whereNumber('id');
        Route::get('/community/activities', [CommunityClubActivityController::class, 'index']);

        // Simulasi Kredit (publik, tidak perlu login)
        Route::prefix('credit-simulation')->group(function () {
            Route::get('/categories', [CreditSimulationController::class, 'categories']);
            Route::get('/categories/{id}/groups', [CreditSimulationController::class, 'groups']);
            Route::get('/groups/{id}/variants', [CreditSimulationController::class, 'variantsByGroup']);
            Route::get('/variants/{id}', [CreditSimulationController::class, 'variantDetail']);
            Route::get('/tenors', [CreditSimulationController::class, 'tenors']);
            Route::post('/calculate', [CreditSimulationController::class, 'calculate']);
        });
    });

    Route::middleware('auth:user_public')->group(function () {
        Route::post('/update-fcm-token', [AuthController::class, 'updateFcmToken']);
        Route::post('/remove-fcm-token', [AuthController::class, 'removeFcmToken']);

        // Profile & Account Management
        Route::get('/user', [UserController::class, 'getUser']);
        Route::get('/account/profile', [UserController::class, 'getAccount']);
        Route::post('/account/profile/edit', [UserController::class, 'editProfile']);
        Route::delete('/account', [UserController::class, 'deleteAccount'])->middleware('throttle:5,60,account-delete');
        Route::post('/account/profile/ganti-password', [UserController::class, 'changePassword'])->middleware('throttle:10,1,ganti-password');
        Route::post('/account/request-ganti-nomor-hp', [UserController::class, 'requestChangeNomorHp'])->middleware('throttle:otp-send');
        Route::post('/account/verify-ganti-nomor-hp', [UserController::class, 'verifyChangeNomorHp'])->middleware('throttle:otp-verify');
        Route::post('/account/resend-otp-change-number', [OtpController::class, 'resendOtpChangeNumber'])->middleware('throttle:otp-send');
        Route::post('/logout', [AuthController::class, 'logout']);

        // Referral pengguna (kode referral, bonus akun baru & STU)
        Route::get('/referral/me', [ReferralController::class, 'me']);
        Route::post('/referral/apply', [ReferralController::class, 'apply'])->middleware('throttle:10,60,referral-apply');

        // Verifikasi identitas (KTP + swafoto, moderasi manual admin)
        Route::get('/identity', [IdentityVerificationController::class, 'show']);
        Route::post('/identity', [IdentityVerificationController::class, 'store'])->middleware('throttle:10,60,identity-submit');
        Route::delete('/identity/documents', [IdentityVerificationController::class, 'destroyDocuments']);

        // My Motor
        Route::get('/user-motor', [MyMotorController::class, 'list']);
        Route::get('/services/{nomorRangka}/{svsId}', [MyMotorController::class, 'getRiwayatServis']);
        Route::post('/motor-registration', [MyMotorController::class, 'register'])->middleware('throttle:10,60');
        Route::post('/products/order', [ProductController::class, 'order']);
        Route::post('/bpr/applications', [BprCreditApplicationController::class, 'store']);
        Route::get('/bpr/applications/mine', [BprCreditApplicationController::class, 'mine']);
        Route::post('/bpr/applications/{id}/cancel', [BprCreditApplicationController::class, 'cancel'])->whereNumber('id');
        Route::get('/order-motor', [OrderMotorController::class, 'index']);
        Route::get('/order-motor/{orderId}', [OrderMotorController::class, 'show']);
        Route::post('/order-motor/{orderId}/cancel', [OrderMotorController::class, 'cancel']);

        // Aksesoris (milik user)
        // Pesanan aksesoris milik user (status pesanan, ubah, batal)
        Route::get('/accessories/orders/mine', [AccessoryController::class, 'orders']);
        Route::get('/accessories/orders/{id}', [AccessoryController::class, 'showOrder'])->whereNumber('id');
        Route::put('/accessories/orders/{id}', [AccessoryController::class, 'updateOrder'])->whereNumber('id');
        Route::post('/accessories/orders/{id}/cancel', [AccessoryController::class, 'cancelOrder'])->whereNumber('id');

        Route::get('/accessories/motor-context', [AccessoryController::class, 'motorContext']);
        Route::post('/accessories/{id}/order', [AccessoryController::class, 'order'])->whereNumber('id');

        // Apparel (milik user)
        Route::get('/apparels/orders/mine', [ApparelController::class, 'orders']);
        Route::get('/apparels/orders/{id}', [ApparelController::class, 'showOrder'])->whereNumber('id');
        Route::put('/apparels/orders/{id}', [ApparelController::class, 'updateOrder'])->whereNumber('id');
        Route::post('/apparels/orders/{id}/cancel', [ApparelController::class, 'cancelOrder'])->whereNumber('id');
        Route::post('/apparels/{id}/order', [ApparelController::class, 'order'])->whereNumber('id');

        // Iklan motor bekas dari pengguna (form "Pasang iklan")
        Route::get('/mokas-ads/mine', [MokasAdController::class, 'mine']);
        Route::post('/mokas-ads', [MokasAdController::class, 'store']);

        // Ulasan kuliner berstruk (menunggu moderasi admin)
        Route::get('/culinary/reviews/mine', [CulinaryReviewController::class, 'mine']);
        Route::post('/culinary/reviews', [CulinaryReviewController::class, 'store'])
            ->middleware(['feature:theta_kuliner', 'throttle:20,60,culinary-review']);

        // Komunitas: pendaftaran klub & gabung klub
        Route::post('/community/clubs', [CommunityClubController::class, 'store'])
            ->middleware(['feature:theta_komunitas', 'throttle:5,1,community-club']);
        Route::get('/community/my-submissions', [CommunityClubController::class, 'mySubmissions']);
        Route::put('/community/clubs/{id}', [CommunityClubController::class, 'update'])
            ->whereNumber('id')
            ->middleware(['feature:theta_komunitas', 'throttle:20,1,community-submission']);
        Route::post('/community/clubs/{id}/withdraw', [CommunityClubController::class, 'withdraw'])
            ->whereNumber('id')
            ->middleware(['feature:theta_komunitas', 'throttle:20,1,community-submission']);
        Route::post('/community/clubs/{id}/join', [CommunityClubMembershipController::class, 'join'])
            ->whereNumber('id')
            ->middleware(['feature:theta_komunitas', 'throttle:20,1,community-join']);
        Route::get('/community/clubs/{id}/review-options', [CommunityClubReviewController::class, 'options'])
            ->whereNumber('id');
        Route::post('/community/clubs/{id}/reviews', [CommunityClubReviewController::class, 'store'])
            ->whereNumber('id')
            ->middleware(['feature:theta_komunitas', 'throttle:10,1,community-review']);
        Route::put('/community/clubs/{id}/reviews/{review}', [CommunityClubReviewController::class, 'update'])
            ->whereNumber(['id', 'review'])
            ->middleware(['feature:theta_komunitas', 'throttle:10,1,community-review']);

        // Komunitas: acara (touring/event)
        Route::get('/community/activity-options', [CommunityClubActivityController::class, 'options']);
        Route::post('/community/activities', [CommunityClubActivityController::class, 'store'])
            ->middleware(['feature:theta_komunitas', 'throttle:10,1,community-activity']);
        Route::post('/community/activities/{id}/join', [CommunityClubActivityController::class, 'join'])
            ->whereNumber('id')
            ->middleware(['feature:theta_komunitas', 'throttle:20,1,community-join']);
        Route::get('/community/activities/{id}/manage', [CommunityClubActivityController::class, 'manage'])
            ->whereNumber('id');
        Route::put('/community/activities/{id}', [CommunityClubActivityController::class, 'update'])
            ->whereNumber('id')
            ->middleware(['feature:theta_komunitas', 'throttle:10,1,community-activity']);
        Route::post('/community/activities/{id}/cancel', [CommunityClubActivityController::class, 'cancel'])
            ->whereNumber('id')
            ->middleware(['feature:theta_komunitas', 'throttle:20,1,community-activity']);

        // Komunitas: kelola klub (khusus pengurus klub)
        Route::middleware('throttle:30,1,community-manage')->group(function () {
            Route::get('/community/manage/clubs', [CommunityClubManageController::class, 'clubs']);
            Route::get('/community/manage/clubs/{id}/members', [CommunityClubManageController::class, 'members'])
                ->whereNumber('id');
            Route::get('/community/manage/clubs/{id}/requests', [CommunityClubManageController::class, 'requests'])
                ->whereNumber('id');
            Route::post('/community/manage/clubs/{id}/requests/{member}/approve', [CommunityClubManageController::class, 'approve'])
                ->whereNumber(['id', 'member']);
            Route::post('/community/manage/clubs/{id}/requests/{member}/reject', [CommunityClubManageController::class, 'reject'])
                ->whereNumber(['id', 'member']);
            Route::post('/community/manage/clubs/{id}/participants/{participant}/approve', [CommunityClubManageController::class, 'approveParticipant'])
                ->whereNumber(['id', 'participant']);
            Route::post('/community/manage/clubs/{id}/participants/{participant}/reject', [CommunityClubManageController::class, 'rejectParticipant'])
                ->whereNumber(['id', 'participant']);
            Route::get('/community/manage/clubs/{id}/reviews', [CommunityClubReviewController::class, 'manageIndex'])
                ->whereNumber('id');
            Route::get('/community/manage/clubs/{id}/admin-requests', [CommunityClubAdminChangeController::class, 'index'])
                ->whereNumber('id');
            Route::post('/community/manage/clubs/{id}/admin-requests', [CommunityClubAdminChangeController::class, 'store'])
                ->whereNumber('id')
                ->middleware(['feature:theta_komunitas', 'throttle:10,1,community-admin-request']);
        });

        // Booking Servis
        Route::get('/booking-servis/status', [BookingServiceController::class, 'index']);
        Route::post('/booking-servis', [BookingServiceController::class, 'store']);
        Route::post('/booking-servis/sky-estimate', [BookingServiceController::class, 'estimateSky']);
        Route::post('/booking-servis/batal', [BookingServiceController::class, 'batal']);

        // Pengingat Servis (60/30/15 menit sebelum jam booking)
        Route::get('/booking-servis/reminder', [BookingServiceController::class, 'reminder']);
        Route::post('/booking-servis/reminder/send', [BookingServiceController::class, 'sendReminder']);

        // QR Scan
        Route::post('/qr/scan', [QrScanController::class, 'scan'])->middleware(['feature:qr_scan', 'throttle:10,1']);
        Route::post('/qr/redeem', [QrScanController::class, 'manualInput'])->middleware(['feature:qr_scan', 'throttle:10,1']);
        Route::post('/qr/consumer-scan', [ConsumerScanController::class, 'resolve'])->middleware('throttle:10,1');

        // Rewards
        Route::get('/reward-claims', [RewardClaimController::class, 'index']);
        Route::post('/reward/{id}/claim', [RewardController::class, 'store']);
        Route::post('/daily-deals/{id}/redeem', [DailyDealController::class, 'redeem'])
            ->whereNumber('id')
            ->middleware('throttle:20,1,daily-deal-redeem');

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::get('/notifications/{id}', [NotificationController::class, 'show']);
        Route::get('/activity', [ActivityController::class, 'index']);
        Route::get('/checkin', [CheckinController::class, 'status']);
        Route::post('/checkin', [CheckinController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/missions', [MissionController::class, 'index']);
        Route::get('/vouchers', [VoucherController::class, 'index']);
        Route::get('/voucher/{id}', [RewardClaimController::class, 'show']);
        Route::post('/vouchers/redeem', [VoucherRedeemController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/loyalty-tiers', [LoyaltyTierController::class, 'index']);

        Route::get('/qr-scan-logs/{id}', [QrScanLogController::class, 'show']);
    });

    Route::middleware('auth:user_merchant')->group(function () {
        Route::post('/auth/merchant-logout', [AuthController::class, 'merchantLogout']);
    });

    Route::middleware(['auth:user_merchant', 'merchant.active'])->group(function () {
        // Portal merchant (PWA): profil, voucher berjalan, dan log scan milik merchant sendiri.
        Route::get('/merchant/profile', [MerchantProfileController::class, 'show']);
        Route::post('/merchant/change-password', [MerchantProfileController::class, 'changePassword'])
            ->middleware('throttle:10,1,merchant-change-password');
        Route::get('/merchant/vouchers', [MerchantVoucherController::class, 'index']);

        // QR Code Struk (belanja unit grup): kasir buat QR, konsumen scan, kasir konfirmasi.
        Route::get('/merchant/receipts', [MerchantReceiptController::class, 'index']);
        Route::post('/merchant/receipts', [MerchantReceiptController::class, 'store'])
            ->middleware('throttle:30,1,merchant-receipts-create');
        Route::get('/merchant/receipts/{id}', [MerchantReceiptController::class, 'show'])->whereNumber('id');
        Route::get('/merchant/reports/daily', [MerchantReportController::class, 'daily']);
        Route::post('/merchant/reports/daily/close', [MerchantReportController::class, 'close'])->middleware('throttle:20,1,merchant-report-close');
        Route::get('/merchant/reports/daily/export', [MerchantReportController::class, 'export']);
        Route::post('/merchant/receipts/{id}/confirm', [MerchantReceiptController::class, 'confirm'])->whereNumber('id');
        Route::post('/merchant/receipts/{id}/cancel', [MerchantReceiptController::class, 'cancel'])->whereNumber('id');

        // Log scan merchant = voucher_scan_logs (voucher hasil tukar Point dari rewards).
        Route::get('/voucher-scans', [VoucherScanLogController::class, 'index']);
        Route::post('/voucher-scans', [VoucherScanLogController::class, 'store']);
    });
});
