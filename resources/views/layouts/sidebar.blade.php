@php
    $role = auth()->user()->activeRole();
@endphp

@if(in_array($role, ['admin', 'superadmin']))
<a href="{{ route('admin.dashboard') }}"
       class="nav-link {{ request()->is('admin/dashboard') ? 'active' : '' }}">
        <i class="bi bi-speedometer2 me-2"></i> <span>Dashboard</span></a>
<details class="menu-group" name="mbkm-menu"><summary>Magang</summary>
<a href="{{ route('admin.pengajuan.index') }}"
       class="nav-link {{ request()->is('admin/pengajuan*') ? 'active' : '' }}">
        <i class="bi bi-file-text me-2"></i> <span>Pengajuan</span></a>
<a href="{{ route('admin.sk-kolektif.penempatan') }}"
       class="nav-link {{ request()->is('admin/sk-kolektif/penempatan*') ? 'active' : '' }}">
        <i class="bi bi-person-check me-2"></i> <span>Penempatan</span></a>
<a href="{{ route('admin.periode.index') }}"
       class="nav-link {{ request()->is('admin/periode*') ? 'active' : '' }}">
        <i class="bi bi-calendar me-2"></i> <span>Periode</span></a>
</details>
<details class="menu-group" name="mbkm-menu"><summary>Akademik</summary>
<a href="{{ route('admin.seminar.index') }}"
       class="nav-link {{ request()->is('admin/seminar*') ? 'active' : '' }}">
        <i class="bi bi-calendar-check me-2"></i> <span>Seminar Magang</span></a>
<a href="{{ route('admin.rekapitulasi-nilai.index') }}"
       class="nav-link {{ request()->is('admin/rekapitulasi-nilai*') ? 'active' : '' }}">
        <i class="bi bi-clipboard-data me-2"></i> <span>Rekapitulasi Nilai</span></a>
</details>
<details class="menu-group" name="mbkm-menu"><summary>Data Master</summary>
<a href="{{ route('admin.users.index') }}"
       class="nav-link {{ request()->is('admin/users*') ? 'active' : '' }}">
        <i class="bi bi-people me-2"></i> <span>Manajemen User</span></a>
<a href="{{ route('admin.master.index') }}"
       class="nav-link {{ request()->is('admin/master-data*') ? 'active' : '' }}">
        <i class="bi bi-database me-2"></i> <span>Master Data</span></a>
<a href="{{ route('admin.mitra.index') }}"
       class="nav-link {{ request()->is('admin/mitra*') ? 'active' : '' }}">
        <i class="bi bi-building me-2"></i> <span>Data Mitra</span></a>
</details>
<details class="menu-group" name="mbkm-menu"><summary>Dokumen</summary>
<a href="{{ route('admin.sk-kolektif.index') }}"
       class="nav-link {{ request()->is('admin/sk-kolektif*') && !request()->is('admin/sk-kolektif/penempatan*') ? 'active' : '' }}">
        <i class="bi bi-file-earmark-check me-2"></i> <span>SK Magang</span></a>
<a href="{{ route('admin.laporan.index') }}"
       class="nav-link {{ request()->is('admin/laporan*') ? 'active' : '' }}">
        <i class="bi bi-bar-chart me-2"></i> <span>Laporan</span></a>
<a href="{{ route('admin.pedoman.index') }}"
       class="nav-link {{ request()->is('admin/pedoman*') ? 'active' : '' }}">
        <i class="bi bi-book me-2"></i> <span>Pedoman & SOP</span></a>
</details>
@elseif($role === 'mahasiswa')
@php
        $mahasiswaLogin = auth()->user()->mahasiswaProfile;
        $pengajuanAktif = auth()->user()
            ->mahasiswaProfile?->pengajuans()
            ->where('jenis_pengajuan', 'surat_keterangan')
            ->whereIn('status_pengajuan', ['berjalan', 'selesai'])
            ->latest()
            ->first();
    @endphp
<a href="{{ route('mahasiswa.dashboard') }}"
       class="nav-link {{ request()->is('mahasiswa/dashboard') ? 'active' : '' }}">
        <i class="bi bi-speedometer2 me-2"></i> <span>Dashboard</span></a>
