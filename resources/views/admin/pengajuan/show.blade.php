@extends('layouts.app')
@section('title', 'Detail Pengajuan')
@section('page-title', 'Detail Pengajuan')

@section('content')
@php
    $isSuratPengantar = $pengajuan->jenis_pengajuan === 'surat_pengantar';
    $isSkMagang = $pengajuan->jenis_pengajuan === 'surat_keterangan';
    $hasFile = fn($dokumen) => $dokumen && $dokumen->file_path;
    $suratPengantar = $pengajuan->dokumens
        ->where('jenis_dokumen', 'surat_pengantar')
        ->where('status_verifikasi', 'valid')
        ->first();
    $suratKeterangan = $pengajuan->dokumens
        ->where('jenis_dokumen', 'surat_keterangan_magang')
        ->where('status_verifikasi', 'valid')
        ->first();
    $skMagang = $pengajuan->dokumens
        ->where('jenis_dokumen', 'sk_magang')
        ->where('status_verifikasi', 'valid')
        ->first();
    $pengajuanAwal = $pengajuan->pengajuanAwal;
    $dokumenVerifikasi = $isSkMagang
        ? $pengajuan->dokumens->whereIn('jenis_dokumen', ['surat_diterima', 'proposal_magang'])
        : $pengajuan->dokumens;
