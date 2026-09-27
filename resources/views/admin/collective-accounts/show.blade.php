@extends('admin.layouts.app')
@section('title', $account->name)

@section('content')
@php
    $enrollment = $account->programEnrollments->first(fn ($e) => $e->plan?->is_collective)
        ?? $account->programEnrollments->first();
    $hasAccess = $account->is_active && $enrollment?->isPaidActive();
    $formatScore = fn ($score) => rtrim(rtrim(number_format((float) $score, 2, '.', ''), '0'), '.');
@endphp

<div class="page-header">
    <div>
        <a href="{{ route('admin.collective-accounts.index') }}" style="font-size:13px; color:var(--muted); text-decoration:none; display:inline-flex; align-items:center; gap:6px; margin-bottom:8px;">
            <i class="fas fa-arrow-left"></i> Semua Akun Kolektif
        </a>
        <h2>{{ $account->name }}</h2>
        <p>{{ $account->email }}</p>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <a href="{{ route('admin.collective-accounts.edit', $account) }}" class="btn btn-outline"><i class="fas fa-pen"></i> Edit</a>
        <form method="POST" action="{{ route('admin.collective-accounts.toggle-active', $account) }}"
              onsubmit="return {{ $account->is_active ? "confirm('Nonaktifkan akun ini? Semua perangkat yang sedang login akan dikeluarkan.')" : 'true' }}">
            @csrf @method('PATCH')
            <button type="submit" class="btn {{ $account->is_active ? 'btn-danger' : 'btn-primary' }}">
                <i class="fas {{ $account->is_active ? 'fa-toggle-off' : 'fa-toggle-on' }}"></i>
                {{ $account->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
            </button>
        </form>
    </div>
</div>

<div class="collective-grid" style="display:grid; grid-template-columns:320px minmax(0,1fr); gap:20px; align-items:start;">
    <div style="display:flex; flex-direction:column; gap:16px;">
        <div class="card">
            <div style="font-size:13px; font-weight:800; margin-bottom:14px;">Akun</div>
            <div style="display:grid; gap:9px; font-size:13px;">
                <div style="display:flex; justify-content:space-between; gap:12px;">
                    <span style="color:var(--muted);">Status</span>
                    @if(!$account->is_active)
                        <span class="badge badge-danger">Nonaktif</span>
                    @elseif(!$hasAccess)
                        <span class="badge badge-warning">Akses berakhir</span>
                    @else
                        <span class="badge badge-success">Aktif</span>
                    @endif
                </div>
                <div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:var(--muted);">Sekolah</span><strong style="text-align:right;">{{ $account->school ?: '-' }}</strong></div>
                <div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:var(--muted);">Kelas</span><strong>{{ $gradeName ?? 'Semua kelas' }}</strong></div>
                <div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:var(--muted);">Kota</span><strong>{{ $account->city ?: '-' }}</strong></div>
                <div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:var(--muted);">No. HP</span><strong>{{ $account->phone ?: '-' }}</strong></div>
                <div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:var(--muted);">Login terakhir</span><strong>{{ $account->last_login_at?->format('d M Y H:i') ?? '-' }}</strong></div>
            </div>
        </div>

        <div class="card">
            <div style="font-size:13px; font-weight:800; margin-bottom:14px;">Program Khusus</div>
            @if($enrollment)
                <div style="font-weight:700; font-size:14px;">{{ $enrollment->plan->name ?? 'Program dihapus' }}</div>
                <div style="font-size:12px; color:{{ $enrollment->isPaidActive() ? 'var(--muted)' : 'var(--danger)' }}; margin-top:4px;">
                    @if($enrollment->paid_expires_at)
                        Akses s.d. {{ $enrollment->paid_expires_at->format('d M Y') }}
                    @else
                        Tanpa batas waktu
                    @endif
                </div>
                @if($enrollment->plan)
                    <a href="{{ route('admin.plans.index') }}" style="font-size:12px; color:var(--primary); display:inline-block; margin-top:10px;">
                        Kelola program <i class="fas fa-arrow-right" style="font-size:10px;"></i>
                    </a>
                @endif
            @else
                <p style="font-size:13px; color:var(--danger);">Belum terdaftar di program kolektif.</p>
            @endif
            <p style="font-size:11.5px; color:var(--muted); line-height:1.6; margin-top:12px;">
                Kelas, tryout, dan kelas online akun ini diatur dengan memilih program tersebut di masing-masing form konten.
            </p>
        </div>
    </div>

    <div style="display:flex; flex-direction:column; gap:16px; min-width:0;">
        <div class="card">
            <div style="font-size:13px; font-weight:800; margin-bottom:14px;">Rekap Peserta Tryout</div>
            <div style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse; font-size:13px;">
                    <thead>
                        <tr style="text-align:left; color:var(--muted); border-bottom:1.5px solid var(--border);">
                            <th style="padding:10px 8px;">Peserta</th>
                            <th style="padding:10px 8px; text-align:center;">Pengerjaan</th>
                            <th style="padding:10px 8px; text-align:center;">Rata-rata</th>
                            <th style="padding:10px 8px; text-align:center;">Terbaik</th>
                            <th style="padding:10px 8px;">Terakhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($participants as $row)
                        <tr style="border-bottom:1px solid var(--border);">
                            <td style="padding:11px 8px; font-weight:700;">
                                @if($row->participant_name)
                                    <a href="{{ route('admin.collective-accounts.show', [$account, 'peserta' => $row->participant_name]) }}" style="color:inherit;">{{ $row->participant_name }}</a>
                                @else
                                    <span style="color:var(--muted); font-weight:400;">(tanpa nama)</span>
                                @endif
                            </td>
                            <td style="padding:11px 8px; text-align:center;">{{ $row->attempts_count }}</td>
                            <td style="padding:11px 8px; text-align:center;">{{ $formatScore($row->avg_score) }}</td>
                            <td style="padding:11px 8px; text-align:center; font-weight:800; color:var(--primary);">{{ $formatScore($row->best_score) }}</td>
                            <td style="padding:11px 8px; color:var(--muted);">{{ \Illuminate\Support\Carbon::parse($row->last_submitted_at)->format('d M Y H:i') }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="5" style="padding:30px 10px; text-align:center; color:var(--muted);">Belum ada peserta yang mengerjakan tryout.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:14px;">
                <div style="font-size:13px; font-weight:800;">Riwayat Tryout</div>
                <form method="GET" style="display:flex; gap:8px;">
                    <input type="search" name="peserta" value="{{ $participant }}" class="form-control" style="min-width:200px;" placeholder="Cari nama peserta...">
                    <button class="btn btn-outline btn-sm" type="submit"><i class="fas fa-search"></i></button>
                </form>
            </div>
            <div style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse; font-size:13px;">
                    <thead>
                        <tr style="text-align:left; color:var(--muted); border-bottom:1.5px solid var(--border);">
                            <th style="padding:10px 8px;">Peserta</th>
                            <th style="padding:10px 8px;">Tryout</th>
                            <th style="padding:10px 8px; text-align:center;">Skor</th>
                            <th style="padding:10px 8px; text-align:center;">B / S / K</th>
                            <th style="padding:10px 8px;">Selesai</th>
                            <th style="padding:10px 8px; text-align:right;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($attempts as $attempt)
                        <tr style="border-bottom:1px solid var(--border);">
                            <td style="padding:11px 8px; font-weight:700;">{{ $attempt->participant_name ?: '-' }}</td>
                            <td style="padding:11px 8px;">{{ $attempt->tryout->title ?? 'Tryout dihapus' }}</td>
                            <td style="padding:11px 8px; text-align:center; font-weight:800; color:var(--primary);">{{ $formatScore($attempt->score) }}</td>
                            <td style="padding:11px 8px; text-align:center; color:var(--muted);">
                                <span style="color:#10B981; font-weight:700;">{{ $attempt->correct_count }}</span> /
                                <span style="color:#EF4444; font-weight:700;">{{ $attempt->wrong_count }}</span> /
                                {{ $attempt->empty_count }}
                            </td>
                            <td style="padding:11px 8px; color:var(--muted);">{{ $attempt->submitted_at?->format('d M Y H:i') }}</td>
                            <td style="padding:11px 8px; text-align:right;">
                                <a href="{{ route('admin.tryout-results.show', $attempt) }}" class="btn btn-outline btn-sm" title="Detail"><i class="fas fa-eye"></i></a>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" style="padding:30px 10px; text-align:center; color:var(--muted);">
                            {{ $participant !== '' ? 'Tidak ada hasil untuk peserta tersebut.' : 'Belum ada riwayat tryout.' }}
                        </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($attempts->hasPages())
                <div style="margin-top:16px;">{{ $attempts->links() }}</div>
            @endif
        </div>
    </div>
</div>

@push('styles')
<style>
@media (max-width: 900px) {
    .collective-grid { grid-template-columns:1fr !important; }
}
</style>
@endpush
@endsection
