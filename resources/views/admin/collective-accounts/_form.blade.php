{{-- Form akun kolektif (dipakai create & edit). Variabel: $account, $enrollment, $plans, $grades --}}
@php
    $isEdit = $account->exists;
    $selectedPlanId = (string) old('plan_id', $enrollment?->plan_id);
    $expiresAt = old('expires_at', $enrollment?->paid_expires_at?->format('Y-m-d'));
@endphp

@if($plans->isEmpty())
<div style="background:#FFFBEB; border:1px solid #FCD34D; color:#92400E; border-radius:8px; padding:12px 14px; font-size:13px; margin-bottom:16px; line-height:1.6;">
    <i class="fas fa-triangle-exclamation"></i>
    Belum ada program khusus kolektif. Buat dulu di menu
    <a href="{{ route('admin.plans.index') }}" style="color:inherit; font-weight:700;">Program</a>
    dengan mencentang <em>Khusus Akun Kolektif</em>.
</div>
@endif

<div style="font-size:13px; font-weight:700; color:var(--muted); text-transform:uppercase; letter-spacing:0.5px; margin-bottom:14px; padding-bottom:8px; border-bottom:1px solid var(--border);">
    Informasi Login
</div>

<div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
    <div class="form-group" style="grid-column:span 2;">
        <label>Nama Akun <span style="color:red;">*</span></label>
        <input type="text" name="name" value="{{ old('name', $account->name) }}"
               class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}" required
               placeholder="Contoh: SMAN 1 Bandung - Kelas 10">
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="form-group">
        <label>Email Login <span style="color:red;">*</span></label>
        <input type="email" name="email" value="{{ old('email', $account->email) }}"
               class="form-control {{ $errors->has('email') ? 'is-invalid' : '' }}" required
               placeholder="kelas10.sman1bdg@puwinter.id" autocomplete="off">
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="form-group">
        <label>Password {!! $isEdit ? '<span style="font-weight:400; color:var(--muted);">(kosongkan jika tidak diganti)</span>' : '<span style="color:red;">*</span>' !!}</label>
        <input type="password" name="password"
               class="form-control {{ $errors->has('password') ? 'is-invalid' : '' }}"
               placeholder="Min. 8 karakter" autocomplete="new-password" {{ $isEdit ? '' : 'required' }}>
        @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
        @if($isEdit)
            <div style="font-size:11px; color:var(--muted); margin-top:4px;">Mengganti password akan mengeluarkan semua perangkat yang sedang login.</div>
        @endif
    </div>

    <div class="form-group">
        <label>No. HP Penanggung Jawab</label>
        <input type="tel" name="phone" value="{{ old('phone', $account->phone) }}"
               class="form-control {{ $errors->has('phone') ? 'is-invalid' : '' }}" placeholder="08xx..." maxlength="20">
        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="form-group">
        <label>Status Akun</label>
        <div style="display:flex; align-items:center; gap:10px; padding-top:8px;">
            <label style="display:flex; align-items:center; gap:8px; font-size:13.5px; cursor:pointer; font-weight:400;">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" {{ old('is_active', $account->is_active ?? true) ? 'checked' : '' }}
                       style="width:16px; height:16px; accent-color:var(--primary);">
                Akun Aktif
            </label>
        </div>
    </div>
</div>

<div style="font-size:13px; font-weight:700; color:var(--muted); text-transform:uppercase; letter-spacing:0.5px; margin:20px 0 14px; padding-bottom:8px; border-bottom:1px solid var(--border);">
    Program Khusus
</div>

<div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
    <div class="form-group">
        <label>Program <span style="color:red;">*</span></label>
        <select name="plan_id" class="form-control {{ $errors->has('plan_id') ? 'is-invalid' : '' }}" required>
            <option value="">Pilih program kolektif</option>
            @foreach($plans as $plan)
                <option value="{{ $plan->id }}" {{ $selectedPlanId === (string) $plan->id ? 'selected' : '' }}>
                    {{ $plan->name }}{{ $plan->is_active ? '' : ' (nonaktif)' }}
                </option>
            @endforeach
        </select>
        @error('plan_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="form-group">
        <label>Akses Berlaku Sampai</label>
        <input type="date" name="expires_at" value="{{ $expiresAt }}"
               class="form-control {{ $errors->has('expires_at') ? 'is-invalid' : '' }}">
        @error('expires_at') <div class="invalid-feedback">{{ $message }}</div> @enderror
        <div style="font-size:11px; color:var(--muted); margin-top:4px;">Kosongkan untuk mengikuti tanggal selesai / durasi program.</div>
    </div>
</div>

<div style="font-size:13px; font-weight:700; color:var(--muted); text-transform:uppercase; letter-spacing:0.5px; margin:20px 0 14px; padding-bottom:8px; border-bottom:1px solid var(--border);">
    Informasi Sekolah
</div>

<div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
    <div class="form-group" style="grid-column:span 2;">
        <label>Nama Sekolah</label>
        <input type="text" name="school" value="{{ old('school', $account->school) }}" class="form-control" placeholder="SMA Negeri...">
    </div>
    <div class="form-group">
        <label>Kota</label>
        <input type="text" name="city" value="{{ old('city', $account->city) }}" class="form-control">
    </div>
    <div class="form-group">
        <label>Provinsi</label>
        <input type="text" name="province" value="{{ old('province', $account->province) }}" class="form-control">
    </div>
    <div class="form-group">
        <label>Kelas</label>
        <select name="grade_id" class="form-control {{ $errors->has('grade_id') ? 'is-invalid' : '' }}">
            <option value="">Semua kelas</option>
            @foreach($grades as $grade)
                <option value="{{ $grade->id }}" {{ (string) old('grade_id', $account->grade_id) === (string) $grade->id ? 'selected' : '' }}>{{ $grade->name }}</option>
            @endforeach
        </select>
        @error('grade_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
        <div style="font-size:11px; color:var(--muted); margin-top:4px;">Konten berkelas lain tetap tertutup walau ada di program.</div>
    </div>
</div>
