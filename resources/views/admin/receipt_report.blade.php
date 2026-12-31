@extends(backpack_view('blank'))

@section('title', 'Laporan QR Struk')

@section('content')
    <div class="container-fluid">
        <div class="card mb-3">
            <div class="card-header">
                <h4 class="mb-0">Laporan QR Code Struk</h4>
            </div>
            <div class="card-body">
                <form method="GET" action="{{ backpack_url('laporan-qr-struk') }}" class="form-row align-items-end">
                    <div class="form-group col-md-3">
                        <label for="merchant_id">Merchant / Unit</label>
                        <select name="merchant_id" id="merchant_id" class="form-control">
                            <option value="">Semua unit</option>
                            @foreach ($merchants as $id => $title)
                                <option value="{{ $id }}" @selected((string) $merchantId === (string) $id)>{{ $title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        <label for="from">Dari tanggal</label>
                        <input type="date" name="from" id="from" class="form-control" value="{{ $from }}">
                    </div>
                    <div class="form-group col-md-2">
                        <label for="to">Sampai tanggal</label>
                        <input type="date" name="to" id="to" class="form-control" value="{{ $to }}">
                    </div>
                    <div class="form-group col-md-3">
                        <button type="submit" class="btn btn-primary">Tampilkan</button>
                        <a class="btn btn-outline-secondary"
                           href="{{ backpack_url('laporan-qr-struk/export') }}?{{ http_build_query(array_filter(['merchant_id' => $merchantId, 'from' => $from, 'to' => $to])) }}">
                            Ekspor CSV
                        </a>
                    </div>
                </form>
                <small class="text-muted">
                    Rekonsiliasi Mode A: angka berasal dari transaksi QR Code Struk di panel THETA. Cocokkan dengan laporan kasir/POS unit; POS belum terhubung otomatis.
                </small>
            </div>
        </div>

        @php
            $s = $report['summary'];
            $rupiah = fn ($value) => 'Rp ' . number_format((int) $value, 0, ',', '.');
        @endphp

        <div class="row mb-3">
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <small class="text-muted">Transaksi selesai</small>
                    <h4 class="mb-1">{{ $s['confirmed_count'] }} / {{ $s['total_transactions'] }}</h4>
                    <span class="text-muted small">Omzet tercatat: {{ $rupiah($s['confirmed_total']) }}</span>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <small class="text-muted">Point aktif diberikan</small>
                    <h4 class="mb-1">{{ number_format($s['points_active'], 0, ',', '.') }}</h4>
                    <span class="text-muted small">Biaya Point: {{ $rupiah($s['point_cost_active']) }}</span>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <small class="text-muted">Menunggu konfirmasi / scan</small>
                    <h4 class="mb-1">{{ $s['scanned_count'] }} / {{ $s['waiting_count'] }}</h4>
                    <span class="text-muted small">Batal: {{ $s['cancelled_count'] }} · Kedaluwarsa: {{ $s['expired_count'] }}</span>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <small class="text-muted">Voucher terpakai</small>
                    <h4 class="mb-1">{{ $s['voucher_used_count'] }}</h4>
                    <span class="text-muted small">Otomatis: {{ $s['voucher_auto_count'] }} · Manual: {{ $s['voucher_manual_count'] }}</span>
                </div></div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h5 class="mb-0">Ringkasan per unit</h5></div>
            <div class="card-body p-0">
                <table class="table table-sm table-striped mb-0">
                    <thead>
                        <tr>
                            <th>Unit/Merchant</th>
                            <th class="text-right">Transaksi</th>
                            <th class="text-right">Selesai</th>
                            <th class="text-right">Omzet selesai</th>
                            <th class="text-right">Point aktif</th>
                            <th class="text-right">Voucher otomatis</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['by_merchant'] as $row)
                            <tr>
                                <td>{{ $row['merchant_name'] }}</td>
                                <td class="text-right">{{ $row['total_transactions'] }}</td>
                                <td class="text-right">{{ $row['confirmed_count'] }}</td>
                                <td class="text-right">{{ $rupiah($row['confirmed_total']) }}</td>
                                <td class="text-right">{{ number_format($row['points_active'], 0, ',', '.') }}</td>
                                <td class="text-right">{{ $row['voucher_auto_count'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">Belum ada transaksi pada rentang ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="mb-0">Daftar transaksi</h5></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-striped mb-0">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Merchant</th>
                                <th>Kode</th>
                                <th>No. struk</th>
                                <th class="text-right">Total</th>
                                <th class="text-right">Point</th>
                                <th>Status</th>
                                <th>Kasir</th>
                                <th>Konsumen</th>
                                <th>Voucher</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse (array_slice($report['transactions'], 0, 500) as $row)
                                <tr>
                                    <td>{{ $row['created_at'] ? \Carbon\Carbon::parse($row['created_at'])->format('d/m/Y H:i') : '-' }}</td>
                                    <td>{{ $row['merchant_name'] ?? '-' }}</td>
                                    <td><code>{{ $row['kode_transaksi'] }}</code></td>
                                    <td>{{ $row['kode_struk'] ?: '-' }}</td>
                                    <td class="text-right">{{ $rupiah($row['total_belanja']) }}</td>
                                    <td class="text-right">{{ $row['poin'] }}</td>
                                    <td>{{ $row['status_label'] }}</td>
                                    <td>{{ $row['cashier_name'] ?? '-' }}</td>
                                    <td>{{ $row['consumer_name'] ?? '-' }}</td>
                                    <td>{{ $row['voucher_name'] ?: '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="text-center text-muted">Belum ada transaksi.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if (count($report['transactions']) > 500)
                    <div class="p-2 small text-muted">Menampilkan 500 transaksi terbaru; gunakan Ekspor CSV untuk data lengkap.</div>
                @endif
            </div>
        </div>
    </div>
@endsection
