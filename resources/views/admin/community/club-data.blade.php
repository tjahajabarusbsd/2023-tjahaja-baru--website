<div class="alert alert-info mb-0">
    <table class="table table-sm mb-0">
        <tbody>
            <tr>
                <th style="width: 190px">Fokus motor</th>
                <td>{{ $entry->focus_label }}</td>
            </tr>
            <tr>
                <th>Mode keanggotaan</th>
                <td>{{ $entry->membership_mode_label }}</td>
            </tr>
            <tr>
                <th>Pendaftar (ketua)</th>
                <td>{{ $entry->creator?->name ?? '-' }} · {{ $entry->creator?->phone_number ?? '-' }}</td>
            </tr>
            <tr>
                <th>Didaftarkan</th>
                <td>{{ $entry->created_at?->locale('id')->isoFormat('D MMMM YYYY HH:mm') }}</td>
            </tr>
            <tr>
                <th>Jumlah anggota</th>
                <td>{{ $entry->members_count }} anggota</td>
            </tr>
            <tr>
                <th>Calon pengurus</th>
                <td>
                    @php
                        $officers = collect($entry->proposed_officers ?? []);
                    @endphp

                    @forelse ($officers as $officer)
                        <div>
                            <strong>{{ \App\Models\ClubMember::ROLE[$officer['role'] ?? ''] ?? ($officer['role'] ?? '-') }}</strong>
                            — {{ $officer['name'] ?? '-' }}
                            ({{ $officer['phone'] ?? '-' }})
                            @if (empty($officer['user_public_id']))
                                <span class="badge badge-warning">Belum punya akun Theta</span>
                            @else
                                <span class="badge badge-success">Akun terdaftar</span>
                            @endif
                        </div>
                    @empty
                        <span class="text-muted">Belum ada data pengurus</span>
                    @endforelse
                </td>
            </tr>
        </tbody>
    </table>
</div>
