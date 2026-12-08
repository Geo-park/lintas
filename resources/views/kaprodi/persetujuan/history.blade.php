@extends('layouts.app')

@section('page-title', 'Riwayat Persetujuan Surat Kaprodi')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark">Riwayat Persetujuan Surat</h4>
            <p class="text-muted mb-0">Program Studi: <strong>{{ $prodi->nama_prodi }}</strong></p>
        </div>
        <div>
            <a href="{{ route('kaprodi.persetujuan.index') }}" class="btn btn-outline-primary">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Antrean
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm" style="border-radius: 12px; background: #FFFAF2;">
        <div class="card-body p-0">
            @if($riwayat->isEmpty())
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-clock-history fs-1 d-block mb-3 text-secondary"></i>
                    <h5>Belum Ada Riwayat Persetujuan</h5>
                    <p class="mb-0">Riwayat surat yang telah Anda setujui atau tolak akan dicatat di sini.</p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">No</th>
                                <th>Mahasiswa</th>
                                <th>Jenis Surat</th>
                                <th>Ref Persetujuan</th>
                                <th>Tanggal Disetujui</th>
                                <th>Status Penerbitan</th>
                                <th class="text-end pe-4">Detail</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($riwayat as $index => $item)
                                <tr>
                                    <td class="ps-4 text-muted">{{ $riwayat->firstItem() + $index }}</td>
                                    <td>
                                        <div class="fw-bold text-dark">{{ $item->mahasiswa?->nama_lengkap ?? '-' }}</div>
                                        <small class="text-muted">NIM: {{ $item->mahasiswa?->nim ?? '-' }}</small>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary">
                                            {{ $item->jenis_surat === 'surat_pengantar' ? 'Surat Pengantar' : 'Surat Keterangan' }}
                                        </span>
                                    </td>
                                    <td><code>{{ $item->approval_ref ?? '-' }}</code></td>
                                    <td>{{ $item->approved_at ? $item->approved_at->format('d M Y H:i') : '-' }}</td>
                                    <td>
                                        @if($item->status === 'terbit')
                                            <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Terbit (QR Valid)</span>
                                        @elseif($item->status === 'disetujui_kaprodi')
                                            <span class="badge bg-primary">Disetujui Kaprodi</span>
                                        @elseif($item->status === 'dikirim_ke_arsip')
                                            <span class="badge bg-secondary">Infor-Arsip Nonaktif</span>
                                        @elseif($item->status === 'gagal_terbit')
                                            <span class="badge bg-danger">Gagal Terbit</span>
                                        @elseif($item->status === 'ditolak_kaprodi')
                                            <span class="badge bg-danger">Ditolak Kaprodi</span>
                                        @else
                                            <span class="badge bg-secondary">{{ $item->status }}</span>
                                        @endif
                                    </td>
                                    <td class="text-end pe-4">
                                        <a href="{{ route('kaprodi.persetujuan.show', $item->id) }}" class="btn btn-sm btn-outline-secondary">
                                            Lihat
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top">
                    {{ $riwayat->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
