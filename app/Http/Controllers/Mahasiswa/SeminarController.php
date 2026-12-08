<?php
namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Concerns\HandlesSecurePublicFiles;
use App\Http\Controllers\Controller;
use App\Models\Dokumen;
use App\Models\KelayakanSeminar;
use App\Models\KelayakanSeminarCatatanHistory;
use App\Models\KelayakanSeminarDocumentValidation;
use App\Models\Notifikasi;
use App\Models\PengajuanMagang;
use App\Models\StatusHistory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDF;

class SeminarController extends Controller
{
    use HandlesSecurePublicFiles;
    public function index()
    {
        $mahasiswa = auth()->user()->mahasiswaProfile;
        if (!$mahasiswa) return view('mahasiswa.info-butuh-pengajuan', ['feature' => 'Seminar Magang']);

        $pengajuans = PengajuanMagang::with([
            'mitra', 'periode', 'dokumens', 'logbooks', 'absensis',
            'bimbingans.dosen.user', 'bimbinganFormals', 'pembimbingLapangan.user', 'kelayakanSeminar.catatanHistories.user', 'kelayakanSeminar.documentValidations', 'kelayakanSeminar.archives'
        ])
            ->where('mahasiswa_id', $mahasiswa->id)
            ->where('jenis_pengajuan', 'surat_keterangan')
            ->whereIn('status_pengajuan', ['berjalan', 'selesai'])
            ->latest()
            ->get();

        $eligibility = $pengajuans->mapWithKeys(fn($pengajuan) => [$pengajuan->id => $this->seminarEligibility($pengajuan)]);
        return view('mahasiswa.seminar.index', compact('pengajuans', 'eligibility'));
    }

    public function createKelayakan($pengajuanId)
    {
        $pengajuan = $this->findOwnedActiveKelayakanPengajuan($pengajuanId);
        if (!$pengajuan) {
            return redirect()
                ->route('mahasiswa.seminar.index')
                ->with('error', 'Kelayakan seminar belum dapat dikirim karena data penempatan magang belum tersedia. Silakan hubungi admin.');
        }

        $kelayakan = $pengajuan->kelayakanSeminar;
        $kelayakan?->loadMissing('archives');

        return view('mahasiswa.seminar.kelayakan-form', compact('pengajuan', 'kelayakan'));
    }

