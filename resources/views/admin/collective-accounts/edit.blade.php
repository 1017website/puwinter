@extends('admin.layouts.app')
@section('title', 'Edit Akun Kolektif')

@section('content')

<div style="max-width:720px;">
    <div class="page-header">
        <div>
            <h2>Edit Akun Kolektif</h2>
            <p>{{ $account->name }}</p>
        </div>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('admin.collective-accounts.show', $account) }}" class="btn btn-outline">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('admin.collective-accounts.update', $account) }}">
            @csrf @method('PUT')

            @include('admin.collective-accounts._form')

            <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px;">
                <a href="{{ route('admin.collective-accounts.show', $account) }}" class="btn btn-outline">Batal</a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

@endsection
