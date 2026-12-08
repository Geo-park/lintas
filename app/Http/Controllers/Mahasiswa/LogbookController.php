<?php
namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Concerns\HandlesSecurePublicFiles;
use App\Http\Controllers\Controller;
use App\Models\Logbook;
use App\Models\Notifikasi;
use App\Models\PengajuanMagang;
use PDF;
use Illuminate\Support\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class LogbookController extends Controller
{
    use HandlesSecurePublicFiles;
    public function index(Request $request, $pengajuanId)
    {
        $pengajuan = $this->findOwnedPengajuan($pengajuanId);
        if (!$this->hasPublishedSuratKeterangan($pengajuan)) {
            return view('mahasiswa.info-butuh-pengajuan', [
                'feature' => 'Diary Magang',
                'message' => $this->logbookLockedMessage($pengajuan),
            ]);
        }

        $query = Logbook::where('pengajuan_id', $pengajuanId);
        if ($request->filled('from')) $query->where('tanggal', '>=', $request->from);
        if ($request->filled('to')) $query->where('tanggal', '<=', $request->to);
        if ($request->filled('status')) $query->where('status_validasi', $request->status);
        $perPage = in_array((int) $request->input('per_page', 10), [5, 10, 15], true)
            ? (int) $request->input('per_page', 10)
            : 10;
        $logbooks  = $query->orderBy('tanggal', 'desc')->paginate($perPage)->withQueryString();
        $missing = $this->findMissingWeeks(
            $pengajuan,
            null,
            $pengajuan->mahasiswa?->isAngkatanKhususSkKolektif() ? $pengajuan->mahasiswa?->deadlineLaporanMagang() : null
        );
        return view('mahasiswa.logbook.index', compact('pengajuan', 'logbooks', 'missing'));
    }

    public function store(Request $request, $pengajuanId)
    {
        $pengajuan = $this->findOwnedPengajuan($pengajuanId);
        if (!$this->hasPublishedSuratKeterangan($pengajuan)) {
            return redirect()->back()->with('error', $this->logbookLockedMessage($pengajuan));
        }

        $isAngkatanKhusus = $pengajuan->mahasiswa?->isAngkatanKhususSkKolektif() ?? false;
        if ($isAngkatanKhusus && !$pengajuan->penempatanLengkap()) {
            return redirect()->back()->with('error', 'Diary Magang belum dapat diisi karena data penempatan magang belum lengkap.');
        }

        $request->validate([
            'tanggal'         => $isAngkatanKhusus ? 'required|date' : 'nullable|date',
            'kegiatan'        => 'required|string',
            'output_kegiatan' => 'required|string|max:2000',
            'kendala'         => 'nullable|string|max:2000',
            'solusi'          => 'nullable|string|max:2000',
            'jam_mulai'       => 'required',
            'jam_selesai'     => 'required',
            'bukti_foto'      => 'required|image|max:5120',
            'lampiran_pdf'    => 'nullable|file|mimes:pdf|max:10240',
        ], $this->lampiranValidationMessages());

        $tanggalLogbook = $isAngkatanKhusus ? $request->tanggal : now()->toDateString();
        $this->ensureTanggalDalamPeriode($pengajuan, $tanggalLogbook);

        $existingToday = Logbook::where('pengajuan_id', $pengajuan->id)->whereDate('tanggal', $tanggalLogbook)->first();
        if ($existingToday) {
            return redirect()->back()->withInput()->with('error', 'Diary Magang untuk tanggal tersebut sudah ada. Satu tanggal hanya boleh memiliki satu entri Diary Magang.');
        }

        $fotoPath = $request->file('bukti_foto')->store('images/logbook', 'public');

        $logbook = Logbook::create([
            'pengajuan_id'     => $pengajuanId,
            'tanggal'          => $tanggalLogbook,
            'kegiatan'         => $request->kegiatan,
            'output_kegiatan'  => $request->output_kegiatan,
            'kendala'          => $request->kendala,
            'solusi'           => $request->solusi,
            'jam_mulai'        => $request->jam_mulai,
            'jam_selesai'      => $request->jam_selesai,
            'bukti_foto'       => $fotoPath,
            'status_validasi'  => 'pending',
            'status_dosen'     => 'pending',
            'status_mitra'     => 'pending',
            'catatan_dosen'    => null,
            'catatan_mitra'    => null,
        ]);
        $lampiranWarning = $this->attachLampiranPdf($request, $pengajuan, $logbook);

        $pengajuan->loadMissing('mahasiswa', 'bimbingans.dosen.user', 'pembimbingLapangan.user', 'mitra.mitraUsers.user');
        foreach ($pengajuan->bimbingans as $bimbingan) {
            if ($bimbingan->dosen?->user) {
                Notifikasi::create([
                    'user_id' => $bimbingan->dosen->user->id,
                    'judul' => 'Diary Magang Baru',
                    'pesan' => 'Mahasiswa ' . ($pengajuan->mahasiswa->nama_lengkap ?? '-') . ' menginput logbook tanggal ' . $logbook->tanggal . '.',
                    'status' => 'belum',
                    'target_url' => route('dosen.logbook.show', $pengajuan->id),
                ]);
            }
        }

        if ($pengajuan->pembimbingLapangan?->user) {
            Notifikasi::create([
                'user_id' => $pengajuan->pembimbingLapangan->user->id,
                'judul' => 'Diary Magang Baru Mahasiswa Magang',
                'pesan' => 'Mahasiswa ' . ($pengajuan->mahasiswa->nama_lengkap ?? '-') . ' menginput logbook tanggal ' . $logbook->tanggal . '.',
                'status' => 'belum',
                'target_url' => route('pembimbing.logbook.show', $pengajuan->id),
            ]);
        } else {
            foreach (($pengajuan->mitra?->mitraUsers ?? collect()) as $mitraUser) {
                if ($mitraUser->user) {
                    Notifikasi::create([
                        'user_id' => $mitraUser->user->id,
                        'judul' => 'Diary Magang Baru Mahasiswa Magang',
                        'pesan' => 'Mahasiswa ' . ($pengajuan->mahasiswa->nama_lengkap ?? '-') . ' menginput logbook tanggal ' . $logbook->tanggal . '.',
                        'status' => 'belum',
                        'target_url' => route('mitra.logbook.show', $pengajuan->id),
                    ]);
                }
            }
        }

        $pengajuan = PengajuanMagang::findOrFail($pengajuanId);
        $missing = $this->findMissingWeeks($pengajuan);

        $msg = 'Diary Magang berhasil ditambahkan.';
        if (count($missing)) {
            $msg .= ' Peringatan: ditemukan minggu tanpa entri logbook.';
        }

        $redirect = redirect()->back()->with('success', $msg);
        if ($lampiranWarning) {
            $redirect->with('warning', $lampiranWarning);
        }

        return $redirect;
    }

    public function edit(Logbook $logbook)
    {
        $pengajuan = $this->findOwnedPengajuan($logbook->pengajuan_id);
        abort_unless($this->canModify($logbook), 403);

        return view('mahasiswa.logbook.edit', compact('pengajuan', 'logbook'));
    }

    public function update(Request $request, Logbook $logbook)
    {
        $pengajuan = $this->findOwnedPengajuan($logbook->pengajuan_id);
        if (!$this->canModify($logbook)) {
            return redirect()->route('mahasiswa.logbook.index', $pengajuan->id)->with('error', 'Diary Magang tidak dapat diubah karena sudah disetujui.');
        }

        $isAngkatanKhusus = $pengajuan->mahasiswa?->isAngkatanKhususSkKolektif() ?? false;
        if ($isAngkatanKhusus && !$pengajuan->penempatanLengkap()) {
            return redirect()->back()->with('error', 'Diary Magang belum dapat diisi karena data penempatan magang belum lengkap.');
        }

        $request->validate([
            'tanggal'         => $isAngkatanKhusus ? 'required|date' : 'nullable|date',
            'kegiatan'        => 'required|string',
            'output_kegiatan' => 'required|string|max:2000',
            'kendala'         => 'nullable|string|max:2000',
            'solusi'          => 'nullable|string|max:2000',
            'jam_mulai'       => 'required',
            'jam_selesai'     => 'required',
            'bukti_foto'      => 'nullable|image|max:5120',
            'lampiran_pdf'    => 'nullable|file|mimes:pdf|max:10240',
        ], $this->lampiranValidationMessages());

        $tanggalLogbook = $isAngkatanKhusus ? $request->tanggal : $logbook->tanggal;
        $this->ensureTanggalDalamPeriode($pengajuan, $tanggalLogbook);
        $duplikatTanggal = Logbook::where('pengajuan_id', $pengajuan->id)
            ->whereDate('tanggal', $tanggalLogbook)
            ->where('id', '!=', $logbook->id)
            ->exists();
        if ($duplikatTanggal) {
            return redirect()->back()->withInput()->with('error', 'Diary Magang untuk tanggal tersebut sudah ada. Satu tanggal hanya boleh memiliki satu entri Diary Magang.');
        }

        $data = $request->only(['kegiatan', 'output_kegiatan', 'kendala', 'solusi', 'jam_mulai', 'jam_selesai']);
        $data['tanggal'] = $tanggalLogbook;

        if (($logbook->status_dosen ?? 'pending') === 'revisi') {
            $data['status_dosen'] = 'pending';
            $data['catatan_dosen'] = null;
        }

        if (($logbook->status_mitra ?? 'pending') === 'revisi') {
            $data['status_mitra'] = 'pending';
            $data['catatan_mitra'] = null;
        }

        $nextDosen = $data['status_dosen'] ?? ($logbook->status_dosen ?: 'pending');
        $nextMitra = $data['status_mitra'] ?? ($logbook->status_mitra ?: 'pending');
        $data['status_validasi'] = ($nextDosen === 'disetujui' && $nextMitra === 'disetujui') ? 'disetujui' : 'pending';

        if ($request->hasFile('bukti_foto')) {
            if ($logbook->bukti_foto) {
                $this->deletePublicFileIfExists($logbook->bukti_foto);
            }
            $data['bukti_foto'] = $request->file('bukti_foto')->store('images/logbook', 'public');
        }

        $logbook->update($data);
        $lampiranWarning = $this->attachLampiranPdf($request, $pengajuan, $logbook);

        $redirect = redirect()->route('mahasiswa.logbook.index', $pengajuan->id)->with('success', 'Diary Magang berhasil diperbarui.');
        if ($lampiranWarning) {
            $redirect->with('warning', $lampiranWarning);
        }

        return $redirect;
    }

    public function destroy(Logbook $logbook)
    {
        $pengajuan = $this->findOwnedPengajuan($logbook->pengajuan_id);
        if (!$this->canModify($logbook)) {
            return redirect()->back()->with('error', 'Diary Magang tidak dapat dihapus karena sudah disetujui.');
        }

        if ($logbook->bukti_foto) {
            $this->deletePublicFileIfExists($logbook->bukti_foto);
        }
        if ($logbook->lampiran_pdf) {
            $this->deletePublicFileIfExists($logbook->lampiran_pdf);
        }
        $logbook->delete();

        return redirect()->route('mahasiswa.logbook.index', $pengajuan->id)->with('success', 'Diary Magang berhasil dihapus.');
    }
    public function previewFoto(Logbook $logbook)
    {
        $pengajuan = $this->findOwnedPengajuan($logbook->pengajuan_id);
        abort_unless($this->idsMatch($logbook->pengajuan_id, $pengajuan->id), 403);
        $extension = pathinfo($this->normalizePublicPath($logbook->bukti_foto) ?: $logbook->bukti_foto, PATHINFO_EXTENSION) ?: 'jpg'; return $this->publicInlineResponse($logbook->bukti_foto, 'Bukti Diary Magang ' . ($pengajuan->mahasiswa->nama_lengkap ?? 'Mahasiswa') . '.' . $extension);
    }

    public function export(Request $request, $pengajuanId)
    {
        $this->findOwnedPengajuan($pengajuanId);
        $pengajuan = PengajuanMagang::with(['mahasiswa', 'mitra', 'bimbingans.dosen', 'periode', 'dokumens'])->findOrFail($pengajuanId);
        if (!$this->hasPublishedSuratKeterangan($pengajuan)) {
            return redirect()->back()->with('error', 'Diary Magang belum dapat diexport. ' . $this->logbookLockedMessage($pengajuan));
        }
        $query = Logbook::where('pengajuan_id', $pengajuanId);

        if ($request->filled('from')) $query->where('tanggal', '>=', $request->from);
        if ($request->filled('to')) $query->where('tanggal', '<=', $request->to);
        if ($request->filled('status')) $query->where('status_validasi', $request->status);

        $logbooks = $query->orderBy('tanggal')->get();
        $missing = $this->findMissingWeeks($pengajuan, $logbooks, $request->to ?: now()->toDateString());

        $html = view('logbook.pdf', compact('pengajuan', 'logbooks', 'missing'))->render();
        $pdf = PDF::loadHTML($html)->setPaper('a4', 'portrait');

        return $pdf->download('logbook_pengajuan_' . $pengajuan->id . '.pdf');
    }

    private function canModify(Logbook $logbook): bool
    {
        return in_array($logbook->status_validasi, ['pending', 'revisi'], true)
            || in_array($logbook->status_dosen, ['pending', 'revisi'], true)
            || in_array($logbook->status_mitra, ['pending', 'revisi'], true);
    }
    private function findMissingWeeks(PengajuanMagang $pengajuan, $logbooks = null, $toDate = null)
    {
        $mulai = $pengajuan->tanggal_mulai ?: $pengajuan->mahasiswa?->defaultTanggalMulaiMagang();
        $selesai = $pengajuan->tanggal_selesai ?: $pengajuan->mahasiswa?->defaultTanggalSelesaiMagang();
        $start = $mulai ? Carbon::parse($mulai)->startOfWeek() : null;
        $end = $toDate ? Carbon::parse($toDate) : Carbon::now();
        if ($selesai && !$toDate) $end = Carbon::parse($selesai);
        if ($selesai && $end->greaterThan(Carbon::parse($selesai))) $end = Carbon::parse($selesai);
        if (!$start) return [];

        $weeks = [];
        $cursor = $start->copy();
        while ($cursor->lessThanOrEqualTo($end)) {
            $weeks[] = $cursor->toDateString();
            $cursor->addWeek();
        }

        $entries = $logbooks ?? $pengajuan->logbooks()->get();
        $filledWeeks = [];
        foreach ($entries as $e) {
            $w = Carbon::parse($e->tanggal)->startOfWeek()->toDateString();
            if (($e->status_dosen ?? 'pending') === 'disetujui' && ($e->status_mitra ?? 'pending') === 'disetujui') {
                $filledWeeks[$w] = true;
            }
        }

        $missing = [];
        foreach ($weeks as $w) {
            if (!isset($filledWeeks[$w])) $missing[] = $w;
        }
        return $missing;
    }

    private function findOwnedPengajuan($pengajuanId): PengajuanMagang
    {
        return PengajuanMagang::with(['dokumens', 'mahasiswa.angkatanMaster', 'bimbingans.dosen.user', 'mitra.mitraUsers.user'])
            ->where('mahasiswa_id', auth()->user()->mahasiswaProfile?->id)
            ->findOrFail($pengajuanId);
    }

    private function ensureTanggalDalamPeriode(PengajuanMagang $pengajuan, ?string $tanggal): void
    {
        if (!$tanggal) {
            abort(422, 'Tanggal logbook wajib diisi.');
        }

        $mulai = $pengajuan->tanggal_mulai ?: $pengajuan->mahasiswa?->defaultTanggalMulaiMagang();
        $selesai = $pengajuan->tanggal_selesai ?: $pengajuan->mahasiswa?->defaultTanggalSelesaiMagang();

        if (!$mulai || !$selesai) {
            abort(422, 'Tanggal magang belum lengkap. Silakan hubungi admin/fakultas.');
        }

        $tanggalLogbook = Carbon::parse($tanggal)->toDateString();
        if ($tanggalLogbook < Carbon::parse($mulai)->toDateString() || $tanggalLogbook > Carbon::parse($selesai)->toDateString()) {
            abort(422, 'Tanggal logbook harus berada dalam rentang tanggal magang.');
        }
    }

    private function hasPublishedSuratKeterangan(PengajuanMagang $pengajuan): bool
    {
        return $pengajuan->dokumens
            ->whereIn('jenis_dokumen', ['surat_keterangan_magang', 'sk_magang'])
            ->where('status_verifikasi', 'valid')
            ->whereNotNull('file_path')
            ->isNotEmpty();
    }

    private function logbookLockedMessage(PengajuanMagang $pengajuan): string
    {
        if ($pengajuan->mahasiswa?->isAngkatanKhususSkKolektif()) {
            return 'Diary Magang belum dapat diisi karena SK Magang atau data penempatan magang belum tersedia.';
        }

        return 'Diary Magang belum dapat diisi karena Surat Keterangan Magang belum diterbitkan.';
    }

    private function lampiranValidationMessages(): array
    {
        return [
            'lampiran_pdf.file' => 'Lampiran logbook harus berupa file PDF.',
            'lampiran_pdf.mimes' => 'Lampiran logbook harus berupa file PDF.',
            'lampiran_pdf.max' => 'Ukuran lampiran logbook maksimal 10 MB.',
        ];
    }

    private function attachLampiranPdf(Request $request, PengajuanMagang $pengajuan, Logbook $logbook): ?string
    {
        if (!$request->hasFile('lampiran_pdf')) {
            return null;
        }

        $file = $request->file('lampiran_pdf');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return 'Lampiran PDF tidak dapat disimpan di server. Diary Magang tetap disimpan tanpa lampiran.';
        }

        $oldPath = $logbook->lampiran_pdf;
        $newPath = null;

        try {
            $filename = now()->format('YmdHis') . '-' . Str::uuid() . '.' . strtolower($file->getClientOriginalExtension() ?: 'pdf');
            $newPath = $file->storeAs('logbook-lampiran/' . $pengajuan->mahasiswa_id, $filename, 'public');

            $logbook->forceFill(['lampiran_pdf' => $newPath])->save();

            if ($oldPath && $oldPath !== $newPath) {
                $this->deletePublicFileIfExists($oldPath);
            }

            return null;
        } catch (\Throwable $exception) {
            if ($newPath) {
                $this->deletePublicFileIfExists($newPath);
            }

            Log::warning('Lampiran PDF logbook gagal disimpan', [
                'user_id' => auth()->id(),
                'logbook_id' => $logbook->id,
                'pengajuan_id' => $pengajuan->id,
                'file_size' => $file->getSize(),
                'message' => $exception->getMessage(),
            ]);

            return 'Lampiran PDF tidak dapat disimpan di server. Diary Magang tetap disimpan tanpa lampiran.';
        }
    }

    private function inlineFile(string $path, string $filename)
    {
        $disk = Storage::disk('public');
        $absolutePath = $disk->path($path);
        $mime = $disk->mimeType($path) ?: 'application/octet-stream';

        return response()->stream(function () use ($absolutePath) {
            readfile($absolutePath);
        }, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) filesize($absolutePath),
            'Content-Disposition' => HeaderUtils::makeDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $filename),
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}


