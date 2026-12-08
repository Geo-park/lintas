@extends('layouts.app')
@section('title', 'Dashboard Mitra')
@section('page-title', 'Dashboard')

@section('content')
@if(!auth()->user()->mitraUser?->mitra_id)
    <div class="alert alert-info">
        <i class="bi bi-info-circle me-2"></i>Hubungi admin untuk menghubungkan akun ini dengan instansi Mitra Anda.
    </div>
@else
@php
    $penempatan = $pengajuans->where('jenis_pengajuan', 'surat_keterangan')->whereIn('status_pengajuan', ['berjalan', 'selesai']);
    $aktifCount = $penempatan->where('status_pengajuan', 'berjalan')->count();
    $selesaiCount = $penempatan->where('status_pengajuan', 'selesai')->count();
@endphp

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card purple">
            <div class="stat-label">Total Mahasiswa Magang</div>
            <div class="stat-value">{{ $penempatan->count() }}</div>
            <i class="bi bi-people stat-icon" aria-hidden="true"></i>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card teal">
            <div class="stat-label">Sedang Aktif Berjalan</div>
            <div class="stat-value">{{ $aktifCount }}</div>
            <i class="bi bi-play-circle stat-icon" aria-hidden="true"></i>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card blue">
            <div class="stat-label">Telah Selesai</div>
            <div class="stat-value">{{ $selesaiCount }}</div>
            <i class="bi bi-check2-circle stat-icon" aria-hidden="true"></i>
        </div>
    </div>
</div>

<div class="card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0 text-dark">Daftar Penempatan Mahasiswa Magang</h6>
        <span class="badge badge-blue">{{ $penempatan->count() }} Penempatan</span>
    </div>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Daftar mahasiswa magang" data-visible-rows="4">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th class="align-top">Mahasiswa</th>
                    <th class="align-top">Posisi</th>
                    <th class="align-top">Tanggal Mulai</th>
                    <th class="align-top">Tanggal Selesai</th>
                    <th class="align-top">Status</th>
                    <th class="align-top text-end">Aksi Penilaian</th>
                </tr>
            </thead>
            <tbody>
                @forelse($penempatan as $p)
                <tr>
                    <td class="align-top">
                        <div class="fw-bold text-dark">{{ $p->mahasiswa->nama_lengkap ?? '-' }}</div>
                        <div class="text-muted small">{{ $p->mahasiswa->nim ?? '-' }}</div>
                    </td>
                    <td class="align-top">{{ $p->posisi_magang }}</td>
                    <td class="align-top text-nowrap">{{ $p->tanggal_mulai }}</td>
                    <td class="align-top text-nowrap">{{ $p->tanggal_selesai }}</td>
                    <td class="align-top">
                        <span class="badge {{ $p->status_pengajuan === 'berjalan' ? 'badge-green' : 'badge-gray' }}">
                            {{ ucfirst($p->status_pengajuan) }}
                        </span>
                    </td>
                    <td class="align-top text-end">
                        @if($p->hasValidSeminar())
                            <a href="{{ route('mitra.penilaian.create', $p->id) }}" class="btn btn-sm btn-outline-warning">
                                <i class="bi bi-pencil-square me-1"></i>Beri Nilai
                            </a>
                        @else
                            <span class="text-muted small">Menunggu seminar</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada penempatan mahasiswa magang.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
