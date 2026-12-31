<?php

use Illuminate\Support\Facades\Route;

// --------------------------
// Custom Backpack Routes
// --------------------------
// This route file is loaded automatically by Backpack\Base.
// Routes you generate using Backpack\Generators will be placed here.

Route::group([
    'prefix' => config('backpack.base.route_prefix', 'admin'),
    'middleware' => array_merge(
        (array) config('backpack.base.web_middleware', 'web'),
        (array) config('backpack.base.middleware_key', 'admin')
    ),
    // 'middleware' => ['web','can:can_manage_content'],
    'namespace' => 'App\Http\Controllers\Admin',
], function () { // custom admin routes
    Route::group([
        'middleware' => ['can:can_manage_menu_website'],
    ], function () {
        Route::crud('category', 'CategoryCrudController');
        Route::crud('group', 'GroupCrudController');
        Route::crud('variant', 'VariantCrudController');
        Route::crud('banner', 'BannerCrudController');
        Route::crud('promo', 'PromoCrudController');
        Route::crud('contact', 'ContactCrudController');
        Route::crud('dealer', 'DealerCrudController');
        Route::crud('review', 'ReviewCrudController');
        Route::crud('group-product-spec', 'GroupProductSpecCrudController');
        Route::crud('consultation', 'ConsultationCrudController');
        Route::crud('credit-tenor', 'CreditTenorCrudController');
        Route::crud('accessory', 'AccessoryCrudController');
        Route::crud('apparel', 'ApparelCrudController');
        Route::crud('apparel-category', 'ApparelCategoryCrudController');
        // Pesanan toko dari PWA: verifikasi, ubah status, Point 1% saat Selesai
        Route::crud('accessory-order', 'AccessoryOrderCrudController');
        Route::crud('apparel-order', 'ApparelOrderCrudController');
        Route::crud('mokas-listing', 'MokasListingCrudController');
        Route::crud('mokas-ad', 'MokasAdCrudController');
    });

    Route::group([
        'middleware' => ['can:can_manage_menu_mobile'],
    ], function () {
        Route::crud('nomor-rangka', 'NomorRangkaCrudController');
        // Dokumen KTP/KK motor disimpan privat; admin membukanya lewat rute ini.
        Route::get('motor-document/{id}/{jenis}', 'NomorRangkaCrudController@document')
            ->whereNumber('id')
            ->where('jenis', 'ktp|kk');
        Route::crud('booking-service', 'BookingServiceCrudController');
        Route::get('event/{id}/qr', 'EventQrController@show');
        Route::crud('event', 'EventCrudController');
        Route::crud('event-checkin', 'EventCheckinCrudController');
        Route::crud('order-motor', 'OrderMotorCrudController');
        Route::crud('merchant', 'MerchantCrudController');
        Route::crud('merchant-password-log', 'MerchantPasswordLogCrudController');
        Route::crud('reward', 'RewardCrudController');
        Route::crud('daily-deal', 'DailyDealCrudController');
        Route::crud('daily-deal-redemption', 'DailyDealRedemptionCrudController');
        Route::crud('daily-deal-setting', 'DailyDealSettingCrudController');
        // Route::crud('qrcode', 'QrcodeCrudController');

        // Kuliner: katalog tempat/menu + antrean moderasi ulasan berstruk
        Route::crud('culinary-place', 'CulinaryPlaceCrudController');
        Route::crud('culinary-menu', 'CulinaryMenuItemCrudController');
        Route::crud('culinary-review', 'CulinaryReviewCrudController');
        Route::get('culinary-review/{id}/receipt', 'CulinaryReviewCrudController@receipt')->whereNumber('id');

        // Verifikasi identitas (KTP + swafoto) oleh admin, dokumen privat ber-log
        Route::crud('identity-verification', 'IdentityVerificationCrudController');
        Route::get('laporan-qr-struk', 'ReceiptReportController@index');
        Route::get('laporan-qr-struk/export', 'ReceiptReportController@export');
        Route::get('identity-document/{verification}/{jenis}', 'IdentityVerificationCrudController@document')
            ->whereNumber('verification')
            ->where('jenis', 'ktp|selfie');

        // Komunitas: verifikasi klub & penunjukan pengurus
        Route::crud('community-club', 'ClubCrudController');
        // Komunitas T8.1: audit acara klub & antrean peserta (lihat, batalkan, setujui/tolak)
        Route::crud('community-activity', 'ClubActivityCrudController');
        Route::get('community-activity/{id}/cancel', 'ClubActivityCrudController@cancelForm')->whereNumber('id');
        Route::post('community-activity/{id}/cancel', 'ClubActivityCrudController@adminCancel')->whereNumber('id');
        Route::crud('community-activity-participant', 'ClubActivityParticipantCrudController');
        Route::post('community-activity-participant/{id}/approve', 'ClubActivityParticipantCrudController@approve')->whereNumber('id');
        Route::post('community-activity-participant/{id}/reject', 'ClubActivityParticipantCrudController@reject')->whereNumber('id');
        Route::get('community-proof/{participant}', 'ClubActivityParticipantCrudController@proof')->whereNumber('participant');
        Route::crud('community-review', 'ClubReviewCrudController');
        Route::post('community-review/{id}/moderate', 'ClubReviewCrudController@moderate')->whereNumber('id');
        Route::crud('community-admin-request', 'ClubAdminChangeRequestCrudController');
        Route::post('community-admin-request/{id}/approve', 'ClubAdminChangeRequestCrudController@approve')->whereNumber('id');
        Route::post('community-admin-request/{id}/reject', 'ClubAdminChangeRequestCrudController@reject')->whereNumber('id');
        Route::get('community-admin-change-doc/{id}', 'ClubAdminChangeRequestCrudController@document')->whereNumber('id');
        // Status Fitur & QR Code scans lama hanya untuk admin/mobile_admin, bukan merchant_admin.
        Route::crud('feature-status', 'FeatureStatusCrudController');
        // Route::crud('qr-scan-log', 'QrScanCrudController');
    });
    // Pengajuan Kredit Dana Tunai BPR (dari PWA): status + catatan petugas.
    Route::group([
        'middleware' => ['can:can_manage_menu_bpr'],
    ], function () {
        Route::crud('bpr-application', 'BprApplicationCrudController');
        Route::get('bpr-application/{application}/dokumen/{jenis}', 'BprApplicationCrudController@document')
            ->whereNumber('application');
        Route::crud('bpr-setting', 'BprSettingCrudController');
    });

    // Dashboard merchant: log scan voucher (voucher_scan_logs), discoped di controller.
    Route::crud('voucher-scan-log', 'VoucherScanCrudController');
}); // this should be the absolute last line of this file