@php
    $rupiah = fn ($value) => 'Rp ' . number_format((int) $value, 0, ',', '.');
    $user = $order?->user;
@endphp

@if ($order)
    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-3">Ringkasan pesanan</h5>

            <table class="table table-sm mb-0">
                <tbody>
                    <tr>
                        <th style="width: 180px">No. pesanan</th>
                        <td><strong>{{ $order->order_no }}</strong></td>
                    </tr>
                    <tr>
                        <th>Pemesan</th>
                        <td>{{ $user->name ?? '-' }} &middot; {{ $user->phone_number ?? '-' }}</td>
                    </tr>
                    <tr>
                        <th>Item</th>
                        <td>{{ $item->name ?? '-' }}</td>
                    </tr>
                    <tr>
                        <th>Jumlah</th>
                        <td>{{ (int) $order->qty }} pcs</td>
                    </tr>
                    <tr>
                        <th>Total</th>
                        <td>{{ $rupiah($order->total_price) }}</td>
                    </tr>
                    <tr>
                        <th>Status sekarang</th>
                        <td><strong>{{ $statusLabel }}</strong></td>
                    </tr>
                    <tr>
                        <th>Catatan pembeli</th>
                        <td>{{ $order->note ?: '-' }}</td>
                    </tr>
                    <tr>
                        <th>Masuk</th>
                        <td>{{ $order->created_at?->translatedFormat('d F Y H:i') ?? '-' }}</td>
                    </tr>
                    <tr>
                        <th>Point</th>
                        <td>
                            {{ (int) $order->poin > 0 ? number_format((int) $order->poin, 0, ',', '.') . ' Point' : 'Belum diberikan' }}
                            @if ($order->poin_diberikan_at)
                                <span class="text-muted">({{ $order->poin_diberikan_at->translatedFormat('d M Y H:i') }})</span>
                            @endif
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
@endif
