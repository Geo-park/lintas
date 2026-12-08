<?php

namespace App\Console\Commands;

use App\Models\SuratPersetujuan;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ReconcileLetterDocumentsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'surat:reconcile 
                            {--dry-run : Menampilkan status dan pelaporan rekonsiliasi}
                            {--grace-minutes=15 : Batas usia berkas staging yang dianggap kandidat yatim (dalam menit)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Audit keselamatan dokumen fisik, berkas staging, dan verifikasi integritas metadata penerbitan surat resmi (Safety First: Report-Only)';

    /**
     * Execute the console command.
     *
     * Invarian Keselamatan Stage 4C.1 (ST4C-A01):
     * - Penghapusan otomatis berkas final PDF unreferenced DINONAKTIFKAN secara permanen.
     * - Seluruh berkas unreferenced dan berkas staging yatim diperlakukan sebagai REPORT-ONLY kandidat audit manual.
     * - Mencegah race condition penghapusan berkas final PDF yang sedang aktif digunakan oleh transaksi penerbitan lain.
     */
    public function handle(): int
    {
        $isDryRun = (bool) $this->option('dry-run');
        $graceMinutes = (int) $this->option('grace-minutes');

        $this->info('=== REKONSILIASI KESELAMATAN DOKUMEN & METADATA SURAT PERMOHONAN MAGANG ===');
        $this->info('Kebijakan: REPORT-ONLY & DATA SAFETY FIRST (Tidak Ada Penghapusan Otomatis)');
        $this->info('Mode: ' . ($isDryRun ? 'DRY-RUN' : 'LIVE AUDIT'));
        $this->info("Staging Grace Period: {$graceMinutes} menit");
        $this->newLine();

        $storageDisk = config('surat.storage_disk', 'local');
        $disk = Storage::disk($storageDisk);
        $storageDir = config('surat.storage_directory', 'preliminary_pdf');
        $stagingDir = "{$storageDir}/staging";

        $summary = [
            'healthy_documents' => 0,
            'orphaned_staging_candidates' => 0,
            'unreferenced_pdf_candidates' => 0,
            'state_c_integrity_errors' => 0,
            'state_d_partial_metadata_errors' => 0,
        ];

        // 1. Audit Staging Directory (Report-Only)
        $this->info('[1/4] Memeriksa kandidat berkas staging yatim...');
        if ($disk->exists($stagingDir)) {
            $stagingFiles = $disk->files($stagingDir);
            $now = Carbon::now();

            foreach ($stagingFiles as $filePath) {
                $lastModified = Carbon::createFromTimestamp($disk->lastModified($filePath));
                $ageMinutes = $lastModified->diffInMinutes($now);

                if ($ageMinutes >= $graceMinutes) {
                    $summary['orphaned_staging_candidates']++;
                    $this->warn(" -> Ditemukan berkas staging yatim (Kandidat Audit): {$filePath} (Usia: {$ageMinutes} menit)");
                    Log::info('RECONCILIATION: Orphaned staging candidate found (Report-Only)', [
                        'path' => $filePath,
                        'age_minutes' => $ageMinutes,
                    ]);
                }
            }
        }
        $this->line(" Selesai. Kandidat staging yatim ditemukan: {$summary['orphaned_staging_candidates']}");
        $this->newLine();

        // 2. Audit Unreferenced PDF Files di Direktori Final (ST4C-A01: Report-Only, Tidak Boleh Dihapus Otomatis)
        $this->info('[2/4] Memeriksa berkas PDF tanpa referensi database (unreferenced)...');
        if ($disk->exists($storageDir)) {
            $allFinalFiles = $disk->files($storageDir);
            $referencedPaths = SuratPersetujuan::whereNotNull('preliminary_pdf_path')
                ->pluck('preliminary_pdf_path')
                ->flip()
                ->all();

            foreach ($allFinalFiles as $filePath) {
                // Lewati subdirektori staging
                if (str_starts_with($filePath, $stagingDir)) {
                    continue;
                }

                if (!isset($referencedPaths[$filePath])) {
                    $summary['unreferenced_pdf_candidates']++;
                    $this->warn(" -> Ditemukan berkas PDF unreferenced (Kandidat Audit): {$filePath}");
                    Log::info('RECONCILIATION: Unreferenced preliminary PDF candidate found (Report-Only, Not Deleted)', [
                        'path' => $filePath,
                    ]);
                }
            }
        }
        $this->line(" Selesai. PDF unreferenced ditemukan: {$summary['unreferenced_pdf_candidates']}");
        $this->newLine();

        // 3. Audit Integritas Dokumen Terbit (State C)
        $this->info('[3/4] Memeriksa keutuhan fisik dokumen terbit (State C Integrity Check)...');
        $issuedLetters = SuratPersetujuan::whereNotNull('nomor_surat')
            ->whereNotNull('preliminary_pdf_path')
            ->whereNotNull('preliminary_pdf_hash')
            ->get();

        foreach ($issuedLetters as $surat) {
            $path = $surat->preliminary_pdf_path;
            if (!$disk->exists($path)) {
                $summary['state_c_integrity_errors']++;
                $this->error(" [STATE C ERROR] Surat ID #{$surat->id} [Nomor: {$surat->nomor_surat}]: Berkas fisik [{$path}] HILANG di storage privat.");
                Log::error('RECONCILIATION ALERT: Issued letter physical file missing', [
                    'surat_id' => $surat->id,
                    'nomor_surat' => $surat->nomor_surat,
                    'path' => $path,
                ]);
                continue;
            }

            $currentHash = hash_file('sha256', $disk->path($path));
            if (!hash_equals($surat->preliminary_pdf_hash, (string) $currentHash)) {
                $summary['state_c_integrity_errors']++;
                $this->error(" [STATE C ERROR] Surat ID #{$surat->id} [Nomor: {$surat->nomor_surat}]: Checksum SHA-256 berkas fisik TIDAK COCOK dengan rekaman database.");
                Log::error('RECONCILIATION ALERT: Issued letter physical file hash mismatch', [
                    'surat_id' => $surat->id,
                    'nomor_surat' => $surat->nomor_surat,
                    'expected' => $surat->preliminary_pdf_hash,
                    'actual' => $currentHash,
                ]);
            } else {
                $summary['healthy_documents']++;
            }
        }
        $this->line(" Selesai. Dokumen sehat: {$summary['healthy_documents']}, Pelanggaran integritas (State C): {$summary['state_c_integrity_errors']}");
        $this->newLine();

        // 4. Audit Metadata Parsial (State D)
        $this->info('[4/4] Memeriksa kondisi metadata parsial (State D Partial Metadata Check)...');
        $partialLetters = SuratPersetujuan::where(function ($query) {
            $query->whereNotNull('nomor_surat')
                  ->orWhereNotNull('preliminary_pdf_path')
                  ->orWhereNotNull('preliminary_pdf_hash');
        })->where(function ($query) {
            $query->whereNull('nomor_surat')
                  ->orWhereNull('preliminary_pdf_path')
                  ->orWhereNull('preliminary_pdf_hash');
        })->get();

        foreach ($partialLetters as $partial) {
            $summary['state_d_partial_metadata_errors']++;
            $this->error(" [STATE D ERROR] Surat ID #{$partial->id}: Metadata parsial terdeteksi (Nomor: " . ($partial->nomor_surat ?? 'NULL') . ", Path: " . ($partial->preliminary_pdf_path ?? 'NULL') . ", Hash: " . ($partial->preliminary_pdf_hash ?? 'NULL') . ")");
            Log::error('RECONCILIATION ALERT: Partial letter metadata detected', [
                'surat_id' => $partial->id,
                'nomor_surat' => $partial->nomor_surat,
                'path' => $partial->preliminary_pdf_path,
                'hash' => $partial->preliminary_pdf_hash,
            ]);
        }
        $this->line(" Selesai. Rekaman metadata parsial (State D) ditemukan: {$summary['state_d_partial_metadata_errors']}");
        $this->newLine();

        // Ringkasan Laporan 5 Kategori (ST4C.2 / P2-A07)
        $this->table(
            ['Kategori Dokumen / Rekonsiliasi', 'Jumlah', 'Kebijakan & Tindakan'],
            [
                ['Dokumen Terbit Sah & Utuh (HEALTHY)', $summary['healthy_documents'], 'Committed & Terverifikasi Utuh (Valid)'],
                ['Berkas PDF Unreferenced (UNREFERENCED_FINAL)', $summary['unreferenced_pdf_candidates'], 'Dilaporkan untuk Audit Manual (Report-Only, Tidak Dihapus)'],
                ['Berkas Staging Yatim (ORPHAN_STAGING_CANDIDATE)', $summary['orphaned_staging_candidates'], 'Dilaporkan untuk Audit Manual (Report-Only, Tidak Dihapus)'],
                ['Surat Rusak / Hash Mismatch (STATE_C)', $summary['state_c_integrity_errors'], 'Dilaporkan untuk Tindakan Administratif (Fail-Closed)'],
                ['Metadata Parsial / Inkonsisten (STATE_D)', $summary['state_d_partial_metadata_errors'], 'Dilaporkan untuk Tindakan Administratif (Fail-Closed)'],
            ]
        );

        $hasCriticalErrors = ($summary['state_c_integrity_errors'] > 0 || $summary['state_d_partial_metadata_errors'] > 0);
        $hasAuditCandidates = ($summary['unreferenced_pdf_candidates'] > 0 || $summary['orphaned_staging_candidates'] > 0);

        if ($hasCriticalErrors) {
            $this->error('STATUS SISTEM: CRITICAL_INTEGRITY_VIOLATION (State C / State D). Ditemukan pelanggaran integritas dokumen resmi. Diperlukan tindakan perbaikan administratif segera!');
            return Command::FAILURE;
        }

        if ($hasAuditCandidates) {
            $this->warn('STATUS SISTEM: AUDIT_CANDIDATES_PRESENT (UNREFERENCED_FINAL / ORPHAN_STAGING_CANDIDATE). Ditemukan ' . $summary['unreferenced_pdf_candidates'] . ' berkas final unreferenced dan ' . $summary['orphaned_staging_candidates'] . ' berkas staging yatim. Dokumen TIDAK dapat dinyatakan sepenuhnya aman hingga seluruh kandidat selesai diaudit secara manual.');
            return 2;
        }

        $this->info('STATUS SISTEM: HEALTHY. Seluruh ' . $summary['healthy_documents'] . ' dokumen committed dengan file fisik dan hash SHA-256 terverifikasi valid.');
        return Command::SUCCESS;
    }
}
