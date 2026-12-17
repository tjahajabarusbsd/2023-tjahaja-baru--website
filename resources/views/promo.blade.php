@extends('layouts.master')

@section('title', 'Promo Beli Motor Gratis Motor | Tjahaja Baru')

@section('meta_og')
    <meta property="og:title" content="Promo Beli Motor Gratis Motor | Tjahaja Baru">
    <meta property="og:description"
        content="Beli motor Yamaha di CV. Tjahaja Baru dan menangkan 2 unit motor Yamaha. Periode 1-25 Desember 2026.">
    <meta property="og:type" content="website">
@endsection

@section('main_class', 'promo')

@section('additional_css')

@endsection

@section('content')
    <div class="promo-container py-5">
        {{-- Gambar Promo di Atas --}}
        <div class="text-center mb-4">
            <img src="{{ asset('images/promo_beli_motor_gratis_motor.jpg') }}"
                alt="Promo Beli Motor Gratis Motor Yamaha Periode Desember 2026 - CV. Tjahaja Baru" class="img-fluid">
        </div>

        {{-- Konten Promo --}}
        <div class="container">
            <h2 class="text-center fw-bold mb-2">Beli Motor, Gratis Motor!</h2>
            <p class="text-center text-muted mb-4">Periode Desember 2026</p>

            <p>Sebagai apresiasi kepada pelanggan setia Yamaha, CV. Tjahaja Baru menghadirkan program promosi
                <strong>"Beli Motor, Gratis Motor!"</strong>. Setiap pembelian motor Yamaha <strong>semua tipe</strong>
                di jaringan dealer CV. Tjahaja Baru wilayah Sumatera Barat selama periode promo berkesempatan
                memenangkan <strong>2 (dua) unit motor Yamaha</strong> melalui program undian.
            </p>

            <h3 class="mt-4">Periode Promo</h3>
            <ul>
                <li><strong>Periode pembelian:</strong> 1 – 25 Desember 2026</li>
                <li><strong>Tanggal pengundian:</strong> 26 Desember 2026</li>
                <li><strong>Lokasi pengundian:</strong> Sentral Yamaha Padang</li>
            </ul>

            <h3 class="mt-4">Cara Mengikuti Undian</h3>
            <ol>
                <li>Lakukan pembelian motor Yamaha semua tipe di dealer CV. Tjahaja Baru selama periode promo.</li>
                <li>Pastikan transaksi pembelian sudah terkonfirmasi (fix).</li>
                <li>Tunggu pesan WhatsApp resmi dari CV. Tjahaja Baru yang berisi kode unik peserta.</li>
                <li>Buka pesan WhatsApp tersebut dan tekan tombol konfirmasi keikutsertaan.</li>
                <li>Setelah konfirmasi berhasil, kamu terdaftar sebagai peserta undian.</li>
            </ol>

            <h3 class="mt-4">Syarat & Ketentuan Peserta</h3>
            <ul>
                <li>Promo berlaku khusus pembelian motor Yamaha semua tipe di seluruh jaringan dealer CV. Tjahaja Baru
                    wilayah Sumatera Barat.</li>
                <li>Pembelian harus dilakukan pada periode 1 – 25 Desember 2026.</li>
                <li>Transaksi pembelian harus sudah terkonfirmasi atau berstatus fix.</li>
                <li>Setiap peserta yang memenuhi ketentuan akan menerima WhatsApp resmi berisi kode unik.</li>
                <li>Peserta wajib menekan tombol konfirmasi keikutsertaan pada pesan WhatsApp. Peserta yang belum konfirmasi
                    belum terdaftar sebagai peserta undian.</li>
            </ul>

            <h3 class="mt-4">Pelaksanaan Pengundian</h3>
            <ul>
                <li>Pengundian dilaksanakan pada Sabtu, 26 Desember 2026, di Sentral Yamaha Padang.</li>
                <li>Peserta yang sudah terdaftar dipersilakan hadir langsung untuk menyaksikan proses pengundian.</li>
                <li>Pemenang dipilih berdasarkan kode unik peserta yang sudah terdaftar.</li>
                <li>Pemenang akan dihubungi oleh CV. Tjahaja Baru melalui WhatsApp atau panggilan telepon resmi.</li>
            </ul>

            <h3 class="mt-4">Konfirmasi Pemenang</h3>
            <ul>
                <li>Calon pemenang wajib merespons ketika dihubungi oleh pihak CV. Tjahaja Baru, baik melalui WhatsApp
                    maupun panggilan telepon.</li>
                <li>Pihak CV. Tjahaja Baru akan menghubungi calon pemenang maksimal 3 (tiga) kali.</li>
                <li>Jika tidak ada respons setelah 3 kali upaya, kesempatan memperoleh hadiah dinyatakan hangus dan
                    dilakukan pengundian ulang.</li>
            </ul>

            <h3 class="mt-4">Informasi Tambahan</h3>
            <ul>
                <li>Seluruh proses kode unik dan pemberitahuan dilakukan melalui WhatsApp resmi CV. Tjahaja Baru.</li>
                <li>Pastikan nomor WhatsApp yang diberikan saat transaksi aktif dan dapat dihubungi.</li>
                <li>Periksa pesan WhatsApp secara berkala agar tidak melewatkan informasi promo.</li>
            </ul>

            {{-- CTA WhatsApp --}}
            <div class="text-center mt-5 mb-3 p-4 rounded promo-cta">
                <h4 class="fw-bold mb-2">Jangan tunda lagi, motor impianmu menunggu!</h4>
                <p class="mb-2">Kuota undian terbatas, dan setiap pembelian punya kesempatan memenangkan 2 unit motor
                    Yamaha.</p>
                <p class="mb-3">Chat kami sekarang untuk cek syarat pembelian, konfirmasi keikutsertaan, atau langsung
                    pesan motor pilihanmu.</p>
                <a href="https://wa.me/6283177985090?text={{ urlencode('Halo, saya tertarik dengan promo Beli Motor Gratis Motor Yamaha. Boleh saya tanya detailnya?') }}"
                    class="btn btn-success btn-lg" target="_blank" rel="noopener noreferrer">
                    <i class="bi bi-whatsapp me-2"></i>Chat Sekarang via WhatsApp
                </a>
                <p class="small text-muted mt-3 mb-0">+62 831-7798-5090</p>
            </div>

            <p class="text-center"><em>*Syarat & ketentuan berlaku.</em></p>
        </div>
    </div>
@endsection
