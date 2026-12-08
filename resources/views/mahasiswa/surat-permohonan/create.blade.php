@extends('layouts.app')

@section('page-title', 'Ajukan Surat Pengantar Magang')

@section('content')
@php($tanggalMagang = \App\Models\Periode::tanggalMagangTetap())
<div class="container-fluid py-3" style="max-width: 860px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark">Ajukan Surat Pengantar Magang</h4>
            <p class="text-muted mb-0">Isi data instansi tujuan dan detail kegiatan magang Anda.</p>
        </div>
        <a href="{{ route('mahasiswa.pengajuan.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <strong>Terdapat kesalahan pada form:</strong>
            <ul class="mb-0 mt-1">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <form action="{{ route('mahasiswa.surat-permohonan.store') }}" method="POST">
        @csrf

        {{-- Info Pemohon (read-only dari server) --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
            <div class="card-header bg-transparent border-0 pt-3 px-4">
                <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-person-badge me-2 text-primary"></i>Identitas Pemohon</h5>
            </div>
            <div class="card-body px-4 pb-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label text-muted small">Nama Lengkap</label>
                        <input type="text" class="form-control-plaintext fw-semibold" value="{{ $mahasiswa->nama_lengkap }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label text-muted small">NIM</label>
                        <input type="text" class="form-control-plaintext fw-semibold" value="{{ $mahasiswa->nim }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label text-muted small">Program Studi</label>
                        <input type="text" class="form-control-plaintext" value="{{ $prodi->nama_prodi }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label text-muted small">Semester</label>
                        <input type="text" class="form-control-plaintext" value="{{ $mahasiswa->semester ?? '-' }}" readonly>
                    </div>
                </div>
                <div class="mt-3">
                    <label for="periode_magang" class="form-label text-muted small">Periode Magang</label>
                    <input type="text" id="periode_magang" class="form-control-plaintext fw-semibold" value="{{ \App\Models\Periode::TAHUN_MAGANG }}" readonly>
                </div>
                <div class="alert alert-info py-2 px-3 mt-3 small mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    Identitas Anda diambil otomatis dari sistem. Pastikan profil Anda sudah lengkap dan benar.
                </div>
            </div>
        </div>

        {{-- Instansi Tujuan --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
            <div class="card-header bg-transparent border-0 pt-3 px-4">
                <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-building me-2 text-primary"></i>Instansi Tujuan Magang</h5>
            </div>
            <div class="card-body px-4 pb-4">
                {{-- Pilih dari mitra terdaftar --}}
                <div class="mb-3">
                    <label for="mitra_id" class="form-label fw-semibold small">Pilih dari Daftar Mitra Terdaftar <span class="text-muted fw-normal">(opsional)</span></label>
                    <select name="mitra_id" id="mitra_id" class="form-select @error('mitra_id') is-invalid @enderror">
                        <option value="">-- Input Manual (Instansi Baru) --</option>
                        @foreach($mitras as $mitra)
                            <option value="{{ $mitra->id }}" {{ old('mitra_id') == $mitra->id ? 'selected' : '' }}
                                data-nama="{{ $mitra->nama_instansi }}"
                                data-alamat="{{ $mitra->alamat }}"
                                data-kota="{{ $mitra->kota }}"
                                data-penerima="{{ $mitra->pembimbing_lapangan_nama }}"
                                data-jabatan="{{ $mitra->pembimbing_lapangan_jabatan }}"
                                data-telepon="{{ $mitra->no_telp }}"
                                data-email="{{ $mitra->email }}">
                                {{ $mitra->nama_instansi }} – {{ $mitra->kota ?? '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('mitra_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">Data instansi terisi otomatis dari mitra terpilih. Penerima surat menggunakan data pembimbing lapangan jika tersedia; silakan sesuaikan dan lengkapi data yang masih kosong.</div>
                </div>

                <div id="manual-instansi-fields">
                    <div class="mb-3">
                        <label for="nama_instansi_tujuan" class="form-label fw-semibold small">Nama Instansi / Perusahaan <span class="text-danger">*</span></label>
                        <input type="text" name="nama_instansi_tujuan" id="nama_instansi_tujuan"
                               class="form-control @error('nama_instansi_tujuan') is-invalid @enderror"
                               value="{{ old('nama_instansi_tujuan') }}"
                               placeholder="Contoh: PT. Teknologi Maju Indonesia">
                        @error('nama_instansi_tujuan')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="row g-3">
                        <div class="col-md-8">
                            <label for="alamat_instansi_tujuan" class="form-label fw-semibold small">Alamat Instansi</label>
                            <input type="text" name="alamat_instansi_tujuan" id="alamat_instansi_tujuan"
                                   class="form-control @error('alamat_instansi_tujuan') is-invalid @enderror"
                                   value="{{ old('alamat_instansi_tujuan') }}"
                                   placeholder="Jl. Contoh No. 123">
                            @error('alamat_instansi_tujuan')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="kota_instansi_tujuan" class="form-label fw-semibold small">Kota</label>
                            <input type="text" name="kota_instansi_tujuan" id="kota_instansi_tujuan"
                                   class="form-control @error('kota_instansi_tujuan') is-invalid @enderror"
                                   value="{{ old('kota_instansi_tujuan') }}"
                                   placeholder="Jakarta">
                            @error('kota_instansi_tujuan')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="row g-3 mt-1">
                    <div class="col-md-6">
                        <label for="nama_penerima_surat" class="form-label fw-semibold small">Nama Penerima Surat <span class="text-danger">*</span></label>
                        <input type="text" name="nama_penerima_surat" id="nama_penerima_surat"
                               class="form-control @error('nama_penerima_surat') is-invalid @enderror"
                               value="{{ old('nama_penerima_surat') }}"
                               placeholder="Yth. Bapak/Ibu ...">
                        @error('nama_penerima_surat')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="jabatan_penerima_surat" class="form-label fw-semibold small">Jabatan Penerima <span class="text-danger">*</span></label>
                        <input type="text" name="jabatan_penerima_surat" id="jabatan_penerima_surat"
                               class="form-control @error('jabatan_penerima_surat') is-invalid @enderror"
                               value="{{ old('jabatan_penerima_surat') }}"
                               placeholder="HRD Manager / Direktur">
                        @error('jabatan_penerima_surat')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="row g-3 mt-1">
                    <div class="col-md-6">
                        <label for="kontak_instansi" class="form-label fw-semibold small">No. Telepon Instansi</label>
                        <input type="text" name="kontak_instansi" id="kontak_instansi"
                               class="form-control @error('kontak_instansi') is-invalid @enderror"
                               value="{{ old('kontak_instansi') }}"
                               placeholder="021-XXXXXXXX">
                        @error('kontak_instansi') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="email_instansi" class="form-label fw-semibold small">Email Instansi</label>
                        <input type="email" name="email_instansi" id="email_instansi"
                               class="form-control @error('email_instansi') is-invalid @enderror"
                               value="{{ old('email_instansi') }}"
                               placeholder="hrd@perusahaan.co.id">
                        @error('email_instansi') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>

        {{-- Detail Kegiatan --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
            <div class="card-header bg-transparent border-0 pt-3 px-4">
                <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-briefcase me-2 text-primary"></i>Detail Kegiatan Magang</h5>
            </div>
            <div class="card-body px-4 pb-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="posisi_magang" class="form-label fw-semibold small">Posisi / Divisi Magang <span class="text-danger">*</span></label>
                        <input type="text" name="posisi_magang" id="posisi_magang"
                               class="form-control @error('posisi_magang') is-invalid @enderror"
                               value="{{ old('posisi_magang') }}"
                               placeholder="Software Developer / Marketing">
                        @error('posisi_magang') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="bidang_divisi" class="form-label fw-semibold small">Bidang / Divisi</label>
                        <input type="text" name="bidang_divisi" id="bidang_divisi"
                               class="form-control @error('bidang_divisi') is-invalid @enderror"
                               value="{{ old('bidang_divisi') }}"
                               placeholder="Teknologi Informasi / Pemasaran">
                        @error('bidang_divisi') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="tanggal_mulai" class="form-label fw-semibold small">Tanggal Mulai Magang</label>
                        <input type="date" name="tanggal_mulai" id="tanggal_mulai"
                               class="form-control @error('tanggal_mulai') is-invalid @enderror"
                               value="{{ $tanggalMagang['tanggal_mulai'] }}" readonly>
                        @error('tanggal_mulai') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="tanggal_selesai" class="form-label fw-semibold small">Tanggal Selesai Magang</label>
                        <input type="date" name="tanggal_selesai" id="tanggal_selesai"
                               class="form-control @error('tanggal_selesai') is-invalid @enderror"
                               value="{{ $tanggalMagang['tanggal_selesai'] }}" readonly>
                        <div class="form-text">Jadwal tetap 6 bulan: 1 Februari–31 Juli 2026.</div>
                        @error('tanggal_selesai') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12">
                        <label for="deskripsi_kegiatan" class="form-label fw-semibold small">Deskripsi Kegiatan Magang</label>
                        <textarea name="deskripsi_kegiatan" id="deskripsi_kegiatan" rows="3"
                                  class="form-control @error('deskripsi_kegiatan') is-invalid @enderror"
                                  placeholder="Jelaskan secara singkat rencana kegiatan magang Anda...">{{ old('deskripsi_kegiatan') }}</textarea>
                        @error('deskripsi_kegiatan') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>


                </div>
            </div>
        </div>

        <div class="alert alert-warning small mb-4">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <strong>Perhatian:</strong> Setelah diajukan, permohonan <strong>tidak dapat diedit</strong> dan langsung masuk ke antrian Ketua Program Studi (<strong>{{ $prodi->nama_prodi }}</strong>) untuk ditinjau. Pastikan semua data sudah benar sebelum mengirim.
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold shadow-sm"
                    onclick="return confirm('Apakah Anda yakin ingin mengajukan Surat Pengantar Magang ini? Permohonan akan langsung dikirim ke Kaprodi.')">
                <i class="bi bi-send me-1"></i> Ajukan ke Kaprodi
            </button>
            <a href="{{ route('mahasiswa.pengajuan.index') }}" class="btn btn-outline-secondary px-4 py-2">
                Batal
            </a>
        </div>
    </form>
</div>

@push('scripts')
<script>
const mitraSelect = document.getElementById('mitra_id');
const instansiFields = {
    nama_instansi_tujuan: 'nama',
    alamat_instansi_tujuan: 'alamat',
    kota_instansi_tujuan: 'kota',
    nama_penerima_surat: 'penerima',
    jabatan_penerima_surat: 'jabatan',
    kontak_instansi: 'telepon',
    email_instansi: 'email',
};
const officialFields = ['nama_instansi_tujuan', 'alamat_instansi_tujuan', 'kota_instansi_tujuan'];
let previousMitra = mitraSelect.value;
let manualValues = Object.fromEntries(Object.keys(instansiFields).map(id => [
    id, previousMitra ? '' : document.getElementById(id).value,
]));

function fillInstansi(preserveInput = false) {
    const hasMitra = mitraSelect.value !== '';
    const option = mitraSelect.selectedOptions[0];
    if (!previousMitra && hasMitra) {
        manualValues = Object.fromEntries(Object.keys(instansiFields).map(id => [id, document.getElementById(id).value]));
    }
    Object.entries(instansiFields).forEach(([id, key]) => {
        const field = document.getElementById(id);
        const official = officialFields.includes(id);
        if (hasMitra) {
            if (!preserveInput || official) field.value = option.dataset[key] || '';
        } else if (previousMitra) {
            field.value = manualValues[id] || '';
        }
        field.readOnly = hasMitra && official;
    });
    document.getElementById('nama_instansi_tujuan').required = !hasMitra;
    previousMitra = mitraSelect.value;
}
mitraSelect.addEventListener('change', () => fillInstansi());
fillInstansi({{ session()->hasOldInput() ? 'true' : 'false' }});
</script>
@endpush
@endsection
