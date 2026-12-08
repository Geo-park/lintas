@extends('layouts.app')
@section('title', 'Dashboard Mahasiswa')
@section('page-title', 'Dashboard')

@section('content')
@php
    $targetPengajuan = $aktif ?? $informasiMagang ?? $pengajuans->first();
    $currentStep = 0;
    $stepBadge = 'Tahap 0/4';
    $stepTitle = 'Belum Ada Pengajuan Magang';
    $stepDesc = 'Anda belum memiliki pengajuan magang aktif. Mulai ajukan magang Anda sekarang.';

    if (!$mahasiswa || !$mahasiswa->profileComplete()) {
        $currentStep = 0;
        $stepBadge = 'Profil Belum Lengkap';
        $stepTitle = 'Lengkapi Profil Mahasiswa';
        $stepDesc = 'Lengkapi data profil Anda terlebih dahulu sebelum memulai pengajuan magang.';
    } elseif ($targetPengajuan) {
        $instansi = $targetPengajuan->mitra->nama_instansi ?? $targetPengajuan->nama_instansi_manual ?? null;

        if ($targetPengajuan->status_pengajuan === 'selesai' || $targetPengajuan->nilaiFinalLengkap()) {
            $currentStep = 4;
            $stepBadge = 'Tahap 4/4 &bull; Selesai';
            $stepTitle = 'Magang Selesai & Nilai Telah Terbit';
            $stepDesc = $instansi
                ? "Seluruh rangkaian magang di {$instansi} telah selesai dan nilai akhir Anda telah diterbitkan."
                : 'Seluruh rangkaian kegiatan magang telah selesai dan nilai akhir telah diterbitkan.';
        } elseif ($targetPengajuan->hasValidSeminar() || $targetPengajuan->status_seminar === 'selesai' || ($targetPengajuan->kelayakanSeminar?->status === 'layak')) {
            $currentStep = 3;
            $stepBadge = 'Tahap 3/4 &bull; Seminar Magang';
            if ($targetPengajuan->status_seminar === 'terjadwal') {
                $jadwalStr = $targetPengajuan->seminar_tanggal ? \Carbon\Carbon::parse($targetPengajuan->seminar_tanggal)->translatedFormat('d F Y') : null;
                $stepTitle = 'Seminar Magang Terjadwal';
                $stepDesc = 'Seminar akan dilaksanakan' . ($jadwalStr ? " pada {$jadwalStr}" : '') . ($targetPengajuan->seminar_jam ? " pukul {$targetPengajuan->seminar_jam}" : '') . ($targetPengajuan->seminar_ruangan ? " di {$targetPengajuan->seminar_ruangan}" : '') . '.';
            } elseif ($targetPengajuan->status_seminar === 'selesai') {
                $stepTitle = 'Seminar Magang Selesai Dilaksanakan';
                $stepDesc = 'Seminar magang telah selesai. Anda dapat melengkapi laporan magang dan menunggu penilaian akhir.';
            } else {
                $stepTitle = 'Pendaftaran & Verifikasi Seminar Magang';
                $stepDesc = 'Berkas seminar telah didaftarkan. Menunggu verifikasi kelayakan dan penetapan jadwal oleh fakultas.';
            }
        } elseif ($targetPengajuan->status_pengajuan === 'berjalan' || $targetPengajuan->penempatanLengkap()) {
            $currentStep = 2;
            $stepBadge = 'Tahap 2/4 &bull; Kegiatan Magang';
            $stepTitle = 'Kegiatan Magang Sedang Berjalan';
            $stepDesc = $instansi
                ? "Sedang melaksanakan kegiatan magang di {$instansi}" . ($targetPengajuan->posisi_magang ? " sebagai {$targetPengajuan->posisi_magang}" : '') . ". Jangan lupa mengisi Diary Magang & absensi secara rutin."
                : 'Kegiatan magang sedang berjalan. Pastikan untuk mengisi Diary Magang dan absensi harian secara tertib.';
        } elseif ($targetPengajuan->status_pengajuan === 'disetujui') {
            $currentStep = 1;
            $stepBadge = 'Tahap 1/4 &bull; Disetujui';
            $stepTitle = 'Pengajuan Magang Disetujui';
            $stepDesc = 'Pengajuan magang Anda telah disetujui fakultas. Menunggu proses penempatan resmi dan penerbitan SK Magang.';
        } elseif ($targetPengajuan->status_pengajuan === 'revisi') {
            $currentStep = 1;
            $stepBadge = 'Tahap 1/4 &bull; Perlu Revisi';
            $stepTitle = 'Pengajuan Perlu Perbaikan Berkas';
            $stepDesc = 'Terdapat catatan revisi pada berkas pengajuan magang Anda. Silakan periksa detail pengajuan untuk memperbaikinya.';
        } elseif ($targetPengajuan->status_pengajuan === 'pending') {
            $currentStep = 1;
            $stepBadge = 'Tahap 1/4 &bull; Menunggu Verifikasi';
            $stepTitle = 'Pengajuan Menunggu Pemeriksaan Fakultas';
            $stepDesc = 'Berkas pengajuan magang telah berhasil dikirimkan dan sedang dalam antrean verifikasi admin fakultas.';
        } elseif ($targetPengajuan->status_pengajuan === 'ditolak') {
            $currentStep = 1;
            $stepBadge = 'Pengajuan Ditolak';
            $stepTitle = 'Pengajuan Magang Ditolak';
            $stepDesc = 'Pengajuan magang Anda belum disetujui. Periksa alasan penolakan pada riwayat pengajuan.';
        }
    } elseif ($suratTerakhir) {
        $currentStep = 1;
        $stepBadge = 'Tahap 1/4 &bull; Pengajuan';
        $stepTitle = 'Surat Pengantar Magang';
        $stepDesc = $suratTerakhir->resolvedInstansiNama() . ' — ' . ucfirst(str_replace('_', ' ', $suratTerakhir->status));
    }
