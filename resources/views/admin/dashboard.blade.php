@extends('layouts.app')
@section('title', 'Dashboard Admin')
@section('page-title', 'Dashboard')

@section('content')
<section class="card p-4 mb-4" style="border-left: 4px solid var(--mbkm-primary);">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge {{ $pengajuan_pending > 0 ? 'badge-yellow' : 'badge-green' }}">
                    {{ $pengajuan_pending > 0 ? 'Perlu Tindakan' : 'Semua Terverifikasi' }}
                </span>
                <span class="text-muted small">Work Queue Pengajuan</span>
            </div>
            <h2 class="h5 fw-bold mb-0 text-dark">
                {{ $pengajuan_pending }} pengajuan magang menunggu pemeriksaan
            </h2>
        </div>
        <a href="{{ route('admin.pengajuan.index') }}" class="btn btn-primary">
            <i class="bi bi-file-earmark-text me-1"></i>Buka Daftar Pengajuan
        </a>
    </div>
</section>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card purple">
            <div class="stat-label">Total Mahasiswa</div>
            <div class="stat-value">{{ $total_mahasiswa }}</div>
            <i class="bi bi-people stat-icon" aria-hidden="true"></i>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card teal">
            <div class="stat-label">Total Mitra</div>
            <div class="stat-value">{{ $total_mitra }}</div>
            <i class="bi bi-building stat-icon" aria-hidden="true"></i>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card blue">
            <div class="stat-label">Total Pengajuan</div>
            <div class="stat-value">{{ $total_pengajuan }}</div>
            <i class="bi bi-file-earmark-text stat-icon" aria-hidden="true"></i>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card pink">
            <div class="stat-label">Sedang Berjalan</div>
            <div class="stat-value">{{ $pengajuan_berjalan }}</div>
            <i class="bi bi-play-circle stat-icon" aria-hidden="true"></i>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-md-7">
        <div class="card p-4 h-100">
            <h6 class="fw-bold mb-3 d-flex align-items-center gap-2 text-dark">
                <i class="bi bi-bar-chart-line text-primary"></i>
                <span>Ringkasan Pengajuan & Akademik</span>
            </h6>
            <table class="table align-middle">
                <tbody>
                    <tr>
                        <td class="text-muted">Total Pengajuan Masuk</td>
                        <td class="text-end fw-bold">{{ $total_pengajuan }}</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Magang Sedang Berjalan</td>
                        <td class="text-end fw-bold text-primary">{{ $pengajuan_berjalan }}</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Magang Telah Selesai</td>
                        <td class="text-end fw-bold text-success">{{ $pengajuan_selesai }}</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Dosen Pembimbing Terdaftar</td>
                        <td class="text-end fw-bold">{{ $total_dosen }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <div class="col-md-5">
        <div class="card p-4 h-100">
            <h6 class="fw-bold mb-3 d-flex align-items-center gap-2 text-dark">
                <i class="bi bi-lightning-charge text-warning"></i>
                <span>Aksi Cepat Manajemen</span>
            </h6>
            <div class="d-grid gap-2">
                <a href="{{ route('admin.sk-kolektif.penempatan') }}" class="btn btn-outline-primary justify-content-start">
                    <i class="bi bi-person-check me-2"></i>Penempatan & Plotting Magang
                </a>
                <a href="{{ route('admin.mitra.index') }}" class="btn btn-outline-primary justify-content-start">
                    <i class="bi bi-building me-2"></i>Kelola Data Mitra & MOU
                </a>
                <a href="{{ route('admin.rekapitulasi-nilai.index') }}" class="btn btn-outline-primary justify-content-start">
                    <i class="bi bi-clipboard-data me-2"></i>Rekapitulasi Nilai Akhir
                </a>
                <a href="{{ route('admin.laporan.index') }}" class="btn btn-outline-primary justify-content-start">
                    <i class="bi bi-file-earmark-bar-graph me-2"></i>Laporan & Rekap Magang
                </a>
            </div>
        </div>
    </div>
</div>
@endsection