<details class="menu-group" name="mbkm-menu"><summary>Pengajuan Magang</summary>

<a href="{{ route('mahasiswa.pengajuan.index') }}"
       class="nav-link {{ (request()->is('mahasiswa/pengajuan*') || request()->is('mahasiswa/surat-permohonan*')) ? 'active' : '' }}">
        <i class="bi bi-send me-2"></i> <span>Pengajuan</span></a>
@if($pengajuanAktif)
<a href="{{ route('mahasiswa.dokumen.index', $pengajuanAktif->id) }}"
           class="nav-link {{ request()->is('mahasiswa/dokumen*') ? 'active' : '' }}">
            <i class="bi bi-file-earmark-arrow-up me-2"></i> <span>Dokumen</span></a>
@else
<a href="{{ route('mahasiswa.dokumen.info') }}"
           class="nav-link {{ request()->is('mahasiswa/dokumen*') ? 'active' : '' }}">
            <i class="bi bi-file-earmark-arrow-up me-2"></i> <span>Dokumen</span></a>
@endif
<a href="{{ route('mahasiswa.mitra.index') }}"
       class="nav-link {{ request()->is('mahasiswa/mitra*') ? 'active' : '' }}">
        <i class="bi bi-building me-2"></i> <span>Daftar Mitra</span></a>
</details>
<details class="menu-group" name="mbkm-menu"><summary>Kegiatan Magang</summary>
@if($pengajuanAktif)
<a href="{{ route('mahasiswa.logbook.index', $pengajuanAktif->id) }}"
           class="nav-link {{ request()->is('mahasiswa/logbook*') ? 'active' : '' }}">
            <i class="bi bi-journal-text me-2"></i> <span>Diary Magang</span></a>
@else
<a href="{{ route('mahasiswa.logbook.info') }}"
           class="nav-link {{ request()->is('mahasiswa/logbook*') ? 'active' : '' }}">
            <i class="bi bi-journal-text me-2"></i> <span>Diary Magang</span></a>
@endif
@if($mahasiswaLogin?->absensiAktif())
<a href="{{ route('mahasiswa.absensi.index') }}"
           class="nav-link {{ request()->is('mahasiswa/absensi*') ? 'active' : '' }}">
            <i class="bi bi-calendar2-check me-2"></i> <span>Absensi Magang</span></a>
@endif
@if($pengajuanAktif)
<a href="{{ route('mahasiswa.bimbingan.index') }}"
           class="nav-link {{ request()->is('mahasiswa/bimbingan*') ? 'active' : '' }}">
            <i class="bi bi-chat-dots me-2"></i> <span>Bimbingan</span></a>
@else
<a href="{{ route('mahasiswa.bimbingan.index') }}"
           class="nav-link {{ request()->is('mahasiswa/bimbingan*') ? 'active' : '' }}">
            <i class="bi bi-chat-dots me-2"></i> <span>Bimbingan</span></a>
@endif
</details>
<details class="menu-group" name="mbkm-menu"><summary>Laporan Magang / Kukerta</summary>
<a href="{{ route('mahasiswa.seminar.index') }}"
       class="nav-link {{ request()->is('mahasiswa/seminar*') ? 'active' : '' }}">
        <i class="bi bi-calendar-check me-2"></i> <span>Seminar Magang</span></a>
@if($pengajuanAktif)
<a href="{{ route('mahasiswa.penilaian.show', $pengajuanAktif->id) }}"
           class="nav-link {{ request()->is('mahasiswa/penilaian*') ? 'active' : '' }}">
            <i class="bi bi-star me-2"></i> <span>Nilai</span></a>
@else
<a href="{{ route('mahasiswa.penilaian.info') }}"
           class="nav-link {{ request()->is('mahasiswa/penilaian*') ? 'active' : '' }}">
            <i class="bi bi-star me-2"></i> <span>Nilai</span></a>
@endif
<a href="{{ route('mahasiswa.laporan-kukerta.index') }}"
       class="nav-link {{ request()->is('mahasiswa/laporan-kukerta*') ? 'active' : '' }}">
        <i class="bi bi-folder2-open me-2"></i> <span>Laporan Magang / Kukerta</span></a>