@endphp

<div class="dashboard-greeting mb-4">
    <h1 class="h3 fw-bold mb-1" style="color: #27374B; font-size: 1.65rem; letter-spacing: -0.3px;">Halo, selamat datang!</h1>
    <p class="mb-0" style="color: #65758A; font-size: 0.95rem;">Pantau perjalanan magangmu di sini.</p>
</div>

<div class="card progress-card-magang mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="progress-title mb-0">Progres Magang</div>
        <span class="badge" style="background-color: rgba(232, 198, 106, 0.22); color: #FFF2C9; border: 1px solid rgba(232, 198, 106, 0.45); font-size: 0.78rem; font-weight: 600; padding: 4px 12px; border-radius: 99px;">
            {!! $stepBadge !!}
        </span>
    </div>

    <div class="progress-segments mb-2" role="progressbar" aria-label="Progres Magang" aria-valuenow="{{ $currentStep }}" aria-valuemin="0" aria-valuemax="4">
        <div class="progress-segment {{ $currentStep > 1 ? 'completed' : ($currentStep === 1 ? 'active' : '') }}" title="Tahap 1: Pengajuan Magang"></div>
        <div class="progress-segment {{ $currentStep > 2 ? 'completed' : ($currentStep === 2 ? 'active' : '') }}" title="Tahap 2: Kegiatan Magang"></div>
        <div class="progress-segment {{ $currentStep > 3 ? 'completed' : ($currentStep === 3 ? 'active' : '') }}" title="Tahap 3: Seminar Magang"></div>
        <div class="progress-segment {{ $currentStep >= 4 ? 'completed' : '' }}" title="Tahap 4: Laporan & Nilai Selesai"></div>
    </div>

    <div class="d-flex justify-content-between text-center mb-3 mt-1" style="font-size: 0.75rem;">
        <span style="flex: 1; color: {{ $currentStep === 1 ? '#E8C66A' : ($currentStep > 1 ? '#B2D4F8' : 'rgba(255, 255, 255, 0.65)') }}; font-weight: {{ $currentStep === 1 ? '700' : ($currentStep > 1 ? '600' : '500') }};">
            1. Pengajuan {!! $currentStep > 1 ? '<i class="bi bi-check-circle-fill ms-1" style="font-size:0.75rem;"></i>' : '' !!}
        </span>
        <span style="flex: 1; color: {{ $currentStep === 2 ? '#E8C66A' : ($currentStep > 2 ? '#B2D4F8' : 'rgba(255, 255, 255, 0.65)') }}; font-weight: {{ $currentStep === 2 ? '700' : ($currentStep > 2 ? '600' : '500') }};">
            2. Kegiatan {!! $currentStep > 2 ? '<i class="bi bi-check-circle-fill ms-1" style="font-size:0.75rem;"></i>' : '' !!}
        </span>
        <span style="flex: 1; color: {{ $currentStep === 3 ? '#E8C66A' : ($currentStep > 3 ? '#B2D4F8' : 'rgba(255, 255, 255, 0.65)') }}; font-weight: {{ $currentStep === 3 ? '700' : ($currentStep > 3 ? '600' : '500') }};">
            3. Seminar {!! $currentStep > 3 ? '<i class="bi bi-check-circle-fill ms-1" style="font-size:0.75rem;"></i>' : '' !!}
        </span>
        <span style="flex: 1; color: {{ $currentStep >= 4 ? '#B2D4F8' : 'rgba(255, 255, 255, 0.65)' }}; font-weight: {{ $currentStep >= 4 ? '700' : '500' }};">
            4. Laporan & Nilai {!! $currentStep >= 4 ? '<i class="bi bi-check-circle-fill ms-1" style="font-size:0.75rem;"></i>' : '' !!}
        </span>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-3 border-top" style="border-color: rgba(255, 255, 255, 0.15) !important;">
        <div style="max-width: 650px;">
            <div class="fw-semibold text-white mb-1" style="font-size: 0.98rem; letter-spacing: -0.1px;">{{ $stepTitle }}</div>
            <div style="color: rgba(255, 255, 255, 0.88); font-size: 0.85rem; line-height: 1.45;">{{ $stepDesc }}</div>
        </div>
        @if($currentStep === 0)
            <a href="{{ route('mahasiswa.pengajuan.create') }}" class="btn btn-cta-primary text-nowrap">
                Mulai Ajukan Magang <i class="bi bi-arrow-right ms-1"></i>
            </a>
        @elseif($currentStep === 1 && $targetPengajuan && $targetPengajuan->status_pengajuan === 'revisi')
            <a href="{{ route('mahasiswa.pengajuan.show', $targetPengajuan->id) }}" class="btn btn-cta-primary text-nowrap">
                Lihat Catatan Revisi <i class="bi bi-arrow-right ms-1"></i>
            </a>
        @elseif($currentStep === 1 && !$targetPengajuan && $suratTerakhir)
            <a href="{{ route('mahasiswa.surat-permohonan.show', $suratTerakhir->id) }}" class="btn btn-cta-primary text-nowrap">Detail Surat</a>
            @if($suratTerakhir->status === 'terbit' && !$mahasiswa?->isAngkatanKhususSkKolektif())
                <a href="{{ route('mahasiswa.pengajuan.sk.create') }}" class="btn btn-cta-primary text-nowrap">Ajukan SK Magang</a>
            @endif
        @elseif($currentStep === 2 && $aktif)
            <div class="d-flex gap-2 text-nowrap">
                <a href="{{ !empty($aktif->id) ? route('mahasiswa.logbook.index', $aktif->id) : route('mahasiswa.logbook.info') }}" class="btn btn-cta-primary">
                    <i class="bi bi-journal-text me-1"></i> Isi Diary Magang
                </a>
            </div>
        @elseif($currentStep === 3)
            <a href="{{ route('mahasiswa.seminar.index') }}" class="btn btn-cta-primary text-nowrap">
                Halaman Seminar <i class="bi bi-arrow-right ms-1"></i>
            </a>
        @endif
    </div>
