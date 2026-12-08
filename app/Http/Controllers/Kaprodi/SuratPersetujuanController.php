<?php

namespace App\Http\Controllers\Kaprodi;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Notifikasi;
use App\Models\Prodi;
use App\Models\SuratPersetujuan;
use App\Jobs\TerbitkanSuratMagang;
use App\Services\InforArsipService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SuratPersetujuanController extends Controller
{
    /**
     * Memperoleh instansi Program Studi yang dipimpin oleh Kaprodi yang sedang login.
     * Mengembalikan 403 Forbidden jika akun bukan Kaprodi resmi.
     */
    protected function resolveKaprodiProdi(): Prodi
    {
        $user = auth()->user();
        if (!$user) {
            abort(401, 'Silakan login terlebih dahulu.');
        }

        $prodi = $user->kaprodiProdi ?: Prodi::where('kaprodi_user_id', $user->id)->first();

        if (!$prodi) {
            Log::warning('SECURITY ALERT: User attempted Kaprodi access without Prodi assignment', [
                'user_id' => $user->id,
                'email'   => $user->email,
            ]);
            abort(403, 'Akses ditolak: Akun Anda tidak terdaftar sebagai Ketua Program Studi pada prodi manapun.');
        }

        return $prodi;
    }

    public function dashboard()
    {
        $prodi = $this->resolveKaprodiProdi();

        $stats = [
            'pending_approval'  => SuratPersetujuan::where('prodi_id', $prodi->id)
                ->where('status', 'menunggu_kaprodi')
                ->count(),
            'approved_letters'  => SuratPersetujuan::where('prodi_id', $prodi->id)
                ->whereIn('status', ['disetujui_kaprodi', 'dikirim_ke_arsip'])
                ->count(),
            'published_letters' => SuratPersetujuan::where('prodi_id', $prodi->id)
                ->where('status', 'terbit')
                ->count(),
            'rejected_letters'  => SuratPersetujuan::where('prodi_id', $prodi->id)
                ->where('status', 'ditolak_kaprodi')
                ->count(),
        ];

        $latestSubmissions = SuratPersetujuan::with(['mahasiswa'])
            ->where('prodi_id', $prodi->id)
            ->latest()
            ->take(5)
            ->get();

        return view('kaprodi.dashboard', compact('prodi', 'stats', 'latestSubmissions'));
    }

    /**
     * Antrean surat yang menunggu keputusan Kaprodi.
     * Stage 3: hanya status menunggu_kaprodi (bukan draft lama).
     */
    public function index(Request $request)
    {
        $prodi = $this->resolveKaprodiProdi();

        $antrean = SuratPersetujuan::with(['mahasiswa', 'mitra'])
            ->where('prodi_id', $prodi->id)
            ->where('status', 'menunggu_kaprodi')
            ->latest()
            ->paginate(15);

        return view('kaprodi.persetujuan.index', compact('prodi', 'antrean'));
    }

    public function history(Request $request)
    {
        $prodi = $this->resolveKaprodiProdi();

        $riwayat = SuratPersetujuan::with(['mahasiswa', 'mitra'])
            ->where('prodi_id', $prodi->id)
            ->whereIn('status', ['disetujui_kaprodi', 'dikirim_ke_arsip', 'terbit', 'gagal_terbit', 'ditolak_kaprodi'])
            ->latest()
            ->paginate(15);

        return view('kaprodi.persetujuan.history', compact('prodi', 'riwayat'));
    }

    public function show($id)
    {
        $prodi = $this->resolveKaprodiProdi();
        $surat = SuratPersetujuan::with(['mahasiswa.prodi', 'mahasiswa.user', 'mitra', 'periode'])->findOrFail($id);

        // ABAC / IDOR Protection
        if ((int) $surat->prodi_id !== (int) $prodi->id) {
            Log::warning('SECURITY INCIDENT: Cross-prodi unauthorized approval view attempt', [
                'kaprodi_user_id'      => auth()->id(),
                'kaprodi_prodi_id'     => $prodi->id,
                'target_surat_id'      => $surat->id,
                'target_surat_prodi_id'=> $surat->prodi_id,
                'client_ip'            => request()->ip(),
            ]);
            abort(403, 'Akses ditolak: Anda hanya berwenang memeriksa pengajuan untuk Program Studi Anda (' . $prodi->nama_prodi . ').');
        }

        return view('kaprodi.persetujuan.show', compact('prodi', 'surat'));
    }

    /**
     * Kaprodi memberikan persetujuan resmi.
     * Stage 3: hanya menyetujui jika status === 'menunggu_kaprodi' dengan lockForUpdate().
     * Stage 4+ akan mengaktifkan pengiriman ke Infor-Arsip & PDF.
     */
    public function approve(Request $request, $id, InforArsipService $inforArsipService)
    {
        $prodi = $this->resolveKaprodiProdi();
        $user  = auth()->user();

        return DB::transaction(function () use ($request, $id, $prodi, $user, $inforArsipService) {
            // Lock for update — cegah race condition double approval
            $surat = SuratPersetujuan::with(['mahasiswa.prodi', 'mahasiswa.user', 'mitra'])
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            // ABAC: kepemilikan Prodi
            if ((int) $surat->prodi_id !== (int) $prodi->id) {
                Log::critical('SECURITY INCIDENT: Unauthorized cross-prodi approval attempt blocked', [
                    'kaprodi_user_id' => $user->id,
                    'kaprodi_prodi'   => $prodi->nama_prodi,
                    'surat_id'        => $surat->id,
                    'client_ip'       => $request->ip(),
                ]);
                abort(403, 'Akses ditolak: Anda tidak berwenang menyetujui surat dari Program Studi lain.');
            }

            // State machine ketat: hanya menunggu_kaprodi yang bisa disetujui
            if ($surat->status !== 'menunggu_kaprodi') {
                return back()->with('error', 'Surat ini tidak dapat disetujui. Status saat ini: ' . $surat->status . '. Hanya surat berstatus "menunggu_kaprodi" yang dapat disetujui.');
            }

            $kaprodiNama = $prodi->kaprodi_nama ?: $user->name;
            $kaprodiNip  = $prodi->kaprodi_nip ?: ($user->dosen?->nip ?? '-');

            $approvalRef    = SuratPersetujuan::generateApprovalRef();
            $idempotencyKey = SuratPersetujuan::generateIdempotencyKey();

            $surat->kaprodi_user_id  = $user->id;
            $surat->kaprodi_nama     = $kaprodiNama;
            $surat->kaprodi_nip      = $kaprodiNip;
            $surat->approval_ref     = $approvalRef;
            $surat->idempotency_key  = $idempotencyKey;
            $surat->approved_at      = now();
            $surat->catatan_kaprodi  = $request->input('catatan_kaprodi');

            $surat->status = 'disetujui_kaprodi';

            $surat->nomor_surat = null;
            $surat->preliminary_pdf_path = null;
            $surat->preliminary_pdf_hash = null;
            $surat->save();

            // Catat ActivityLog
            ActivityLog::create([
                'user_id'   => $user->id,
                'aktivitas' => 'Kaprodi ' . $kaprodiNama . ' menyetujui Surat Pengantar Magang [ID: ' . $surat->id . ', Ref: ' . $approvalRef . ']',
                'waktu'     => now(),
            ]);

            // Notifikasi ke mahasiswa pemohon (status: 'belum')
            $mahasiswaUserId = $surat->mahasiswa?->user_id;
            if ($mahasiswaUserId) {
                Notifikasi::create([
                    'user_id'    => $mahasiswaUserId,
                    'judul'      => 'Surat Pengantar Magang Disetujui',
                    'pesan'      => 'Surat Pengantar Magang Anda ke ' . $surat->resolvedInstansiNama() . ' telah disetujui oleh Kaprodi ' . $kaprodiNama . ' dan siap diproses ke tahap penerbitan resmi.',
                    'status'     => 'belum',
                    'target_url' => route('mahasiswa.surat-permohonan.show', $surat->id),
                ]);
            }

            Log::info('AUDIT LOG: Kaprodi officially approved MBKM letter application (Stage 3 ready for issuance)', [
                'approval_ref'  => $surat->approval_ref,
                'surat_id'      => $surat->id,
                'kaprodi_id'    => $user->id,
                'kaprodi_nama'  => $kaprodiNama,
                'prodi_id'      => $prodi->id,
                'client_ip'     => $request->ip(),
            ]);

            $siapTerbit = config('surat.issuance_gate_approved') && $inforArsipService->isConfigured();
            if ($siapTerbit) {
                TerbitkanSuratMagang::dispatch($surat->id)->afterCommit();
            }

            return redirect()->route('kaprodi.persetujuan.index')->with('success', $siapTerbit
                ? 'Surat disetujui dan masuk antrean penerbitan.'
                : 'Surat disetujui. Penerbitan menunggu aktivasi penomoran resmi dan Infor-Arsip.');
        });
    }

    /**
     * Kaprodi menolak permohonan surat.
     * Stage 3: hanya menunggu_kaprodi yang dapat ditolak, wajib alasan, lockForUpdate().
     */
    public function reject(Request $request, $id)
    {
        $prodi = $this->resolveKaprodiProdi();
        $user  = auth()->user();

        $request->validate([
            'catatan_kaprodi' => 'required|string|min:10|max:1000',
        ], [
            'catatan_kaprodi.required' => 'Alasan penolakan wajib diisi.',
            'catatan_kaprodi.min'      => 'Alasan penolakan minimal 10 karakter.',
        ]);

        return DB::transaction(function () use ($request, $id, $prodi, $user) {
            $surat = SuratPersetujuan::whereKey($id)->lockForUpdate()->firstOrFail();

            if ((int) $surat->prodi_id !== (int) $prodi->id) {
                Log::critical('SECURITY INCIDENT: Unauthorized cross-prodi rejection attempt blocked', [
                    'kaprodi_user_id' => $user->id,
                    'surat_id'        => $surat->id,
                    'client_ip'       => $request->ip(),
                ]);
                abort(403, 'Akses ditolak: Anda tidak berwenang menolak pengajuan dari Program Studi lain.');
            }

            // State machine ketat: hanya menunggu_kaprodi
            if ($surat->status !== 'menunggu_kaprodi') {
                return back()->with('error', 'Surat ini tidak dapat ditolak. Status saat ini: ' . $surat->status . '. Hanya surat berstatus "menunggu_kaprodi" yang dapat ditolak.');
            }

            $surat->update([
                'status'          => 'ditolak_kaprodi',
                'catatan_kaprodi' => $request->catatan_kaprodi,
                'kaprodi_user_id' => $user->id,
            ]);

            // Catat ActivityLog
            ActivityLog::create([
                'user_id'   => $user->id,
                'aktivitas' => 'Kaprodi ' . ($prodi->kaprodi_nama ?: $user->name) . ' menolak Surat Pengantar Magang [ID: ' . $surat->id . ']: ' . $request->catatan_kaprodi,
                'waktu'     => now(),
            ]);

            // Notifikasi ke mahasiswa — wajib sesuai BR dari audit
            $mahasiswaUserId = $surat->mahasiswa?->user_id;
            if ($mahasiswaUserId) {
                Notifikasi::create([
                    'user_id'    => $mahasiswaUserId,
                    'judul'      => 'Surat Pengantar Magang Ditolak',
                    'pesan'      => 'Surat Pengantar Magang Anda ke ' . $surat->resolvedInstansiNama() . ' ditolak oleh Kaprodi. Alasan: ' . $request->catatan_kaprodi . '. Anda dapat mengajukan permohonan baru.',
                    'status'     => 'belum',
                    'target_url' => route('mahasiswa.surat-permohonan.show', $surat->id),
                ]);
            }

            Log::info('AUDIT LOG: Kaprodi rejected letter application', [
                'surat_id'  => $surat->id,
                'kaprodi_id'=> $user->id,
                'reason'    => $request->catatan_kaprodi,
                'client_ip' => $request->ip(),
            ]);

            return redirect()->route('kaprodi.persetujuan.index')
                ->with('info', 'Permohonan surat telah ditolak dan dikembalikan dengan catatan evaluasi.');
        });
    }

    /**
     * Pratinjau berkas PDF awal.
     */
    public function previewPreliminaryPdf($id)
    {
        $prodi = $this->resolveKaprodiProdi();
        $surat = SuratPersetujuan::findOrFail($id);

        if ((int) $surat->prodi_id !== (int) $prodi->id) {
            abort(403, 'Akses ditolak.');
        }

        if (blank($surat->preliminary_pdf_path)) {
            abort(404, 'Berkas PDF awal belum digenerate.');
        }

        $storageDisk = config('surat.storage_disk', config('infor_arsip.storage_disk', 'local'));
        if (!Storage::disk($storageDisk)->exists($surat->preliminary_pdf_path)) {
            abort(404, 'File fisik PDF awal tidak ditemukan di private storage.');
        }

        return Storage::disk($storageDisk)->response($surat->preliminary_pdf_path, 'Pratinjau_' . $surat->approval_ref . '.pdf', [
            'Content-Type'  => 'application/pdf',
            'Cache-Control' => 'no-cache, private',
        ]);
    }
}
