<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mahasiswa\StoreSuratPermohonanRequest;
use App\Models\ActivityLog;
use App\Models\Mitra;
use App\Models\Notifikasi;
use App\Models\Periode;
use App\Models\Prodi;
use App\Models\SuratPersetujuan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SuratPermohonanController extends Controller
{
    /**
     * Ambil MahasiswaProfile terautentikasi dan validasi kelengkapan profil.
     * Server-side only — TIDAK mempercayai mahasiswa_id dari request body.
     */
    private function resolveMahasiswaProfile()
    {
        $user = Auth::user();
        $mahasiswa = $user->mahasiswaProfile;

        if (!$mahasiswa) {
            abort(403, 'Profil mahasiswa tidak ditemukan. Hubungi administrator.');
        }

        return $mahasiswa;
    }

    public function index()
    {
        return redirect()->route('mahasiswa.pengajuan.index');
    }

    /**
     * Form pengajuan Surat Pengantar Magang baru.
     */
    public function create()
    {
        $mahasiswa = $this->resolveMahasiswaProfile();

        // Validasi profil lengkap sebelum menampilkan form
        if (!$mahasiswa->profileComplete()) {
            return redirect()->route('mahasiswa.pengajuan.index')
                ->with('error', 'Profil Anda belum lengkap. Lengkapi profil terlebih dahulu sebelum mengajukan surat.');
        }

        // Validasi prodi_id tersedia
        if (blank($mahasiswa->prodi_id)) {
            return redirect()->route('mahasiswa.pengajuan.index')
                ->with('error', 'Program studi belum dikaitkan ke profil Anda. Hubungi administrator.');
        }

        // Validasi Kaprodi terdaftar untuk prodi mahasiswa
        $prodi = Prodi::find($mahasiswa->prodi_id);
        if (!$prodi || blank($prodi->kaprodi_user_id)) {
            return redirect()->route('mahasiswa.pengajuan.index')
                ->with('error', 'Program studi Anda belum memiliki Ketua Program Studi aktif. Hubungi administrator.');
        }

        $mitras = Mitra::where('status_mitra_detail', 'aktif')->orderBy('nama_instansi')->get();


        return view('mahasiswa.surat-permohonan.create', compact('mahasiswa', 'prodi', 'mitras'));
    }

    /**
     * Simpan permohonan baru sebagai status draft kemudian langsung submit ke Kaprodi.
     * Semua identitas diambil dari sisi server — tidak mempercayai form input untuk mahasiswa_id/prodi_id.
     */
    public function store(StoreSuratPermohonanRequest $request)
    {
        $mahasiswa = $this->resolveMahasiswaProfile();

        // Validasi ulang profil lengkap
        if (!$mahasiswa->profileComplete()) {
            return redirect()->route('mahasiswa.pengajuan.index')
                ->with('error', 'Profil Anda belum lengkap. Lengkapi profil terlebih dahulu.');
        }

        $prodi = Prodi::find($mahasiswa->prodi_id);
        if (!$prodi || blank($prodi->kaprodi_user_id)) {
            return redirect()->route('mahasiswa.pengajuan.index')
                ->with('error', 'Program studi Anda belum memiliki Ketua Program Studi aktif.');
        }

        $validated = $request->validated();

        // Jika mitra_id diberikan, resolve nama dari DB (jangan percaya nama dari form)
        $mitraId = null;
        $namaInstansi = null;
        $alamatInstansi = null;

        if (!empty($validated['mitra_id'])) {
            $mitra = Mitra::find($validated['mitra_id']);
            if ($mitra) {
                $mitraId = $mitra->id;
                $namaInstansi = $mitra->nama_instansi;
                $alamatInstansi = $mitra->alamat;
            }
        }

        // Fallback ke input manual
        if (!$namaInstansi) {
            $namaInstansi = $validated['nama_instansi_tujuan'] ?? null;
            $alamatInstansi = $validated['alamat_instansi_tujuan'] ?? null;
        }

        try {
            return DB::transaction(function () use ($mahasiswa, $prodi, $validated, $mitraId, $namaInstansi, $alamatInstansi) {
                // BR-04 Concurrency Hardening:
                // Kunci baris MahasiswaProfile yang SELALU ada di database via FOR UPDATE.
                // Ini memastikan seluruh request paralel dari mahasiswa yang sama diserialisasi
                // secara deterministik sebelum pengecekan duplikasi dan insert.
                \App\Models\MahasiswaProfile::whereKey($mahasiswa->id)->lockForUpdate()->firstOrFail();

                // "Aktif" = status NOT IN (ditolak_kaprodi, dibatalkan)
                $terminalStatuses = ['ditolak_kaprodi', 'dibatalkan'];

                if ($mitraId) {
                    // Cek berbasis mitra_id terdaftar
                    $duplikat = SuratPersetujuan::where('mahasiswa_id', $mahasiswa->id)
                        ->where('jenis_surat', 'surat_pengantar')
                        ->where('mitra_id', $mitraId)
                        ->whereNotIn('status', $terminalStatuses)
                        ->exists();
                } else {
                    // Cek berbasis nama instansi manual (canonical: lowercase trim)
                    $namaKanonik = mb_strtolower(trim($namaInstansi ?? ''));
                    $duplikat = SuratPersetujuan::where('mahasiswa_id', $mahasiswa->id)
                        ->where('jenis_surat', 'surat_pengantar')
                        ->whereNull('mitra_id')
                        ->whereRaw('LOWER(TRIM(nama_instansi_tujuan)) = ?', [$namaKanonik])
                        ->whereNotIn('status', $terminalStatuses)
                        ->exists();
                }

                if ($duplikat) {
                    return redirect()->route('mahasiswa.pengajuan.index')
                        ->with('error', 'Anda sudah memiliki permohonan aktif ke instansi tersebut. Tunggu proses selesai atau ajukan ke instansi lain.');
                }

            // Buat SuratPersetujuan — identitas wajib dari server side
            $surat = new SuratPersetujuan();
            $surat->mahasiswa_id     = $mahasiswa->id;
            $surat->prodi_id         = $prodi->id;
            $surat->jenis_surat      = 'surat_pengantar';
            $surat->status           = 'menunggu_kaprodi';
            $surat->source_document_id = SuratPersetujuan::generateSourceDocumentId();

            // Data instansi tujuan
            $surat->mitra_id              = $mitraId;
            $surat->nama_instansi_tujuan  = $namaInstansi;
            $surat->alamat_instansi_tujuan = $alamatInstansi ?? ($validated['alamat_instansi_tujuan'] ?? null);
            $surat->kota_instansi_tujuan  = $validated['kota_instansi_tujuan'] ?? null;
            $surat->bidang_divisi         = $validated['bidang_divisi'] ?? null;
            $surat->posisi_magang         = $validated['posisi_magang'] ?? null;
            $surat->kontak_instansi       = $validated['kontak_instansi'] ?? null;
            $surat->email_instansi        = $validated['email_instansi'] ?? null;
            $surat->nama_penerima_surat   = $validated['nama_penerima_surat'] ?? null;
            $surat->jabatan_penerima_surat = $validated['jabatan_penerima_surat'] ?? null;
            $surat->tanggal_mulai         = $validated['tanggal_mulai'] ?? null;
            $surat->tanggal_selesai       = $validated['tanggal_selesai'] ?? null;
            $surat->deskripsi_kegiatan    = $validated['deskripsi_kegiatan'] ?? null;

            // Periode surat ditetapkan server, bukan dari input mahasiswa.
            $periode = Periode::firstOrCreate(
                ['tahun' => Periode::TAHUN_MAGANG] + Periode::tanggalMagangTetap(),
                ['nama_periode' => 'Magang Februari–Juli 2026', 'status' => 'aktif']
            );
            $surat->periode_id = $periode->id;

            $surat->save();

            // Isi snapshot identitas mahasiswa (server-side)
            $mahasiswa->loadMissing(['prodi.fakultas', 'fakultas']);
            $periode = $surat->periode_id ? Periode::find($surat->periode_id) : null;
            $surat->fillIdentitySnapshot($mahasiswa, $periode);
            $surat->save();

            // Kirim notifikasi ke Kaprodi prodi terkait
            $kaprodiUserId = $prodi->kaprodi_user_id;
            if ($kaprodiUserId) {
                Notifikasi::create([
                    'user_id'    => $kaprodiUserId,
                    'judul'      => 'Permohonan Surat Baru',
                    'pesan'      => 'Mahasiswa ' . ($mahasiswa->nama_lengkap ?? '-') . ' (' . ($mahasiswa->nim ?? '-') . ') mengajukan Surat Pengantar Magang ke ' . ($namaInstansi ?? '-') . '.',
                    'status'     => 'belum',
                    'target_url' => route('kaprodi.persetujuan.show', $surat->id),
                ]);
            }

            // Catat activity log
            ActivityLog::create([
                'user_id'   => Auth::id(),
                'aktivitas' => 'Mahasiswa ' . ($mahasiswa->nim ?? '-') . ' mengajukan Surat Pengantar Magang ke ' . ($namaInstansi ?? '-') . ' [ID: ' . $surat->id . ']',
                'waktu'     => now(),
            ]);

            Log::info('STAGE3: Surat Pengantar Magang submitted', [
                'surat_id'    => $surat->id,
                'mahasiswa_id'=> $mahasiswa->id,
                'prodi_id'    => $prodi->id,
                'instansi'    => $namaInstansi,
                'status'      => $surat->status,
            ]);

            return redirect()->route('mahasiswa.surat-permohonan.show', $surat->id)
                ->with('success', 'Permohonan Surat Magang berhasil diajukan dan sedang menunggu persetujuan Ketua Program Studi.');
        });
        } catch (\Illuminate\Database\UniqueConstraintViolationException|\Illuminate\Database\QueryException $e) {
            // PostgreSQL unique partial index constraint violation (SQLSTATE 23505)
            if (str_contains($e->getMessage(), '23505') || str_contains($e->getMessage(), 'uq_active_surat')) {
                return redirect()->route('mahasiswa.pengajuan.index')
                    ->with('error', 'Anda sudah memiliki permohonan aktif ke instansi tersebut. Tunggu proses selesai atau ajukan ke instansi lain.');
            }
            throw $e;
        }
    }

    /**
     * Detail surat permohonan mahasiswa. IDOR protection: hanya pemilik yang bisa lihat.
     */
    public function show($id)
    {
        $mahasiswa = $this->resolveMahasiswaProfile();

        $surat = SuratPersetujuan::with(['prodi', 'mitra', 'periode'])
            ->where('mahasiswa_id', $mahasiswa->id)
            ->where('jenis_surat', 'surat_pengantar')
            ->findOrFail($id);

        return view('mahasiswa.surat-permohonan.show', compact('surat', 'mahasiswa'));
    }
}