</div>
@if(($mahasiswa?->isAngkatanKhususSkKolektif() ?? false))
@php
    $dosenPembimbing = $informasiMagang?->bimbingans?->first()?->dosen;
    $penempatanLengkap = $informasiMagang?->penempatanLengkap() ?? false;
    $statusMagang = $informasiMagang ? ucfirst($informasiMagang->status_pengajuan) : 'Menunggu penempatan';
    $statusMagangClass = $statusMagang === 'Selesai' ? 'success' : 'primary';
@endphp
<div class="card p-3 p-md-4 mb-4" style="border-left: 4px solid var(--mbkm-primary); border-radius: 12px; border-color: #E0E7F0;">
    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h6 class="student-card-title mb-1 fw-bold" style="color: #27374B;">Informasi Magang</h6>
            <div class="text-muted small" style="color: #65758A !important;">Data penempatan magang angkatan 2023 dari SK Magang dan import penempatan admin.</div>
        </div>
        <span class="badge bg-{{ $penempatanLengkap ? 'success' : 'warning' }} student-badge">{{ $penempatanLengkap ? 'Lengkap' : 'Belum Lengkap' }}</span>
    </div>
    @if(!$penempatanLengkap)
        <div class="alert alert-warning py-2 px-3 small">Data penempatan magang Anda belum lengkap. Silakan hubungi admin/fakultas.</div>
    @endif
    <div class="row g-3">
        <div class="col-md-4"><div class="small text-muted" style="color: #65758A !important;">Status Magang</div><div><span class="badge bg-{{ $statusMagangClass }} student-badge">{{ $statusMagang }}</span></div></div>
        <div class="col-md-4"><div class="small text-muted" style="color: #65758A !important;">Tempat Magang / Instansi</div><div class="fw-semibold text-dark">{{ $informasiMagang?->mitra?->nama_instansi ?? $informasiMagang?->nama_instansi_manual ?? '-' }}</div></div>
        <div class="col-md-4"><div class="small text-muted" style="color: #65758A !important;">Tanggal Magang</div><div class="fw-semibold text-dark">{{ $informasiMagang?->tanggal_mulai ?? '-' }} s/d {{ $informasiMagang?->tanggal_selesai ?? '-' }}</div></div>
        <div class="col-md-4"><div class="small text-muted" style="color: #65758A !important;">Dosen Pembimbing</div><div class="fw-semibold text-dark">{{ $dosenPembimbing?->nama_dosen ?? '-' }}</div></div>
        <div class="col-md-4"><div class="small text-muted" style="color: #65758A !important;">Pembimbing Lapangan</div><div class="fw-semibold text-dark">{{ $informasiMagang?->pembimbingLapangan?->nama ?? '-' }}</div></div>
        <div class="col-md-4"><div class="small text-muted" style="color: #65758A !important;">Email Pembimbing Lapangan</div><div class="fw-semibold text-dark">{{ $informasiMagang?->pembimbingLapangan?->email ?? '-' }}</div></div>
    </div>
