@extends('layouts.app')

@section('page-title', 'Detail Permohonan Surat')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark">Evaluasi Permohonan Surat Magang</h4>
            <p class="text-muted mb-0">Ref Persetujuan: <code>{{ $surat->approval_ref }}</code> | Program Studi: <strong>{{ $prodi->nama_prodi }}</strong></p>
        </div>
        <div>
            <a href="{{ route('kaprodi.persetujuan.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Antrean
            </a>
        </div>
    </div>

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-x-circle me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="row g-4">
        <!-- Kolom Kiri: Data Mahasiswa & Magang -->
        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; background: #FFFAF2;">
                <div class="card-header bg-transparent border-0 pt-3 px-4">
                    <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-person-badge me-2 text-primary"></i>Data Mahasiswa Pemohon</h5>
                </div>
                <div class="card-body px-4 pb-4">
                    <table class="table table-borderless mb-0">
                        <tr>
                            <td class="text-muted" style="width: 160px;">Nama Lengkap</td>
                            <td>: <strong>{{ $surat->mahasiswa?->nama_lengkap ?? '-' }}</strong></td>
                        </tr>
                        <tr>
                            <td class="text-muted">NIM</td>
                            <td>: {{ $surat->mahasiswa?->nim ?? '-' }}</td>
                        </tr>
                        <tr>
                            <td class="text-muted">Program Studi</td>
                            <td>: {{ $surat->prodi?->nama_prodi ?? '-' }}</td>
                        </tr>
                        <tr>
                            <td class="text-muted">Email Mahasiswa</td>
                            <td>: {{ $surat->mahasiswa?->user?->email ?? '-' }}</td>
                        </tr>
                    </table>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; background: #FFFAF2;">
                <div class="card-header bg-transparent border-0 pt-3 px-4">
                    <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-building me-2 text-primary"></i>Rincian Kegiatan Magang</h5>
                </div>
                <div class="card-body px-4 pb-4">
                    <table class="table table-borderless mb-0">
                        <tr>
                            <td class="text-muted" style="width: 160px;">Instansi Tujuan</td>
                            <td>: <strong>{{ $surat->resolvedInstansiNama() }}</strong></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Alamat Instansi</td>
                            <td>: {{ $surat->resolvedInstansiAlamat() }}</td>
                        </tr>
                        <tr>
                            <td class="text-muted">Posisi Magang</td>
                            <td>: {{ $surat->posisi_magang ?? $surat->pengajuan?->posisi_magang ?? '-' }}</td>
                        </tr>
                        <tr>
                            <td class="text-muted">Bidang/Divisi</td>
                            <td>: {{ $surat->resolvedBidangDivisi() }}</td>
                        </tr>
                        <tr>
                            <td class="text-muted">Penerima Surat</td>
                            <td>: {{ $surat->nama_penerima_surat ?? '-' }} {{ $surat->jabatan_penerima_surat ? '(' . $surat->jabatan_penerima_surat . ')' : '' }}</td>
                        </tr>
                        <tr>
                            <td class="text-muted">Periode Pelaksanaan</td>
                            <td>: {{ $surat->tanggal_mulai?->format('d M Y') ?? $surat->pengajuan?->tanggal_mulai ?? '-' }} s/d {{ $surat->tanggal_selesai?->format('d M Y') ?? $surat->pengajuan?->tanggal_selesai ?? '-' }}</td>
                        </tr>
                    </table>
                </div>
            </div>

            @if($surat->preliminary_pdf_path)
                <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; background: #FFFAF2;">
                    <div class="card-header bg-transparent border-0 pt-3 px-4">
                        <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-file-earmark-pdf me-2 text-primary"></i>Berkas PDF Awal & Integritas</h5>
                    </div>
                    <div class="card-body px-4 pb-4">
                        <p class="small text-muted mb-2">Hash SHA-256 PDF Awal (Pra-Stempel QR):</p>
                        <div class="p-2 bg-light border rounded mb-3">
                            <code class="small text-break">{{ $surat->preliminary_pdf_hash }}</code>
                        </div>
                        <a href="{{ route('kaprodi.persetujuan.preview', $surat->id) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-eye me-1"></i> Buka Pratinjau PDF Awal
                        </a>
                    </div>
                </div>
            @endif
        </div>

        <!-- Kolom Kanan: Panel Keputusan Kaprodi -->
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm" style="border-radius: 12px; background: #FFFAF2;">
                <div class="card-header bg-transparent border-0 pt-3 px-4">
                    <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-shield-check me-2 text-primary"></i>Panel Keputusan Kaprodi</h5>
                </div>
                <div class="card-body px-4 pb-4">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Status Persetujuan Saat Ini:</label>
                        <div>
                            @if($surat->status === 'terbit')
                                <div class="badge bg-success p-2 w-100 fs-6"><i class="bi bi-check-circle me-1"></i> RESMI TERBIT (BER-QR)</div>
                            @elseif($surat->status === 'disetujui_kaprodi')
                                <div class="badge bg-primary p-2 w-100 fs-6">DISETUJUI KAPRODI</div>
                            @elseif($surat->status === 'dikirim_ke_arsip')
                                <div class="badge bg-secondary p-2 w-100 fs-6">INFOR-ARSIP NONAKTIF</div>
                            @elseif($surat->status === 'ditolak_kaprodi')
                                <div class="badge bg-danger p-2 w-100 fs-6">DITOLAK KAPRODI</div>
                            @else
                                <div class="badge bg-warning text-dark p-2 w-100 fs-6">MENUNGGU PERSETUJUAN</div>
                            @endif
                        </div>
                    </div>

                    @if(!$surat->isApproved() && $surat->status !== 'terbit' && $surat->status !== 'gagal_terbit')
                        <!-- Form Setujui -->
                        <form action="{{ route('kaprodi.persetujuan.approve', $surat->id) }}" method="POST" class="mb-4">
                            @csrf
                            <div class="mb-3">
                                <label for="catatan_kaprodi" class="form-label fw-semibold small">Catatan Persetujuan (Opsional):</label>
                                <textarea name="catatan_kaprodi" id="catatan_kaprodi" class="form-control" rows="2" placeholder="Catatan internal pengesahan..."></textarea>
                            </div>

                            @if(config('infor_arsip.enabled', false))
                                <div class="alert alert-info py-2 px-3 small mb-3">
                                    <i class="bi bi-info-circle me-1"></i> Persetujuan akan mengunci data nama & NIP Anda, menghasilkan PDF awal ber-hash SHA-256, dan meneruskannya ke Infor-Arsip untuk disematkan stempel QR digital.
                                </div>
                            @else
                                <div class="alert alert-secondary py-2 px-3 small mb-3">
                                    <i class="bi bi-info-circle me-1"></i> Persetujuan akan mengunci data nama & NIP Anda dan menghasilkan PDF awal ber-hash SHA-256. <em>(Integrasi Infor-Arsip sedang dinonaktifkan)</em>
                                </div>
                            @endif

                            <button type="submit" class="btn btn-success w-100 py-2 fw-semibold shadow-sm" onclick="return confirm('Apakah Anda yakin ingin menyetujui penerbitan surat resmi ini?')">
                                <i class="bi bi-check2-circle me-1"></i> Setujui & Terbitkan Surat
                            </button>
                        </form>

                        <hr>

                        <!-- Form Tolak -->
                        <form action="{{ route('kaprodi.persetujuan.reject', $surat->id) }}" method="POST">
                            @csrf
                            <div class="mb-3">
                                <label for="reject_catatan" class="form-label fw-semibold small text-danger">Alasan Penolakan (Wajib jika ditolak):</label>
                                <textarea name="catatan_kaprodi" id="reject_catatan" class="form-control @error('catatan_kaprodi') is-invalid @enderror" rows="2" placeholder="Sebutkan hal yang harus diperbaiki oleh mahasiswa..." required></textarea>
                                @error('catatan_kaprodi')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <button type="submit" class="btn btn-outline-danger w-100 py-2" onclick="return confirm('Apakah Anda yakin ingin menolak permohonan surat ini?')">
                                <i class="bi bi-x-circle me-1"></i> Tolak Permohonan
                            </button>
                        </form>
                    @else
                        <div class="p-3 bg-light rounded text-center text-muted">
                            <i class="bi bi-lock-fill fs-3 d-block mb-2"></i>
                            Persetujuan final telah terkunci pada {{ $surat->approved_at ? $surat->approved_at->format('d M Y H:i') : '-' }}.
                            @if($surat->catatan_kaprodi)
                                <div class="mt-2 text-start p-2 bg-white rounded border small">
                                    <strong>Catatan:</strong> {{ $surat->catatan_kaprodi }}
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
