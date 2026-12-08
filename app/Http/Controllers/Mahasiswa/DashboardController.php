<?php
namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\PengajuanMagang;
use App\Models\SuratPersetujuan;

class DashboardController extends Controller
{
    public function index()
    {
        $mahasiswa = auth()->user()->mahasiswaProfile;
        $mahasiswaId = $mahasiswa?->id;
        $allPengajuans = PengajuanMagang::where('mahasiswa_id', $mahasiswaId)
            ->with(['periode', 'mitra', 'dokumens', 'bimbingans.dosen.user', 'pembimbingLapangan.user'])
            ->latest()
            ->get();
        $aktif = $allPengajuans->where('status_pengajuan', 'berjalan')->first();
        $informasiMagang = $mahasiswa?->pengajuanMagangAktif();
        $informasiMagang?->loadMissing(['periode', 'mitra', 'dokumens', 'bimbingans.dosen.user', 'pembimbingLapangan.user']);

        $pengajuans = $mahasiswa?->isAngkatanKhususSkKolektif()
            ? $allPengajuans->reject(fn($p) => $p->isPenempatanKolektif())
            : $allPengajuans;

        $suratPengantar = SuratPersetujuan::where('mahasiswa_id', $mahasiswaId)
            ->where('jenis_surat', 'surat_pengantar')
            ->with(['mitra', 'periode'])
            ->latest()
            ->get();
        $suratTerakhir = $suratPengantar->first();
        $riwayat = collect($pengajuans->all())->concat($suratPengantar)->sortByDesc('created_at');
        $jumlahPending = $pengajuans->where('status_pengajuan', 'pending')->count()
            + $suratPengantar->whereIn('status', ['menunggu_kaprodi', 'disetujui_kaprodi', 'dikirim_ke_arsip'])->count();

        return view('mahasiswa.dashboard', compact(
            'pengajuans', 'aktif', 'informasiMagang', 'mahasiswa', 'riwayat', 'jumlahPending', 'suratTerakhir'
        ));
    }
}
