@extends('layouts.app')

@section('page-title', 'Antrean Persetujuan Surat Kaprodi')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark">Antrean Persetujuan Surat Mahasiswa</h4>
            <p class="text-muted mb-0">Program Studi: <strong>{{ $prodi->nama_prodi }}</strong></p>
        </div>
        <div>
            <a href="{{ route('kaprodi.persetujuan.history') }}" class="btn btn-outline-secondary">
                <i class="bi bi-clock-history me-1"></i> Riwayat Persetujuan
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle me-2"></i> {{ session('warning') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-x-circle me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="card border-0 shadow-sm" style="border-radius: 12px; background: #FFFAF2;">
        <div class="card-body p-0">
            @if($antrean->isEmpty())
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-clipboard-check fs-1 d-block mb-3 text-secondary"></i>
                    <h5>Tidak Ada Surat yang Menunggu Persetujuan</h5>
                    <p class="mb-0">Seluruh permohonan surat mahasiswa pada program studi Anda telah diproses.</p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">No</th>
                                <th>Mahasiswa</th>
                                <th>Jenis Surat</th>
                                <th>Mitra / Instansi</th>
                                <th>Posisi Magang</th>
                                <th>Tanggal Pengajuan</th>
                                <th class="text-end pe-4">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($antrean as $index => $item)
                                <tr>
                                    <td class="ps-4 text-muted">{{ $antrean->firstItem() + $index }}</td>
                                    <td>
                                        <div class="fw-bold text-dark">{{ $item->mahasiswa?->nama_lengkap ?? '-' }}</div>
                                        <small class="text-muted">NIM: {{ $item->mahasiswa?->nim ?? '-' }}</small>
                                    </td>
                                    <td>
                                        <span class="badge bg-primary text-white">
                                            {{ $item->jenis_surat === 'surat_pengantar' ? 'Surat Pengantar' : 'Surat Keterangan' }}
                                        </span>
                                    </td>
                                    <td>{{ $item->resolvedInstansiNama() }}</td>
                                    <td>{{ $item->posisi_magang ?? $item->pengajuan?->posisi_magang ?? '-' }}</td>
                                    <td>{{ $item->created_at ? $item->created_at->format('d M Y') : '-' }}</td>
                                    <td class="text-end pe-4">
                                        <a href="{{ route('kaprodi.persetujuan.show', $item->id) }}" class="btn btn-sm btn-primary px-3 shadow-sm">
                                            <i class="bi bi-pen me-1"></i> Evaluasi & Setujui
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top">
                    {{ $antrean->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
