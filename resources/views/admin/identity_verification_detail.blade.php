@php
    $row = $entry ?? $crud->getCurrentEntry();
    $user = $row->user;
    $profile = $user?->profile;
    $namaProfil = trim((string) ($user->name ?? ''));
    $namaKtp = trim((string) $row->nama_ktp);
    $namaBeda = $namaProfil !== '' && $namaKtp !== '' && mb_strtolower($namaProfil) !== mb_strtolower($namaKtp);
    $statusLabel = \App\Models\UserIdentityVerification::STATUS[$row->status] ?? $row->status;
@endphp

<style>
    .idv-ro { font-size: 13px; color: #111827; }
    .idv-ro h5 { margin: 0 0 10px; font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
    .idv-ro .ro-card { margin-bottom: 14px; padding: 14px 16px; border: 1px solid #e3e8ef; border-radius: 10px; background: #fff; }
    .idv-ro dl { display: grid; grid-template-columns: 160px minmax(0, 1fr); gap: 7px 14px; margin: 0; }
    .idv-ro dt { font-weight: 500; color: #6b7280; }
    .idv-ro dd { margin: 0; color: #111827; overflow-wrap: anywhere; }
    .idv-ro .ro-fotos { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 12px; }
    .idv-ro .ro-foto { display: block; overflow: hidden; border: 1px solid #e3e8ef; border-radius: 10px; background: #f8fafc; text-decoration: none; }
    .idv-ro .ro-foto img { display: block; width: 100%; height: 180px; object-fit: cover; }
    .idv-ro .ro-foto span { display: block; padding: 7px 10px; background: #fff; color: #374151; font-size: 12px; }
    .idv-ro .ro-foto:hover { border-color: #2563eb; }
    .idv-ro .ro-warn { margin: 0 0 12px; padding: 10px 12px; border-radius: 8px; background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; }
    .idv-ro .ro-ok { color: #1a7f37; font-weight: 600; }
    .idv-ro .ro-muted { color: #6b7280; }
    .idv-ro .ro-note { margin-top: 6px; color: #6b7280; font-size: 11.5px; }
</style>

<div class="idv-ro">
    <div class="ro-card">
        <h5>Data pengguna</h5>
        <dl>
            <dt>Nama profil</dt>
            <dd>{{ $user->name ?? '-' }}</dd>
            <dt>Nomor HP</dt>
            <dd>{{ $user->phone_number ?? '-' }}</dd>
            @if (!empty($user->email))
                <dt>Email</dt>
                <dd>{{ $user->email }}</dd>
            @endif
            <dt>User ID</dt>
            <dd>{{ $row->user_public_id }}</dd>
            <dt>Status profil</dt>
            <dd>{{ $profile?->identity_status ?? 'belum' }}</dd>
        </dl>
    </div>

    <div class="ro-card">
        <h5>Data KTP</h5>
        <dl>
            <dt>Nama sesuai KTP</dt>
            <dd>{{ $row->nama_ktp }}</dd>
            <dt>NIK</dt>
            <dd>{{ $row->maskedNik() ?? '-' }}</dd>
            <dt>Versi konsen</dt>
            <dd>{{ $row->consent_version ?: '-' }}</dd>
            <dt>Waktu konsen</dt>
            <dd>{{ $row->consent_at?->translatedFormat('d F Y, H:i') ?? '-' }}</dd>
            <dt>Dikirim</dt>
            <dd>{{ $row->created_at?->translatedFormat('d F Y, H:i') ?? '-' }}</dd>
            <dt>Diperiksa</dt>
            <dd>{{ $row->reviewed_at?->translatedFormat('d F Y, H:i') ?? '-' }}</dd>
            <dt>Status</dt>
            <dd><strong>{{ $statusLabel }}</strong></dd>
            @if ($row->catatan_admin)
                <dt>Catatan admin</dt>
                <dd>{{ $row->catatan_admin }}</dd>
            @endif
        </dl>
        @if ($namaBeda)
            <p class="ro-warn" style="margin-top:12px">
                Nama profil ({{ $namaProfil }}) berbeda dari nama di KTP ({{ $namaKtp }}) — perlu dicocokkan.
            </p>
        @endif
    </div>

    <div class="ro-card">
        <h5>Dokumen</h5>
        @if ($row->foto_ktp_path || $row->foto_selfie_path)
            <div class="ro-fotos">
                @if ($row->foto_ktp_path)
                    <a class="ro-foto" href="{{ backpack_url('identity-document/' . $row->id . '/ktp') }}" target="_blank" rel="noopener noreferrer">
                        <img src="{{ backpack_url('identity-document/' . $row->id . '/ktp') }}" alt="Foto KTP" loading="lazy">
                        <span>Foto KTP (klik untuk ukuran penuh)</span>
                    </a>
                @endif
                @if ($row->foto_selfie_path)
                    <a class="ro-foto" href="{{ backpack_url('identity-document/' . $row->id . '/selfie') }}" target="_blank" rel="noopener noreferrer">
                        <img src="{{ backpack_url('identity-document/' . $row->id . '/selfie') }}" alt="Swafoto memegang KTP" loading="lazy">
                        <span>Swafoto memegang KTP</span>
                    </a>
                @endif
            </div>
            <p class="ro-note">
                Setiap pembukaan dokumen dicatat di log akses admin.
                @if ($row->dokumen_dihapus_at)
                    Dokumen sudah dihapus {{ $row->dokumen_dihapus_at->translatedFormat('d F Y, H:i') }}.
                @endif
            </p>
        @else
            <p class="ro-muted">Dokumen tidak tersedia / sudah dihapus.</p>
        @endif
    </div>

    <p class="ro-note">
        Cocokkan wajah pada swafoto dengan foto KTP, pastikan nama dan NIK terbaca jelas, serta KTP tidak terpotong.
        Data di atas tidak dapat diubah dari halaman ini; hanya status dan catatan admin yang bisa diubah.
    </p>
</div>