</div>
@endif

@if(!$mahasiswa?->profileComplete())
<section class="card action-banner-card mb-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div>
            <h2 class="h6 fw-bold mb-1" style="color: #27374B; font-size: 1.05rem;">Lengkapi Data Mahasiswa</h2>
            <p class="text-muted small mb-0" style="color: #65758A !important;">Hubungi admin fakultas untuk melengkapi profil sebelum mengajukan magang.</p>
        </div>
        <a class="btn btn-secondary-action align-self-start align-self-md-center text-nowrap" href="{{ route('profile.show') }}">
            <i class="bi bi-person-circle me-1"></i> Lihat Profil Saya
        </a>
    </div>
</section>
@elseif(!$aktif && !$mahasiswa->isAngkatanKhususSkKolektif())
@php
    $terakhir = $pengajuans->first();
@endphp
<section class="card action-banner-card mb-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        @if($terakhir && in_array($terakhir->status_pengajuan, ['pending', 'revisi']))
            <div>
                <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                    <h2 class="h6 fw-bold mb-0" style="color: #27374B; font-size: 1.05rem;">
                        {{ $terakhir->status_pengajuan === 'revisi' ? 'Pengajuan Perlu Revisi' : 'Pengajuan Menunggu Pemeriksaan' }}
                    </h2>
                    <span class="badge {{ $terakhir->status_pengajuan === 'revisi' ? 'badge-yellow' : 'badge-blue' }} student-badge">
                        {{ ucfirst($terakhir->status_pengajuan) }}
                    </span>
                </div>
                <p class="text-muted small mb-0" style="color: #65758A !important;">
                    {{ $terakhir->status_pengajuan === 'revisi' 
                        ? 'Terdapat catatan revisi pada berkas pengajuan Anda. Silakan periksa dan perbaiki berkas tersebut.' 
                        : 'Berkas pengajuan magang Anda sedang dalam antrean verifikasi fakultas.' }}
                </p>
            </div>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                <a class="btn btn-cta-primary text-nowrap" href="{{ route('mahasiswa.pengajuan.show', $terakhir->id) }}">
                    <i class="bi bi-eye me-1"></i> Lihat Detail Pengajuan
                </a>
            </div>
        @else
            <div>
                <h2 class="h6 fw-bold mb-1" style="color: #27374B; font-size: 1.05rem;">Pengajuan Magang</h2>
                <p class="text-muted small mb-0" style="color: #65758A !important;">Pelajari pedoman dan SOP yang berlaku sebelum memulai pengajuan magang.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                <a class="btn btn-secondary-action text-nowrap" href="{{ url('pedoman') }}" title="Buka Pedoman & SOP">
                    <i class="bi bi-book me-1"></i> Pedoman & SOP
                </a>
                <a class="btn btn-cta-primary text-nowrap" href="{{ route('mahasiswa.pengajuan.create') }}">
                    <i class="bi bi-plus-circle me-1"></i> Mulai Ajukan Magang
                </a>
            </div>
        @endif
    </div>
