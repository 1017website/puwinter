@extends('admin.layouts.app')
@section('title', 'Buat Akun Kolektif')

@section('content')

<div style="max-width:720px;">
    <div class="page-header">
        <div>
            <h2>Buat Akun Kolektif</h2>
            <p>Satu akun login untuk dipakai bersama, langsung terdaftar di program khususnya.</p>
        </div>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('admin.collective-accounts.index') }}" class="btn btn-outline">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('admin.collective-accounts.store') }}">
            @csrf

            @include('admin.collective-accounts._form')

            <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px;">
                <a href="{{ route('admin.collective-accounts.index') }}" class="btn btn-outline">Batal</a>
                <button type="submit" class="btn btn-primary" {{ $plans->isEmpty() ? 'disabled' : '' }}>
                    <i class="fas fa-people-group"></i> Buat Akun Kolektif
                </button>
            </div>
        </form>
    </div>
</div>

@endsection
