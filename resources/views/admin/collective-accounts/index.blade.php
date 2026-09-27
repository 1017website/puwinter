@extends('admin.layouts.app')
@section('title', 'Akun Kolektif')

@section('content')
<div class="page-header">
    <div>
        <h2>Akun Kolektif</h2>
        <p>1 akun dipakai bersama (mis. 1 kelas di sekolah) dan hanya bisa mengakses program khususnya.</p>
    </div>
    <div style="display:flex; gap:8px;">
        <a href="{{ route('admin.collective-accounts.create') }}" class="btn btn-primary">
            <i class="fas fa-plus"></i> Buat Akun Kolektif
        </a>
    </div>
</div>

<div class="stats-grid" style="grid-template-columns:repeat(3,1fr); margin-bottom:20px;">
    <div class="stat-card">
        <div class="stat-icon" style="background:#E0F2FE;color:#0369A1;"><i class="fas fa-people-group"></i></div>
        <div><div class="stat-value">{{ number_format($stats['accounts']) }}</div><div class="stat-label">Total Akun Kolektif</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#ECFDF5;color:#059669;"><i class="fas fa-circle-check"></i></div>
        <div><div class="stat-value">{{ number_format($stats['active']) }}</div><div class="stat-label">Akses Aktif</div></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:#FFF7ED;color:#EA580C;"><i class="fas fa-clipboard-check"></i></div>
        <div><div class="stat-value">{{ number_format($stats['attempts']) }}</div><div class="stat-label">Pengerjaan Tryout</div></div>
    </div>
</div>

@if($plans->isEmpty())
<div class="card" style="margin-bottom:20px; border-left:4px solid var(--warning, #F59E0B);">
    <div style="font-size:13px; line-height:1.6;">
        <strong>Belum ada program khusus kolektif.</strong>
        Buat program di menu <a href="{{ route('admin.plans.index') }}" style="color:var(--primary); font-weight:700;">Program</a>
        lalu centang <em>Khusus Akun Kolektif</em>. Kelas, tryout, dan kelas online untuk akun kolektif ditempelkan ke program tersebut.
    </div>
</div>
@endif

<div class="card">
    <form method="GET" style="display:flex; gap:8px; margin-bottom:16px; flex-wrap:wrap;">
        <input type="search" name="search" value="{{ request('search') }}" class="form-control" style="flex:1; min-width:200px;" placeholder="Cari nama akun, email, atau sekolah...">
        <select name="plan_id" class="form-control" style="width:auto; min-width:200px;">
            <option value="">Semua program</option>
            @foreach($plans as $plan)
                <option value="{{ $plan->id }}" {{ (string) request('plan_id') === (string) $plan->id ? 'selected' : '' }}>{{ $plan->name }}</option>
            @endforeach
        </select>
        <button class="btn btn-outline" type="submit"><i class="fas fa-search"></i> Cari</button>
    </form>

    <div style="overflow-x:auto;">
        <table style="width:100%; border-collapse:collapse; font-size:13px;">
            <thead>
                <tr style="text-align:left; color:var(--muted); border-bottom:1.5px solid var(--border);">
                    <th style="padding:10px 8px;">Akun</th>
                    <th style="padding:10px 8px;">Sekolah / Kelas</th>
                    <th style="padding:10px 8px;">Program</th>
                    <th style="padding:10px 8px; text-align:center;">Tryout</th>
                    <th style="padding:10px 8px;">Status</th>
                    <th style="padding:10px 8px; text-align:right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($accounts as $account)
                @php
                    $enrollment = $account->programEnrollments->first(fn ($e) => $e->plan?->is_collective)
                        ?? $account->programEnrollments->first();
                    $hasAccess = $account->is_active && $enrollment?->isPaidActive();
                @endphp
                <tr style="border-bottom:1px solid var(--border);">
                    <td style="padding:13px 8px;">
                        <div style="font-weight:700;">{{ $account->name }}</div>
                        <div style="font-size:11.5px; color:var(--muted);">{{ $account->email }}</div>
                    </td>
                    <td style="padding:13px 8px; color:var(--muted);">
                        {{ $account->school ?: '-' }}
                        <div style="font-size:11px;">{{ $grades[$account->grade_id] ?? 'Semua kelas' }}</div>
                    </td>
                    <td style="padding:13px 8px;">
                        @if($enrollment)
                            <div style="font-weight:600;">{{ $enrollment->plan->name ?? 'Program dihapus' }}</div>
                            @if($enrollment->paid_expires_at)
                                <div style="font-size:11px; color:{{ $enrollment->isPaidActive() ? 'var(--muted)' : 'var(--danger)' }};">
                                    s.d. {{ $enrollment->paid_expires_at->format('d M Y') }}
                                </div>
                            @endif
                        @else
                            <span style="color:var(--danger);">Belum ada program</span>
                        @endif
                    </td>
                    <td style="padding:13px 8px; text-align:center; font-weight:800;">{{ number_format($account->tryout_attempts_count) }}</td>
                    <td style="padding:13px 8px;">
                        @if(!$account->is_active)
                            <span class="badge badge-danger">Nonaktif</span>
                        @elseif(!$hasAccess)
                            <span class="badge badge-warning">Akses berakhir</span>
                        @else
                            <span class="badge badge-success">Aktif</span>
                        @endif
                    </td>
                    <td style="padding:13px 8px; text-align:right; white-space:nowrap;">
                        <a href="{{ route('admin.collective-accounts.show', $account) }}" class="btn btn-outline btn-sm" title="Detail"><i class="fas fa-eye"></i></a>
                        <a href="{{ route('admin.collective-accounts.edit', $account) }}" class="btn btn-outline btn-sm" title="Edit"><i class="fas fa-pen"></i></a>
                        <form method="POST" action="{{ route('admin.collective-accounts.toggle-active', $account) }}" style="display:inline;"
                              onsubmit="return {{ $account->is_active ? "confirm('Nonaktifkan akun ini? Semua perangkat yang sedang login akan dikeluarkan.')" : 'true' }}">
                            @csrf @method('PATCH')
                            <button type="submit" class="btn btn-sm {{ $account->is_active ? 'btn-danger' : 'btn-primary' }}" title="{{ $account->is_active ? 'Nonaktifkan' : 'Aktifkan' }}">
                                <i class="fas {{ $account->is_active ? 'fa-toggle-off' : 'fa-toggle-on' }}"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" style="padding:40px 10px; text-align:center; color:var(--muted);">Belum ada akun kolektif.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($accounts->hasPages())
        <div style="margin-top:16px;">{{ $accounts->links() }}</div>
    @endif
</div>
@endsection