</section>
@endif

@if($aktif)
<div class="card p-3 p-md-4 mb-4 action-banner-card" style="border-left: 4px solid var(--mbkm-primary) !important;">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <div style="width:44px;height:44px;background:#E8F0FA;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#315A86;font-size:1.25rem;">
                <i class="bi bi-briefcase-fill"></i>
            </div>
            <div>
                <div class="fw-bold" style="color:#244568; font-size: 1rem;">Magang Sedang Berjalan</div>
                <div class="text-muted small" style="color: #65758A !important;">
                    <span class="fw-semibold text-dark">{{ $aktif->mitra->nama_instansi ?? $aktif->nama_instansi_manual ?? '-' }}</span> 
                    &bull; {{ $aktif->posisi_magang ?? 'Peserta Magang' }} 
                    &bull; {{ $aktif->tanggal_mulai }} s/d {{ $aktif->tanggal_selesai }}
                </div>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap align-items-center">
            <a href="{{ !empty($aktif->id) ? route('mahasiswa.logbook.index', $aktif->id) : route('mahasiswa.logbook.info') }}" class="btn btn-cta-primary btn-sm text-nowrap">
                <i class="bi bi-journal-text me-1"></i> Input Diary Magang
            </a>
            <a href="{{ route('mahasiswa.dokumen.index', $aktif->id) }}" class="btn btn-secondary-action btn-sm text-nowrap">
                <i class="bi bi-file-earmark-arrow-up me-1"></i> Upload Dokumen
            </a>
        </div>
    </div>
</div>
@endif

