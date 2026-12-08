@extends('layouts.app')
@section('title', 'Seminar Magang')
@section('page-title', 'Seminar Magang')

@section('content')
@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

@if(session('warning'))
    <div class="alert alert-warning">{{ session('warning') }}</div>
@endif

@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

@if($errors->any())
    <div class="alert alert-danger">
        <strong>Pengiriman kelayakan belum berhasil.</strong>
        <ul class="mb-0 mt-2">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card p-4">
    <h6 class="student-card-title mb-3">Kelayakan dan Pengajuan Seminar</h6>
    @php
        $jadwalPengajuan = $pengajuans instanceof \Illuminate\Pagination\AbstractPaginator
            ? $pengajuans->getCollection()->first()
            : $pengajuans->first();
        $jadwalKelayakan = $jadwalPengajuan?->kelayakanSeminar;
        $jadwalAktif = $jadwalPengajuan && (!($jadwalKelayakan?->wajibUploadUlang()) || $jadwalKelayakan->hasActiveSeminarSubmissionAfterReupload());
        $jadwalStatus = $jadwalPengajuan ? ucwords(str_replace('_', ' ', $jadwalPengajuan->status_seminar ?? 'belum')) : 'Belum';
    @endphp
    <div class="row g-3 mb-4">
        <div class="col-12">
            <div class="border rounded-3 p-3 p-md-4 bg-light">
                <div class="fw-semibold mb-3">Jadwal Seminar Hasil Magang</div>
                @if($jadwalAktif && $jadwalPengajuan?->seminar_tanggal)
                    <div class="row g-3 small">
                        <div class="col-md-3"><span class="text-muted">Tanggal:</span> {{ $jadwalPengajuan->seminar_tanggal }}</div>
                        <div class="col-md-3"><span class="text-muted">Jam:</span> {{ $jadwalPengajuan->seminar_jam ? substr($jadwalPengajuan->seminar_jam, 0, 5) : '-' }}</div>
                        <div class="col-md-3 text-break"><span class="text-muted">Tempat/Link:</span> {{ $jadwalPengajuan->seminar_ruangan ?: '-' }}</div>
                        <div class="col-md-3"><span class="text-muted">Status:</span> {{ $jadwalStatus }}</div>
                    </div>
                    @if($jadwalPengajuan->catatan_admin)
                        <div class="mt-3 pt-3 border-top small">
                            <div class="text-muted mb-1">Catatan Admin:</div>
                            <div class="text-break">{{ $jadwalPengajuan->catatan_admin }}</div>
                        </div>
                    @endif
                @else
                    <div class="small text-muted">Belum ada jadwal seminar hasil magang.</div>
                @endif
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover student-table">
            <thead class="table-light">
                <tr>
                    <th>Magang</th>
                    <th>Kelayakan Seminar</th>
                    <th>Seminar</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            @forelse($pengajuans as $pengajuan)
                @php
                    $kelayakan = $pengajuan->kelayakanSeminar;
                    $check = $eligibility[$pengajuan->id] ?? ['allowed' => false, 'reasons' => []];
                    $badge = ['menunggu_jadwal'=>'warning','terjadwal'=>'success','selesai'=>'success','ditunda'=>'warning','dibatalkan'=>'danger','belum'=>'secondary'];
                    $approvalBadge = ['menunggu'=>'warning','disetujui'=>'success','revisi'=>'danger'];
                    $kelayakanBadge = ['Belum Lengkap'=>'secondary','Menunggu Validasi Dokumen'=>'warning','Siap Ajukan Seminar'=>'success','Perlu Revisi Dokumen'=>'danger','Seminar Sudah Diajukan'=>'success'];
                    $statusSeminar = $pengajuan->status_seminar ?? 'belum';
                    $isReuploadRequired = $kelayakan?->wajibUploadUlang();
                    $hasActiveSeminar = $kelayakan?->hasActiveSeminarSubmissionAfterReupload() ?? !in_array($statusSeminar, ['belum', 'dibatalkan'], true);
                    $statusSeminarLabel = $isReuploadRequired && ! $hasActiveSeminar ? 'Menunggu Kelengkapan Dokumen' : ucwords(str_replace('_', ' ', $statusSeminar));
                    $sudahTerjadwal = ! $isReuploadRequired && (in_array($statusSeminar, ['terjadwal', 'selesai'], true) || filled($pengajuan->seminar_tanggal));
                @endphp
                <tr>
                    <td class="align-top">
                        <strong>{{ $pengajuan->mitra->nama_instansi ?? $pengajuan->nama_instansi_manual ?? '-' }}</strong>
                        <div class="small text-muted">{{ $pengajuan->tanggal_mulai }} s/d {{ $pengajuan->tanggal_selesai }}</div>
                        <div class="small">Pembimbing Lapangan: {{ $pengajuan->pembimbingLapangan->nama ?? $pengajuan->pic_nama ?? '-' }}</div>
                    </td>
                    <td class="align-top">
                        @if($kelayakan)
                            @php
                                $statusKelayakan = $kelayakan->statusRingkas();
                            @endphp
                            <div class="mb-1">Status Kelayakan: <span class="badge bg-{{ $kelayakanBadge[$statusKelayakan] ?? 'secondary' }} student-badge">{{ $statusKelayakan }}</span></div>
                            @unless($isReuploadRequired && ! $kelayakan->dokumenWajibTersedia())
                                <div class="mb-1">Tanggal Pengiriman: <span class="small text-muted">{{ optional($kelayakan->updated_at)->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</span></div>
                            @endunless
                        @else
                            <span class="text-muted">Belum dikirim</span>
                        @endif
                    </td>
                    <td class="align-top">
                        <span class="badge bg-{{ $badge[$statusSeminar] ?? 'secondary' }} student-badge">{{ $statusSeminarLabel }}</span>
                        @if($pengajuan->judul_laporan)<div class="small">{{ $pengajuan->judul_laporan }}</div>@endif
                    </td>
                    <td class="align-top">
                        <div class="student-action-buttons">
                            <a href="{{ route('mahasiswa.seminar.kelayakan.create', $pengajuan->id) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                            @if(!$kelayakan && !$check['allowed'])
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#syarat-{{ $pengajuan->id }}">Lihat Syarat</button>
                            @endif
                        @if($pengajuan->status_seminar === 'menunggu_jadwal')
                            @unless($isReuploadRequired && ! $hasActiveSeminar)
                                <form action="{{ route('mahasiswa.seminar.cancel', $pengajuan->id) }}" method="POST" onsubmit="return confirm('Batalkan pengajuan seminar ini?')">@csrf<button class="btn btn-sm btn-outline-danger">Batalkan</button></form>
                            @endunless
                        @endif
                        </div>
                    </td>
                </tr>
                <tr class="collapse" id="syarat-{{ $pengajuan->id }}"><td colspan="4"><div class="alert alert-warning mb-0"><strong>Belum bisa mengajukan seminar:</strong><ul class="mb-0">@foreach($check['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach</ul></div></td></tr>
                <tr class="collapse" id="seminar-form-{{ $pengajuan->id }}"><td colspan="4">
                    <form action="{{ route('mahasiswa.seminar.store') }}" method="POST" enctype="multipart/form-data" class="row g-3">
                        @csrf
                        <input type="hidden" name="pengajuan_id" value="{{ $pengajuan->id }}">
                        <div class="col-md-6"><label class="form-label">Judul Seminar/Judul Laporan</label><input type="text" name="judul_laporan" class="form-control" value="{{ old('judul_laporan', $pengajuan->judul_laporan) }}" required></div>
                        <div class="col-md-6"><label class="form-label">Laporan Seminar (PDF)</label><input type="file" name="laporan_seminar" class="form-control" accept=".pdf" required></div>
                        <div class="col-12"><label class="form-label">Catatan Tambahan</label><textarea name="catatan" class="form-control" rows="2">{{ old('catatan') }}</textarea></div>
                        <div class="col-12 text-end"><button type="submit" class="btn btn-primary">Kirim Pengajuan Seminar</button></div>
                    </form>
                </td></tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted">Belum ada pengajuan SK Magang berjalan yang bisa diproses seminar.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
