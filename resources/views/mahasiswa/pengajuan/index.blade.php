@extends('layouts.app')
@section('title', 'Pengajuan')
@section('page-title', 'Pengajuan')

@section('content')
<div class="card p-4">
    <div class="d-flex justify-content-between mb-3">
        <h6 class="student-card-title">Daftar Pengajuan</h6>
        <a href="{{ route('mahasiswa.pengajuan.create') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus me-1"></i>Buat Pengajuan
        </a>
    </div>
    <div class="table-responsive">
    <table class="table table-hover student-table">
        <thead class="table-light">
            <tr>
                <th class="align-top">No</th>
                <th class="align-top">Jenis</th>
                <th class="align-top">Tanggal</th>
                <th class="align-top">Instansi</th>
                <th class="align-top">Status</th>
                <th class="align-top">Catatan</th>
                <th class="align-top">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($daftarPengajuan as $p)
            @if($p instanceof \App\Models\SuratPersetujuan)
            <tr>
                <td class="align-top">{{ $loop->iteration }}</td>
                <td class="align-top">Surat Pengantar Magang</td>
                <td class="align-top">{{ $p->created_at?->format('d M Y') ?? '-' }}</td>
                <td class="align-top">{{ $p->resolvedInstansiNama() }}</td>
                <td class="align-top">
                    @php
                        $statusBadge = match($p->status) {
                            'menunggu_kaprodi'   => ['bg-warning text-dark', 'Menunggu Kaprodi'],
                            'disetujui_kaprodi'  => ['bg-primary', 'Disetujui Kaprodi'],
                            'dikirim_ke_arsip'   => ['bg-info text-dark', 'Dikirim ke Arsip'],
                            'terbit'             => ['bg-success', 'Terbit'],
                            'ditolak_kaprodi'    => ['bg-danger', 'Ditolak Kaprodi'],
                            'gagal_terbit'       => ['bg-dark', 'Gagal Terbit'],
                            'dibatalkan'         => ['bg-secondary', 'Dibatalkan'],
                            default              => ['bg-secondary', $p->status],
                        };
                    @endphp
                    <span class="badge {{ $statusBadge[0] }}">{{ $statusBadge[1] }}</span>
                </td>
                <td class="align-top">{{ $p->catatan_kaprodi ?: '-' }}</td>
                <td class="align-top">
                    <a href="{{ route('mahasiswa.surat-permohonan.show', $p->id) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                    @if($p->status === 'terbit')
                        <a href="{{ route('mahasiswa.surat-resmi.download', $p->id) }}" class="btn btn-sm btn-success">Unduh</a>
                    @endif
                </td>
            </tr>
            @else
            <tr>
                <td class="align-top">{{ $loop->iteration }}</td>
                <td class="align-top">
                    {{ $p->jenis_pengajuan === 'surat_keterangan' ? 'SK Magang' : 'Surat Pengantar Magang' }}
                    @if($p->jenis_pengajuan === 'surat_keterangan' && $p->status_surat_keterangan !== 'belum_ada')
                        <div class="small text-muted">Surat Keterangan: {{ ucwords(str_replace('_', ' ', $p->status_surat_keterangan)) }}</div>
                    @endif
                </td>
                <td class="align-top">{{ $p->created_at?->format('d M Y') ?? '-' }}</td>
                <td class="align-top">{{ $p->mitra->nama_instansi ?? $p->nama_instansi_manual ?? '-' }}</td>
                <td class="align-top">
                    @php $badge = ['pending'=>'warning','disetujui'=>'success','revisi'=>'danger','ditolak'=>'danger','berjalan'=>'info','selesai'=>'secondary','dibatalkan'=>'dark']; @endphp
                    <span class="badge bg-{{ $badge[$p->status_pengajuan] ?? 'secondary' }} student-badge">{{ ucwords(str_replace('_', ' ', $p->status_pengajuan)) }}</span>
                </td>
                <td class="align-top">{{ $p->catatan_admin ?? '-' }}</td>
                <td class="align-top">
                    <div class="student-action-buttons">
                    <a href="{{ route('mahasiswa.pengajuan.show', $p->id) }}" class="btn btn-sm btn-outline-primary" title="Lihat detail pengajuan">
                        <i class="bi bi-eye me-1"></i>Detail
                    </a>
                    @if($p->status_pengajuan === 'revisi')
                        <a href="{{ route('mahasiswa.pengajuan.edit', $p) }}" class="btn btn-sm btn-warning">Revisi Pengajuan</a>
                    @endif
                    @if(in_array($p->status_pengajuan, ['pending','revisi'], true))
                    <form action="{{ route('mahasiswa.pengajuan.cancel', $p->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan pengajuan ini?')">
                        @csrf
                        <button class="btn btn-sm btn-outline-danger" title="Batalkan pengajuan">
                            <i class="bi bi-x-circle me-1"></i>Batalkan
                        </button>
                    </form>
                    @endif
                    </div>
                </td>
            </tr>
            @endif
            @empty
            <tr><td colspan="7" class="text-center text-muted">Belum ada pengajuan</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
</div>
@endsection