@endphp
<div class="row g-4">
    <div class="{{ $isSuratPengantar ? 'col-12' : 'col-12 col-xl-7' }}">
        <div class="card p-3 p-md-4 mb-3">
            <h6 class="fw-bold mb-3">Informasi Pengajuan</h6>
            <dl class="row g-3 mb-0">
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Mahasiswa</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mahasiswa->nama_lengkap ?? '-' }}</dd></div>
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">NIM</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mahasiswa->nim ?? '-' }}</dd></div>
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Instansi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mitra->nama_instansi ?? $pengajuan->nama_instansi_manual ?? '-' }}</dd></div>
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Alamat Instansi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mitra->alamat ?? $pengajuan->alamat_instansi_manual ?? '-' }}</dd></div>
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Kota Instansi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mitra->kota ?? $pengajuan->kota_instansi_manual ?? '-' }}</dd></div>
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Bidang Instansi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->mitra->bidang_industri ?? '-' }}</dd></div>
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Posisi</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->posisi_magang }}</dd></div>
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Periode</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->periode->nama_periode ?? '-' }}</dd></div>
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Jenis Pengajuan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $isSkMagang ? 'SK Magang' : 'Surat Pengantar Magang' }}</dd></div>
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Tanggal</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->tanggal_mulai }} s/d {{ $pengajuan->tanggal_selesai }}</dd></div>
                <div class="col-12"><dt class="small text-muted fw-normal mb-1">Rencana/Deskripsi Kegiatan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->deskripsi_kegiatan ?? '-' }}</dd></div>
                @if($isSkMagang)
                    <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Pengajuan Surat Pengantar Terkait</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">@if($pengajuanAwal)
                            <a href="{{ route('admin.pengajuan.show', $pengajuanAwal->id) }}">#{{ $pengajuanAwal->id }} - {{ $pengajuanAwal->mitra->nama_instansi ?? $pengajuanAwal->nama_instansi_manual ?? '-' }}</a>
                        @else
                            -
                        @endif</dd></div>
                    <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Nomor Surat Balasan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->nomor_surat_balasan ?? '-' }}</dd></div>
                    <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Tanggal Surat Balasan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->tanggal_surat_balasan ?? '-' }}</dd></div>
                    <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Pembimbing Lapangan</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->pembimbingLapangan->nama ?? $pengajuan->pic_nama ?? $pengajuan->mitra->pembimbing_lapangan_nama ?? '-' }}</dd></div>
                    <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Jabatan Pembimbing</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->pembimbingLapangan->jabatan ?? $pengajuan->pic_jabatan ?? $pengajuan->mitra->pembimbing_lapangan_jabatan ?? '-' }}</dd></div>
                    <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Kontak Pembimbing</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->pembimbingLapangan->no_hp ?? $pengajuan->pic_no_hp ?? $pengajuan->mitra->pembimbing_lapangan_kontak ?? '-' }}</dd></div>
                    <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Email Pembimbing</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->pembimbingLapangan->email ?? $pengajuan->pic_email ?? $pengajuan->mitra->pembimbing_lapangan_email ?? '-' }}</dd></div>
                    <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Status Akun Pembimbing</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">@if($pengajuan->pembimbingLapangan?->user)
                            <span class="badge bg-{{ $pengajuan->pembimbingLapangan->user->status === 'aktif' ? 'success' : 'secondary' }}">{{ ucwords(str_replace('_', ' ', $pengajuan->pembimbingLapangan->user->status)) }}</span>
                            <div class="small text-muted mt-1">Email akses: {{ $pengajuan->pembimbingLapangan->email_akses_terkirim ? 'sudah dikirim' : 'belum/gagal dikirim' }}</div>
                        @else
                            <span class="badge bg-light text-dark border">Belum dibuat/terhubung</span>
                        @endif</dd></div>
                @endif
                <div class="col-12 col-sm-6 col-xxl-4"><dt class="small text-muted fw-normal mb-1">Status</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;"><span class="badge bg-warning">{{ ucwords(str_replace('_', ' ', $pengajuan->status_pengajuan)) }}</span></dd></div>
                @if($pengajuan->catatan_admin)
                <div class="col-12"><dt class="small text-muted fw-normal mb-1">Catatan Admin</dt><dd class="mb-0 text-break" style="overflow-wrap: anywhere;">{{ $pengajuan->catatan_admin }}</dd></div>
                @endif
            </dl>
        </div>

        @if($pengajuan->mitra)
        <div class="card p-3 p-md-4 mb-3">
            <h6 class="fw-bold mb-3">Status Mitra</h6>
            <table class="table table-sm table-borderless mb-0">
                <tr><td width="200">Nama Mitra</td><td>{{ $pengajuan->mitra->nama_instansi }}</td></tr>
                <tr><td>Status Mitra</td><td>{{ ucfirst(str_replace('_', ' ', $pengajuan->mitra->status_mitra_detail ?? 'tidak tersedia')) }}</td></tr>
                <tr><td>Status MoU</td><td>{{ ucfirst(str_replace('_', ' ', $pengajuan->mitra->status_mou ?? 'tidak')) }}</td></tr>
                @if($pengajuan->mitra->status_mitra_detail === 'menunggu_verifikasi')
                <tr><td>Catatan</td><td class="text-warning">
                    @if($isSuratPengantar)
                        Calon mitra baru belum aktif. Pengajuan surat pengantar tetap bisa diproses tanpa mengaktifkan mitra.
                    @else
                        Mitra baru menunggu verifikasi dari bukti diterima/SK Magang.
                    @endif
                </td></tr>
                @endif
            </table>
        </div>
        @endif

        @unless($isSuratPengantar)
        <div class="card p-3 p-md-4 mb-3">
            <h6 class="fw-bold mb-3">Status Dokumen</h6>
            <table class="table table-sm table-borderless mb-0">
                <tr><td width="200">Surat Pengantar</td><td><span class="badge bg-{{ $pengajuan->status_surat_pengantar === 'valid' ? 'success' : ($pengajuan->status_surat_pengantar === 'revisi' ? 'danger' : 'warning') }}">{{ ucwords(str_replace('_', ' ', $pengajuan->status_surat_pengantar ?? 'belum_ada')) }}</span></td></tr>
                @unless($isSuratPengantar)
                <tr><td>Surat Keterangan</td><td><span class="badge bg-{{ $pengajuan->status_surat_keterangan === 'valid' ? 'success' : ($pengajuan->status_surat_keterangan === 'revisi' ? 'danger' : 'warning') }}">{{ ucwords(str_replace('_', ' ', $pengajuan->status_surat_keterangan ?? 'belum_ada')) }}</span></td></tr>
                @unless($isSkMagang)
                <tr><td>Laporan</td><td><span class="badge bg-{{ $pengajuan->status_laporan === 'valid' ? 'success' : ($pengajuan->status_laporan === 'revisi' ? 'danger' : 'warning') }}">{{ ucwords(str_replace('_', ' ', $pengajuan->status_laporan ?? 'belum_ada')) }}</span></td></tr>
                @endunless
                @endunless
            </table>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead class="table-light">
                        <tr><th>Jenis</th><th>Tanggal</th><th>Status</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                        @forelse($dokumenVerifikasi as $dokumen)
                        <tr>
                            <td>{{ str_replace('_', ' ', $dokumen->jenis_dokumen) }}</td>
                            <td>{{ $dokumen->tanggal_upload }}</td>
                            <td>
                                @php $badge = ['pending'=>'warning','valid'=>'success','revisi'=>'danger']; @endphp
                                <span class="badge bg-{{ $badge[$dokumen->status_verifikasi] ?? 'secondary' }}">{{ ucwords(str_replace('_', ' ', $dokumen->status_verifikasi)) }}</span>
                            </td>
                            <td>
                                @if($hasFile($dokumen))
                                    <a href="{{ route('admin.dokumen.preview', $dokumen->id) }}" target="_blank" class="btn btn-sm btn-outline-primary">Lihat</a>
                                    <a href="{{ route('admin.dokumen.download', $dokumen->id) }}" class="btn btn-sm btn-outline-success">Download</a>
                                @else
                                    -
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="text-center text-muted">Belum ada dokumen</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($dokumenVerifikasi->count())
            <form action="{{ route('admin.pengajuan.dokumen.status', $pengajuan->id) }}" method="POST" class="mt-4">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Pilih Dokumen</label>
                        <select name="dokumen_id" class="form-select" required>
                            <option value="">-- Pilih Dokumen --</option>
                            @foreach($dokumenVerifikasi as $dokumen)
                                <option value="{{ $dokumen->id }}">{{ str_replace('_', ' ', $dokumen->jenis_dokumen) }} - {{ $dokumen->tanggal_upload }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Status Verifikasi</label>
                        <select name="status_verifikasi" class="form-select" required>
                            <option value="pending">Pending</option>
                            <option value="valid">Valid</option>
                            <option value="revisi">Revisi</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Catatan Verifikasi</label>
                        <textarea name="catatan" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="col-12 text-end">
                        <button type="submit" class="btn btn-primary">Perbarui Status Dokumen</button>
                    </div>
                </div>
            </form>
            @endif
        </div>
        @endunless

        @if($isSuratPengantar)
            @include('admin.pengajuan._status-actions')
        @endif
    </div>

    @unless($isSuratPengantar)
    <div class="col-12 col-xl-5 d-flex flex-column gap-3">
        @if($isSkMagang)
        <div class="card p-4">
            <h6 class="fw-bold mb-3">Tugaskan Dosen Pembimbing</h6>
            <form action="{{ route('admin.pengajuan.dosen', $pengajuan->id) }}" method="POST">
                @csrf
                <div class="mb-3">
                    <label class="form-label">Pilih Dosen</label>
                    <select name="dosen_id" class="form-select">
                        <option value="">-- Pilih --</option>
                        @foreach($dosens as $d)
                            <option value="{{ $d->id }}" @selected($pengajuan->bimbingans->first()?->dosen_id === $d->id)>{{ $d->nama_dosen }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-success w-100">Tugaskan</button>
            </form>
        </div>
        @endif

        @include('admin.pengajuan._status-actions')

        @unless($isSkMagang)
        <div class="card p-4 mt-4">
            <h6 class="fw-bold mb-3">Penjadwalan Seminar</h6>
            <form action="{{ route('admin.pengajuan.seminar', $pengajuan->id) }}" method="POST">
                @csrf
                <div class="mb-3">
                    <label class="form-label">Judul Laporan</label>
                    <input type="text" name="judul_laporan" class="form-control" value="{{ $pengajuan->judul_laporan }}" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Tanggal Seminar</label>
                    <input type="date" name="seminar_tanggal" class="form-control" value="{{ $pengajuan->seminar_tanggal }}" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Jam Seminar</label>
                    <input type="text" name="seminar_jam" class="form-control" value="{{ $pengajuan->seminar_jam }}" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Ruangan</label>
                    <input type="text" name="seminar_ruangan" class="form-control" value="{{ $pengajuan->seminar_ruangan }}" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Status Seminar</label>
                    <select name="status_seminar" class="form-select" required>
                        <option value="belum" {{ $pengajuan->status_seminar === 'belum' ? 'selected' : '' }}>Belum</option>
                        <option value="terjadwal" {{ $pengajuan->status_seminar === 'terjadwal' ? 'selected' : '' }}>Terjadwal</option>
                        <option value="selesai" {{ $pengajuan->status_seminar === 'selesai' ? 'selected' : '' }}>Selesai</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary w-100">Simpan Jadwal Seminar</button>
            </form>
            <div class="mt-3">
                <a href="{{ route('admin.pengajuan.surat.keterangan', $pengajuan->id) }}" class="btn btn-outline-secondary w-100 mb-2">Download Surat Keterangan Magang</a>
                <a href="{{ route('admin.pengajuan.surat.seminar', $pengajuan->id) }}" class="btn btn-outline-secondary w-100 mb-2">Download Surat Seminar</a>
                <form action="{{ route('admin.surat.sk.kolektif') }}" method="POST">
                    @csrf
                    <input type="hidden" name="periode_id" value="{{ $pengajuan->periode_id }}">
                    <button type="submit" class="btn btn-outline-primary w-100">Generate / Download SK Magang Kolektif (Periode)</button>
                </form>
            </div>
        </div>
        @endunless
    </div>
    @endunless
</div>
@endsection