</details>
<a href="{{ route('pedoman.index') }}"
       class="nav-link {{ request()->is('pedoman*') ? 'active' : '' }}">
        <i class="bi bi-book me-2"></i> <span>Pedoman & SOP</span></a>
@elseif($role === 'dosen')
<a href="{{ route('dosen.dashboard') }}"
       class="nav-link {{ request()->is('dosen/dashboard') ? 'active' : '' }}">
        <i class="bi bi-speedometer2 me-2"></i> <span>Dashboard</span></a>
<details class="menu-group" name="mbkm-menu"><summary>Mahasiswa Bimbingan</summary>
<a href="{{ route('dosen.bimbingan.index') }}"
       class="nav-link {{ request()->is('dosen/bimbingan*') ? 'active' : '' }}">
        <i class="bi bi-mortarboard me-2"></i> <span>Bimbingan</span></a>
<a href="{{ route('dosen.logbook.index') }}"
       class="nav-link {{ request()->is('dosen/logbook*') ? 'active' : '' }}">
        <i class="bi bi-journal-text me-2"></i> <span>Diary Magang</span></a>
</details>
<details class="menu-group" name="mbkm-menu"><summary>Penilaian</summary>
<a href="{{ route('dosen.seminar.index') }}"
       class="nav-link {{ request()->is('dosen/seminar*') ? 'active' : '' }}">
        <i class="bi bi-calendar-check me-2"></i> <span>Seminar Magang</span></a>
<a href="{{ route('dosen.penilaian.index') }}"
       class="nav-link {{ request()->is('dosen/penilaian*') ? 'active' : '' }}">
        <i class="bi bi-star me-2"></i> <span>Penilaian</span></a>
<a href="{{ route('dosen.laporan-kukerta.index') }}"
       class="nav-link {{ request()->is('dosen/laporan-kukerta*') ? 'active' : '' }}">
        <i class="bi bi-folder2-open me-2"></i> <span>Laporan Magang / Kukerta</span></a>
</details>
<a href="{{ route('pedoman.index') }}"
       class="nav-link {{ request()->is('pedoman*') ? 'active' : '' }}">
        <i class="bi bi-book me-2"></i> <span>Pedoman & SOP</span></a>
@elseif($role === 'pembimbing_lapangan')
<a href="{{ route('pembimbing.dashboard') }}"
       class="nav-link {{ request()->is('pembimbing-lapangan/dashboard') ? 'active' : '' }}">
        <i class="bi bi-speedometer2 me-2"></i> <span>Dashboard</span></a>
<details class="menu-group" name="mbkm-menu"><summary>Mahasiswa Binaan</summary>
<a href="{{ route('pembimbing.mahasiswa.index') }}" class="nav-link {{ request()->routeIs('pembimbing.mahasiswa.*') ? 'active' : '' }}"><i class="bi bi-people"></i> <span>Daftar Mahasiswa</span></a>
<a href="{{ route('pembimbing.bimbingan.index') }}"
       class="nav-link {{ request()->is('pembimbing-lapangan/bimbingan*') ? 'active' : '' }}">
        <i class="bi bi-chat-dots me-2"></i> <span>Bimbingan</span></a>
</details>
<details class="menu-group" name="mbkm-menu"><summary>Kegiatan Magang</summary>
@if(config('mbkm.absensi_aktif', true))
<a href="{{ route('pembimbing.absensi.index') }}"
       class="nav-link {{ request()->is('pembimbing-lapangan/absensi*') ? 'active' : '' }}">
        <i class="bi bi-calendar2-check me-2"></i> <span>Absensi Mahasiswa</span></a>
@endif
<a href="{{ route('pembimbing.logbook.index') }}"
       class="nav-link {{ request()->is('pembimbing-lapangan/logbook*') ? 'active' : '' }}">
        <i class="bi bi-journal-text me-2"></i> <span>Diary Magang Mahasiswa</span></a>
