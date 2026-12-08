@if($isSuratPengantar && $pengajuan->status_pengajuan === 'selesai')
<div class="card p-4">
    <h6 class="fw-bold mb-3">Dokumen Surat Pengantar Magang</h6>
    @if($hasFile($suratPengantar))
        <p class="text-muted mb-3">Pengajuan sudah selesai dan surat sudah diupload admin.</p>
        <a href="{{ route('admin.dokumen.preview', $suratPengantar->id) }}" target="_blank" class="btn btn-outline-primary">Preview</a>
        <a href="{{ route('admin.dokumen.download', $suratPengantar->id) }}" class="btn btn-success">Download</a>
    @else
        <p class="text-muted mb-0">Status selesai, tetapi file surat belum ditemukan.</p>
    @endif
</div>
@elseif($pengajuan->status_pengajuan === 'dibatalkan')
<div class="alert alert-secondary">Pengajuan ini telah dibatalkan oleh mahasiswa. Tidak ada proses lanjutan yang perlu dilakukan.</div>
@else
<div class="card p-4">
    <h6 class="fw-bold mb-3">Update Status</h6>
    <form action="{{ route('admin.pengajuan.status', $pengajuan->id) }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="mb-3">
            <label class="form-label">Status</label>
            @php($pilihanStatus = ['disetujui' => 'Disetujui', 'revisi' => 'Revisi', 'ditolak' => 'Ditolak'])
            @php($statusTerpilih = old('status', in_array($pengajuan->status_pengajuan, ['berjalan', 'selesai'], true) ? 'disetujui' : $pengajuan->status_pengajuan))
            <select name="status" class="form-select @error('status') is-invalid @enderror" required>
                <option value="" disabled @selected(!isset($pilihanStatus[$statusTerpilih]))>Pilih keputusan</option>
                @foreach($pilihanStatus as $nilai => $label)
                    <option value="{{ $nilai }}" @selected($statusTerpilih === $nilai)>{{ $label }}</option>
                @endforeach
            </select>
            @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
            @if($pengajuan->status_pengajuan === 'pending')
                <div class="form-text">Pending berarti pengajuan belum diperiksa admin.</div>
            @endif
        </div>
        @if(!$isSuratPengantar && $pengajuan->mitra && $pengajuan->mitra->status_mitra_detail === 'menunggu_verifikasi')
        <div class="mb-3">
            <label class="form-label">Verifikasi Mitra</label>
            <select name="verify_mitra_status" class="form-select">
                <option value="menunggu_verifikasi" selected>Menunggu Verifikasi</option>
                <option value="aktif">Aktif</option>
                <option value="nonaktif">Nonaktif</option>
            </select>
        </div>
        @endif
        <div class="mb-3">
            <label class="form-label">Catatan</label>
            <textarea name="catatan" class="form-control" rows="3">{{ old('catatan', $pengajuan->catatan_admin) }}</textarea>
        </div>
        @if($isSuratPengantar)
        <div class="mb-3">
            <label class="form-label">Upload Surat Pengantar Magang</label>
            <input type="file" name="surat_pengantar_file" class="form-control" accept=".pdf,.doc,.docx">
            @if($hasFile($suratPengantar))
                <div class="small text-muted mt-2">
                    File surat sudah tersedia. Upload file baru hanya jika ingin mengganti.
                    <a href="{{ route('admin.dokumen.preview', $suratPengantar->id) }}" target="_blank">Preview</a>
                    <a href="{{ route('admin.dokumen.download', $suratPengantar->id) }}">Download</a>
                </div>
            @else
                <div class="small text-muted mt-2">Unggah surat dengan keputusan Disetujui untuk menyelesaikan penerbitan.</div>
            @endif
        </div>
        @endif
        @if($isSkMagang)
        <div class="mb-3">
            <label class="form-label">Upload Surat Keterangan Magang</label>
            <input type="file" name="surat_keterangan_file" class="form-control" accept=".pdf,.doc,.docx">
            <div class="small text-muted mt-2">
                @if($hasFile($suratKeterangan))
                    <div class="mb-1">Surat Keterangan Magang tersedia.</div>
                    <a href="{{ route('admin.dokumen.preview', $suratKeterangan->id) }}" target="_blank" class="btn btn-sm btn-outline-primary">Preview</a>
                    <a href="{{ route('admin.dokumen.download', $suratKeterangan->id) }}" class="btn btn-sm btn-outline-success">Download</a>
                @else
                    Surat Keterangan Magang belum tersedia.
                @endif
            </div>
        </div>
        @endif
        <button type="submit" class="btn btn-primary">Update Status</button>
    </form>
</div>
@endif
