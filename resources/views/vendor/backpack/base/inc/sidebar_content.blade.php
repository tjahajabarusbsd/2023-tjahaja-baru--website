<!-- This file is used to store sidebar items, starting with Backpack\Base 0.9.0 -->
<li class="nav-item"><a class="nav-link" href="{{ backpack_url('dashboard') }}"><i class="la la-home nav-icon"></i>
        {{ trans('backpack::base.dashboard') }}</a></li>

@can('can_manage_users')
    <!-- Users, Roles, Permissions -->
    <li class="nav-item nav-dropdown">
        <a class="nav-link nav-dropdown-toggle" href="#"><i class="nav-icon la la-users"></i> Authentication</a>
        <ul class="nav-dropdown-items">
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('user') }}"><i class="nav-icon la la-user"></i>
                    <span>Users</span></a></li>
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('role') }}"><i
                        class="nav-icon la la-id-badge"></i> <span>Roles</span></a></li>
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('permission') }}"><i
                        class="nav-icon la la-key"></i> <span>Permissions</span></a></li>
        </ul>
    </li>
@endcan

@can('can_manage_menu_website')
    <li class="nav-item nav-dropdown">
        <a class="nav-link nav-dropdown-toggle" href="#"><i class="nav-icon la la-motorcycle"></i> Products</a>
        <ul class="nav-dropdown-items">
            <li class='nav-item'><a class='nav-link' href='{{ backpack_url('category') }}'><i class=''></i>
                    Categories</a></li>
            <li class='nav-item'><a class='nav-link' href='{{ backpack_url('group') }}'><i class=''></i> Groups</a>
            </li>
            <li class='nav-item'><a class='nav-link' href='{{ backpack_url('variant') }}'><i class=''></i>
                    Variants</a></li>
        </ul>
    </li>
    <li class="nav-item nav-dropdown">
        <a class="nav-link nav-dropdown-toggle" href="#"><i class="nav-icon las la-store"></i> Toko</a>
        <ul class="nav-dropdown-items">
            <li class='nav-item'><a class='nav-link' href='{{ backpack_url('accessory') }}'><i class=''></i>
                    Aksesoris</a></li>
            <li class='nav-item'><a class='nav-link' href='{{ backpack_url('apparel') }}'><i class=''></i>
                    Apparel</a></li>
            <li class='nav-item'><a class='nav-link' href='{{ backpack_url('apparel-category') }}'><i class=''></i>
                    Kategori Apparel</a></li>
            <li class='nav-item'><a class='nav-link' href='{{ backpack_url('accessory-order') }}'><i class=''></i>
                    Pesanan Aksesoris</a></li>
            <li class='nav-item'><a class='nav-link' href='{{ backpack_url('apparel-order') }}'><i class=''></i>
                    Pesanan Apparel</a></li>
            <li class='nav-item'><a class='nav-link' href='{{ backpack_url('mokas-listing') }}'><i class=''></i>
                    Motor Bekas</a></li>
            <li class='nav-item'><a class='nav-link' href='{{ backpack_url('mokas-ad') }}'><i class=''></i>
                    Iklan Motor Bekas</a></li>
        </ul>
    </li>
    <li class='nav-item'><a class='nav-link' href='{{ backpack_url('banner') }}'><i class='nav-icon las la-images'></i>Home
            Banners</a></li>
    <li class='nav-item'><a class='nav-link' href='{{ backpack_url('promo') }}'><i class='nav-icon las la-scroll'></i>
            Promo</a></li>
    <li class='nav-item'><a class='nav-link' href='{{ backpack_url('contact') }}'><i class='nav-icon las la-paperclip'></i>
            Pesan & Kritik</a></li>
    <li class='nav-item'><a class='nav-link' href='{{ backpack_url('dealer') }}'><i class='nav-icon las la-industry'></i>
            Dealer</a></li>
    <li class='nav-item'><a class='nav-link' href='{{ backpack_url('review') }}'><i class='nav-icon la la-question'></i>
            Reviews</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('group-product-spec') }}"><i
                class="nav-icon las la-wrench"></i> Group product specs</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('consultation') }}"><i
                class="nav-icon las la-file-alt"></i> Consultations</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('credit-tenor') }}"><i
                class="nav-icon las la-calendar-alt"></i> Credit tenors</a></li>
