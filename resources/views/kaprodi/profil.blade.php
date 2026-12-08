@extends('layouts.app')
@section('page-title', 'Edit Profil Kaprodi')

@section('content')
<div class="card p-4" style="max-width: 780px;">
    <h5 class="fw-bold mb-3">Profil Kaprodi {{ $prodi->nama_prodi }}</h5>
    <form method="POST" action="{{ route('kaprodi.profil.update') }}">
        @csrf
        @method('PUT')
        <div class="row g-3">
            @foreach(['name' => 'Nama dan Gelar', 'nip' => 'NIP', 'email' => 'Email Login'] as $field => $label)
                <div class="col-md-6">
                    <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                    <input id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}"
                           class="form-control @error($field) is-invalid @enderror"
                           @if($field === 'nip') inputmode="numeric" pattern="[0-9]{18}" maxlength="18" @endif
                           value="{{ old($field, $field === 'nip' ? $prodi->kaprodi_nip : ($field === 'name' ? $prodi->kaprodi_nama ?: $user->name : $user->email)) }}" required>
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            @endforeach
        </div>
        <hr>
        <p class="text-muted small">Kata sandi saat ini diperlukan saat mengganti email login atau kata sandi.</p>
        <div class="row g-3">
            @foreach(['current_password' => 'Kata Sandi Saat Ini', 'password' => 'Kata Sandi Baru', 'password_confirmation' => 'Ulangi Kata Sandi Baru'] as $field => $label)
                <div class="col-md-4">
                    <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                    <input id="{{ $field }}" name="{{ $field }}" type="password" class="form-control @error($field) is-invalid @enderror"
                           autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}">
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            @endforeach
        </div>
        <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            <a href="{{ route('profile.show') }}" class="btn btn-outline-secondary">Kembali</a>
        </div>
    </form>
</div>
@endsection
