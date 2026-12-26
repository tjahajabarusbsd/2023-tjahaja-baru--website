@php
    $rupiah = fn ($value) => 'Rp ' . number_format((int) $value, 0, ',', '.');
    $user = $application?->user;
@endphp

@if ($application)
    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-3">Ringkasan pengajuan</h5>

            <table class="table table-sm mb-0">
                <tbody>
                    <tr>
                        <th style="width: 180px">No. pengajuan</th>
                        <td><strong>{{ $application->application_no }}</strong></td>
                    </tr>
                    <tr>
                        <th>Pemohon</th>
                        <td>{{ $user->name ?? '-' }} &middot; {{ $user->phone_number ?? '-' }}</td>
                    </tr>
                    <tr>
                        <th>Jumlah pinjaman</th>
                        <td>{{ $rupiah($application->amount) }}</td>
                    </tr>
                    <tr>
                        <th>Tenor</th>
                        <td>{{ (int) $application->tenor }} bulan</td>
                    </tr>
                    <tr>
                        <th>Angsuran per bulan</th>
                        <td>{{ $rupiah($application->monthly_installment) }}</td>
                    </tr>
                    <tr>
                        <th>Biaya administrasi</th>
                        <td>{{ $rupiah($application->admin_fee) }}</td>
                    </tr>
                    <tr>
                        <th>Jaminan</th>
                        <td>BPKB {{ $application->collateral_type === 'mobil' ? 'mobil' : 'motor' }}</td>
                    </tr>
                    <tr>
                        <th>Status sekarang</th>
                        <td><strong>{{ $statusLabel }}</strong></td>
                    </tr>
                    <tr>
                        <th>Catatan terakhir</th>
                        <td>{{ $application->notes ?: '-' }}</td>
                    </tr>
                    <tr>
                        <th>Diajukan</th>
                        <td>{{ $application->submitted_at?->translatedFormat('d F Y H:i') ?? '-' }}</td>
                    </tr>
                    <tr>
                        <th>Ditangani oleh</th>
                        <td>{{ $application->handler?->name ?? '-' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
@endif
