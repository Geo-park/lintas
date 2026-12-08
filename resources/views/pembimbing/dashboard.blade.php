@extends('layouts.app')
@section('title', 'Dashboard Pembimbing Lapangan')
@section('page-title', 'Dashboard')

@section('content')
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card purple">
            <div class="stat-label">Total Mahasiswa Binaan</div>
            <div class="stat-value">{{ $pengajuans->count() }}</div>
            <i class="bi bi-people stat-icon" aria-hidden="true"></i>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card teal">
            <div class="stat-label">Magang Sedang Aktif</div>
            <div class="stat-value">{{ $pengajuans->where('status_pengajuan', 'berjalan')->count() }}</div>
            <i class="bi bi-play-circle stat-icon" aria-hidden="true"></i>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card blue">
            <div class="stat-label">Instansi / Mitra</div>
            <div class="fw-bold fs-5 text-truncate text-dark mt-1" title="{{ $pembimbing->mitra->nama_instansi ?? $pembimbing->instansi ?? '-' }}">
                {{ $pembimbing->mitra->nama_instansi ?? $pembimbing->instansi ?? '-' }}
            </div>
            <i class="bi bi-building stat-icon" aria-hidden="true"></i>
        </div>
    </div>
</div>

<div class="card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0 text-dark">Daftar Mahasiswa Binaan</h6>
        <a href="{{ route('pembimbing.mahasiswa.index') }}" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-people me-1"></i>Lihat Semua
        </a>
    </div>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Daftar mahasiswa binaan" data-visible-rows="4">
        <table class="table align-middle dashboard-pembimbing">
            <thead>
                <tr>
                    <th class="align-top">Mahasiswa</th>
                    <th class="align-top">NIM</th>
                    <th class="align-top">Program Studi</th>
                    <th class="align-top">Dosen Pembimbing</th>
                    <th class="align-top">Mitra/Instansi</th>
                    <th class="align-top">Tanggal Magang</th>
                    <th class="align-top">Status</th>
                    <th class="align-top text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pengajuans as $p)
                    <tr>
                        <td class="align-top fw-bold text-dark">{{ $p->mahasiswa->nama_lengkap ?? '-' }}</td>
                        <td class="align-top">{{ $p->mahasiswa->nim ?? '-' }}</td>
                        <td class="align-top">{{ $p->mahasiswa->prodi->nama_prodi ?? '-' }}</td>
                        <td class="align-top">{{ $p->bimbingans->first()?->dosen?->nama_dosen ?? '-' }}</td>
                        <td class="align-top">{{ $p->mitra->nama_instansi ?? '-' }}</td>
                        <td class="align-top text-nowrap">{{ $p->tanggal_mulai ?? '-' }} s/d {{ $p->tanggal_selesai ?? '-' }}</td>
                        <td class="align-top">
                            <span class="badge {{ $p->status_pengajuan === 'berjalan' ? 'badge-green' : 'badge-gray' }}">
                                {{ $p->status_pengajuan === 'berjalan' ? 'Aktif' : 'Selesai' }}
                            </span>
                        </td>
                        <td class="align-top text-end">
                            <a href="{{ route('pembimbing.mahasiswa.show', $p->id) }}" class="btn btn-sm btn-outline-primary" title="Lihat detail mahasiswa binaan">
                                <i class="bi bi-eye me-1"></i>Detail
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">Belum ada mahasiswa binaan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
