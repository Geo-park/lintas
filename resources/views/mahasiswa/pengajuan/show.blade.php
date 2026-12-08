@extends('layouts.app')
@section('title', 'Detail Pengajuan')
@section('page-title', 'Detail Pengajuan')

@section('content')
@php
    $isSuratPengantar = $pengajuan->jenis_pengajuan === 'surat_pengantar';
    $isSkMagang = $pengajuan->jenis_pengajuan === 'surat_keterangan';
    $hasFile = fn($dokumen) => $dokumen && $dokumen->file_path;
    $suratPengantar = $pengajuan->dokumens
        ->where('jenis_dokumen', 'surat_pengantar')
        ->where('status_verifikasi', 'valid')
        ->first();
    $suratKeterangan = $pengajuan->dokumens
        ->where('jenis_dokumen', 'surat_keterangan_magang')
        ->where('status_verifikasi', 'valid')
        ->first();
    $skMagang = $pengajuan->dokumens
        ->where('jenis_dokumen', 'sk_magang')
        ->where('status_verifikasi', 'valid')
        ->first();
    $suratBalasan = $pengajuan->dokumens->where('jenis_dokumen', 'surat_diterima')->first();
    $proposalMagang = $pengajuan->dokumens->where('jenis_dokumen', 'proposal_magang')->first();
    $formatStatus = fn($status) => $status ? ucwords(str_replace('_', ' ', $status)) : '-';
@endphp

