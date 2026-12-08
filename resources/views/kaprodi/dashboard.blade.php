@extends('layouts.app')

@section('page-title', 'Dashboard Kaprodi')

@section('content')
<div class="container-fluid py-3">
    <!-- Header Welcome Banner -->
    <div class="card mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%); color: white; border-radius: 12px;">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div>
                    <h3 class="fw-bold mb-1">Selamat Datang, {{ auth()->user()->name }}</h3>
                    <p class="mb-0 opacity-90">Ketua Program Studi {{ $prodi->nama_prodi }} | Portal Persetujuan Surat Resmi LINTAS</p>
                </div>
                <div>
                    <a href="{{ route('kaprodi.persetujuan.index') }}" class="btn btn-light text-primary fw-semibold shadow-sm px-4 py-2">
                        <i class="bi bi-inbox me-2"></i> Periksa Antrean Surat
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Stat Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm" style="border-radius: 12px; background: #FFFAF2;">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted fw-semibold small">Menunggu Persetujuan</span>
                        <div class="badge bg-warning text-dark p-2 rounded-circle">
                            <i class="bi bi-clock-history fs-5"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-dark mb-1">{{ $stats['pending_approval'] }}</h3>
                    <small class="text-muted">Permohonan surat mahasiswa</small>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm" style="border-radius: 12px; background: #FFFAF2;">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted fw-semibold small">Telah Disetujui</span>
                        <div class="badge bg-primary text-white p-2 rounded-circle">
                            <i class="bi bi-check2-circle fs-5"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-primary mb-1">{{ $stats['approved_letters'] }}</h3>
                    @if(config('infor_arsip.enabled', false))
                        <small class="text-muted">Menunggu stempel Infor-Arsip</small>
                    @else
                        <small class="text-muted">Disetujui Kaprodi (Infor-Arsip nonaktif)</small>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm" style="border-radius: 12px; background: #FFFAF2;">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted fw-semibold small">Resmi Terbit</span>
                        <div class="badge bg-success text-white p-2 rounded-circle">
                            <i class="bi bi-qr-code fs-5"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-success mb-1">{{ $stats['published_letters'] }}</h3>
                    <small class="text-muted">Telah ber-QR & dapat diunduh</small>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm" style="border-radius: 12px; background: #FFFAF2;">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted fw-semibold small">Ditolak / Dikembalikan</span>
                        <div class="badge bg-danger text-white p-2 rounded-circle">
                            <i class="bi bi-x-circle fs-5"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-danger mb-1">{{ $stats['rejected_letters'] }}</h3>
                    <small class="text-muted">Perlu perbaikan mahasiswa</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Latest Submissions -->
    <div class="card border-0 shadow-sm" style="border-radius: 12px; background: #FFFAF2;">
        <div class="card-header bg-transparent border-0 pt-3 px-4 d-flex justify-content-between align-items-center">
            <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-file-earmark-text me-2"></i>Permohonan Surat Terbaru</h5>
            <a href="{{ route('kaprodi.persetujuan.index') }}" class="btn btn-sm btn-outline-primary">Lihat Semua</a>
        </div>
        <div class="card-body px-4 pb-4">
            @if($latestSubmissions->isEmpty())
                <div class="text-center py-4 text-muted">
                    <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                    Belum ada permohonan surat masuk untuk program studi Anda.
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Mahasiswa</th>
                                <th>Jenis Surat</th>
                                <th>Mitra / Instansi</th>
                                <th>Status</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($latestSubmissions as $item)
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $item->mahasiswa?->nama_lengkap ?? '-' }}</div>
                                        <small class="text-muted">NIM: {{ $item->mahasiswa?->nim ?? '-' }}</small>
                                    </td>
                                    <td>
                                        <span class="badge bg-info text-dark">
                                            {{ $item->jenis_surat === 'surat_pengantar' ? 'Surat Pengantar' : 'Surat Keterangan' }}
                                        </span>
                                    </td>
                                    <td>{{ $item->pengajuan?->mitra?->nama_instansi ?? ($item->pengajuan?->nama_instansi_manual ?? '-') }}</td>
                                    <td>
                                        @if($item->status === 'terbit')
                                            <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Terbit (QR)</span>
                                        @elseif($item->status === 'disetujui_kaprodi')
                                            <span class="badge bg-primary">Disetujui Kaprodi</span>
                                        @elseif($item->status === 'dikirim_ke_arsip')
                                            <span class="badge bg-secondary">Infor-Arsip Nonaktif</span>
                                        @elseif($item->status === 'ditolak_kaprodi')
                                            <span class="badge bg-danger">Ditolak</span>
                                        @else
                                            <span class="badge bg-warning text-dark">Menunggu Persetujuan</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('kaprodi.persetujuan.show', $item->id) }}" class="btn btn-sm btn-outline-primary px-3">
                                            Periksa
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
