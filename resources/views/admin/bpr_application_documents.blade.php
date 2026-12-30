@php
    $documents = is_array($application?->documents) ? $application->documents : [];
    $labels = [
        'bpkb' => 'Foto BPKB',
        'stnk' => 'Foto STNK',
        'nota_pajak' => 'Nota pajak',
        'ktp' => 'KTP',
        'kk' => 'Kartu Keluarga',
    ];
@endphp

@if ($application)
    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-3">Dokumen pengajuan</h5>
            @if (empty($documents))
                <p class="text-muted mb-0">Tidak ada dokumen tersimpan (pengajuan lama sebelum unggah dokumen wajib).</p>
            @else
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Jenis dokumen</th>
                            <th>Nama berkas</th>
                            <th>Diunggah</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($labels as $jenis => $label)
                            @if (! empty($documents[$jenis]['path']))
                                <tr>
                                    <td><strong>{{ $label }}</strong></td>
                                    <td>{{ $documents[$jenis]['original_name'] ?? '-' }}</td>
                                    <td>{{ ! empty($documents[$jenis]['uploaded_at']) ? \Carbon\Carbon::parse($documents[$jenis]['uploaded_at'])->translatedFormat('d F Y H:i') : '-' }}</td>
                                    <td>
                                        <a href="{{ backpack_url('bpr-application/' . $application->id . '/dokumen/' . $jenis) }}"
                                           target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">
                                            Buka dokumen
                                        </a>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
                <p class="text-muted small mb-0 mt-2">Dokumen disimpan di penyimpanan privat; akses admin dicatat.</p>
            @endif
        </div>
    </div>
@endif
