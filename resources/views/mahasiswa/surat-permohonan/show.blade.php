@extends('layouts.app')

@section('page-title', 'Detail Permohonan Surat Magang')

@section('content')
<div class="container-fluid py-3" style="max-width: 860px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark">Detail Permohonan Surat Magang</h4>
            <p class="text-muted mb-0">Pantau status permohonan Surat Pengantar Magang Anda.</p>
        </div>
        <a href="{{ route('mahasiswa.pengajuan.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- Status Banner --}}
    @php
        $statusConfig = match($surat->status) {
            'menunggu_kaprodi'  => ['bg-warning', 'text-dark', 'bi-hourglass-split', 'Menunggu Persetujuan Kaprodi', 'Permohonan Anda sedang dalam antrean Ketua Program Studi untuk ditinjau.'],
            'disetujui_kaprodi' => ['bg-primary', 'text-white', 'bi-check-circle', 'Disetujui Kaprodi', 'Permohonan Anda telah disetujui. Nomor surat telah dialokasikan.'],
            'dikirim_ke_arsip'  => ['bg-info', 'text-dark', 'bi-cloud-upload', 'Dikirim ke Infor-Arsip', 'Surat dikirim ke sistem arsip untuk pembubuhan stempel QR digital.'],
            'terbit'            => ['bg-success', 'text-white', 'bi-file-earmark-check', 'Surat Resmi Terbit', 'Surat Pengantar Magang Anda telah resmi terbit dengan stempel QR. Silakan unduh.'],
            'ditolak_kaprodi'   => ['bg-danger', 'text-white', 'bi-x-circle', 'Ditolak Kaprodi', 'Permohonan Anda ditolak. Baca catatan di bawah dan ajukan permohonan baru jika diperlukan.'],
            'gagal_terbit'      => ['bg-dark', 'text-white', 'bi-exclamation-octagon', 'Gagal Terbit', 'Terjadi kendala teknis. Hubungi administrator.'],
            default             => ['bg-secondary', 'text-white', 'bi-question-circle', $surat->status, ''],
        };
    @endphp
    <div class="alert {{ $statusConfig[0] }} {{ $statusConfig[1] }} d-flex align-items-start gap-3 mb-4">
        <i class="bi {{ $statusConfig[2] }} fs-4 mt-1 flex-shrink-0"></i>
        <div>
            <div class="fw-bold fs-6">{{ $statusConfig[3] }}</div>
            <div class="small">{{ $statusConfig[4] }}</div>
        </div>
        @if($surat->status === 'terbit')
            <div class="ms-auto">
                <a href="{{ route('mahasiswa.surat-resmi.download', $surat->id) }}" class="btn btn-light btn-sm shadow-sm">
                    <i class="bi bi-download me-1"></i> Unduh Surat
                </a>
            </div>
        @endif
    </div>

    {{-- Catatan Penolakan --}}
    @if($surat->status === 'ditolak_kaprodi' && $surat->catatan_kaprodi)
        <div class="card border-danger border-2 shadow-sm mb-4" style="border-radius: 12px;">
            <div class="card-header bg-danger text-white py-2 px-4" style="border-radius: 10px 10px 0 0;">
                <i class="bi bi-chat-square-text me-2"></i>Catatan / Alasan Penolakan dari Kaprodi
            </div>
            <div class="card-body px-4 py-3">
                <p class="mb-2 text-dark">{{ $surat->catatan_kaprodi }}</p>
                <div class="mt-3">
                    <a href="{{ route('mahasiswa.surat-permohonan.create') }}" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-plus-circle me-1"></i> Ajukan Permohonan Baru
                    </a>
                </div>
            </div>
        </div>
    @endif

    <div class="row g-4">
        {{-- Data Instansi --}}
        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
                <div class="card-header bg-transparent border-0 pt-3 px-4">
                    <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-building me-2 text-primary"></i>Instansi Tujuan</h5>
                </div>
                <div class="card-body px-4 pb-4">
                    <dl class="mb-0">
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Nama Instansi</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;"><strong>{{ $surat->resolvedInstansiNama() }}</strong></dd>
                        </div>
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Alamat</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->resolvedInstansiAlamat() }}</dd>
                        </div>
                        @if($surat->kota_instansi_tujuan)
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Kota</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->kota_instansi_tujuan }}</dd>
                        </div>
                        @endif
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Penerima Surat</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->nama_penerima_surat ?? '-' }}</dd>
                        </div>
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Jabatan</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->jabatan_penerima_surat ?? '-' }}</dd>
                        </div>
                        @if($surat->kontak_instansi)
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Kontak</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->kontak_instansi }}</dd>
                        </div>
                        @endif
                        @if($surat->email_instansi)
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Email</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->email_instansi }}</dd>
                        </div>
                        @endif
                    </dl>
                </div>
            </div>

            <div class="card border-0 shadow-sm" style="border-radius: 12px;">
                <div class="card-header bg-transparent border-0 pt-3 px-4">
                    <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-briefcase me-2 text-primary"></i>Detail Kegiatan</h5>
                </div>
                <div class="card-body px-4 pb-4">
                    <dl class="mb-0">
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Posisi Magang</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;"><strong>{{ $surat->posisi_magang ?? '-' }}</strong></dd>
                        </div>
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Bidang/Divisi</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->bidang_divisi ?? '-' }}</dd>
                        </div>
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Tanggal Mulai</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->tanggal_mulai?->format('d M Y') ?? '-' }}</dd>
                        </div>
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Tanggal Selesai</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->tanggal_selesai?->format('d M Y') ?? '-' }}</dd>
                        </div>
                        @if($surat->deskripsi_kegiatan)
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Deskripsi</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->deskripsi_kegiatan }}</dd>
                        </div>
                        @endif
                    </dl>
                </div>
            </div>
        </div>

        {{-- Info Persetujuan --}}
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
                <div class="card-header bg-transparent border-0 pt-3 px-4">
                    <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-info-circle me-2 text-primary"></i>Info Permohonan</h5>
                </div>
                <div class="card-body px-4 pb-4">
                    <dl class="mb-0">
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Tanggal Ajuan</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->created_at?->format('d M Y H:i') ?? '-' }}</dd>
                        </div>
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Program Studi</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->resolvedProdiNama() }}</dd>
                        </div>
                        @if($surat->nomor_surat)
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Nomor Surat</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;"><code class="small text-dark">{{ $surat->nomor_surat }}</code></dd>
                        </div>
                        @endif
                        @if($surat->approved_at)
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Diproses</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;">{{ $surat->approved_at->format('d M Y H:i') }}</dd>
                        </div>
                        @endif
                        @if($surat->source_document_id)
                        <div class="row gx-3 gy-1 py-2 border-bottom">
                            <dt class="col-12 col-sm-5 small text-muted fw-normal">Ref Dokumen</dt>
                            <dd class="col-12 col-sm-7 mb-0 text-break" style="overflow-wrap: anywhere;"><code class="small text-muted">{{ $surat->source_document_id }}</code></dd>
                        </div>
                        @endif
                    </dl>
                </div>
            </div>

            @if($surat->status === 'terbit')
            <div class="card border-success border-2 shadow-sm" style="border-radius: 12px;">
                <div class="card-body px-4 py-3 text-center">
                    <i class="bi bi-file-earmark-check text-success fs-2 mb-2"></i>
                    <p class="fw-semibold text-success mb-3">Surat resmi Anda siap diunduh</p>
                    <a href="{{ route('mahasiswa.surat-resmi.download', $surat->id) }}" class="btn btn-success w-100 py-2">
                        <i class="bi bi-download me-1"></i> Unduh Surat PDF
                    </a>
                    <a href="{{ route('mahasiswa.surat-resmi.preview', $surat->id) }}" target="_blank" class="btn btn-outline-success w-100 py-2 mt-2">
                        <i class="bi bi-eye me-1"></i> Pratinjau PDF
                    </a>
                </div>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
