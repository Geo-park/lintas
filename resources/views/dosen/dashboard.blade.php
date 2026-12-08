@extends('layouts.app')
@section('title', 'Dashboard Dosen')
@section('page-title', 'Dashboard')

@section('content')
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="stat-card purple">
            <div class="stat-label">Mahasiswa Bimbingan</div>
            <div class="stat-value">{{ $bimbingans->count() }}</div>
            <i class="bi bi-mortarboard stat-icon" aria-hidden="true"></i>
        </div>
    </div>
    <div class="col-md-6">
        <div class="stat-card pink">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-label">Diary Magang Menunggu Validasi</div>
                    <div class="stat-value">{{ $logbookPending }}</div>
                </div>
                <a class="btn btn-outline-primary btn-sm" href="{{ route('dosen.logbook.index') }}">
                    <i class="bi bi-journal-check me-1"></i>Periksa Diary Magang
                </a>
            </div>
            <i class="bi bi-clock-history stat-icon" aria-hidden="true"></i>
        </div>
    </div>
</div>

<div class="card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0 text-dark">Daftar Mahasiswa Bimbingan</h6>
        <span class="badge badge-blue">{{ $bimbingans->count() }} Mahasiswa</span>
    </div>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Daftar mahasiswa" data-visible-rows="4">
        <table class="table align-middle dashboard-dosen">
            <thead>
                <tr>
                    <th class="align-top">Mahasiswa</th>
                    <th class="align-top">Program Studi</th>
                    <th class="align-top">Instansi</th>
                    <th class="align-top">Tanggal Magang</th>
                    <th class="align-top">Pembimbing Lapangan</th>
                    <th class="align-top">Status</th>
                    <th class="align-top text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bimbingans as $b)
                <tr>
                    <td class="align-top">
                        <div class="fw-bold text-dark">{{ $b->pengajuan->mahasiswa->nama_lengkap ?? '-' }}</div>
                        <div class="text-muted small">{{ $b->pengajuan->mahasiswa->nim ?? '-' }}</div>
                    </td>
                    <td class="align-top">{{ $b->pengajuan->mahasiswa->prodi->nama_prodi ?? '-' }}</td>
                    <td class="align-top">{{ $b->pengajuan->mitra->nama_instansi ?? $b->pengajuan->nama_instansi_manual ?? '-' }}</td>
                    <td class="align-top text-nowrap">{{ $b->pengajuan->tanggal_mulai ?? '-' }} s/d {{ $b->pengajuan->tanggal_selesai ?? '-' }}</td>
                    <td class="align-top">{{ $b->pengajuan->pembimbingLapangan->nama ?? '-' }}</td>
                    <td class="align-top">
                        <span class="badge {{ $b->status === 'aktif' ? 'badge-green' : 'badge-gray' }}">
                            {{ ucwords(str_replace('_', ' ', $b->status)) }}
                        </span>
                    </td>
                    <td class="align-top text-end">
                        <a href="{{ route('dosen.bimbingan.show', $b->pengajuan_id) }}" class="btn btn-sm btn-outline-primary" title="Lihat detail bimbingan">
                            <i class="bi bi-eye me-1"></i>Detail
                        </a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada mahasiswa bimbingan yang ditugaskan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
