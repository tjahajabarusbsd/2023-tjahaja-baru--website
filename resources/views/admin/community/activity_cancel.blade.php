@extends(backpack_view('blank'))

@section('title', 'Batalkan acara klub')

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-12 col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <h4 class="mb-0">Batalkan acara klub</h4>
                    </div>
                    <div class="card-body">
                        @if ($errors->any())
                            <div class="alert alert-danger">
                                @foreach ($errors->all() as $error)
                                    <div>{{ $error }}</div>
                                @endforeach
                            </div>
                        @endif

                        <table class="table table-sm">
                            <tbody>
                                <tr>
                                    <th style="width: 170px">Acara</th>
                                    <td><strong>{{ $activity->route_title ?: 'Acara klub' }}</strong></td>
                                </tr>
                                <tr>
                                    <th>Klub</th>
                                    <td>{{ $activity->club?->name ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <th>Jenis</th>
                                    <td>{{ \App\Models\ClubActivity::KIND[$activity->kind] ?? $activity->kind }}</td>
                                </tr>
                                <tr>
                                    <th>Tanggal</th>
                                    <td>{{ $activity->start_label ?: '-' }} s.d. {{ $activity->end_label ?: '-' }}
                                        @if ($activity->meet_time) &middot; {{ $activity->meet_time }} @endif
                                    </td>
                                </tr>
                                <tr>
                                    <th>Peserta</th>
                                    <td>{{ $activeCount }}/{{ $activity->quota }} terdaftar &middot; {{ $pendingCount }} menunggu persetujuan</td>
                                </tr>
                                <tr>
                                    <th>Status</th>
                                    <td>
                                        @if ($activity->status === 'cancelled')
                                            <span class="badge badge-danger">Dibatalkan</span>
                                        @else
                                            <span class="badge badge-success">Terbit</span>
                                        @endif
                                    </td>
                                </tr>
                                @if ($activity->status === 'cancelled')
                                    <tr>
                                        <th>Alasan sebelumnya</th>
                                        <td>{{ $activity->cancel_reason ?: '-' }}</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>

                        @if ($activity->status === 'cancelled')
                            <div class="alert alert-warning mb-3">
                                Acara ini sudah dibatalkan. Tidak ada perubahan yang bisa dilakukan.
                            </div>
                            <a href="{{ backpack_url('community-activity/' . $activity->id . '/show') }}" class="btn btn-outline-secondary">
                                Kembali ke detail acara
                            </a>
                        @else
                            <div class="alert alert-warning mb-3">
                                Peserta yang masih terdaftar atau menunggu persetujuan ({{ $activeCount + $pendingCount }} orang)
                                akan menerima notifikasi pembatalan beserta alasan di bawah ini.
                            </div>

                            <form method="POST" action="{{ backpack_url('community-activity/' . $activity->id . '/cancel') }}">
                                @csrf
                                <div class="form-group">
                                    <label for="reason"><strong>Alasan pembatalan</strong> <span class="text-danger">*</span></label>
                                    <textarea
                                        id="reason"
                                        name="reason"
                                        rows="3"
                                        maxlength="255"
                                        required
                                        class="form-control"
                                        placeholder="Contoh: cuaca buruk, rute ditutup, atau acara dijadwalkan ulang."
                                    >{{ old('reason') }}</textarea>
                                    <small class="form-text text-muted">Alasan tampil ke peserta lewat notifikasi (maks 255 karakter).</small>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-danger">
                                        Ya, batalkan acara
                                    </button>
                                    <a href="{{ backpack_url('community-activity/' . $activity->id . '/show') }}" class="btn btn-outline-secondary">
                                        Batal
                                    </a>
                                </div>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