</details>
<details class="menu-group" name="mbkm-menu"><summary>Penilaian</summary>
<a href="{{ route('pembimbing.seminar.index') }}"
       class="nav-link {{ request()->is('pembimbing-lapangan/seminar*') ? 'active' : '' }}">
        <i class="bi bi-calendar-check me-2"></i> <span>Seminar Magang</span></a>
<a href="{{ route('pembimbing.penilaian.index') }}"
       class="nav-link {{ request()->is('pembimbing-lapangan/penilaian*') ? 'active' : '' }}">
        <i class="bi bi-star me-2"></i> <span>Penilaian Lapangan</span></a>
</details>
<a href="{{ route('pedoman.index') }}"
       class="nav-link {{ request()->is('pedoman*') ? 'active' : '' }}">
        <i class="bi bi-book me-2"></i> <span>Pedoman & SOP</span></a>
@elseif($role === 'mitra')
<a href="{{ route('mitra.dashboard') }}"
       class="nav-link {{ request()->is('mitra/dashboard') ? 'active' : '' }}">
        <i class="bi bi-speedometer2 me-2"></i> <span>Dashboard</span></a>
<details class="menu-group" name="mbkm-menu"><summary>Mahasiswa</summary>
<a href="{{ route('mitra.pengajuan.index') }}"
       class="nav-link {{ request()->is('mitra/pengajuan*') ? 'active' : '' }}">
        <i class="bi bi-people me-2"></i> <span>Mahasiswa Magang</span></a>
<a href="{{ route('mitra.pic.index') }}"
       class="nav-link {{ request()->is('mitra/pic*') ? 'active' : '' }}">
        <i class="bi bi-person-badge me-2"></i> <span>Pembimbing Lapangan/PIC</span></a>
</details>
<details class="menu-group" name="mbkm-menu"><summary>Kegiatan Magang</summary>
<a href="{{ route('mitra.absensi.index') }}"
       class="nav-link {{ request()->is('mitra/absensi*') ? 'active' : '' }}">
        <i class="bi bi-calendar2-check me-2"></i> <span>Absensi Mahasiswa</span></a>
<a href="{{ route('mitra.logbook.index') }}"
       class="nav-link {{ request()->is('mitra/logbook*') ? 'active' : '' }}">
        <i class="bi bi-journal-text me-2"></i> <span>Diary Magang</span></a>
</details>
<a href="{{ route('mitra.penilaian.index') }}"
       class="nav-link {{ request()->is('mitra/penilaian*') ? 'active' : '' }}">
        <i class="bi bi-star me-2"></i> <span>Penilaian Lapangan</span></a>
<a href="{{ route('pedoman.index') }}"
       class="nav-link {{ request()->is('pedoman*') ? 'active' : '' }}">
        <i class="bi bi-book me-2"></i> <span>Pedoman & SOP</span></a>
@elseif($role === 'kaprodi')
<a href="{{ route('kaprodi.dashboard') }}"
       class="nav-link {{ request()->is('kaprodi/dashboard') ? 'active' : '' }}">
        <i class="bi bi-speedometer2 me-2"></i> <span>Dashboard Kaprodi</span></a>
<details class="menu-group" name="mbkm-menu" open><summary>Persetujuan Surat</summary>
<a href="{{ route('kaprodi.persetujuan.index') }}"
       class="nav-link {{ request()->is('kaprodi/persetujuan') || (request()->is('kaprodi/persetujuan/*') && !request()->is('kaprodi/persetujuan/riwayat*')) ? 'active' : '' }}">
        <i class="bi bi-inbox me-2"></i> <span>Antrean Permohonan</span></a>
<a href="{{ route('kaprodi.persetujuan.history') }}"
       class="nav-link {{ request()->is('kaprodi/persetujuan/riwayat*') ? 'active' : '' }}">
        <i class="bi bi-clock-history me-2"></i> <span>Riwayat Persetujuan</span></a>
</details>
<a href="{{ route('pedoman.index') }}"
       class="nav-link {{ request()->is('pedoman*') ? 'active' : '' }}">
        <i class="bi bi-book me-2"></i> <span>Pedoman & SOP</span></a>
@endif