<div class="row g-3">
<div class="col-12 col-xl-8">
<div class="card p-4">
    <h6 class="student-card-title mb-3">Informasi Pengajuan</h6>
    <dl class="row g-3 mb-0">
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Jenis Pengajuan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $isSkMagang ? 'SK Magang' : 'Surat Pengantar Magang' }}</dd></div>
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Periode</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->periode->nama_periode ?? '-' }}</dd></div>
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Status</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">@php $badge = ['pending'=>'warning','disetujui'=>'success','revisi'=>'danger','ditolak'=>'danger','berjalan'=>'info','selesai'=>'secondary','dibatalkan'=>'dark']; @endphp
            <span class="badge bg-{{ $badge[$pengajuan->status_pengajuan] ?? 'secondary' }} student-badge">{{ $formatStatus($pengajuan->status_pengajuan) }}</span></dd></div>
        @if(in_array($pengajuan->status_pengajuan, ['pending','revisi'], true))
            <div class="col-12"><dt class="small text-muted fw-normal mb-1">Aksi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">@if($isSkMagang && $pengajuan->status_pengajuan === 'revisi')
                    <a href="{{ route('mahasiswa.pengajuan.edit', $pengajuan) }}" class="btn btn-sm btn-warning mb-2">Revisi Pengajuan</a>
                @endif
                <form action="{{ route('mahasiswa.pengajuan.cancel', $pengajuan->id) }}" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan pengajuan ini?')">
                    @csrf
                    <button class="btn btn-sm btn-outline-danger">Batalkan Pengajuan</button>
                </form></dd></div>
        @endif
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Instansi Tujuan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mitra->nama_instansi ?? $pengajuan->nama_instansi_manual ?? '-' }}</dd></div>
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Jenis Mitra</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $formatStatus($pengajuan->jenis_mitra) }}</dd></div>
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Alamat Instansi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mitra->alamat ?? $pengajuan->alamat_instansi_manual ?? '-' }}</dd></div>
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Kota Instansi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mitra->kota ?? $pengajuan->kota_instansi_manual ?? '-' }}</dd></div>
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Bidang Instansi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mitra->bidang_industri ?? '-' }}</dd></div>
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Email Instansi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mitra->email ?? '-' }}</dd></div>
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Nomor Telepon Instansi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mitra->no_telp ?? '-' }}</dd></div>
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Posisi/Bidang Magang</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->posisi_magang }}</dd></div>
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Tanggal Mulai</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->tanggal_mulai ?? '-' }}</dd></div>
        <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Tanggal Selesai</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->tanggal_selesai ?? '-' }}</dd></div>
        <div class="col-12"><dt class="small text-muted fw-normal mb-1">Rencana/Deskripsi Kegiatan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->deskripsi_kegiatan ?? '-' }}</dd></div>
        @if($isSkMagang)
            <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Nomor Surat Balasan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->nomor_surat_balasan ?? '-' }}</dd></div>
            <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Tanggal Surat Balasan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->tanggal_surat_balasan ?? '-' }}</dd></div>
            <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Pembimbing Lapangan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->pembimbingLapangan->nama ?? $pengajuan->pic_nama ?? $pengajuan->mitra->pembimbing_lapangan_nama ?? '-' }}</dd></div>
            <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Jabatan Pembimbing</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->pembimbingLapangan->jabatan ?? $pengajuan->pic_jabatan ?? $pengajuan->mitra->pembimbing_lapangan_jabatan ?? '-' }}</dd></div>
            <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">No HP Pembimbing</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->pembimbingLapangan->no_hp ?? $pengajuan->pic_no_hp ?? $pengajuan->mitra->pembimbing_lapangan_kontak ?? '-' }}</dd></div>
            <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Email Pembimbing</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->pembimbingLapangan->email ?? $pengajuan->pic_email ?? $pengajuan->mitra->pembimbing_lapangan_email ?? '-' }}</dd></div>
            <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Surat Balasan/Bukti Diterima</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">@if($hasFile($suratBalasan))
                    <a href="{{ route('mahasiswa.dokumen.preview', $suratBalasan->id) }}" target="_blank">Preview</a>
                @else
                    -
                @endif</dd></div>
            <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Proposal Magang</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">@if($hasFile($proposalMagang))
                    <a href="{{ route('mahasiswa.dokumen.preview', $proposalMagang->id) }}" target="_blank">Preview</a>
                @else
                    -
                @endif</dd></div>
        @endif
        @if($pengajuan->catatan_admin)
            <div class="col-12"><dt class="small text-muted fw-normal mb-1">Catatan Admin</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->catatan_admin }}</dd></div>
        @endif
        @if(!$isSuratPengantar)
            <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Status Surat Pengantar</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $formatStatus($pengajuan->status_surat_pengantar ?? 'belum_ada') }}</dd></div>
            <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Status Surat Keterangan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $formatStatus($pengajuan->status_surat_keterangan ?? 'belum_ada') }}</dd></div>
            @if($pengajuan->nomor_surat_balasan || $pengajuan->tanggal_surat_balasan)
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Surat Balasan Instansi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->nomor_surat_balasan ?? '-' }} / {{ $pengajuan->tanggal_surat_balasan ?? '-' }}</dd></div>
            @endif
        @endif
    </dl>
</div>

</div>
<div class="col-12 col-xl-4 d-flex flex-column gap-3">
@if($isSuratPengantar)
    @if($pengajuan->status_pengajuan === 'dibatalkan')
        <div class="alert alert-secondary">Pengajuan ini telah dibatalkan oleh mahasiswa.</div>
    @endif

    @if($pengajuan->status_pengajuan === 'ditolak')
        <div class="alert alert-danger">
            <div class="fw-semibold">Pengajuan ditolak oleh admin.</div>
            @if($pengajuan->catatan_admin)
                <div class="small mt-1">Alasan: {{ $pengajuan->catatan_admin }}</div>
            @endif
        </div>
    @endif

    @if($pengajuan->status_pengajuan === 'revisi')
        <div class="alert alert-warning d-flex justify-content-between align-items-center">
            <div>
                <div class="fw-semibold">Pengajuan perlu direvisi</div>
                <div class="small">Perbaiki data sesuai catatan admin lalu kirim ulang untuk diverifikasi.</div>
                @if($pengajuan->catatan_admin)
                    <div class="small mt-1">Catatan: {{ $pengajuan->catatan_admin }}</div>
                @endif
            </div>
            <a href="{{ route('mahasiswa.pengajuan.edit', $pengajuan->id) }}" class="btn btn-warning">Edit/Revisi Pengajuan</a>
        </div>
    @endif

    <div class="card p-4">
        <h6 class="student-card-title mb-3">Dokumen Surat Pengantar Magang</h6>
        @if($pengajuan->status_pengajuan === 'dibatalkan')
            <p class="text-muted mb-0">Pengajuan ini telah dibatalkan oleh mahasiswa.</p>
        @elseif($pengajuan->status_pengajuan === 'ditolak')
            <p class="text-muted mb-0">Tidak ada dokumen surat karena pengajuan ditolak.</p>
        @elseif($hasFile($suratPengantar))
            <p class="text-muted mb-3">Surat Pengantar Magang sudah diterbitkan oleh admin.</p>
            <a href="{{ route('mahasiswa.dokumen.preview', $suratPengantar->id) }}" target="_blank" class="btn btn-outline-primary">Preview</a>
            <a href="{{ route('mahasiswa.dokumen.download', $suratPengantar->id) }}" class="btn btn-success">Download</a>
        @elseif($pengajuan->status_pengajuan === 'disetujui')
            <p class="text-muted mb-0">Pengajuan sudah disetujui. Surat Pengantar Magang sedang diproses admin.</p>
        @else
            <p class="text-muted mb-0">Surat belum tersedia. Silakan tunggu admin menyetujui dan mengupload surat.</p>
        @endif
    </div>
