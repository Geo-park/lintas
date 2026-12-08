<?php

namespace App\Services;

use App\Exceptions\AdministrativeApprovalGateException;
use App\Exceptions\LetterIntegrityException;
use App\Exceptions\LetterIssuanceException;
use App\Exceptions\LetterPartialMetadataException;
use App\Models\ActivityLog;
use App\Models\SuratPersetujuan;
use App\Support\IssuanceFaultSeam;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class LetterIssuanceService
{
    private const PROCESS_INIT = 'INIT';
    private const PROCESS_STAGING_CREATED = 'STAGING_CREATED';
    private const PROCESS_STAGING_VERIFIED = 'STAGING_VERIFIED';
    private const PROCESS_FINAL_PUBLISHED = 'FINAL_PUBLISHED';
    private const PROCESS_METADATA_COMMITTED = 'METADATA_COMMITTED';
    private const PROCESS_OUTCOME_UNKNOWN = 'OUTCOME_UNKNOWN';

    public function __construct(
        protected DocumentNumberService $documentNumberService,
        protected ?IssuanceFaultSeam $faultSeam = null
    ) {}

    /**
     * Menerbitkan nomor surat resmi dan menghasilkan preliminary PDF untuk surat yang telah disetujui Kaprodi.
     *
     * State Machine Lifecycle:
     * - State A (Belum Diterbitkan): nomor_surat == null && path == null && hash == null -> Lanjut proses penerbitan baru.
     * - State B (Sudah Diterbitkan & Valid): nomor_surat != null && path != null && hash != null && file exists && hash matches -> Return existing doc (idempoten).
     * - State C (Integritas Gagal): nomor_surat != null && path != null && hash != null TETAPI file hilang / hash mismatch -> Fail closed, throw LetterIntegrityException.
     * - State D (Metadata Parsial): salah satu atau dua dari ketiga metadata bernilai null/inkonsisten -> Fail closed, throw LetterPartialMetadataException.
     *
     * @param int|SuratPersetujuan $surat
     * @param Carbon|null $date
     * @return array [ 'surat' => SuratPersetujuan, 'nomor_surat' => string, 'pdf_path' => string, 'pdf_hash' => string, 'already_issued' => bool ]
     *
     * @throws AdministrativeApprovalGateException
     * @throws LetterIntegrityException
     * @throws LetterPartialMetadataException
     * @throws LetterIssuanceException
     * @throws Throwable
     */
    public function issue(int|SuratPersetujuan $surat, ?Carbon $date = null): array
    {
        // 1. Verifikasi Administrative Approval Gate
        $this->verifyApprovalGate();

        $suratId = $surat instanceof SuratPersetujuan ? $surat->id : (int) $surat;

        $storageDisk = config('surat.storage_disk', 'local');
        $disk = Storage::disk($storageDisk);
        $storageDir = config('surat.storage_directory', 'preliminary_pdf');
        $stagingDir = "{$storageDir}/staging";

        $isMockDisk = ($disk instanceof \Mockery\MockInterface)
            || !method_exists($disk, 'path')
            || config("filesystems.disks.{$storageDisk}.driver") !== 'local';

        $connection = DB::connection();
        $initialTxLevel = $connection->transactionLevel();

        $processStage = self::PROCESS_INIT;
        $trackedStagingRelativePath = null;
        $trackedStagingAbsolutePath = null;
        $trackedFinalRelativePath = null;
        $trackedFinalAbsolutePath = null;
        $expectedSize = null;
        $expectedHash = null;
        $inTransaction = false;

        try {
            $connection->beginTransaction();
            $inTransaction = true;

            // Baris surat dikunci secara pesimistik di level PostgreSQL (SELECT ... FOR UPDATE)
            $suratModel = SuratPersetujuan::with(['mahasiswa.prodi', 'mahasiswa.user', 'mitra', 'prodi'])
                ->whereKey($suratId)
                ->lockForUpdate()
                ->firstOrFail();

            // 2. Validasi status harus disetujui_kaprodi
            if ($suratModel->status !== 'disetujui_kaprodi') {
                throw new LetterIssuanceException(
                    "Surat permohonan magang tidak dalam status yang sah untuk penerbitan. Status saat ini: '{$suratModel->status}'. Hanya surat berstatus 'disetujui_kaprodi' yang dapat diterbitkan."
                );
            }

            // 3. State Machine Validation (State A, B, C, D)
            $hasNomor = !blank($suratModel->nomor_surat);
            $hasPath = !blank($suratModel->preliminary_pdf_path);
            $hasHash = !blank($suratModel->preliminary_pdf_hash);

            if ($hasNomor && $hasPath && $hasHash) {
                // Cek keberadaan berkas fisik
                if (!$disk->exists($suratModel->preliminary_pdf_path)) {
                    Log::error('LETTER INTEGRITY BREACH: Physical preliminary PDF file missing for issued letter (State C)', [
                        'surat_id' => $suratModel->id,
                        'nomor_surat' => $suratModel->nomor_surat,
                        'expected_path' => $suratModel->preliminary_pdf_path,
                    ]);

                    throw new LetterIntegrityException(
                        "Integritas dokumen surat resmi gagal (State C): Berkas fisik preliminary PDF [{$suratModel->preliminary_pdf_path}] tidak ditemukan pada disk privat. Alokasi nomor baru diblokir untuk menjaga keabsahan dokumen resmi."
                    );
                }

                // Cek kesesuaian hash fisik
                $physicalHash = @hash_file('sha256', $disk->path($suratModel->preliminary_pdf_path));
                if ($physicalHash === false || !hash_equals($suratModel->preliminary_pdf_hash, (string) $physicalHash)) {
                    Log::error('LETTER INTEGRITY BREACH: Checksum SHA-256 mismatch for issued letter (State C)', [
                        'surat_id' => $suratModel->id,
                        'nomor_surat' => $suratModel->nomor_surat,
                        'expected_hash' => $suratModel->preliminary_pdf_hash,
                        'actual_hash' => $physicalHash,
                    ]);

                    throw new LetterIntegrityException(
                        "Integritas dokumen surat resmi gagal (State C): Checksum SHA-256 berkas fisik tidak cocok dengan rekaman database. Alokasi nomor baru diblokir untuk mencegah manipulasi dokumen resmi."
                    );
                }

                // State B: Sudah Diterbitkan dan Valid
                $connection->commit();
                $inTransaction = false;

                Log::info('IDEMPOTENT ISSUANCE: Surat permohonan sudah diterbitkan sebelumnya dan terverifikasi utuh (State B)', [
                    'surat_id' => $suratModel->id,
                    'nomor_surat' => $suratModel->nomor_surat,
                    'approval_ref' => $suratModel->approval_ref,
                ]);

                return [
                    'surat' => $suratModel,
                    'nomor_surat' => $suratModel->nomor_surat,
                    'pdf_path' => $suratModel->preliminary_pdf_path,
                    'pdf_hash' => $suratModel->preliminary_pdf_hash,
                    'already_issued' => true,
                ];
            }

            if ($hasNomor || $hasPath || $hasHash) {
                // State D: Metadata Parsial / Inkonsisten
                Log::error('LETTER PARTIAL METADATA: Inconsistent metadata fields detected (State D)', [
                    'surat_id' => $suratModel->id,
                    'nomor_surat' => $suratModel->nomor_surat,
                    'preliminary_pdf_path' => $suratModel->preliminary_pdf_path,
                    'preliminary_pdf_hash' => $suratModel->preliminary_pdf_hash,
                ]);

                throw new LetterPartialMetadataException(
                    "Kondisi metadata penerbitan surat parsial/inkonsisten (State D: nomor_surat, preliminary_pdf_path, atau preliminary_pdf_hash tidak lengkap). Alokasi nomor baru diblokir. Diperlukan tindakan rekonsiliasi eksplisit."
                );
            }

            // State A: Belum Diterbitkan (Semua metadata kosong). Lanjutkan penerbitan baru!

            // 4. Validasi kelengkapan data snapshot mahasiswa, instansi, dan Kaprodi
            $this->validateLetterCompleteness($suratModel);

            $unitCode = config('surat.default_unit_code', 'Un.17/F.VI.J.3');
            $classificationCode = config('surat.default_classification_code', 'PP.001');
            $docTypePrefix = config('surat.doc_type_prefix', '4');

            // 5. Alokasi nomor surat resmi melalui DocumentNumberService (atomik & row-level locked)
            $numberResult = $this->documentNumberService->generateNomorSuratMagang(
                $date,
                $unitCode,
                $classificationCode,
                $docTypePrefix
            );

            $nomorSurat = $numberResult['nomor_surat'];
            $suratModel->nomor_surat = $nomorSurat;

            // 6. Render PDF bytes di memori sebelum menyentuh filesystem
            $pdf = Pdf::loadView('surat.preliminary_pdf', ['surat' => $suratModel])
                ->setPaper('a4', 'portrait');

            $pdfBytes = $pdf->output();

            if (empty($pdfBytes)) {
                throw new LetterIssuanceException('Gagal menghasilkan berkas PDF awal: keluaran render kosong.');
            }

            // 7. Tulis & verifikasi berkas staging dengan identitas unik attempt
            $attemptUuid = (string) Str::uuid();
            $stagingFileName = "stage_{$suratModel->id}_{$attemptUuid}.pdf";
            $stagingRelativePath = "{$stagingDir}/{$stagingFileName}";
            $trackedStagingRelativePath = $stagingRelativePath;
            $processStage = self::PROCESS_STAGING_CREATED;

            if ($isMockDisk) {
                $putSuccess = $disk->put($stagingRelativePath, $pdfBytes);
                if (!$putSuccess || !$disk->exists($stagingRelativePath) || (int) $disk->size($stagingRelativePath) <= 0) {
                    throw new LetterIssuanceException('Gagal menulis berkas PDF ke media penyimpanan staging atau berkas berukuran kosong.');
                }
                $expectedSize = strlen($pdfBytes);
                $expectedHash = method_exists($disk, 'path') && @is_file($disk->path($stagingRelativePath))
                    ? @hash_file('sha256', $disk->path($stagingRelativePath))
                    : hash('sha256', $pdfBytes);
            } else {
                $stagingAbsolutePath = $disk->path($stagingRelativePath);
                $trackedStagingAbsolutePath = $stagingAbsolutePath;
                $stagingMeta = $this->writeAndVerifyStagingFile($stagingAbsolutePath, $pdfBytes);
                $expectedSize = $stagingMeta['size'];
                $expectedHash = $stagingMeta['hash'];
            }

            $processStage = self::PROCESS_STAGING_VERIFIED;

            // 8. Publikasikan berkas lengkap ke path final secara atomik tanpa overwrite (link O_EXCL)
            $cleanNomor = Str::slug(str_replace(['/', '\\'], '-', $nomorSurat));
            $fileName = "Surat_Pengantar_{$cleanNomor}_{$suratModel->approval_ref}.pdf";
            $finalRelativePath = "{$storageDir}/{$fileName}";

            if ($isMockDisk) {
                if ($disk->exists($finalRelativePath)) {
                    throw new LetterIssuanceException("Berkas final sudah ada di path [{$finalRelativePath}]. Overwrite dokumen resmi dilarang.");
                }
                $trackedFinalRelativePath = $finalRelativePath;
                $copyOk = $disk->copy($stagingRelativePath, $finalRelativePath);
                if (!$copyOk || !$disk->exists($finalRelativePath)) {
                    throw new LetterIssuanceException('Gagal memindahkan berkas PDF dari staging ke direktori final.');
                }
                $finalHash = (string) $expectedHash;
                $processStage = self::PROCESS_FINAL_PUBLISHED;
            } else {
                $finalAbsolutePath = $disk->path($finalRelativePath);

                if ($this->faultSeam?->onBeforePublication !== null) {
                    ($this->faultSeam->onBeforePublication)($suratModel, $trackedStagingAbsolutePath, $finalAbsolutePath);
                }

                $finalHash = $this->publishStagingAtomically(
                    $trackedStagingAbsolutePath,
                    $finalAbsolutePath,
                    $finalRelativePath,
                    (int) $expectedSize,
                    (string) $expectedHash,
                    $trackedFinalRelativePath,
                    $trackedFinalAbsolutePath,
                    $processStage
                );
            }

            // 9. Update metadata surat dan catat audit aktivitas di dalam transaksi PostgreSQL
            $suratModel->preliminary_pdf_path = $finalRelativePath;
            $suratModel->preliminary_pdf_hash = $finalHash;
            $suratModel->save();

            ActivityLog::create([
                'user_id' => auth()->id() ?? $suratModel->kaprodi_user_id,
                'aktivitas' => "Penerbitan nomor surat resmi [Nomor: {$nomorSurat}] dan berkas preliminary PDF [Ref: {$suratModel->approval_ref}]",
                'waktu' => now(),
            ]);

            if ($this->faultSeam?->onBeforeCommit !== null) {
                ($this->faultSeam->onBeforeCommit)($connection, $suratModel, $finalRelativePath);
            }

            // 10. Commit boundary
            if ($this->faultSeam?->onCommitBoundary !== null) {
                ($this->faultSeam->onCommitBoundary)($connection, $suratModel, $finalRelativePath);
            } else {
                $connection->commit();
            }

            $inTransaction = false;
            $processStage = self::PROCESS_METADATA_COMMITTED;

            // 11. Hapus berkas staging setelah COMMIT database benar-benar berhasil (METADATA_COMMITTED)
            $this->safeDeleteStaging($disk, $trackedStagingRelativePath, $trackedStagingAbsolutePath, $isMockDisk);
            $trackedStagingRelativePath = null;
            $trackedStagingAbsolutePath = null;

            Log::info('LETTER ISSUANCE SUCCESS: Preliminary PDF generated and officially numbered', [
                'surat_id' => $suratModel->id,
                'nomor_surat' => $nomorSurat,
                'approval_ref' => $suratModel->approval_ref,
                'pdf_path' => $finalRelativePath,
                'pdf_hash' => $finalHash,
            ]);

            if ($this->faultSeam?->onAfterCommit !== null) {
                ($this->faultSeam->onAfterCommit)($suratModel, $finalRelativePath);
            }

            return [
                'surat' => $suratModel,
                'nomor_surat' => $nomorSurat,
                'pdf_path' => $finalRelativePath,
                'pdf_hash' => $finalHash,
                'already_issued' => false,
            ];
        } catch (Throwable $e) {
            // Rollback hanya jika transaksi/savepoint milik pemanggilan ini masih aktif
            if ($inTransaction && $connection->transactionLevel() > $initialTxLevel) {
                try {
                    $connection->rollBack();
                } catch (Throwable $rbError) {
                    $processStage = self::PROCESS_OUTCOME_UNKNOWN;
                    Log::critical('COMMIT_OUTCOME_UNKNOWN: Rollback attempt failed at outer boundary', [
                        'surat_id' => $suratId,
                        'error' => $rbError->getMessage(),
                    ]);
                }
            } elseif ($processStage === self::PROCESS_FINAL_PUBLISHED) {
                // Exception terjadi tepat pada atau setelah commit boundary sehingga outcome tidak pasti
                $processStage = self::PROCESS_OUTCOME_UNKNOWN;
            }

            // ST4C.2 / P2-A05: Durabilitas Audit Log State C dan State D di LUAR transaksi gagal
            if ($e instanceof LetterIntegrityException || $e instanceof LetterPartialMetadataException) {
                try {
                    $actorId = auth()->id();
                    if (!$actorId) {
                        $suratRow = DB::table('surat_persetujuans')->where('id', $suratId)->select('kaprodi_user_id')->first();
                        $actorId = $suratRow->kaprodi_user_id ?? null;
                    }

                    ActivityLog::create([
                        'user_id' => $actorId,
                        'aktivitas' => $e->getMessage(),
                        'waktu' => now(),
                    ]);
                } catch (Throwable $auditErr) {
                    Log::error('FAILED_TO_PERSIST_AUDIT_LOG: ' . $auditErr->getMessage());
                }
            }

            // ST4C.2 / ST4C.3 P1-01: Zero Data Loss Policy pada berkas final yang telah dipublikasikan
            if ($trackedFinalRelativePath && $disk->exists($trackedFinalRelativePath)) {
                Log::critical('COMMIT_OUTCOME_UNKNOWN: Final PDF preserved on disk for manual reconciliation or State B recovery. Automatic deletion is disabled.', [
                    'surat_id' => $suratId,
                    'process_stage' => $processStage,
                    'final_path' => $trackedFinalRelativePath,
                    'exception' => $e->getMessage(),
                ]);
            }

            // ST4C.3 P2-05: Recovery-Aware Staging Cleanup
            $this->handleRecoveryAwareStagingCleanup(
                $disk,
                $isMockDisk,
                $processStage,
                $e,
                $trackedStagingRelativePath,
                $trackedStagingAbsolutePath,
                $trackedFinalAbsolutePath,
                $expectedSize,
                $expectedHash,
                $suratId
            );

            Log::error('LETTER ISSUANCE OUTER FAILURE: Exception caught at outer boundary', [
                'surat_id' => $suratId,
                'process_stage' => $processStage,
                'tracked_staging_path' => $trackedStagingRelativePath,
                'tracked_final_path' => $trackedFinalRelativePath,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Menulis berkas staging secara eksklusif dan memverifikasi flush, fsync, close, ukuran, serta SHA-256 (P2-02).
     *
     * @return array{size: int, hash: string}
     * @throws LetterIssuanceException
     */
    protected function writeAndVerifyStagingFile(string $stagingAbsolutePath, string $pdfBytes): array
    {
        $stagingDirAbs = dirname($stagingAbsolutePath);
        if (!is_dir($stagingDirAbs) && !@mkdir($stagingDirAbs, 0755, true) && !is_dir($stagingDirAbs)) {
            throw new LetterIssuanceException("Gagal membuat direktori staging [{$stagingDirAbs}].");
        }

        $handle = @fopen($stagingAbsolutePath, 'xb');
        if ($handle === false) {
            throw new LetterIssuanceException("Gagal membuka berkas staging eksklusif [{$stagingAbsolutePath}].");
        }

        $expectedLength = strlen($pdfBytes);
        $writtenTotal = 0;

        try {
            while ($writtenTotal < $expectedLength) {
                $chunk = fwrite($handle, substr($pdfBytes, $writtenTotal));
                if ($chunk === false || $chunk === 0) {
                    throw new LetterIssuanceException("Gagal menulis byte lengkap ke berkas staging (tertulis {$writtenTotal}/{$expectedLength} bytes).");
                }
                $writtenTotal += $chunk;
            }

            if ($this->faultSeam?->onStagingWrite !== null) {
                ($this->faultSeam->onStagingWrite)($handle, $stagingAbsolutePath);
            }

            if (!fflush($handle)) {
                throw new LetterIssuanceException('Gagal melakukan fflush() pada buffer berkas staging.');
            }

            if (function_exists('fsync')) {
                // Catatan deployment: pada Windows NTFS / beberapa VM storage, fsync bersifat best-effort terhadap cache disk OS
                @fsync($handle);
            }
        } catch (Throwable $e) {
            if (is_resource($handle)) {
                @fclose($handle);
            }
            throw $e;
        }

        if (!fclose($handle)) {
            throw new LetterIssuanceException('Gagal menutup handle berkas staging setelah penulisan.');
        }

        clearstatcache(true, $stagingAbsolutePath);
        $actualSize = @filesize($stagingAbsolutePath);
        if ($actualSize === false || $actualSize <= 0 || $actualSize !== $expectedLength) {
            throw new LetterIssuanceException(
                'Gagal menulis berkas PDF ke media penyimpanan staging atau penulisan parsial terdeteksi (ukuran berkas tidak sesuai).'
            );
        }

        $stagingHash = @hash_file('sha256', $stagingAbsolutePath);
        if ($stagingHash === false || strlen($stagingHash) !== 64) {
            throw new LetterIssuanceException('Gagal menghitung checksum SHA-256 berkas staging.');
        }

        return [
            'size' => $actualSize,
            'hash' => $stagingHash,
        ];
    }

    /**
     * Memublikasikan berkas staging lengkap ke path final secara atomik tanpa overwrite via POSIX/NTFS hard link (P2-01).
     *
     * @throws LetterIssuanceException
     */
    protected function publishStagingAtomically(
        string $stagingAbsolutePath,
        string $finalAbsolutePath,
        string $finalRelativePath,
        int $expectedSize,
        string $expectedHash,
        ?string &$trackedFinalRelativePath,
        ?string &$trackedFinalAbsolutePath,
        string &$processStage
    ): string {
        clearstatcache(true, $finalAbsolutePath);
        if (file_exists($finalAbsolutePath)) {
            throw new LetterIssuanceException("Berkas final sudah ada di path [{$finalRelativePath}]. Overwrite dokumen resmi dilarang.");
        }

        $finalDir = dirname($finalAbsolutePath);
        if (!is_dir($finalDir) && !@mkdir($finalDir, 0755, true) && !is_dir($finalDir)) {
            throw new LetterIssuanceException("Gagal menyiapkan direktori publikasi final [{$finalDir}].");
        }

        // Atomic no-overwrite publication: pembaca lain tidak pernah melihat berkas final parsial,
        // dan kernel menolak dengan EEXIST jika berkas tujuan sudah dibuat oleh worker lain.
        $linked = @link($stagingAbsolutePath, $finalAbsolutePath);
        if ($linked === false) {
            clearstatcache(true, $finalAbsolutePath);
            if (file_exists($finalAbsolutePath)) {
                throw new LetterIssuanceException("Berkas final sudah ada di path [{$finalRelativePath}]. Overwrite dokumen resmi dilarang.");
            }
            throw new LetterIssuanceException("Gagal memublikasikan berkas final secara atomik ke [{$finalRelativePath}].");
        }

        // Kepemilikan berkas final baru tercatat setelah link() berhasil dibuat oleh attempt ini
        $trackedFinalRelativePath = $finalRelativePath;
        $trackedFinalAbsolutePath = $finalAbsolutePath;
        $processStage = self::PROCESS_FINAL_PUBLISHED;

        if ($this->faultSeam?->onAfterPublication !== null) {
            ($this->faultSeam->onAfterPublication)($finalAbsolutePath, $finalRelativePath);
        }

        clearstatcache(true, $finalAbsolutePath);
        $actualFinalSize = @filesize($finalAbsolutePath);
        $actualFinalHash = @hash_file('sha256', $finalAbsolutePath);

        if ($actualFinalSize === false || $actualFinalSize !== $expectedSize || $actualFinalHash === false || !hash_equals($expectedHash, $actualFinalHash)) {
            // Publikasi baru saja terjadi di dalam attempt ini sebelum DB save/commit dieksekusi;
            // hapus link final korup agar path final tidak pernah berisi berkas invalid (fail-closed).
            if (@unlink($finalAbsolutePath) || !file_exists($finalAbsolutePath)) {
                $trackedFinalRelativePath = null;
                $trackedFinalAbsolutePath = null;
                $processStage = self::PROCESS_STAGING_VERIFIED;
            } else {
                Log::warning('CLEANUP WARNING: Failed to unlink checksum-mismatched final link', ['path' => $finalAbsolutePath]);
            }

            throw new LetterIssuanceException('Checksum SHA-256 berkas final tidak cocok dengan berkas staging.');
        }

        return $actualFinalHash;
    }

    /**
     * Membersihkan berkas staging secara aman berdasarkan lifecycle stage agar artefak recovery tidak hilang (P2-05).
     */
    protected function handleRecoveryAwareStagingCleanup(
        $disk,
        bool $isMockDisk,
        string $processStage,
        Throwable $exception,
        ?string $stagingRelativePath,
        ?string $stagingAbsolutePath,
        ?string $finalAbsolutePath,
        ?int $expectedSize,
        ?string $expectedHash,
        int $suratId
    ): void {
        if (!$stagingRelativePath) {
            return;
        }

        $stagingExists = $isMockDisk ? $disk->exists($stagingRelativePath) : ($stagingAbsolutePath && file_exists($stagingAbsolutePath));
        if (!$stagingExists) {
            return;
        }

        // Aturan 1: Gagal saat penulisan staging awal (berkas parsial/korup belum terverifikasi) -> bersihkan
        if (in_array($processStage, [self::PROCESS_INIT, self::PROCESS_STAGING_CREATED], true)) {
            $this->safeDeleteStaging($disk, $stagingRelativePath, $stagingAbsolutePath, $isMockDisk);
            return;
        }

        // Aturan 2 & 5: Staging sudah terverifikasi lengkap namun publikasi final belum berhasil
        if ($processStage === self::PROCESS_STAGING_VERIFIED) {
            if (str_contains($exception->getMessage(), 'Overwrite dokumen resmi dilarang')) {
                // Berkas final sah/eksis sudah ada di tujuan; staging duplikat attempt ini aman dibersihkan
                $this->safeDeleteStaging($disk, $stagingRelativePath, $stagingAbsolutePath, $isMockDisk);
                return;
            }

            // Publikasi gagal dengan error I/O sebelum final terpublikasi: pertahankan staging terverifikasi sebagai kandidat recovery/audit
            Log::warning('RECOVERY ARTIFACT PRESERVED: Verified staging file retained because final publication did not succeed', [
                'surat_id' => $suratId,
                'staging_path' => $stagingRelativePath,
                'error' => $exception->getMessage(),
            ]);
            return;
        }

        // Aturan 3 & 5: Final sudah dipublikasikan atau outcome commit ambigu -> hapus staging hanya jika final terverifikasi utuh
        if (in_array($processStage, [self::PROCESS_FINAL_PUBLISHED, self::PROCESS_METADATA_COMMITTED, self::PROCESS_OUTCOME_UNKNOWN], true)) {
            $finalIntact = false;
            if (!$isMockDisk && $finalAbsolutePath && file_exists($finalAbsolutePath) && $expectedSize !== null && $expectedHash !== null) {
                clearstatcache(true, $finalAbsolutePath);
                $fSize = @filesize($finalAbsolutePath);
                $fHash = @hash_file('sha256', $finalAbsolutePath);
                $finalIntact = ($fSize === $expectedSize && $fHash !== false && hash_equals($expectedHash, $fHash));
            } elseif ($isMockDisk) {
                $finalIntact = true;
            }

            if ($finalIntact) {
                $this->safeDeleteStaging($disk, $stagingRelativePath, $stagingAbsolutePath, $isMockDisk);
            } else {
                Log::warning('RECOVERY ARTIFACT PRESERVED: Staging file retained because published final file integrity could not be confirmed', [
                    'surat_id' => $suratId,
                    'staging_path' => $stagingRelativePath,
                ]);
            }
        }
    }

    /**
     * Menghapus berkas staging dengan pemeriksaan return value eksplisit (P2-02).
     */
    protected function safeDeleteStaging($disk, ?string $stagingRelativePath, ?string $stagingAbsolutePath, bool $isMockDisk): void
    {
        if (!$stagingRelativePath) {
            return;
        }

        try {
            if ($isMockDisk) {
                if ($disk->exists($stagingRelativePath)) {
                    $deleted = $disk->delete($stagingRelativePath);
                    if (!$deleted && $disk->exists($stagingRelativePath)) {
                        Log::warning('RECOVERY WARNING: Failed to delete staging file via Storage API', ['path' => $stagingRelativePath]);
                    }
                }
                return;
            }

            if ($stagingAbsolutePath && file_exists($stagingAbsolutePath)) {
                $unlinked = @unlink($stagingAbsolutePath);
                clearstatcache(true, $stagingAbsolutePath);
                if (!$unlinked && file_exists($stagingAbsolutePath)) {
                    Log::warning('RECOVERY WARNING: Failed to unlink staging file', ['path' => $stagingRelativePath]);
                }
            }
        } catch (Throwable $cleanupError) {
            Log::warning('RECOVERY WARNING: Exception while removing staging file', [
                'path' => $stagingRelativePath,
                'error' => $cleanupError->getMessage(),
            ]);
        }
    }

    /**
     * Memverifikasi gerbang persetujuan administratif fakultas.
     */
    public function verifyApprovalGate(): void
    {
        $approved = (bool) config('surat.issuance_gate_approved', false);

        if (!$approved) {
            throw new AdministrativeApprovalGateException(
                'Penerbitan nomor surat resmi diblokir oleh Administrative Approval Gate. Dekanat/Fakultas belum mengaktifkan konfigurasi persetujuan administratif penomoran resmi.'
            );
        }
    }

    /**
     * Memvalidasi kelengkapan data mahasiswa, instansi tujuan, dan identitas penandatangan Kaprodi.
     *
     * Invarian P2:
     * - Snapshot identitas mahasiswa wajib lengkap (Dilarang fallback ke master data live).
     * - Identitas Kaprodi wajib berupa NIP resmi (18 digit PNS/PPPK) atau NIDN/NUP resmi (10 digit).
     *
     * @throws LetterIssuanceException
     */
    public function validateLetterCompleteness(SuratPersetujuan $surat): void
    {
        // 1. Data Snapshot Mahasiswa (STRICT: Dilarang silent fallback ke data profil live mahasiswa)
        $namaMhs = trim((string) $surat->mahasiswa_nama_snapshot);
        $nimMhs = trim((string) $surat->mahasiswa_nim_snapshot);
        $prodiMhs = trim((string) $surat->prodi_nama_snapshot);
        $semesterMhs = $surat->semester_berjalan_snapshot;

        if (blank($namaMhs) || $namaMhs === '-') {
            throw new LetterIssuanceException(
                'Data snapshot nama mahasiswa kosong pada surat permohonan. Penerbitan surat resmi mewajibkan snapshot historis persetujuan dan melarang fallback otomatis ke data master.'
            );
        }

        if (blank($nimMhs) || $nimMhs === '-') {
            throw new LetterIssuanceException(
                'Data snapshot NIM mahasiswa kosong pada surat permohonan. Penerbitan surat resmi mewajibkan snapshot historis persetujuan dan melarang fallback otomatis ke data master.'
            );
        }

        if (blank($prodiMhs) || $prodiMhs === '-') {
            throw new LetterIssuanceException(
                'Data snapshot program studi mahasiswa kosong pada surat permohonan. Penerbitan surat resmi mewajibkan snapshot historis persetujuan dan melarang fallback otomatis ke data master.'
            );
        }

        if (blank($semesterMhs)) {
            throw new LetterIssuanceException(
                'Data semester berjalan mahasiswa pemohon tidak boleh kosong pada surat resmi (snapshot semester kosong). Penerbitan surat resmi mewajibkan data snapshot historis saat persetujuan dan melarang fallback otomatis ke data master.'
            );
        }

        // 2. Data Instansi
        $namaInstansi = trim($surat->resolvedInstansiNama());
        $alamatInstansi = trim($surat->resolvedInstansiAlamat());
        $kotaInstansi = trim((string) $surat->kota_instansi_tujuan);

        if (blank($namaInstansi) || $namaInstansi === '-') {
            throw new LetterIssuanceException(
                'Nama instansi tujuan permohonan magang tidak boleh kosong.'
            );
        }

        if ((blank($alamatInstansi) || $alamatInstansi === '-') && (blank($kotaInstansi) || $kotaInstansi === '-')) {
            throw new LetterIssuanceException(
                'Alamat atau kota instansi tujuan permohonan magang tidak lengkap.'
            );
        }

        if (blank($surat->tanggal_mulai) || blank($surat->tanggal_selesai)) {
            throw new LetterIssuanceException(
                'Periode tanggal mulai dan selesai kegiatan magang wajib terisi.'
            );
        }

        // 3. Data Kaprodi Penandatangan (Strict: Dilarang fallback/dummy)
        $namaKaprodi = trim((string) $surat->kaprodi_nama);
        $nipKaprodi = trim((string) $surat->kaprodi_nip);

        if (blank($namaKaprodi) || strlen($namaKaprodi) < 3) {
            throw new LetterIssuanceException(
                'Nama pejabat Kaprodi penandatangan tidak valid atau belum disahkan.'
            );
        }

        // Validasi NIP: Standard 18-digit NIP PNS/PPPK atau 10-digit NIDN/NUP
        $cleanNip = preg_replace('/[\s\.\-]+/', '', $nipKaprodi);
        $dummyNips = ['-', 'NIP-KAPRODI', 'NIP.-', 'NIP. -', 'UNDEFINED', 'NULL', '0', '12345678', '000000000000000000'];

        if (
            blank($nipKaprodi) ||
            in_array(strtoupper($nipKaprodi), $dummyNips, true) ||
            !preg_match('/^(\d{18}|\d{10})$/', $cleanNip)
        ) {
            throw new LetterIssuanceException(
                'NIP pejabat Kaprodi penandatangan tidak valid. Format harus berupa 18 digit NIP resmi (PNS/PPPK) atau 10 digit NIDN/NUP. Nilai placeholder, dummy, atau format non-standar ditolak.'
            );
        }
    }

    /**
     * Memverifikasi integritas fisik berkas PDF awal terhadap hash database.
     */
    public function verifyFileIntegrity(SuratPersetujuan $surat): bool
    {
        if (blank($surat->nomor_surat) || blank($surat->preliminary_pdf_path) || blank($surat->preliminary_pdf_hash)) {
            return false;
        }

        $disk = Storage::disk(config('surat.storage_disk', 'local'));
        if (!$disk->exists($surat->preliminary_pdf_path)) {
            return false;
        }

        $realHash = @hash_file('sha256', $disk->path($surat->preliminary_pdf_path));

        return $realHash !== false && hash_equals($surat->preliminary_pdf_hash, (string) $realHash);
    }
}