@endcan

@can('can_manage_menu_mobile')
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('nomor-rangka') }}"><i
                class='nav-icon la la-barcode'></i> Nomor Rangka</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('booking-service') }}"><i
                class='nav-icon la la-calendar-check'></i> Booking services</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('order-motor') }}"><i
                class='nav-icon la la-motorcycle'></i>
            Order motors</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('merchant') }}"><i class='nav-icon la la-store'></i>
            Merchants</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('merchant-password-log') }}"><i class="nav-icon las la-key"></i>
            Log Password Merchant</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('reward') }}"><i class="nav-icon la la-gift"></i>
            Reward Tukar Poin</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('daily-deal') }}"><i
                class="nav-icon la la-tags"></i>
            Deal Harian</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('daily-deal-redemption') }}"><i
                class="nav-icon las la-history"></i>
            Penukaran Deal Harian</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('daily-deal-setting') }}"><i
                class="nav-icon la la-sliders-h"></i>
            Pengaturan Deal</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('event') }}"><i
                class="nav-icon la la-calendar-alt"></i>
            Events</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('event-checkin') }}"><i
                class="nav-icon las la-user-check"></i>
            Peserta Event</a></li>
    {{-- <li class="nav-item"><a class="nav-link" href="{{ backpack_url('qrcode') }}"><i class="nav-icon la la-qrcode"></i>
            QR Codes</a></li> --}}

    <li class="nav-item nav-dropdown">
        <a class="nav-link nav-dropdown-toggle" href="#"><i class="nav-icon las la-utensils"></i> Kuliner</a>
        <ul class="nav-dropdown-items">
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('culinary-place') }}"><i
                        class="nav-icon las la-store"></i>
                    Tempat Makan</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('culinary-menu') }}"><i
                        class="nav-icon las la-book-open"></i>
                    Menu</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('culinary-review') }}"><i
                        class="nav-icon las la-star"></i>
                    Ulasan &amp; Moderasi</a></li>
        </ul>
    </li>

    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('identity-verification') }}"><i
                class="nav-icon las la-id-card"></i>
            Verifikasi Identitas</a></li>

    <li class="nav-item nav-dropdown">
        <a class="nav-link nav-dropdown-toggle" href="#"><i class="nav-icon las la-users"></i> Komunitas</a>
        <ul class="nav-dropdown-items">
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('community-club') }}"><i
                        class="nav-icon las la-flag"></i>
                    Klub &amp; Verifikasi</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('community-activity') }}"><i
                        class="nav-icon las la-calendar-check"></i>
                    Acara &amp; Peserta</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('community-review') }}"><i
                        class="nav-icon las la-star"></i>
                    Ulasan Klub</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('community-admin-request') }}"><i
                        class="nav-icon las la-user-shield"></i>
                    Perubahan Admin</a></li>
        </ul>
    </li>
@endcan
@can('can_manage_menu_mobile')
    {{-- <li class="nav-item"><a class="nav-link" href="{{ backpack_url('qr-scan-log') }}"><i
            class="nav-icon la la-qrcode"></i>
        QR Code scans</a></li> --}}
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('feature-status') }}"><i
                class="nav-icon la la-toggle-on"></i> Status Fitur</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('laporan-qr-struk') }}"><i
                class="nav-icon las la-chart-bar"></i> Laporan QR Struk</a></li>
@endcan
@can('can_manage_menu_bpr')
    <li class="nav-item nav-dropdown">
        <a class="nav-link nav-dropdown-toggle" href="#"><i class="nav-icon las la-hand-holding-usd"></i> Dana Tunai</a>
        <ul class="nav-dropdown-items">
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('bpr-application') }}"><i
                        class="nav-icon las la-file-invoice-dollar"></i>
                    Pengajuan Dana Tunai</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ backpack_url('bpr-setting') }}"><i
                        class="nav-icon las la-sliders-h"></i>
                    Pengaturan Dana Tunai</a></li>
        </ul>
    </li>
@endcan
@if (backpack_user() && backpack_user()->hasAnyRole(['merchant_admin', 'admin']))
    <li class="nav-item"><a class="nav-link" href="{{ backpack_url('voucher-scan-log') }}"><i
                class="nav-icon la la-clipboard-check"></i>
            Voucher Scan Logs</a></li>
@endif