@elseif($isSkMagang)
    <div class="card p-4">
        <h6 class="student-card-title mb-3">Dokumen Hasil Pengajuan SK Magang</h6>
        <div class="mb-3">
            <div class="fw-semibold">Surat Keterangan Magang</div>
            @if($hasFile($suratKeterangan))
                <a href="{{ route('mahasiswa.dokumen.preview', $suratKeterangan->id) }}" target="_blank" class="btn btn-sm btn-outline-primary mt-2">Preview</a>
                <a href="{{ route('mahasiswa.dokumen.download', $suratKeterangan->id) }}" class="btn btn-sm btn-success mt-2">Download</a>
            @else
                <p class="text-muted mb-0">Dokumen belum tersedia.</p>
            @endif
        </div>
        <div>
            <div class="fw-semibold">SK Magang</div>
            @if($hasFile($skMagang))
                <a href="{{ route('mahasiswa.dokumen.preview', $skMagang->id) }}" target="_blank" class="btn btn-sm btn-outline-primary mt-2">Preview</a>
                <a href="{{ route('mahasiswa.dokumen.download', $skMagang->id) }}" class="btn btn-sm btn-success mt-2">Download</a>
            @else
                <p class="text-muted mb-0">Dokumen belum tersedia.</p>
            @endif
        </div>
    </div>
@else
    <div class="card p-4">
        <h6 class="student-card-title mb-3">Seminar Magang</h6>
        <p class="mb-2">Status seminar: <span class="badge bg-secondary student-badge">{{ $formatStatus($pengajuan->status_seminar ?? 'belum') }}</span></p>
        <a href="{{ route('mahasiswa.seminar.index') }}" class="btn btn-primary">Buka Menu Seminar Magang</a>
    </div>

    @if($pengajuan->bimbingans->count())
    <div class="card p-4">
        <h6 class="student-card-title mb-3">Dosen Pembimbing</h6>
        @foreach($pengajuan->bimbingans as $b)
        <p class="mb-0">{{ $b->dosen->nama_dosen ?? '-' }}</p>
        @endforeach
    </div>
    @endif

    <div class="card p-4">
        <h6 class="student-card-title mb-3">Riwayat Status</h6>
        @forelse($pengajuan->statusHistories as $s)
        <div class="border-bottom pb-2 mb-2">
            <span class="badge bg-secondary student-badge">{{ $formatStatus($s->status) }}</span>
            <small class="text-muted ms-2">{{ $s->created_at->format('d M Y') }}</small>
            @if($s->keterangan)<p class="mb-0 mt-1 small">{{ $s->keterangan }}</p>@endif
        </div>
        @empty
        <p class="text-muted">Belum ada riwayat</p>
        @endforelse
    </div>
@endif
</div>
</div>
@endsection