<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card mbkm-stat-card h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-label text-muted mb-1" style="font-size: 0.8rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; color: #65758A !important;">Total Pengajuan</div>
                    <div class="stat-value" style="font-size: 2rem; font-weight: 700; color: #244568; line-height: 1.1;">{{ $riwayat->count() }}</div>
                    <div class="mt-2">
                        <span class="badge" style="background-color: #E8F0FA; color: #315A86; font-size: 0.72rem; font-weight: 600; padding: 4px 8px; border-radius: 6px;">
                            Semua Usulan
                        </span>
                    </div>
                </div>
                <div class="stat-icon-wrapper stat-icon-blue" aria-hidden="true">
                    <i class="bi bi-file-earmark-text"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card mbkm-stat-card h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-label text-muted mb-1" style="font-size: 0.8rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; color: #65758A !important;">Pending</div>
                    <div class="stat-value" style="font-size: 2rem; font-weight: 700; color: #244568; line-height: 1.1;">{{ $jumlahPending }}</div>
                    <div class="mt-2">
                        <span class="badge" style="background-color: #FFF2C9; color: #8A6714; font-size: 0.72rem; font-weight: 600; padding: 4px 8px; border-radius: 6px;">
                            Menunggu Verifikasi
                        </span>
                    </div>
                </div>
                <div class="stat-icon-wrapper stat-icon-yellow" aria-hidden="true">
                    <i class="bi bi-hourglass-split"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card mbkm-stat-card h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-label text-muted mb-1" style="font-size: 0.8rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; color: #65758A !important;">Selesai</div>
                    <div class="stat-value" style="font-size: 2rem; font-weight: 700; color: #244568; line-height: 1.1;">{{ $pengajuans->where('status_pengajuan','selesai')->count() }}</div>
                    <div class="mt-2">
                        <span class="badge" style="background-color: #E4F4EC; color: #1E7548; font-size: 0.72rem; font-weight: 600; padding: 4px 8px; border-radius: 6px;">
                            Magang Tuntas
                        </span>
                    </div>
                </div>
                <div class="stat-icon-wrapper stat-icon-green" aria-hidden="true">
                    <i class="bi bi-check2-circle"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card p-3 p-md-4" style="border: 1px solid #E0E7F0; border-radius: 12px; box-shadow: 0 2px 8px rgba(36, 69, 104, 0.04);">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="student-card-title fw-bold" style="color: #27374B; font-size: 1.05rem;">Riwayat Pengajuan</div>
        @if($mahasiswa)
            <a href="{{ route('mahasiswa.pengajuan.index') }}" class="btn btn-secondary-action btn-sm">
                Semua pengajuan <i class="bi bi-arrow-right ms-1"></i>
            </a>
        @endif
    </div>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Riwayat pengajuan" data-visible-rows="3">
    <table class="table student-table align-middle mb-0">
        <thead>
            <tr>
                <th>Instansi</th>
                <th>Posisi</th>
                <th>Periode</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($riwayat as $p)
            @if($p instanceof \App\Models\SuratPersetujuan)
            <tr>
                <td><a class="fw-semibold" href="{{ route('mahasiswa.surat-permohonan.show', $p->id) }}">{{ $p->resolvedInstansiNama() }}</a><div class="small text-muted">Surat Pengantar Magang</div></td>
                <td>{{ $p->posisi_magang ?? '-' }}</td>
                <td>{{ $p->periode->nama_periode ?? '-' }}</td>
                <td>{{ ucfirst(str_replace('_', ' ', $p->status)) }}</td>
            </tr>
            @else
            <tr>
                <td class="fw-semibold text-dark">{{ $p->mitra->nama_instansi ?? $p->nama_instansi_manual ?? '-' }}</td>
                <td>{{ $p->posisi_magang }}</td>
                <td>{{ $p->periode->nama_periode ?? '-' }}</td>
                <td>
                    @php
                        $badges = [
                            'pending'   => 'badge-yellow',
                            'disetujui' => 'badge-green',
                            'ditolak'   => 'badge-red',
                            'berjalan'  => 'badge-blue',
                            'selesai'   => 'badge-green',
                        ];
                        $statusLabel = ucwords(str_replace('_', ' ', $p->status_pengajuan));
                    @endphp
                    <span class="badge {{ $badges[$p->status_pengajuan] ?? 'badge-gray' }} student-badge">
                        {{ $statusLabel }}
                    </span>
                </td>
            </tr>
            @endif
            @empty
            <tr><td colspan="4" class="text-center text-muted py-4" style="color: #65758A !important;">Belum ada pengajuan</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
</div>
@endsection
