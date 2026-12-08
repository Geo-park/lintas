@extends('layouts.app')
@section('title', 'Detail Mahasiswa Magang')
@section('page-title', 'Detail Mahasiswa Magang')

@section('content')
<div class="card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark">{{ $pengajuan->mahasiswa->nama_lengkap ?? '-' }}</h5>
            <div class="text-muted small">NIM: {{ $pengajuan->mahasiswa->nim ?? '-' }} &bull; {{ $pengajuan->mahasiswa->prodi->nama_prodi ?? '-' }}</div>
        </div>
        <span class="badge {{ $pengajuan->status_pengajuan === 'berjalan' ? 'badge-green' : 'badge-gray' }}">
            {{ $pengajuan->status_pengajuan === 'berjalan' ? 'Magang Aktif' : 'Selesai' }}
        </span>
    </div>

    <div class="nav mbkm-tabs mb-4" role="tablist" aria-label="Detail mahasiswa">
        <button class="nav-link active" id="tab-profil" data-bs-toggle="tab" data-bs-target="#profil" type="button" role="tab" aria-controls="profil" aria-selected="true">
            <i class="bi bi-person me-1" aria-hidden="true"></i>Profil
        </button>
        <button class="nav-link" id="tab-kegiatan" data-bs-toggle="tab" data-bs-target="#kegiatan" type="button" role="tab" aria-controls="kegiatan" aria-selected="false">
            <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>Kegiatan
        </button>
        <button class="nav-link" id="tab-status" data-bs-toggle="tab" data-bs-target="#status" type="button" role="tab" aria-controls="status" aria-selected="false">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Status
        </button>
    </div>

    <div class="tab-content mb-4">
        <section class="tab-pane active show" id="profil" role="tabpanel" tabindex="0" aria-labelledby="tab-profil">
            <table class="table align-middle">
                <tbody>
                    <tr><td width="240" class="text-muted">Nama Lengkap Mahasiswa</td><td class="fw-semibold text-dark">{{ $pengajuan->mahasiswa->nama_lengkap ?? '-' }}</td></tr>
                    <tr><td class="text-muted">Nomor Induk Mahasiswa (NIM)</td><td class="fw-semibold text-dark">{{ $pengajuan->mahasiswa->nim ?? '-' }}</td></tr>
                    <tr><td class="text-muted">Program Studi</td><td class="fw-semibold text-dark">{{ $pengajuan->mahasiswa->prodi->nama_prodi ?? '-' }}</td></tr>
                    <tr><td class="text-muted">Dosen Pembimbing Kampus</td><td class="fw-semibold text-dark">{{ $pengajuan->bimbingans->first()?->dosen?->nama_dosen ?? '-' }}</td></tr>
                    <tr><td class="text-muted">Pembimbing Lapangan / PIC</td><td class="fw-semibold text-dark">{{ $pengajuan->pic_nama ?? $pengajuan->mitra->pembimbing_lapangan_nama ?? '-' }}</td></tr>
                    <tr><td class="text-muted">Jabatan PIC</td><td class="fw-semibold text-dark">{{ $pengajuan->pic_jabatan ?? $pengajuan->mitra->pembimbing_lapangan_jabatan ?? '-' }}</td></tr>
                    <tr><td class="text-muted">Kontak / No HP PIC</td><td class="fw-semibold text-dark">{{ $pengajuan->pic_no_hp ?? $pengajuan->mitra->pembimbing_lapangan_kontak ?? '-' }}</td></tr>
                    <tr><td class="text-muted">Email PIC</td><td class="fw-semibold text-dark">{{ $pengajuan->pic_email ?? $pengajuan->mitra->pembimbing_lapangan_email ?? '-' }}</td></tr>
                </tbody>
            </table>
        </section>

        <section class="tab-pane" id="kegiatan" role="tabpanel" tabindex="0" aria-labelledby="tab-kegiatan">
            <table class="table align-middle">
                <tbody>
                    <tr><td width="240" class="text-muted">Periode LINTAS</td><td class="fw-semibold text-dark">{{ $pengajuan->periode->nama_periode ?? '-' }}</td></tr>
                    <tr><td class="text-muted">Tanggal Mulai Magang</td><td class="fw-semibold text-dark">{{ $pengajuan->tanggal_mulai ?? '-' }}</td></tr>
                    <tr><td class="text-muted">Tanggal Selesai Magang</td><td class="fw-semibold text-dark">{{ $pengajuan->tanggal_selesai ?? '-' }}</td></tr>
                    <tr><td class="text-muted">Posisi / Divisi Magang</td><td class="fw-semibold text-dark">{{ $pengajuan->posisi_magang ?? '-' }}</td></tr>
                </tbody>
            </table>
        </section>

        <section class="tab-pane" id="status" role="tabpanel" tabindex="0" aria-labelledby="tab-status">
            <table class="table align-middle">
                <tbody>
                    <tr>
                        <td width="240" class="text-muted">Status Magang Saat Ini</td>
                        <td>
                            <span class="badge {{ $pengajuan->status_pengajuan === 'berjalan' ? 'badge-green' : 'badge-gray' }}">
                                {{ $pengajuan->status_pengajuan === 'berjalan' ? 'Aktif Berjalan' : 'Selesai' }}
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <td class="text-muted">Status Seminar</td>
                        <td>
                            <span class="badge badge-blue">{{ ucwords(str_replace('_', ' ', $pengajuan->status_seminar ?? 'Belum Terjadwal')) }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <div>
        <a href="{{ route('mitra.pengajuan.index') }}" class="btn btn-secondary">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar Mahasiswa
        </a>
    </div>
</div>
@endsection