    public function storeKelayakan(Request $request, $pengajuanId)
    {
        $requestId = uniqid('kelayakan_', true);
        Log::info('Kelayakan seminar submit masuk', [
            'request_id' => $requestId,
            'user_id' => auth()->id(),
            'pengajuan_id' => $pengajuanId,
            'marker' => $request->input('kelayakan_form_marker'),
            'request_method' => $request->method(),
            'request_keys' => array_keys($request->except(['laporan_hasil_magang', 'laporan_hasil_magang_final', 'produk_magang', 'produk_magang_file', 'draft_jurnal'])),
            'has_laporan' => $request->hasFile('laporan_hasil_magang') || $request->hasFile('laporan_hasil_magang_final'),
            'has_produk' => $request->hasFile('produk_magang') || $request->hasFile('produk_magang_file') || $request->filled('produk_magang_link'),
            'has_jurnal' => $request->hasFile('draft_jurnal'),
        ]);

        $pengajuan = $this->findOwnedActiveKelayakanPengajuan($pengajuanId);
        if (!$pengajuan) {
            return redirect()
                ->route('mahasiswa.seminar.index')
                ->with('error', 'Kelayakan seminar belum dapat dikirim karena data penempatan magang belum tersedia. Silakan hubungi admin.');
        }

        if ($this->seminarSudahDiajukan($pengajuan)) {
            return redirect()
                ->route('mahasiswa.seminar.kelayakan.create', $pengajuan->id)
                ->with('error', 'Seminar sudah diajukan. Dokumen kelayakan tidak dapat diubah.');
        }

        if ($request->hasFile('laporan_hasil_magang_final') && !$request->hasFile('laporan_hasil_magang')) {
            $request->files->set('laporan_hasil_magang', $request->file('laporan_hasil_magang_final'));
        }
        if ($request->hasFile('produk_magang_file') && !$request->hasFile('produk_magang')) {
            $request->files->set('produk_magang', $request->file('produk_magang_file'));
        }

        $request->validate([
            'judul_laporan' => 'nullable|string|max:255',
            'output_magang' => 'nullable|string',
            'catatan_mahasiswa' => 'nullable|string|max:1000',
            'laporan_hasil_magang' => ['nullable', 'file', 'mimes:pdf', 'max:51200'],
            'draft_jurnal' => ['nullable', 'file', 'mimes:pdf', 'max:51200'],
            'produk_magang' => ['nullable', 'file', 'mimes:pdf,zip,rar,jpg,jpeg,png,ppt,pptx,xls,xlsx', 'max:51200'],
            'produk_magang_file' => ['nullable', 'file', 'mimes:pdf,zip,rar,jpg,jpeg,png,ppt,pptx,xls,xlsx', 'max:51200'],
            'produk_magang_link' => ['nullable', 'url', 'max:2048'],
        ], [
            'judul_laporan.max' => 'Judul laporan magang maksimal 255 karakter.',
            'catatan_mahasiswa.max' => 'Catatan tambahan maksimal 1000 karakter.',
            'laporan_hasil_magang.file' => 'File gagal diunggah, silakan coba lagi.',
            'laporan_hasil_magang.mimes' => 'Laporan Hasil Magang harus berupa file PDF.',
            'laporan_hasil_magang.max' => 'Ukuran file Laporan Hasil Magang melebihi batas maksimal 50 MB.',
            'draft_jurnal.file' => 'File gagal diunggah, silakan coba lagi.',
            'draft_jurnal.mimes' => 'Draft Jurnal harus berupa file PDF.',
            'draft_jurnal.max' => 'Ukuran file Draft Jurnal melebihi batas maksimal 50 MB.',
            'produk_magang.file' => 'File gagal diunggah, silakan coba lagi.',
            'produk_magang.mimes' => 'Produk Magang harus berupa PDF, ZIP, RAR, JPG, JPEG, PNG, PPT, PPTX, XLS, atau XLSX.',
            'produk_magang.max' => 'Ukuran file Produk Magang melebihi batas maksimal 50 MB.',
            'produk_magang_file.file' => 'File gagal diunggah, silakan coba lagi.',
            'produk_magang_file.mimes' => 'Produk Magang harus berupa PDF, ZIP, RAR, JPG, JPEG, PNG, PPT, PPTX, XLS, atau XLSX.',
            'produk_magang_file.max' => 'Ukuran file Produk Magang melebihi batas maksimal 50 MB.',
            'produk_magang_link.url' => 'Link Produk Magang harus berupa URL yang valid.',
            'produk_magang_link.max' => 'Link Produk Magang maksimal 2048 karakter.',
        ]);

        $dosenId = $this->resolveSingleDosenId($pengajuan);
        $pembimbingLapanganId = $this->resolveSinglePembimbingLapanganId($pengajuan);

        Log::info('Kelayakan seminar sebelum simpan', [
            'request_id' => $requestId,
            'mahasiswa_id' => $pengajuan->mahasiswa_id,
            'pengajuan_id' => $pengajuan->id,
            'dosen_id' => $dosenId,
            'pembimbing_lapangan_id' => $pembimbingLapanganId,
        ]);

        $reviewerPerluVerifikasi = !$dosenId || !$pembimbingLapanganId;
        if ($reviewerPerluVerifikasi) {
            Log::warning('Kelayakan seminar relasi reviewer perlu verifikasi admin', [
                'request_id' => $requestId,
                'pengajuan_id' => $pengajuan->id,
                'mahasiswa_id' => $pengajuan->mahasiswa_id,
                'dosen_id' => $dosenId,
                'pembimbing_lapangan_id' => $pembimbingLapanganId,
            ]);
        }

        $old = $pengajuan->kelayakanSeminar;
        $isUpdate = (bool) $old;
        $documentWasAvailable = [
            'laporan_hasil_magang' => filled($old?->laporan_hasil_magang),
            'draft_jurnal' => filled($old?->draft_jurnal),
            'produk_magang' => (bool) ($old?->documentAvailable('produk_magang') ?? false),
        ];
        try {
            $textChanged = false;
            if (filled($request->judul_laporan)) {
                $textChanged = $request->judul_laporan !== $pengajuan->judul_laporan;
                $pengajuan->update(['judul_laporan' => $request->judul_laporan]);
            }

            $canUpdateProduk = $this->studentCanUpdateDocument($old, 'produk_magang');
            $payload = [
                'mahasiswa_id' => $pengajuan->mahasiswa_id,
                'dosen_id' => $dosenId,
                'pembimbing_lapangan_id' => $pembimbingLapanganId,
                'laporan_hasil_magang' => $old?->laporan_hasil_magang,
                'output_magang' => $request->filled('output_magang') ? $request->output_magang : $old?->output_magang,
                'produk_magang' => $old?->produk_magang,
                'produk_magang_link' => ($canUpdateProduk && $request->filled('produk_magang_link')) ? $request->produk_magang_link : $old?->produk_magang_link,
                'draft_jurnal' => $old?->draft_jurnal,
                'catatan_mahasiswa' => $request->filled('catatan_mahasiswa') ? $request->catatan_mahasiswa : $old?->catatan_mahasiswa,
                'status' => 'menunggu_persetujuan',
                'status_persetujuan_dosen' => 'menunggu',
                'catatan_dosen' => null,
                'tanggal_persetujuan_dosen' => null,
                'status_persetujuan_pembimbing' => 'menunggu',
                'catatan_pembimbing' => null,
                'tanggal_persetujuan_pembimbing' => null,
            ];

            if (Schema::hasColumn('kelayakan_seminars', 'submitted_at')) {
                $payload['submitted_at'] = now();
            }

            if ($request->filled('output_magang') && $request->output_magang !== $old?->output_magang) {
                $textChanged = true;
            }
            if ($request->filled('catatan_mahasiswa') && $request->catatan_mahasiswa !== $old?->catatan_mahasiswa) {
                $textChanged = true;
            }

            $kelayakan = KelayakanSeminar::updateOrCreate(
                ['pengajuan_id' => $pengajuan->id],
                $payload
            );
            $this->ensureDocumentValidations($kelayakan);

            $linkResults = [];
            if ($canUpdateProduk && $request->filled('produk_magang_link') && $old?->produk_magang_link !== $request->produk_magang_link) {
                $isLinkUpdate = $documentWasAvailable['produk_magang'];
                $this->resetDocumentValidation(
                    $kelayakan,
                    'produk_magang',
                    'Mahasiswa ' . ($isLinkUpdate ? 'memperbarui' : 'mengirim') . ' link Produk Magang. Status validasi dokumen dikembalikan ke Menunggu Validasi.',
                    ['produk_magang_link' => $request->produk_magang_link]
                );
                $linkResults[] = [
                    'document_key' => 'produk_magang',
                    'label' => 'Produk Magang',
                    'action' => $isLinkUpdate ? 'diperbarui' : 'dikirim',
                ];
            }

            $fileResult = $this->storeKelayakanFilesSafely($request, $kelayakan, $requestId, $documentWasAvailable);
            $warnings = $fileResult['warnings'];
            $successItems = collect($fileResult['successes'])
                ->merge($linkResults)
                ->groupBy('document_key')
                ->map(function ($items) {
                    $first = $items->first();
                    return [
                        'document_key' => $first['document_key'],
                        'label' => $first['label'],
                        'action' => $items->contains(fn($item) => $item['action'] === 'diperbarui') ? 'diperbarui' : 'dikirim',
                    ];
                })
                ->values();
            $successMessages = $successItems
                ->map(fn($item) => $item['label'] . ' berhasil ' . $item['action'] . '.')
                ->all();
            $failureMessages = $fileResult['failures'];
            $updatedFiles = $fileResult['updated'];
            $kelayakan = $kelayakan->fresh(['pengajuan.mahasiswa', 'dosen.user', 'pembimbingLapangan.user']);

            foreach ($successItems as $item) {
                $this->notifyDocumentUploaded($kelayakan, $item['document_key'], $item['action'] === 'diperbarui');
            }

            Log::info('Kelayakan seminar berhasil disimpan', [
                'request_id' => $requestId,
                'kelayakan_id' => $kelayakan->id,
                'pengajuan_id' => $kelayakan->pengajuan_id,
                'status' => $kelayakan->status,
                'status_persetujuan_dosen' => $kelayakan->status_persetujuan_dosen,
                'status_persetujuan_pembimbing' => $kelayakan->status_persetujuan_pembimbing,
            ]);

            if (!$isUpdate && count($updatedFiles) === 0 && count($linkResults) === 0) {
                $this->sendKelayakanNotifications($kelayakan);
            }

            if ($kelayakan->requires_reupload_after_revision && $kelayakan->dokumenWajibTersedia()) {
                $kelayakan->update([
                    'reupload_completed_at' => now(),
                ]);
            }

            if ($successMessages !== [] || $failureMessages !== []) {
                $message = trim(implode(' ', array_merge($successMessages, $failureMessages)));
                $flashType = $failureMessages !== [] ? ($successMessages !== [] ? 'warning' : 'error') : 'success';
            } else {
                $needsVerification = $reviewerPerluVerifikasi || count($warnings) > 0 || !$kelayakan->laporan_hasil_magang || (!$kelayakan->produk_magang && !$kelayakan->produk_magang_link) || !$kelayakan->draft_jurnal;
                $message = $isUpdate ? ($textChanged ? 'Perubahan kelayakan seminar berhasil disimpan.' : 'Tidak ada perubahan Produk Magang yang disimpan.') : ($needsVerification
                    ? 'Kelayakan seminar berhasil dikirim. Dokumen atau data pembimbing yang belum lengkap akan diverifikasi kemudian.'
                    : 'Kelayakan seminar berhasil dikirim dan sedang menunggu persetujuan.');
                $flashType = 'success';
            }

            $redirect = redirect()
                ->route('mahasiswa.seminar.kelayakan.create', $pengajuan->id)
                ->with($flashType, $message);

            if (count($warnings) > 0) {
                $redirect->with('warning', implode(' ', $warnings));
            }

            return $redirect;
        } catch (\Throwable $e) {
            Log::error('Gagal menyimpan kelayakan seminar', [
                'request_id' => $requestId,
                'pengajuan_id' => $pengajuan->id,
                'mahasiswa_id' => $pengajuan->mahasiswa_id,
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()
                ->route('mahasiswa.seminar.kelayakan.create', $pengajuan->id)
                ->withInput()
                ->with('error', 'Perubahan kelayakan seminar gagal disimpan. Silakan coba kembali. Kode: ' . $requestId . '.');
        }
    }

    public function store(Request $request)
    {
        $request->validate([
            'pengajuan_id' => 'required|exists:pengajuan_magangs,id',
            'judul_laporan' => 'required|string|max:255',
            'laporan_seminar' => 'nullable|file|mimes:pdf|max:51200',
            'catatan' => 'nullable|string|max:500',
        ], [
            'laporan_seminar.max' => 'Ukuran Laporan Seminar maksimal 50 MB.',
        ]);

        $pengajuan = $this->findOwnedPengajuan($request->pengajuan_id);
        if ($this->seminarSudahDiajukan($pengajuan)) {
            return redirect()->route('mahasiswa.seminar.index')->with('success', 'Seminar sudah diajukan dan menunggu proses Admin.');
        }

        $eligibility = $this->seminarEligibility($pengajuan);
        if (!$eligibility['allowed']) return redirect()->back()->with('error', implode(' ', $eligibility['reasons']))->withInput();

        $laporanPath = $request->hasFile('laporan_seminar')
            ? $request->file('laporan_seminar')->store('documents/laporan-seminar', 'public')
            : $pengajuan->kelayakanSeminar?->laporan_hasil_magang;

        if (!$laporanPath) {
            return redirect()->back()->with('error', 'Laporan Hasil Magang belum tersedia untuk pengajuan seminar.');
        }

        Dokumen::updateOrCreate(
            ['pengajuan_id' => $pengajuan->id, 'jenis_dokumen' => 'laporan'],
            [
                'file_path' => $laporanPath,
                'tanggal_upload' => now()->toDateString(),
                'status_verifikasi' => 'valid',
            ]
        );

        $pengajuan->update([
            'judul_laporan' => $request->judul_laporan,
            'status_laporan' => 'valid',
            'status_seminar' => 'menunggu_jadwal',
            'catatan_mahasiswa' => $request->catatan,
        ]);

        StatusHistory::create([
            'pengajuan_id' => $pengajuan->id,
            'status' => 'seminar_diajukan',
            'keterangan' => $request->catatan ?: 'Mahasiswa mengajukan seminar magang.',
            'updated_by' => auth()->id(),
        ]);

        foreach (User::whereIn('role', ['admin', 'superadmin'])->get() as $admin) {
            $this->notify($admin->id, 'Pengajuan Seminar Magang', 'Mahasiswa ' . ($pengajuan->mahasiswa->nama_lengkap ?? '-') . ' mengajukan seminar magang.', route('admin.seminar.index'));
        }

        return redirect()->route('mahasiswa.seminar.index')->with('success', 'Pengajuan seminar berhasil dikirim dan menunggu jadwal admin.');
    }

    public function cancel($pengajuanId)
    {
        $pengajuan = $this->findOwnedPengajuan($pengajuanId);
        if ($pengajuan->status_seminar !== 'menunggu_jadwal' || $pengajuan->seminar_tanggal || $pengajuan->penilaian()->exists()) {
            return redirect()->back()->with('error', 'Seminar tidak dapat dibatalkan karena sudah dijadwalkan/selesai atau nilai sudah masuk.');
        }
        $pengajuan->update(['status_seminar' => 'dibatalkan']);
        StatusHistory::create(['pengajuan_id' => $pengajuan->id, 'status' => 'seminar_dibatalkan', 'keterangan' => 'Pengajuan seminar dibatalkan oleh mahasiswa.', 'updated_by' => auth()->id()]);
        return redirect()->route('mahasiswa.seminar.index')->with('success', 'Pengajuan seminar berhasil dibatalkan.');
    }

    public function file($kelayakanId, string $type)
    {
        $kelayakan = KelayakanSeminar::with('pengajuan')->findOrFail($kelayakanId);
        abort_unless($this->idsMatch($kelayakan->mahasiswa_id, auth()->user()->mahasiswaProfile?->id), 403);
        return $this->fileResponse($kelayakan, $type, false);
    }

    public function downloadSurat($pengajuanId)
    {
        $pengajuan = $this->findOwnedPengajuan($pengajuanId);
        abort_unless(in_array($pengajuan->status_seminar, ['terjadwal', 'selesai'], true), 403);
        $dokumen = Dokumen::where('pengajuan_id', $pengajuan->id)->where('jenis_dokumen', 'surat_seminar')->where('status_verifikasi', 'valid')->latest()->first();
        if ($dokumen && $this->publicFileExists($dokumen->file_path)) return $this->publicDownloadResponse($dokumen->file_path);
        $html = view('surat.sk_seminar', compact('pengajuan'))->render();
        $pdf = PDF::loadHTML($html)->setPaper('a4', 'portrait');
        $path = 'surat/sk_seminar_' . $pengajuan->id . '.pdf';
        Storage::disk('public')->put($path, $pdf->output());
        Dokumen::updateOrCreate(['pengajuan_id' => $pengajuan->id, 'jenis_dokumen' => 'surat_seminar'], ['file_path' => $path, 'tanggal_upload' => now(), 'status_verifikasi' => 'valid']);
        return $this->publicDownloadResponse($path);
    }

    private function findOwnedPengajuan($pengajuanId): PengajuanMagang
    {
        return PengajuanMagang::with(['mahasiswa.user', 'dokumens', 'logbooks', 'absensis', 'bimbingans.dosen.user', 'bimbinganFormals', 'mitra', 'pembimbingLapangan.user', 'kelayakanSeminar.catatanHistories.user', 'kelayakanSeminar.documentValidations', 'kelayakanSeminar.archives'])
            ->where('mahasiswa_id', auth()->user()->mahasiswaProfile?->id)
            ->findOrFail($pengajuanId);
    }

    private function findOwnedActiveKelayakanPengajuan($pengajuanId): ?PengajuanMagang
    {
        return PengajuanMagang::with(['mahasiswa.user', 'dokumens', 'logbooks', 'absensis', 'bimbingans.dosen.user', 'bimbinganFormals', 'mitra', 'pembimbingLapangan.user', 'kelayakanSeminar.catatanHistories.user', 'kelayakanSeminar.documentValidations', 'kelayakanSeminar.archives'])
            ->where('mahasiswa_id', auth()->user()->mahasiswaProfile?->id)
            ->where('jenis_pengajuan', 'surat_keterangan')
            ->whereIn('status_pengajuan', ['berjalan', 'selesai'])
            ->find($pengajuanId);
    }

    private function seminarSudahDiajukan(PengajuanMagang $pengajuan): bool
    {
        if ($pengajuan->kelayakanSeminar?->wajibUploadUlang()) {
            return $pengajuan->kelayakanSeminar->hasActiveSeminarSubmissionAfterReupload();
        }

        return in_array($pengajuan->status_seminar, ['menunggu_jadwal', 'terjadwal', 'selesai'], true)
            || filled($pengajuan->seminar_tanggal);
    }

    private function storeKelayakanFilesSafely(Request $request, KelayakanSeminar $kelayakan, string $requestId, array $documentWasAvailable = []): array
    {
        $warnings = [];
        $updated = [];
        $successes = [];
        $failures = [];
        $maxBytes = 51200 * 1024;
        $files = [
            'laporan_hasil_magang' => [
                'label' => 'Laporan Hasil Magang',
                'input_fields' => ['laporan_hasil_magang'],
                'column' => 'laporan_hasil_magang',
                'original_column' => 'laporan_hasil_magang_original_name',
                'directory' => 'documents/kelayakan-seminar/laporan',
                'allowed' => ['pdf'],
                'document_key' => 'laporan_hasil_magang',
                'dokumen' => 'laporan_hasil_magang',
                'catatan' => 'Laporan Hasil Magang dari Kelayakan Seminar',
            ],
            'produk_magang' => [
                'label' => 'Produk Magang',
                'input_fields' => ['produk_magang_file', 'produk_magang'],
                'column' => 'produk_magang',
                'original_column' => 'produk_magang_original_name',
                'directory' => 'documents/kelayakan-seminar/produk',
                'allowed' => ['pdf', 'zip', 'rar', 'jpg', 'jpeg', 'png', 'ppt', 'pptx', 'xls', 'xlsx'],
                'document_key' => 'produk_magang',
                'dokumen' => 'produk_magang',
                'catatan' => 'Produk Magang dari Kelayakan Seminar',
            ],
            'draft_jurnal' => [
                'label' => 'Draft Jurnal',
                'input_fields' => ['draft_jurnal'],
                'column' => 'draft_jurnal',
                'original_column' => 'draft_jurnal_original_name',
                'directory' => 'documents/kelayakan-seminar/draft-jurnal',
                'allowed' => ['pdf'],
                'document_key' => 'draft_jurnal',
                'dokumen' => 'draft_jurnal',
                'catatan' => 'Draft Jurnal dari Kelayakan Seminar',
            ],
        ];

        foreach ($files as $field => $config) {
            $file = null;
            foreach ($config['input_fields'] as $inputField) {
                if ($request->hasFile($inputField)) {
                    $file = $request->file($inputField);
                    break;
                }
            }

            if (!$file) {
                if (!$kelayakan->{$config['column']}) {
                    $warnings[] = $config['label'] . ' belum diunggah.';
                }
                continue;
            }

            if (! $this->studentCanUpdateDocument($kelayakan, $config['document_key'])) {
                $warnings[] = $config['label'] . ' sedang/telah disetujui pembimbing dan tidak dapat diubah, kecuali terdapat catatan revisi.';
                $failures[] = $config['label'] . ' gagal diperbarui, silakan coba lagi.';
                continue;
            }

            if (!$file instanceof UploadedFile) {
                Log::warning('Upload file kelayakan seminar bukan Illuminate UploadedFile', [
                    'request_id' => $requestId,
                    'kelayakan_id' => $kelayakan->id,
                    'pengajuan_id' => $kelayakan->pengajuan_id,
                    'field' => $field,
                    'class' => is_object($file) ? get_class($file) : gettype($file),
                ]);
                $warnings[] = $config['label'] . ' belum berhasil diterima sebagai file upload Laravel. Silakan unggah ulang.';
                $failures[] = $config['label'] . ' gagal diperbarui, silakan coba lagi.';
                continue;
            }

            Log::info('Kelayakan seminar file diterima', [
                'request_id' => $requestId,
                'kelayakan_id' => $kelayakan->id,
                'pengajuan_id' => $kelayakan->pengajuan_id,
                'field' => $field,
                'original_name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'error_code' => method_exists($file, 'getError') ? $file->getError() : null,
            ]);

            if (!$file->isValid()) {
                $warnings[] = $this->uploadErrorMessage($config['label'], method_exists($file, 'getError') ? $file->getError() : null);
                $failures[] = $config['label'] . ' gagal diperbarui, silakan coba lagi.';
                continue;
            }

            if ($file->getSize() > $maxBytes) {
                $warnings[] = 'Ukuran file ' . $config['label'] . ' melebihi batas maksimal 50 MB.';
                $failures[] = $config['label'] . ' gagal diperbarui, silakan coba lagi.';
                continue;
            }

            $extension = strtolower($file->getClientOriginalExtension());
            if (is_array($config['allowed']) && !in_array($extension, $config['allowed'], true)) {
                $warnings[] = $config['label'] === 'Produk Magang'
                    ? 'Produk Magang harus berupa PDF, ZIP, RAR, JPG, JPEG, PNG, PPT, PPTX, XLS, atau XLSX.'
                    : $config['label'] . ' harus berupa file PDF.';
                $failures[] = $config['label'] . ' gagal diperbarui, silakan coba lagi.';
                continue;
            }

            $path = null;
            $oldPath = $kelayakan->{$config['column']};
            $isUpdate = $documentWasAvailable[$config['document_key']] ?? filled($oldPath);
            $originalName = $file->getClientOriginalName();
            try {
                $filename = now()->format('YmdHis') . '-' . Str::uuid() . '.' . $extension;
                $path = $file->storeAs($config['directory'], $filename, 'public');
                if (!$path) {
                    $warnings[] = 'File ' . $config['label'] . ' tidak dapat disimpan di server. Silakan coba kembali atau hubungi admin.';
                    $failures[] = $config['label'] . ' gagal diperbarui, silakan coba lagi.';
                    continue;
                }
                $updatePayload = [$config['column'] => $path];
                if (Schema::hasColumn('kelayakan_seminars', $config['original_column'])) {
                    $updatePayload[$config['original_column']] = $originalName;
                }
                $kelayakan->update($updatePayload);
                $this->syncDokumenArsip($kelayakan->pengajuan_id, $config['dokumen'], $path, $config['catatan'], $originalName);
                $historyMetadata = ['file_path' => $path, 'file_original_name' => $originalName];
                if ($config['document_key'] === 'produk_magang' && filled($kelayakan->produk_magang_link)) {
                    $historyMetadata['produk_magang_link'] = $kelayakan->produk_magang_link;
                }

                $this->resetDocumentValidation(
                    $kelayakan,
                    $config['document_key'],
                    'Mahasiswa ' . ($isUpdate ? 'memperbarui' : 'mengirim') . ' file ' . $config['label'] . '. Status validasi dokumen dikembalikan ke Menunggu Validasi.',
                    $historyMetadata
                );
                $updated[] = $field;
                $successes[] = [
                    'document_key' => $config['document_key'],
                    'label' => $config['label'],
                    'action' => $isUpdate ? 'diperbarui' : 'dikirim',
                ];

                Log::info('File kelayakan seminar berhasil diperbarui', [
                    'kelayakan_id' => $kelayakan->id,
                    'field' => $field,
                    'old_path' => $oldPath,
                    'new_path' => $path,
                    'original_name' => $originalName,
                    'disk' => 'public',
                ]);

                // File lama Kelayakan Seminar dipertahankan sebagai arsip aktivitas dokumen.
            } catch (\Throwable $e) {
                if ($path) {
                    $kelayakan->update([$config['column'] => $oldPath]);
                    $this->deletePublicFileIfExists($path);
                }
                Log::warning('Upload file kelayakan seminar gagal diproses', [
                    'request_id' => $requestId,
                    'kelayakan_id' => $kelayakan->id,
                    'pengajuan_id' => $kelayakan->pengajuan_id,
                    'field' => $field,
                    'size' => $file->getSize(),
                    'error_code' => method_exists($file, 'getError') ? $file->getError() : null,
                    'message' => $e->getMessage(),
                ]);
                $warnings[] = 'File ' . $config['label'] . ' tidak dapat disimpan di server. Silakan coba kembali atau hubungi admin.';
                $failures[] = $config['label'] . ' gagal diperbarui, silakan coba lagi.';
            }
        }

        return [
            'warnings' => $warnings,
            'updated' => $updated,
            'successes' => $successes,
            'failures' => array_values(array_unique($failures)),
        ];
    }

    private function ensureDocumentValidations(KelayakanSeminar $kelayakan): void
    {
        foreach (KelayakanSeminarDocumentValidation::documentKeys() as $documentKey) {
            foreach (KelayakanSeminarDocumentValidation::reviewerRoles() as $role) {
                KelayakanSeminarDocumentValidation::firstOrCreate(
                    [
                        'kelayakan_seminar_id' => $kelayakan->id,
                        'document_key' => $documentKey,
                        'reviewer_role' => $role,
                    ],
                    [
                        'status' => 'menunggu',
                    ]
                );
            }
        }
    }

    private function studentCanUpdateDocument(?KelayakanSeminar $kelayakan, string $documentKey): bool
    {
        if (! $kelayakan || ! $kelayakan->documentAvailable($documentKey)) {
            return true;
        }

        $validations = $kelayakan->relationLoaded('documentValidations')
            ? $kelayakan->documentValidations
            : $kelayakan->documentValidations()->get();

        $statuses = $validations->where('document_key', $documentKey)->pluck('status')->all();

        return in_array('revisi', $statuses, true) || ! in_array('disetujui', $statuses, true);
    }

    private function resetDocumentValidation(KelayakanSeminar $kelayakan, string $documentKey, string $catatan, array $metadata = []): void
    {
        $this->ensureDocumentValidations($kelayakan);

        KelayakanSeminarDocumentValidation::where('kelayakan_seminar_id', $kelayakan->id)
            ->where('document_key', $documentKey)
            ->update([
                'status' => 'menunggu',
                'catatan' => null,
                'reviewed_at' => null,
                'updated_at' => now(),
            ]);

        $historyPayload = [
            'kelayakan_seminar_id' => $kelayakan->id,
            'user_id' => auth()->id(),
            'role_pemberi' => 'Mahasiswa',
            'nama_pemberi' => auth()->user()->mahasiswaProfile?->nama_lengkap ?? auth()->user()->name ?? auth()->user()->email,
            'document_key' => $documentKey,
            'status_tindakan' => 'menunggu',
            'catatan' => $catatan,
        ];

        foreach (['file_path', 'file_original_name', 'produk_magang_link'] as $column) {
            if (array_key_exists($column, $metadata) && Schema::hasColumn('kelayakan_seminar_catatan_histories', $column)) {
                $historyPayload[$column] = $metadata[$column];
            }
        }

        KelayakanSeminarCatatanHistory::create($historyPayload);
    }

    private function uploadErrorMessage(string $label, ?int $errorCode): string
    {
        return match ($errorCode) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran file ' . $label . ' melebihi batas maksimal 50 MB.',
            UPLOAD_ERR_PARTIAL => 'File ' . $label . ' hanya terunggah sebagian. Silakan unggah ulang.',
            UPLOAD_ERR_NO_TMP_DIR => 'Server tidak memiliki folder sementara untuk upload. Silakan hubungi admin.',
            UPLOAD_ERR_CANT_WRITE => 'File ' . $label . ' tidak dapat ditulis ke server. Silakan hubungi admin.',
            UPLOAD_ERR_EXTENSION => 'Upload file ' . $label . ' dihentikan oleh ekstensi server. Silakan hubungi admin.',
            default => 'File ' . $label . ' belum berhasil diterima oleh server. Silakan unggah ulang.',
        };
    }

    private function resolveSingleDosenId(PengajuanMagang $pengajuan): ?int
    {
        $candidateIds = $pengajuan->bimbingans
            ->pluck('dosen_id')
            ->filter()
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values();

        if ($candidateIds->count() !== 1) {
            return null;
        }

        return $candidateIds->first();
    }

    private function resolveSinglePembimbingLapanganId(PengajuanMagang $pengajuan): ?int
    {
        $candidateIds = collect([$pengajuan->pembimbing_lapangan_id])
            ->filter()
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values();

        if ($candidateIds->count() !== 1) {
            return null;
        }

        return $candidateIds->first();
    }


    private function logbookCutoffForKelayakan(PengajuanMagang $pengajuan): ?Carbon
    {
        if ($pengajuan->mahasiswa?->isAngkatanKhususSkKolektif() ?? false) {
            return Carbon::parse('2026-06-20 23:59:00');
        }

        return null;
    }

    private function seminarEligibility(PengajuanMagang $pengajuan): array
    {
        $reasons = [];
        if (!in_array($pengajuan->status_pengajuan, ['berjalan', 'selesai'], true)) $reasons[] = 'Pengajuan SK Magang belum berjalan/selesai.';
        if (!$pengajuan->kelayakanSeminar?->isApproved()) $reasons[] = 'Ajukan Seminar belum tersedia karena masih ada dokumen yang belum dikirim atau belum disetujui oleh kedua pembimbing.';
        $missingWeeks = [];
        if ($this->seminarSudahDiajukan($pengajuan) && in_array($pengajuan->status_seminar, ['menunggu_jadwal', 'terjadwal'], true)) $reasons[] = 'Masih ada pengajuan seminar aktif.';
        return ['allowed' => count($reasons) === 0, 'reasons' => $reasons, 'missing' => $missingWeeks];
    }

    private function findMissingWeeks(PengajuanMagang $pengajuan, $toDate = null): array
    {
        $start = $pengajuan->tanggal_mulai ? Carbon::parse($pengajuan->tanggal_mulai)->startOfWeek() : null;
        if (!$start) return [];
        $end = $toDate ? Carbon::parse($toDate) : ($pengajuan->tanggal_selesai ? Carbon::parse($pengajuan->tanggal_selesai) : Carbon::now());
        if ($pengajuan->tanggal_selesai && $end->greaterThan(Carbon::parse($pengajuan->tanggal_selesai))) {
            $end = Carbon::parse($pengajuan->tanggal_selesai);
        }
        $filled = $pengajuan->logbooks->mapWithKeys(fn($l) => [Carbon::parse($l->tanggal)->startOfWeek()->toDateString() => true]);
        $missing = [];
        for ($cursor = $start->copy(); $cursor->lessThanOrEqualTo($end); $cursor->addWeek()) if (!isset($filled[$cursor->toDateString()])) $missing[] = $cursor->toDateString();
        return $missing;
    }

    private function findMissingAbsensiDates(PengajuanMagang $pengajuan): array
    {
        $start = $pengajuan->tanggal_mulai ? Carbon::parse($pengajuan->tanggal_mulai) : null;
        if (!$start) return [];
        $end = $pengajuan->tanggal_selesai ? Carbon::parse($pengajuan->tanggal_selesai) : Carbon::now();
        $approved = $pengajuan->absensis->where('status', 'disetujui')->mapWithKeys(fn($a) => [Carbon::parse($a->tanggal)->toDateString() => true]);
        $missing = [];
        for ($cursor = $start->copy(); $cursor->lessThanOrEqualTo($end); $cursor->addDay()) {
            if ($cursor->isWeekday() && !isset($approved[$cursor->toDateString()])) $missing[] = $cursor->toDateString();
        }
        return $missing;
    }

    private function sendKelayakanNotifications(KelayakanSeminar $kelayakan): void
    {
        try {
            $namaMahasiswa = $kelayakan->pengajuan?->mahasiswa?->nama_lengkap ?? 'Mahasiswa';

            foreach ($this->reviewerNotificationTargets($kelayakan) as $target) {
                $this->notify(
                    $target['user_id'],
                    'Kelayakan Seminar Baru',
                    'Mahasiswa ' . $namaMahasiswa . ' mengirim bahan kelayakan seminar.',
                    $target['url']
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Notifikasi kelayakan seminar gagal dikirim', [
                'kelayakan_id' => $kelayakan->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function notifyDocumentUploaded(KelayakanSeminar $kelayakan, string $documentKey, bool $isUpdate): void
    {
        try {
            $labels = [
                'laporan_hasil_magang' => 'Laporan Hasil Magang',
                'draft_jurnal' => 'Draft Jurnal',
                'produk_magang' => 'Produk Magang',
            ];
            $documentLabel = $labels[$documentKey] ?? 'Dokumen Kelayakan';
            $namaMahasiswa = $kelayakan->pengajuan?->mahasiswa?->nama_lengkap ?? $kelayakan->mahasiswa?->nama_lengkap ?? 'Mahasiswa';
            $studentMessage = $documentLabel . ' berhasil ' . ($isUpdate ? 'diperbarui dan menunggu validasi ulang.' : 'dikirim dan menunggu validasi.');
            $reviewerMessage = $namaMahasiswa . ' ' . ($isUpdate ? 'memperbarui ' : 'mengirim ') . $documentLabel . ' dan menunggu validasi' . ($isUpdate ? ' ulang.' : '.');

            if ($kelayakan->pengajuan?->mahasiswa?->user) {
                $this->notify($kelayakan->pengajuan->mahasiswa->user->id, 'Dokumen Kelayakan Seminar', $studentMessage, route('mahasiswa.seminar.kelayakan.create', $kelayakan->pengajuan_id));
            } elseif ($kelayakan->mahasiswa?->user) {
                $this->notify($kelayakan->mahasiswa->user->id, 'Dokumen Kelayakan Seminar', $studentMessage, route('mahasiswa.seminar.kelayakan.create', $kelayakan->pengajuan_id));
            }

            foreach ($this->reviewerNotificationTargets($kelayakan) as $target) {
                $this->notify($target['user_id'], 'Dokumen Kelayakan Seminar', $reviewerMessage, $target['url']);
            }
        } catch (\Throwable $e) {
            Log::warning('Notifikasi dokumen kelayakan gagal dikirim', [
                'kelayakan_id' => $kelayakan->id,
                'document_key' => $documentKey,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function reviewerNotificationTargets(KelayakanSeminar $kelayakan): array
    {
        $kelayakan->loadMissing([
            'dosen.user',
            'pembimbingLapangan.user',
            'pengajuan.bimbingans.dosen.user',
            'pengajuan.pembimbingLapangan.user',
            'pengajuan.pembimbingLapanganLegacy.user',
        ]);

        $targets = collect();

        if ($kelayakan->dosen?->user) {
            $targets->push([
                'user_id' => $kelayakan->dosen->user->id,
                'url' => route('dosen.seminar.show', $kelayakan->id),
            ]);
        }

        foreach ($kelayakan->pengajuan?->bimbingans ?? collect() as $bimbingan) {
            if ($bimbingan->dosen?->user) {
                $targets->push([
                    'user_id' => $bimbingan->dosen->user->id,
                    'url' => route('dosen.seminar.show', $kelayakan->id),
                ]);
            }
        }

        if ($kelayakan->pembimbingLapangan?->user) {
            $targets->push([
                'user_id' => $kelayakan->pembimbingLapangan->user->id,
                'url' => route('pembimbing.seminar.show', $kelayakan->id),
            ]);
        }

        foreach ([$kelayakan->pengajuan?->pembimbingLapangan, $kelayakan->pengajuan?->pembimbingLapanganLegacy] as $pembimbing) {
            if ($pembimbing?->user) {
                $targets->push([
                    'user_id' => $pembimbing->user->id,
                    'url' => route('pembimbing.seminar.show', $kelayakan->id),
                ]);
            }
        }

        return $targets
            ->filter(fn($target) => filled($target['user_id']))
            ->unique('user_id')
            ->values()
            ->all();
    }

    private function notify($userId, $judul, $pesan, $targetUrl): void
    {
        Notifikasi::create(['user_id' => $userId, 'judul' => $judul, 'pesan' => $pesan, 'status' => 'belum', 'target_url' => $targetUrl]);
    }

    private function syncDokumenArsip(int $pengajuanId, string $jenis, string $path, string $catatan, ?string $originalName = null): void
    {
        $payload = [
            'file_path' => $path,
            'tanggal_upload' => now()->toDateString(),
            'status_verifikasi' => 'valid',
            'catatan' => $catatan,
        ];

        if ($originalName && Schema::hasColumn('dokumens', 'nama_file')) {
            $payload['nama_file'] = $originalName;
        }

        Dokumen::updateOrCreate(
            ['pengajuan_id' => $pengajuanId, 'jenis_dokumen' => $jenis],
            $payload
        );
    }

    private function fileResponse(KelayakanSeminar $kelayakan, string $type, bool $download)
    {
        [$path, $filename] = match ($type) {
            'produk' => [$kelayakan->produk_magang, $kelayakan->produk_magang_original_name],
            'jurnal' => [$kelayakan->draft_jurnal, $kelayakan->draft_jurnal_original_name],
            default => [$kelayakan->laporan_hasil_magang, $kelayakan->laporan_hasil_magang_original_name],
        };
        $filename = $filename ?: basename($this->normalizePublicPath($path) ?: $path);

        return $download ? $this->publicDownloadResponse($path, $filename) : $this->publicInlineResponse($path, $filename);
    }
}
