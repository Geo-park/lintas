<?php
namespace App\Http\Controllers\Pembimbing;

use App\Http\Controllers\Concerns\HandlesSecurePublicFiles;
use App\Http\Controllers\Controller;
use App\Models\KelayakanSeminar;
use App\Models\KelayakanSeminarCatatanHistory;
use App\Models\KelayakanSeminarDocumentValidation;
use App\Models\PengajuanMagang;
use App\Models\Notifikasi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SeminarController extends Controller
{
    use HandlesSecurePublicFiles;
    public function index()
    {
        $pembimbingId = auth()->user()->pembimbingLapangan?->id;
        $kelayakans = KelayakanSeminar::with(['pengajuan.mahasiswa.prodi', 'pengajuan.mitra', 'pengajuan.periode', 'documentValidations'])
            ->where(function ($query) use ($pembimbingId) {
                $query->where('pembimbing_lapangan_id', $pembimbingId)
                    ->orWhereHas('pengajuan', fn($q) => $q->where('pembimbing_lapangan_id', $pembimbingId));
            })
            ->latest()
            ->paginate(15);
        $pengajuans = PengajuanMagang::with(['mahasiswa', 'mitra', 'periode', 'kelayakanSeminar'])
            ->where('pembimbing_lapangan_id', $pembimbingId)
            ->whereIn('status_seminar', ['menunggu_jadwal', 'terjadwal', 'selesai', 'ditunda'])
            ->latest()
            ->paginate(10, ['*'], 'jadwal_page');
        return view('pembimbing.seminar.index', compact('kelayakans', 'pengajuans'));
    }

    public function show(KelayakanSeminar $kelayakan)
    {
        $kelayakan->loadMissing('pengajuan');
        abort_unless($this->canAccessKelayakan($kelayakan), 403);
        $kelayakan->load(['pengajuan.mahasiswa.prodi', 'pengajuan.mitra', 'pengajuan.bimbinganFormals', 'pengajuan.bimbingans.dosen', 'catatanHistories.user', 'documentValidations', 'archives']);
        return view('pembimbing.seminar.show', compact('kelayakan'));
    }

    public function validasi(Request $request, KelayakanSeminar $kelayakan)
    {
        $kelayakan->loadMissing('pengajuan');
        abort_unless($this->canAccessKelayakan($kelayakan), 403);
        $request->validate([
            'document_key' => 'required|in:laporan_hasil_magang,draft_jurnal,produk_magang',
            'status' => 'required|in:disetujui,revisi',
            'catatan' => 'required_if:status,revisi|nullable|string|max:1000',
        ]);

        if ($request->status === 'disetujui' && !$this->documentAvailable($kelayakan, $request->document_key)) {
            return redirect()->back()->with('error', 'Dokumen belum tersedia, sehingga belum dapat disetujui.');
        }

        try {
            KelayakanSeminarDocumentValidation::updateOrCreate(
                [
                    'kelayakan_seminar_id' => $kelayakan->id,
                    'document_key' => $request->document_key,
                    'reviewer_role' => 'pembimbing_lapangan',
                ],
                [
                    'reviewer_id' => auth()->user()->pembimbingLapangan?->id,
                    'status' => $request->status,
                    'catatan' => $request->catatan,
                    'reviewed_at' => now(),
                ]
            );
            KelayakanSeminarCatatanHistory::create([
                'kelayakan_seminar_id' => $kelayakan->id,
                'user_id' => auth()->id(),
                'role_pemberi' => 'Pembimbing Lapangan',
                'nama_pemberi' => auth()->user()->pembimbingLapangan?->nama_pembimbing ?? auth()->user()->name ?? auth()->user()->email,
                'document_key' => $request->document_key,
                'status_tindakan' => $request->status,
                'catatan' => $request->catatan,
            ]);
            $documentLabel = $this->documentLabel($request->document_key);
            $namaMahasiswa = $kelayakan->pengajuan?->mahasiswa?->nama_lengkap ?? $kelayakan->mahasiswa?->nama_lengkap ?? 'Mahasiswa';
            $message = $request->status === 'disetujui'
                ? $documentLabel . ' Anda telah disetujui oleh Pembimbing Lapangan.'
                : $documentLabel . ' Anda perlu direvisi oleh Pembimbing Lapangan.' . ($request->catatan ? ' Catatan: ' . $request->catatan : '');
            if ($kelayakan->mahasiswa?->user) {
                Notifikasi::create(['user_id' => $kelayakan->mahasiswa->user->id, 'judul' => 'Validasi Dokumen Kelayakan Seminar', 'pesan' => $message, 'status' => 'belum', 'target_url' => route('mahasiswa.seminar.index')]);
            }
            Notifikasi::create([
                'user_id' => auth()->id(),
                'judul' => 'Validasi Dokumen Kelayakan Seminar',
                'pesan' => $request->status === 'disetujui'
                    ? 'Anda menyetujui ' . $documentLabel . ' milik ' . $namaMahasiswa . '.'
                    : 'Anda meminta revisi ' . $documentLabel . ' milik ' . $namaMahasiswa . '.',
                'status' => 'belum',
                'target_url' => route('pembimbing.seminar.show', $kelayakan->id),
            ]);

            $fresh = $kelayakan->fresh(['pengajuan.mahasiswa', 'documentValidations']);
            if ($fresh->isApproved()) {
                if ($fresh->mahasiswa?->user) {
                    Notifikasi::create(['user_id' => $fresh->mahasiswa->user->id, 'judul' => 'Seminar Sudah Bisa Diajukan', 'pesan' => 'Bahan kelayakan seminar sudah disetujui dosen dan pembimbing lapangan.', 'status' => 'belum', 'target_url' => route('mahasiswa.seminar.index')]);
                }
            }
            return redirect()->back()->with('success', 'Validasi dokumen berhasil disimpan.');
        } catch (\Throwable $e) {
            Log::error('Validasi dokumen kelayakan oleh pembimbing gagal', [
                'kelayakan_id' => $kelayakan->id,
                'document_key' => $request->document_key,
                'user_id' => auth()->id(),
                'message' => $e->getMessage(),
            ]);

            return redirect()->back()->with('error', 'Validasi dokumen gagal disimpan, silakan coba lagi.');
        }
    }

    public function file(KelayakanSeminar $kelayakan, string $type)
    {
        $kelayakan->loadMissing('pengajuan');
        abort_unless($this->canAccessKelayakan($kelayakan), 403);
        [$path, $filename] = match ($type) {
            'produk' => [$kelayakan->produk_magang, $kelayakan->produk_magang_original_name],
            'jurnal' => [$kelayakan->draft_jurnal, $kelayakan->draft_jurnal_original_name],
            default => [$kelayakan->laporan_hasil_magang, $kelayakan->laporan_hasil_magang_original_name],
        };
        $filename = $filename ?: basename($this->normalizePublicPath($path) ?: $path);

        return $this->publicInlineResponse($path, $filename);
    }

    private function canAccessKelayakan(KelayakanSeminar $kelayakan): bool
    {
        $pembimbingId = auth()->user()->pembimbingLapangan?->id;
        if (!$pembimbingId) {
            return false;
        }

        $kelayakan->loadMissing('pengajuan.pembimbingLapanganLegacy');

        return $this->idsMatch($kelayakan->pembimbing_lapangan_id, $pembimbingId)
            || $this->idsMatch($kelayakan->pengajuan?->pembimbing_lapangan_id, $pembimbingId)
            || $this->idsMatch($kelayakan->pengajuan?->pembimbingLapanganLegacy?->id, $pembimbingId);
    }

    private function documentAvailable(KelayakanSeminar $kelayakan, string $documentKey): bool
    {
        return match ($documentKey) {
            'laporan_hasil_magang' => filled($kelayakan->laporan_hasil_magang),
            'draft_jurnal' => filled($kelayakan->draft_jurnal),
            'produk_magang' => filled($kelayakan->produk_magang) || filled($kelayakan->produk_magang_link),
            default => false,
        };
    }

    private function documentLabel(string $documentKey): string
    {
        return [
            'laporan_hasil_magang' => 'Laporan Hasil Magang',
            'draft_jurnal' => 'Draft Jurnal',
            'produk_magang' => 'Produk Magang',
        ][$documentKey] ?? 'Dokumen Kelayakan';
    }

    private function markReadyForSchedule(KelayakanSeminar $kelayakan): void
    {
        $pengajuan = $kelayakan->pengajuan;
        if (!$pengajuan || in_array($pengajuan->status_seminar, ['menunggu_jadwal', 'terjadwal', 'selesai', 'ditunda', 'dibatalkan'], true)) {
            return;
        }

        $pengajuan->update(['status_seminar' => 'menunggu_jadwal']);
        $nama = $pengajuan->mahasiswa->nama_lengkap ?? 'Mahasiswa';

        User::whereIn('role', ['admin', 'superadmin'])->each(function (User $user) use ($nama) {
            Notifikasi::create([
                'user_id' => $user->id,
                'judul' => 'Seminar Siap Dijadwalkan',
                'pesan' => 'Kelayakan seminar mahasiswa ' . $nama . ' sudah disetujui dosen pembimbing dan pembimbing lapangan. Seminar siap dijadwalkan.',
                'status' => 'belum',
                'target_url' => route('admin.seminar.index'),
            ]);
        });
    }
}
