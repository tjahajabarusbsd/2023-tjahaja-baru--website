@php
    $review = $entry ?? $crud->getCurrentEntry();
    $place = $review->place;
    $user = $review->user;
    $rupiah = fn ($value) => 'Rp ' . number_format((int) $value, 0, ',', '.');
    $ratings = $review->place_ratings ?: [];
    $receiptUrl = $review->receipt_path ? backpack_url('culinary-review/' . $review->id . '/receipt') : null;
    $duplicates = app(\App\Services\CulinaryReviewService::class)->possibleDuplicates($review);
@endphp

@include('admin.partials.mokas_ad_style')

<style>
    .mokas-ad-ro .ro-table { width: 100%; border-collapse: collapse; }
    .mokas-ad-ro .ro-table th { padding: 6px 8px; border-bottom: 1px solid #e3e8ef; color: #6b7280; font-size: 11px; font-weight: 600; text-align: left; text-transform: uppercase; letter-spacing: .04em; }
    .mokas-ad-ro .ro-table td { padding: 7px 8px; border-bottom: 1px solid #f1f4f8; vertical-align: top; }
    .mokas-ad-ro .ro-table tr:last-child td { border-bottom: 0; }
    .mokas-ad-ro .ro-struk { max-width: 260px; border: 1px solid #e3e8ef; border-radius: 10px; overflow: hidden; background: #f8fafc; }
    .mokas-ad-ro .ro-struk img { display: block; width: 100%; height: auto; }
    .mokas-ad-ro .ro-menu-photo { width: 64px; height: 64px; border-radius: 8px; object-fit: cover; display: block; }
    .mokas-ad-ro .ro-tag { display: inline-block; padding: 1px 6px; border-radius: 5px; background: #f1f4f8; color: #475569; font-size: 10.5px; font-weight: 600; }
</style>

<div class="mokas-ad-ro">
    <div class="ro-card">
        <h5>Ringkasan ulasan</h5>
        <dl>
            <dt>Tempat</dt>
            <dd>{{ $place?->name ?? '-' }} <span class="ro-tag">{{ $place?->typeLabel() ?? '-' }}</span></dd>
            <dt>Kota</dt>
            <dd>{{ $place?->kota ?? '-' }}</dd>
            <dt>Pengguna</dt>
            <dd>{{ $user?->name ?? '-' }} · {{ $user?->phone_number ?? '-' }} · ID {{ $review->user_public_id }}</dd>
            <dt>Dikirim</dt>
            <dd>{{ $review->created_at?->translatedFormat('d F Y, H:i') ?? '-' }}</dd>
            <dt>Status</dt>
            <dd>{{ $review->statusLabel() }}</dd>
        </dl>
    </div>

    <div class="ro-card">
        <h5>Data struk</h5>
        <dl>
            <dt>Tanggal struk</dt>
            <dd>{{ $review->receipt_date?->translatedFormat('d F Y') ?? '-' }}</dd>
            <dt>Nama merchant di struk</dt>
            <dd>{{ $review->receipt_merchant_name }}</dd>
            <dt>Total belanja</dt>
            <dd>{{ $rupiah($review->receipt_total) }}</dd>
            <dt>Nomor struk</dt>
            <dd>{{ $review->receipt_number ?: '-' }}</dd>
            <dt>Hash struk</dt>
            <dd><code>{{ \Illuminate\Support\Str::limit($review->receipt_hash, 24) }}</code></dd>
            <dt>Sidik visual</dt>
            <dd><code>{{ $review->receipt_phash ?: '-' }}</code></dd>
        </dl>

        @if ($duplicates->isNotEmpty())
            <div style="margin:10px 0;padding:10px 12px;border:1px solid #f5c26b;border-radius:8px;background:#fff8e8;color:#7a4b00;font-size:12px;line-height:1.5">
                <strong>Kemungkinan duplikat:</strong> ada {{ $duplicates->count() }} ulasan lain dengan nomor struk / sidik visual / merchant-tanggal-total yang sama.
                @foreach ($duplicates->take(5) as $dup)
                    <a href="{{ backpack_url('culinary-review/' . $dup->id . '/show') }}" target="_blank" rel="noopener">#{{ $dup->id }} ({{ $dup->statusLabel() }})</a>@if (! $loop->last), @endif
                @endforeach
            </div>
        @endif

        @if ($receiptUrl)
            <div class="ro-struk">
                <a href="{{ $receiptUrl }}" target="_blank" rel="noopener noreferrer">
                    <img src="{{ $receiptUrl }}" alt="Foto struk" loading="lazy">
                </a>
            </div>
            <p class="ro-note">Klik foto untuk membuka ukuran penuh. Cocokkan tanggal, nama tempat, dan nominal.</p>
        @else
            <p class="ro-empty">Foto struk tidak tersedia.</p>
        @endif
    </div>

    <div class="ro-card">
        <h5>Ulasan tempat</h5>
        <dl>
            <dt>Desain &amp; suasana</dt>
            <dd>{{ $ratings['design'] ?? '-' }}</dd>
            <dt>Pelayanan</dt>
            <dd>{{ $ratings['service'] ?? '-' }}</dd>
            <dt>Harga</dt>
            <dd>{{ $ratings['price'] ?? '-' }}</dd>
            <dt>Komentar</dt>
            <dd>{{ $review->comment ?: '-' }}</dd>
        </dl>
        <p class="ro-note">Tiga aspek kosong berarti pengguna tidak mengisi penilaian tempat.</p>
    </div>

    <div class="ro-card">
        <h5>Menu yang diulas ({{ $review->menus->count() }})</h5>
        <table class="ro-table">
            <thead>
                <tr>
                    <th>Menu</th>
                    <th>Bintang</th>
                    <th>Harga di struk</th>
                    <th>Menu katalog</th>
                    <th>Foto</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($review->menus as $row)
                    <tr>
                        <td>
                            {{ $row->menu_name }}
                            @if ($row->price_changed)
                                <span class="ro-tag">harga dikoreksi</span>
                            @endif
                        </td>
                        <td>&#9733; {{ $row->rating }}</td>
                        <td>{{ $row->price !== null ? $rupiah($row->price) : '-' }}</td>
                        <td>
                            @if ($row->menu_item_id)
                                <a href="{{ backpack_url('culinary-menu/' . $row->menu_item_id . '/show') }}" target="_blank" rel="noopener">#{{ $row->menu_item_id }}</a>
                            @else
                                <span class="ro-tag">menu baru</span>
                            @endif
                        </td>
                        <td>
                            @if ($row->photo_path)
                                <a href="{{ asset($row->photo_path) }}" target="_blank" rel="noopener noreferrer">
                                    <img class="ro-menu-photo" src="{{ asset($row->photo_path) }}" alt="{{ $row->menu_name }}" loading="lazy">
                                </a>
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="ro-note">Saat disetujui, menu "baru" otomatis masuk katalog tempat ini dengan harga dari struk.</p>
    </div>

    <div class="ro-card">
        <h5>Moderasi</h5>
        <dl>
            <dt>Point diberikan</dt>
            <dd>{{ $review->points_awarded > 0 ? number_format($review->points_awarded, 0, ',', '.') : 'Belum' }}</dd>
            <dt>Waktu point</dt>
            <dd>{{ $review->points_awarded_at?->translatedFormat('d F Y, H:i') ?? '-' }}</dd>
            <dt>Dimoderasi oleh</dt>
            <dd>{{ optional($review->moderator)->name ?? '-' }}</dd>
            <dt>Waktu moderasi</dt>
            <dd>{{ $review->moderated_at?->translatedFormat('d F Y, H:i') ?? '-' }}</dd>
            <dt>Alasan penolakan</dt>
            <dd>{{ $review->reject_reason ?: '-' }}</dd>
        </dl>
    </div>
</div>
