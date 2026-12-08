@extends('layouts.app')
@section('page-title', 'Revisi SK Magang')

@section('content')
<div class="card p-4">
    <h5 class="fw-bold mb-3">Revisi Pengajuan SK Magang</h5>
    @if($pengajuan->catatan_admin)
        <div class="alert alert-warning">{{ $pengajuan->catatan_admin }}</div>
    @endif
    <form action="{{ route('mahasiswa.pengajuan.update', $pengajuan) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        <div class="row g-3">
            @foreach(['file' => 'Surat Balasan / Bukti Diterima', 'proposal_magang' => 'Proposal Magang'] as $field => $label)
                @php($dokumen = $lampiran[$field])
                <div class="col-md-6">
                    <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                    <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" type="file"
                           accept="{{ $field === 'file' ? '.pdf,.doc,.docx,.jpg,.jpeg,.png' : '.pdf,.doc,.docx' }}"
                           @required(!$dokumen || in_array($dokumen->status_verifikasi, ['revisi', 'ditolak'], true))>
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @if($dokumen)
                        <div class="form-text">Status berkas: {{ ucfirst($dokumen->status_verifikasi) }}</div>
                        @if($dokumen->catatan)<div class="form-text">{{ $dokumen->catatan }}</div>@endif
                    @endif
                </div>
            @endforeach
            @foreach(['nomor_surat_balasan' => 'Nomor Surat Balasan', 'tanggal_surat_balasan' => 'Tanggal Surat Balasan', 'pic_nama' => 'Nama Pembimbing Lapangan', 'pic_jabatan' => 'Jabatan Pembimbing Lapangan', 'pic_no_hp' => 'Kontak Pembimbing Lapangan', 'pic_email' => 'Email Pembimbing Lapangan'] as $field => $label)
                <div class="col-md-6">
                    <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                    <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}"
                           type="{{ $field === 'tanggal_surat_balasan' ? 'date' : ($field === 'pic_email' ? 'email' : 'text') }}"
                           value="{{ old($field, $pengajuan->{$field}) }}">
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            @endforeach
            <div class="col-12">
                <label class="form-label" for="catatan_mahasiswa">Catatan Tambahan</label>
                <textarea class="form-control @error('catatan_mahasiswa') is-invalid @enderror" id="catatan_mahasiswa" name="catatan_mahasiswa" rows="3">{{ old('catatan_mahasiswa', $pengajuan->catatan_mahasiswa) }}</textarea>
                @error('catatan_mahasiswa')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="d-flex gap-2 mt-4">
            <button class="btn btn-primary" type="submit">Ajukan Ulang</button>
            <a class="btn btn-outline-secondary" href="{{ route('mahasiswa.pengajuan.show', $pengajuan) }}">Kembali</a>
        </div>
    </form>
</div>
@endsection
