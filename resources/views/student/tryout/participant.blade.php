@extends('layouts.student')

@section('title', 'Data Peserta — ' . $tryout->title)
@php $subtitle = 'Isi nama peserta sebelum mulai tryout.'; @endphp

@section('content')

<div style="margin-bottom:8px;">
    <a href="{{ route('student.tryout.index') }}" style="font-size:13px; color:var(--text-muted); text-decoration:none;">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Tryout
    </a>
</div>

<div style="max-width:520px; margin:12px auto 0;">
    <div class="card">
        <div style="display:flex; align-items:flex-start; gap:14px; margin-bottom:18px;">
            <div style="width:42px; height:42px; border-radius:12px; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                <i class="fas fa-user-pen"></i>
            </div>
            <div>
                <h2 style="font-size:18px; font-weight:800; line-height:1.3;">{{ $tryout->title }}</h2>
                <p style="font-size:13px; color:var(--text-muted); margin-top:4px; line-height:1.6;">
                    Akun ini dipakai bersama. Tulis nama kamu supaya hasil tryout tercatat atas namamu sendiri.
                </p>
            </div>
        </div>

        <div style="display:flex; gap:16px; flex-wrap:wrap; font-size:12.5px; color:var(--text-muted); margin-bottom:18px;">
            <span><i class="far fa-clock"></i> {{ $tryout->duration_minutes }} menit</span>
            <span><i class="fas fa-list-ol"></i> {{ $tryout->questions->count() }} soal</span>
        </div>

        <form method="POST" action="{{ route('student.tryout.participant', $tryout->id) }}">
            @csrf
            <div style="margin-bottom:16px;">
                <label for="participant_name" style="font-size:13px; font-weight:600; display:block; margin-bottom:6px;">
                    Nama Peserta <span style="color:#EF4444;">*</span>
                </label>
                <input type="text" id="participant_name" name="participant_name" class="form-control"
                       value="{{ old('participant_name', $participantName) }}" maxlength="100" required autofocus
                       placeholder="Contoh: Budi Santoso (No. absen 7)">
                @error('participant_name')
                    <div style="font-size:12px; color:#EF4444; margin-top:4px;">{{ $message }}</div>
                @enderror
                <div style="font-size:11.5px; color:var(--text-muted); margin-top:6px;">
                    Tambahkan nomor absen bila ada nama yang sama di kelasmu.
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%; justify-content:center;">
                <i class="fas fa-play"></i> Mulai Tryout
            </button>
        </form>
    </div>
</div>

@endsection
