@php
    $ad = $entry ?? $crud->getCurrentEntry();
    $user = $ad->user;
    $rupiah = fn ($value) => 'Rp ' . number_format((int) $value, 0, ',', '.');
    $ya = fn ($value) => $value ? 'Ya' : 'Tidak';
@endphp

@include('admin.partials.mokas_ad_style')

<div class="mokas-ad-ro">
    <div class="ro-card">
        <h5>Data penjual</h5>
        <dl>
            <dt>Nama</dt>
            <dd>{{ $user->name ?? '-' }}</dd>
            <dt>No. HP</dt>
            <dd>{{ $user->phone_number ?? '-' }}</dd>
            @if (!empty($user->email))
                <dt>Email</dt>
                <dd>{{ $user->email }}</dd>
            @endif
            <dt>User ID</dt>
            <dd>{{ $ad->user_public_id }}</dd>
        </dl>
    </div>

    <div class="ro-card">
        <h5>Data motor</h5>
        <dl>
            <dt>No. iklan</dt>
            <dd>{{ $ad->ad_no }}</dd>
            <dt>Merek dan tipe</dt>
            <dd>{{ $ad->merek_tipe }}</dd>
            <dt>Tahun</dt>
            <dd>{{ $ad->tahun }}</dd>
            <dt>Kilometer</dt>
            <dd>{{ number_format((int) $ad->km, 0, ',', '.') }} km</dd>
            <dt>Pajak STNK s/d</dt>
            <dd>{{ $ad->pajak_stnk?->translatedFormat('F Y') ?? '-' }}</dd>
            <dt>Harga yang diminta</dt>
            <dd>{{ $rupiah($ad->harga) }}</dd>
            <dt>Kota dan kecamatan</dt>
            <dd>{{ $ad->lokasi }}</dd>
            <dt>Dikirim</dt>
            <dd>{{ $ad->created_at?->translatedFormat('d F Y, H:i') ?? '-' }}</dd>
        </dl>
    </div>

    <div class="ro-card">
        <h5>Dokumen &amp; preferensi</h5>
        <dl>
            <dt>BPKB</dt>
            <dd>{{ $ad->bpkb_nama_sendiri ? 'Atas nama sendiri' : 'Atas nama orang lain' }}</dd>
            <dt>Minta taksiran dealer</dt>
            <dd>{{ $ya($ad->minta_taksiran) }}</dd>
            <dt>Kaburkan plat nomor</dt>
            <dd>{{ $ya($ad->blur_plat) }}</dd>
            <dt>Point 1.000</dt>
            <dd>
                {{ $ad->poin_diberikan ? 'Sudah diberikan' : 'Belum diberikan' }}
                @if ($ad->poin_diberikan_at)
                    ({{ $ad->poin_diberikan_at->translatedFormat('d F Y, H:i') }})
                @endif
            </dd>
        </dl>
    </div>

    <div class="ro-card">
        <h5>Pernyataan penjual</h5>
        <dl>
            <dt>Kepemilikan</dt>
            <dd>
                <span class="{{ $ad->setuju_kepemilikan ? 'ro-yes' : 'ro-no' }}">{{ $ya($ad->setuju_kepemilikan) }}</span>
                — motor milik penjual / diberi kuasa, bukan barang curian atau sengketa.
            </dd>
            <dt>Data dan foto</dt>
            <dd>
                <span class="{{ $ad->setuju_data ? 'ro-yes' : 'ro-no' }}">{{ $ya($ad->setuju_data) }}</span>
                — sesuai kondisi sebenarnya.
            </dd>
            <dt>Tanggung jawab iklan</dt>
            <dd>
                <span class="{{ $ad->setuju_tanggung_jawab ? 'ro-yes' : 'ro-no' }}">{{ $ya($ad->setuju_tanggung_jawab) }}</span>
                — Theta (CV. Tjahaja Baru) tidak memeriksa, menjamin, atau menjadi pihak dalam transaksi.
            </dd>
            <dt>Tidak minta DP</dt>
            <dd>
                <span class="{{ $ad->setuju_tanpa_dp ? 'ro-yes' : 'ro-no' }}">{{ $ya($ad->setuju_tanpa_dp) }}</span>
                — tidak meminta pembayaran di muka sebelum pembeli melihat unit dan dokumen.
            </dd>
        </dl>
    </div>

    <div class="ro-card">
        <h5>Foto motor</h5>
        @if (!empty(array_filter($ad->foto ?? [])))
            <div class="ro-fotos">
                @foreach (\App\Models\MokasAd::SLOT_FOTO as $slot)
                    @php($path = $ad->foto[$slot] ?? null)
                    @if ($path)
                        <a class="ro-foto" href="{{ asset($path) }}" target="_blank" rel="noopener noreferrer">
                            <img src="{{ asset($path) }}" alt="{{ ucfirst(str_replace('_', ' ', $slot)) }}" loading="lazy">
                            <span>{{ ucfirst(str_replace('_', ' ', $slot)) }}</span>
                        </a>
                    @endif
                @endforeach
            </div>
            <p class="ro-note">Klik foto untuk membuka ukuran penuh di tab baru.</p>
        @else
            <p class="ro-empty">Belum ada foto yang diunggah.</p>
        @endif
    </div>

    <p class="ro-note">
        Data di atas berasal dari form pengguna dan tidak dapat diubah dari halaman ini.
        Hanya <strong>status iklan</strong>, <strong>unit di sistem penjualan</strong>, dan <strong>catatan admin</strong> di bawah yang bisa diubah.
    </p>
</div>
