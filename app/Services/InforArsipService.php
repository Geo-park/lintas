<?php

namespace App\Services;

use App\Models\SuratPersetujuan;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class InforArsipService
{
    protected bool $enabled;
    protected string $baseUrl;
    protected ?string $apiKey;
    protected ?string $webhookSecret;
    protected int $timeout;
    protected int $retryTimes;
    protected int $retrySleep;
    protected int $maxPdfBytes;
    protected string $storageDisk;

    public function __construct()
    {
        $this->enabled = (bool) config('infor_arsip.enabled', false);
        $this->baseUrl = rtrim((string) (config('infor_arsip.base_url') ?: config('infor_arsip.origin', '')), '/');
        $this->apiKey = config('infor_arsip.api_key');
        $this->webhookSecret = config('infor_arsip.webhook_secret');
        $this->timeout = (int) config('infor_arsip.timeout', 15);
        $this->retryTimes = max(1, (int) config('infor_arsip.retry_times', 2));
        $this->retrySleep = max(0, (int) config('infor_arsip.retry_sleep', 500));
        $this->maxPdfBytes = max(1024, (int) config('infor_arsip.max_pdf_bytes', 20 * 1024 * 1024));
        $this->storageDisk = (string) config('infor_arsip.storage_disk', 'local');
    }

    /**
     * Mengambil origin tepercaya Infor-Arsip tanpa suffix /api/v1.
     */
    public function getTrustedOrigin(): string
    {
        $base = rtrim($this->baseUrl, '/');
        if (str_ends_with($base, '/api/v1')) {
            return substr($base, 0, -7);
        }

        return $base;
    }

    /**
     * Membentuk URL endpoint API terstandarisasi tanpa menduplikasi prefix /api/v1.
     * Mengakomodasi INFOR_ARSIP_ORIGIN maupun INFOR_ARSIP_BASE_URL.
     */
    public function buildUrl(string $path): string
    {
        $base = rtrim($this->baseUrl, '/');
        $normalizedPath = '/' . ltrim($path, '/');

        // Jika base_url sudah berakhiran /api/v1 dan path diawali /api/v1
        if (str_ends_with($base, '/api/v1') && str_starts_with($normalizedPath, '/api/v1/')) {
            return substr($base, 0, -7) . $normalizedPath;
        }

        // Jika base_url belum mengandung /api/v1 dan path belum diawali /api/v1
        if (!str_ends_with($base, '/api/v1') && !str_starts_with($normalizedPath, '/api/v1/')) {
            return $base . '/api/v1' . $normalizedPath;
        }

        return $base . $normalizedPath;
    }

    /**
     * Membentuk URL publik non-API (misal /v/{token}) dari origin tepercaya tanpa prefix /api/v1.
     */
    public function buildPublicUrl(string $path): string
    {
        return rtrim($this->getTrustedOrigin(), '/') . '/' . ltrim($path, '/');
    }

    public function isConfigured(): bool
    {
        if (!$this->enabled || blank($this->baseUrl) || blank($this->apiKey)) {
            return false;
        }

        return $this->validateTrustedUrl($this->getTrustedOrigin())['valid'];
    }

    /**
     * Memvalidasi bahwa URL tujuan berasal dari origin tepercaya Infor-Arsip dan memenuhi aturan skema HTTPS.
     *
     * @return array{valid: bool, error?: string}
     */
    public function validateTrustedUrl(string $url): array
    {
        $configuredBase = $this->getTrustedOrigin();
        if (blank($configuredBase)) {
            return ['valid' => false, 'error' => 'Origin Infor-Arsip belum dikonfigurasi.'];
        }

        $configuredParts = parse_url($configuredBase);
        $targetParts = parse_url($url);

        if (!$configuredParts || !$targetParts) {
            return ['valid' => false, 'error' => 'Format URL Infor-Arsip tidak valid.'];
        }

        if (isset($targetParts['user']) || isset($targetParts['pass'])) {
            return ['valid' => false, 'error' => 'URL tidak boleh menyertakan kredensial userinfo.'];
        }

        $configuredScheme = strtolower((string) ($configuredParts['scheme'] ?? ''));
        $targetScheme = strtolower((string) ($targetParts['scheme'] ?? ''));

        if (!in_array($targetScheme, ['http', 'https'], true) || !in_array($configuredScheme, ['http', 'https'], true)) {
            return ['valid' => false, 'error' => 'Skema URL harus HTTP/HTTPS yang valid.'];
        }

        $requireHttps = app()->isProduction() || (bool) config('infor_arsip.require_https', false);
        if ($requireHttps && $targetScheme !== 'https') {
            Log::critical('SECURITY ALERT: InforArsipService requires HTTPS.', [
                'target_host' => $targetParts['host'] ?? null,
            ]);
            return ['valid' => false, 'error' => 'Koneksi Infor-Arsip wajib menggunakan protokol HTTPS.'];
        }

        if ($targetScheme !== $configuredScheme) {
            return ['valid' => false, 'error' => 'Skema URL tujuan tidak cocok dengan konfigurasi origin Infor-Arsip.'];
        }

        $configuredHost = strtolower((string) ($configuredParts['host'] ?? ''));
        $targetHost = strtolower((string) ($targetParts['host'] ?? ''));

        if (blank($configuredHost) || blank($targetHost) || $targetHost !== $configuredHost) {
            return ['valid' => false, 'error' => 'Host URL tujuan tidak cocok dengan origin Infor-Arsip tepercaya.'];
        }

        $configuredPort = $configuredParts['port'] ?? ($configuredScheme === 'https' ? 443 : 80);
        $targetPort = $targetParts['port'] ?? ($targetScheme === 'https' ? 443 : 80);

        if ((int) $targetPort !== (int) $configuredPort) {
            return ['valid' => false, 'error' => 'Port URL tujuan tidak cocok dengan origin Infor-Arsip tepercaya.'];
        }

        return ['valid' => true];
    }

    /**
     * Memvalidasi identifier dokumen IA-03 agar bebas path traversal maupun injeksi URL.
     */
    public function isValidDocumentId(?string $documentId): bool
    {
        if (blank($documentId)) {
            return false;
        }

        return (bool) preg_match('/^[A-Za-z0-9_-]{1,128}$/', $documentId);
    }

    /**
     * Kirim draf surat awal yang telah disetujui Kaprodi ke Infor-Arsip untuk dibubuhi QR token.
     */
    public function sendLetter(SuratPersetujuan $surat): array
    {
        if (!$this->isConfigured()) {
            Log::info('InforArsipService: integrasi Infor-Arsip sedang dinonaktifkan / mode standby.', [
                'surat_id' => $surat->id,
                'approval_ref' => $surat->approval_ref,
            ]);

            return [
                'success' => false,
                'error' => 'Integrasi Infor-Arsip sedang dinonaktifkan (standby mode).',
                'standby' => true,
                'disabled' => true,
            ];
        }

        if ($surat->isPublished()) {
            return [
                'success' => false,
                'error' => 'Surat sudah berstatus terbit dan tidak boleh diterbitkan ulang.',
            ];
        }

        if (!$surat->isApproved()) {
            return [
                'success' => false,
                'error' => 'Surat belum disetujui secara sah oleh Kaprodi.',
            ];
        }

        if ($surat->status === 'dikirim_ke_arsip' && in_array($surat->sync_status, ['timeout', 'unknown', 'pending_delivery'], true)) {
            return [
                'success' => false,
                'requires_reconciliation' => true,
                'error' => 'Status penerbitan belum pasti (' . $surat->sync_status . '). Lakukan rekonsiliasi IA-02 menggunakan idempotency_key yang sama sebelum mengirim ulang.',
            ];
        }

        if (blank($surat->preliminary_pdf_path)) {
            return [
                'success' => false,
                'error' => 'Berkas PDF awal belum dibuat.',
            ];
        }

        // Cek disk private ('local') terlebih dahulu, lalu fallback disk public lama
        $disk = Storage::disk($this->storageDisk);
        if (!$disk->exists($surat->preliminary_pdf_path)) {
            if (Storage::disk('public')->exists($surat->preliminary_pdf_path)) {
                $disk = Storage::disk('public');
            } else {
                return [
                    'success' => false,
                    'error' => 'File fisik PDF awal tidak ditemukan di private storage.',
                ];
            }
        }

        $absolutePath = $disk->path($surat->preliminary_pdf_path);
        $currentHash = hash_file('sha256', $absolutePath);

        // Verifikasi Integritas: Hash file fisik harus identik dengan hash yang disetujui Kaprodi
        if ($surat->preliminary_pdf_hash && !hash_equals($surat->preliminary_pdf_hash, (string) $currentHash)) {
            $surat->markFailed('Integritas berkas terkompromi: Hash SHA-256 berkas fisik berbeda dengan persetujuan Kaprodi.');
            Log::critical('SECURITY INCIDENT: Hash mismatch on preliminary PDF before dispatch', [
                'approval_ref' => $surat->approval_ref,
                'surat_id' => $surat->id,
            ]);

            return [
                'success' => false,
                'error' => 'Integritas berkas terkompromi (Hash mismatch). Permohonan harus disetujui ulang.',
            ];
        }

        if (blank($surat->approval_ref) || blank($surat->idempotency_key)) {
            return [
                'success' => false,
                'error' => 'Identitas approval_ref atau idempotency_key tidak boleh kosong.',
            ];
        }

        $surat->preliminary_pdf_hash = $currentHash;
        $surat->status = 'dikirim_ke_arsip';
        $surat->sync_status = 'processing';
        $surat->save();

        $issueUrl = $this->buildUrl('/documents/issue');
        $urlCheck = $this->validateTrustedUrl($issueUrl);
        if (!$urlCheck['valid']) {
            $surat->markSyncUncertain('unknown');
            return ['success' => false, 'unknown' => true, 'requires_reconciliation' => true, 'error' => $urlCheck['error']];
        }

        try {
            $payload = [
                'source_document_id' => $surat->source_document_id ?: $surat->approval_ref,
                'approval_ref' => $surat->approval_ref,
                'preliminary_pdf_hash' => $surat->preliminary_pdf_hash,
                'document_number' => $surat->nomor_surat ?? '',
                'document_type' => 'surat_magang',
                'applicant_name' => $surat->mahasiswa?->nama_lengkap ?? 'Mahasiswa',
                'applicant_reference' => (string) ($surat->mahasiswa?->nim ?? ''),
                'approver_name' => $surat->kaprodi_nama ?? 'Ketua Program Studi',
                'approver_title' => 'Ketua Program Studi ' . ($surat->prodi?->nama_prodi ?? 'Informatika'),
                'organization' => 'UIN Sultan Maulana Hasanuddin Banten',
                'department' => $surat->prodi?->nama_prodi ?? 'Program Studi Informatika',
                'approved_at' => $surat->approved_at?->toIso8601String() ?? now()->toIso8601String(),
                'idempotency_key' => $surat->idempotency_key,
                // Backward compatibility metadata
                'jenis_surat' => $surat->jenis_surat,
                'nomor_surat' => $surat->nomor_surat,
                'mahasiswa_nim' => $surat->mahasiswa?->nim,
                'mahasiswa_nama' => $surat->mahasiswa?->nama_lengkap,
                'prodi_nama' => $surat->prodi?->nama_prodi,
                'kaprodi_nama' => $surat->kaprodi_nama,
                'kaprodi_nip' => $surat->kaprodi_nip,
            ];

            $fileContents = file_get_contents($absolutePath);
            $fileName = basename($surat->preliminary_pdf_path);

            $response = $this->newIssuePendingRequest($surat->idempotency_key)
                ->attach('file', $fileContents, $fileName)
                ->attach('file_pdf', $fileContents, $fileName)
                ->post($issueUrl, $payload);

            // Fallback ke legacy endpoint hanya bila 404 eksplisit (tidak diretry)
            if ($response->status() === 404) {
                $legacyUrl = $this->buildUrl('/documents/register-qr');
                $legacyCheck = $this->validateTrustedUrl($legacyUrl);
                if ($legacyCheck['valid']) {
                    $response = $this->newIssuePendingRequest($surat->idempotency_key)
                        ->attach('file', $fileContents, $fileName)
                        ->attach('file_pdf', $fileContents, $fileName)
                        ->post($legacyUrl, $payload);
                }
            }

            if ($response->redirect()) {
                $surat->markSyncUncertain('unknown');
                Log::critical('SECURITY ALERT: Redirect blocked on Infor-Arsip IA-01 issue request', [
                    'surat_id' => $surat->id,
                    'approval_ref' => $surat->approval_ref,
                    'status' => $response->status(),
                ]);

                return [
                    'success' => false,
                    'unknown' => true,
                    'requires_reconciliation' => true,
                    'error' => 'Redirect tidak diizinkan pada komunikasi layanan Infor-Arsip.',
                ];
            }

            if ($response->successful()) {
                $data = $response->json() ?? [];
                $qrToken = $data['qr_token'] ?? null;
                $qrUrl = $data['qr_verification_url'] ?? null;
                $inforArsipDocId = $data['document_id'] ?? null;

                // IA-01 bersifat asynchronous: tandai processing dan tunggu webhook / rekonsiliasi IA-02 + IA-03
                $surat->update([
                    'infor_arsip_doc_id' => $inforArsipDocId,
                    'qr_token' => $qrToken,
                    'qr_verification_url' => $qrUrl,
                    'infor_arsip_response' => $data,
                    'sync_status' => 'processing',
                ]);

                return [
                    'success' => true,
                    'queued' => true,
                    'message' => 'Dokumen terdaftar di Infor-Arsip. Menunggu penyematan stempel digital.',
                    'surat' => $surat,
                ];
            }

            $status = $response->status();

            // Kondisi sementara / tidak diketahui: JANGAN tandai gagal_terbit!
            if ($this->isTransientHttpStatus($status)) {
                $surat->markSyncUncertain('unknown', $response->json());
                Log::warning('InforArsipService: respons sementara pada IA-01, surat tetap dipertahankan untuk rekonsiliasi.', [
                    'surat_id' => $surat->id,
                    'approval_ref' => $surat->approval_ref,
                    'http_status' => $status,
                ]);

                return [
                    'success' => false,
                    'transient' => true,
                    'requires_reconciliation' => true,
                    'status_code' => $status,
                    'error' => 'Layanan Infor-Arsip sedang sibuk atau sementara tidak tersedia (HTTP ' . $status . '). Status menunggu rekonsiliasi IA-02.',
                ];
            }

            // Penolakan definitif (400, 401, 403, 404, 409, 413, 422, dll non-transient)
            $errorMessage = 'Gagal mengirim ke Infor-Arsip: ' . ($response->json('message') ?? ('HTTP ' . $status));
            $surat->markFailed($errorMessage, $response->json());

            return [
                'success' => false,
                'status_code' => $status,
                'error' => $errorMessage,
            ];
        } catch (ConnectionException $e) {
            // Timeout / gangguan jaringan: JANGAN membatalkan surat karena Infor-Arsip mungkin sudah menerima request
            $surat->markSyncUncertain('timeout');
            Log::warning('InforArsipService: koneksi timeout saat mengirim surat.', [
                'surat_id' => $surat->id,
                'approval_ref' => $surat->approval_ref,
                'exception' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'timeout' => true,
                'transient' => true,
                'requires_reconciliation' => true,
                'error' => 'Permintaan waktu habis (timeout). Status penerbitan akan diverifikasi via idempotency check (IA-02).',
            ];
        } catch (RequestException $e) {
            $status = $e->response?->status();
            if ($status !== null && !$this->isTransientHttpStatus($status) && !($e->response?->redirect())) {
                $errorMessage = 'Gagal mengirim ke Infor-Arsip: ' . ($e->response?->json('message') ?? ('HTTP ' . $status));
                $surat->markFailed($errorMessage, $e->response?->json());

                return [
                    'success' => false,
                    'status_code' => $status,
                    'error' => $errorMessage,
                ];
            }

            $surat->markSyncUncertain('unknown');
            Log::warning('InforArsipService: status transmisi tidak pasti saat mengirim surat.', [
                'surat_id' => $surat->id,
                'approval_ref' => $surat->approval_ref,
                'http_status' => $status,
            ]);

            return [
                'success' => false,
                'unknown' => true,
                'transient' => true,
                'requires_reconciliation' => true,
                'status_code' => $status,
                'error' => 'Status pengiriman ke Infor-Arsip belum pasti. Diperlukan rekonsiliasi IA-02.',
            ];
        } catch (\Throwable $e) {
            // Kegagalan tak terduga tidak otomatis menghanguskan approval bila status di Infor-Arsip belum pasti
            $surat->markSyncUncertain('unknown');
            Log::error('InforArsipService unexpected transmission error', [
                'surat_id' => $surat->id,
                'approval_ref' => $surat->approval_ref,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'unknown' => true,
                'requires_reconciliation' => true,
                'error' => 'Terjadi gangguan komunikasi dengan Infor-Arsip. Status menunggu rekonsiliasi IA-02.',
            ];
        }
    }

    /**
     * IA-03: Mengunduh PDF final privat dari Infor-Arsip via GET /api/v1/documents/{document_id}/download.
     */
    public function downloadFinalPdf(SuratPersetujuan $surat, string $documentId, string $expectedFinalHash): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'error' => 'Integrasi Infor-Arsip sedang dinonaktifkan.'];
        }

        if (!$this->isValidDocumentId($documentId)) {
            Log::warning('SECURITY INCIDENT: Invalid document_id format rejected before IA-03 download', [
                'surat_id' => $surat->id,
                'approval_ref' => $surat->approval_ref,
            ]);

            return ['success' => false, 'error' => 'Identifier dokumen Infor-Arsip tidak valid.'];
        }

        $endpoint = $this->buildUrl("/documents/{$documentId}/download");
        return $this->fetchAndStoreFinalPdf($surat, $endpoint, $expectedFinalHash);
    }

    /**
     * Mengunduh PDF final yang telah ber-QR dari endpoint privat Infor-Arsip tervalidasi,
     * memverifikasi hash SHA-256, dan menyimpannya di disk privat.
     */
    public function fetchAndStoreFinalPdf(SuratPersetujuan $surat, string $downloadEndpointOrUrl, string $expectedFinalHash): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'error' => 'Integrasi Infor-Arsip sedang dinonaktifkan.'];
        }

        $isAbsolute = str_contains($downloadEndpointOrUrl, '://')
            || str_starts_with($downloadEndpointOrUrl, '//');

        $url = $isAbsolute
            ? $downloadEndpointOrUrl
            : $this->buildUrl($downloadEndpointOrUrl);

        $urlCheck = $this->validateTrustedUrl($url);
        if (!$urlCheck['valid']) {
            Log::critical('SECURITY INCIDENT: Untrusted download URL blocked to prevent SSRF / API key leakage', [
                'surat_id' => $surat->id,
                'approval_ref' => $surat->approval_ref,
                'reason' => $urlCheck['error'],
            ]);

            return ['success' => false, 'ssrf_blocked' => true, 'error' => $urlCheck['error']];
        }

        // Pastikan path yang diakses benar-benar endpoint download IA-03 tepercaya
        $parsedPath = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        if (!preg_match('#^/api/v1/documents/[A-Za-z0-9_-]{1,128}/download$#', $parsedPath)) {
            Log::critical('SECURITY INCIDENT: Non-IA-03 download path blocked', [
                'surat_id' => $surat->id,
                'path' => $parsedPath,
            ]);

            return ['success' => false, 'ssrf_blocked' => true, 'error' => 'Endpoint unduhan di luar kontrak IA-03 ditolak.'];
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->withOptions(['allow_redirects' => false])
                ->withHeaders([
                    'X-Idempotency-Key' => (string) $surat->idempotency_key,
                    'Accept' => 'application/pdf',
                ])
                ->timeout($this->timeout)
                ->get($url);

            if ($response->redirect()) {
                Log::critical('SECURITY INCIDENT: Redirect blocked during IA-03 PDF download', [
                    'surat_id' => $surat->id,
                    'approval_ref' => $surat->approval_ref,
                    'status' => $response->status(),
                ]);

                return [
                    'success' => false,
                    'redirect_blocked' => true,
                    'transient' => true,
                    'error' => 'Redirect pada unduhan PDF final ditolak demi keamanan kredensial.',
                ];
            }

            if (!$response->successful()) {
                $status = $response->status();
                $isTransient = $this->isTransientHttpStatus($status) || $status === 409;
                Log::warning('InforArsipService: Gagal mengunduh PDF final dari Infor-Arsip', [
                    'surat_id' => $surat->id,
                    'status' => $status,
                ]);

                return [
                    'success' => false,
                    'transient' => $isTransient,
                    'status_code' => $status,
                    'error' => 'Gagal mengunduh file PDF final dari Infor-Arsip. Status: ' . $status,
                ];
            }

            $binaryPdf = $response->body();
            if (empty($binaryPdf)) {
                return ['success' => false, 'error' => 'File PDF yang diunduh kosong.'];
            }

            if (strlen($binaryPdf) > $this->maxPdfBytes) {
                return ['success' => false, 'error' => 'Ukuran file PDF final melebihi batas maksimal yang diizinkan.'];
            }

            if (!str_starts_with($binaryPdf, '%PDF-')) {
                return ['success' => false, 'error' => 'Konten yang diunduh bukan berkas PDF yang valid.'];
            }

            $finalFileName = 'surat/final/surat_final_' . $surat->approval_ref . '.pdf';
            Storage::disk($this->storageDisk)->put($finalFileName, $binaryPdf);

            $finalAbsolutePath = Storage::disk($this->storageDisk)->path($finalFileName);
            $calculatedHash = hash_file('sha256', $finalAbsolutePath);

            if (!hash_equals(strtolower($expectedFinalHash), strtolower((string) $calculatedHash))) {
                Storage::disk($this->storageDisk)->delete($finalFileName);
                Log::critical('SECURITY INCIDENT: Downloaded final PDF hash mismatch', [
                    'approval_ref' => $surat->approval_ref,
                    'surat_id' => $surat->id,
                ]);

                return [
                    'success' => false,
                    'hash_mismatch' => true,
                    'error' => 'Verifikasi hash PDF final gagal. Integritas dokumen tidak sesuai dengan stempel.',
                ];
            }

            return [
                'success' => true,
                'path' => $finalFileName,
                'hash' => $calculatedHash,
            ];
        } catch (ConnectionException $e) {
            Log::warning('InforArsipService fetchAndStoreFinalPdf timeout: ' . $e->getMessage(), [
                'approval_ref' => $surat->approval_ref,
            ]);

            return [
                'success' => false,
                'transient' => true,
                'timeout' => true,
                'error' => 'Koneksi timeout saat mengambil berkas PDF final.',
            ];
        } catch (\Throwable $e) {
            Log::error('InforArsipService fetchAndStoreFinalPdf exception: ' . $e->getMessage(), [
                'approval_ref' => $surat->approval_ref,
            ]);

            return [
                'success' => false,
                'transient' => true,
                'error' => 'Kesalahan saat mengambil berkas PDF final: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Memeriksa status surat di Infor-Arsip berdasarkan approval_ref dan idempotency_key.
     * Mengikuti kontrak IA-02: GET /api/v1/documents/by-idempotency/{key}/status.
     */
    public function checkStatus(SuratPersetujuan $surat): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'error' => 'Integrasi Infor-Arsip sedang dinonaktifkan.'];
        }

        if (blank($surat->idempotency_key) && blank($surat->approval_ref)) {
            return ['success' => false, 'error' => 'Idempotency key atau approval_ref tidak tersedia untuk rekonsiliasi.'];
        }

        $primaryEndpoint = $surat->idempotency_key
            ? $this->buildUrl('/documents/by-idempotency/' . rawurlencode($surat->idempotency_key) . '/status')
            : $this->buildUrl('/documents/status/' . rawurlencode((string) $surat->approval_ref));

        $urlCheck = $this->validateTrustedUrl($primaryEndpoint);
        if (!$urlCheck['valid']) {
            return ['success' => false, 'error' => $urlCheck['error']];
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->withOptions(['allow_redirects' => false])
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Idempotency-Key' => (string) $surat->idempotency_key,
                ])
                ->timeout($this->timeout)
                ->get($primaryEndpoint, [
                    'approval_ref' => $surat->approval_ref,
                    'idempotency_key' => $surat->idempotency_key,
                ]);

            if ($response->redirect()) {
                return ['success' => false, 'transient' => true, 'error' => 'Redirect pada IA-02 ditolak.'];
            }

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $response->json(),
                ];
            }

            // Fallback ke endpoint legacy /documents/status/{approval_ref} jika 404
            if ($response->status() === 404 && $surat->idempotency_key && $surat->approval_ref) {
                $legacyEndpoint = $this->buildUrl('/documents/status/' . rawurlencode($surat->approval_ref));
                if ($this->validateTrustedUrl($legacyEndpoint)['valid']) {
                    $legacyResponse = Http::withToken($this->apiKey)
                        ->withOptions(['allow_redirects' => false])
                        ->withHeaders(['Accept' => 'application/json'])
                        ->timeout($this->timeout)
                        ->get($legacyEndpoint, [
                            'idempotency_key' => $surat->idempotency_key,
                        ]);

                    if (!$legacyResponse->redirect() && $legacyResponse->successful()) {
                        return [
                            'success' => true,
                            'data' => $legacyResponse->json(),
                        ];
                    }
                }
            }

            $status = $response->status();
            return [
                'success' => false,
                'transient' => $this->isTransientHttpStatus($status),
                'status_code' => $status,
                'error' => $response->json('message') ?? 'Status tidak ditemukan di Infor-Arsip.',
            ];
        } catch (ConnectionException $e) {
            return [
                'success' => false,
                'transient' => true,
                'timeout' => true,
                'error' => $e->getMessage(),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'transient' => true,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Menjalankan rekonsiliasi status surat berdasarkan kontrak IA-02 dan mengunduh PDF final via IA-03 bila issued.
     * Dipersiapkan untuk dipanggil oleh command/job pada Stage 2B tanpa mengubah scheduler saat ini.
     */
    public function reconcileStatus(SuratPersetujuan $surat): array
    {
        if ($surat->isPublished()) {
            return ['success' => true, 'status' => 'terbit', 'surat' => $surat];
        }

        if ($surat->status === 'gagal_terbit') {
            return ['success' => false, 'status' => 'gagal_terbit', 'error' => 'Surat sudah berstatus gagal_terbit definitif.'];
        }

        if (!$surat->needsReconciliation()) {
            return ['success' => false, 'status' => $surat->status, 'error' => 'Surat tidak berada dalam kondisi siap rekonsiliasi.'];
        }

        $check = $this->checkStatus($surat);
        if (!$check['success']) {
            if (!empty($check['timeout'])) {
                $surat->markSyncUncertain('timeout');
            } elseif (!empty($check['transient'])) {
                $surat->markSyncUncertain('unknown');
            }

            return $check;
        }

        $data = $check['data'] ?? [];
        $remoteStatus = strtolower((string) ($data['status'] ?? ''));

        if (in_array($remoteStatus, ['issued', 'completed'], true)) {
            $documentId = (string) ($data['document_id'] ?? $surat->infor_arsip_doc_id ?? '');
            $expectedHash = (string) ($data['final_pdf_sha256'] ?? $data['final_pdf_hash'] ?? '');

            if (blank($documentId) || blank($expectedHash)) {
                $surat->markSyncUncertain('pending_delivery', $data);
                return ['success' => false, 'transient' => true, 'error' => 'Metadata IA-02 issued belum lengkap (document_id/hash).'];
            }

            $download = $this->downloadFinalPdf($surat, $documentId, $expectedHash);
            if (!$download['success']) {
                if (!empty($download['hash_mismatch'])) {
                    Log::critical('SECURITY INCIDENT: Final PDF hash mismatch during IA-02 reconciliation; keeping pending_delivery for re-verification', [
                        'surat_id' => $surat->id,
                        'approval_ref' => $surat->approval_ref,
                        'document_id' => $documentId,
                    ]);
                }

                $surat->markSyncUncertain('pending_delivery', $data);
                return $download;
            }

            $qrToken = (string) ($data['qr_token'] ?? $surat->qr_token ?? ('QR-' . ($surat->approval_ref ?: $surat->id)));
            $qrUrl = (string) ($data['qr_verification_url'] ?? $surat->qr_verification_url ?? $this->buildPublicUrl('/v/' . $qrToken));

            $surat->markPublished(
                $qrToken,
                $qrUrl,
                $download['path'],
                $download['hash'],
                $documentId,
                $data
            );

            return ['success' => true, 'status' => 'terbit', 'surat' => $surat->fresh()];
        }

        if ($remoteStatus === 'failed') {
            $reason = (string) ($data['failure_reason'] ?? $data['failure_code'] ?? $data['message'] ?? 'Penerbitan gagal di Infor-Arsip.');
            $surat->markFailed($reason, $data);

            return ['success' => false, 'status' => 'gagal_terbit', 'error' => $reason];
        }

        if (in_array($remoteStatus, ['processing', 'received'], true)) {
            $surat->markSyncUncertain('processing', $data);
            return ['success' => true, 'status' => 'processing', 'surat' => $surat->fresh()];
        }

        $surat->markSyncUncertain('unknown', $data);
        return ['success' => false, 'transient' => true, 'status' => 'unknown', 'error' => 'Status IA-02 masih belum pasti.'];
    }

    /**
     * Validasi autentikasi webhook yang dikirimkan oleh Infor-Arsip ke MBKM.
     * Sesuai kontrak saat ini: HMAC-SHA256(raw JSON body, webhook_secret).
     */
    public function verifyWebhookSignature(string $rawPayload, ?string $signatureHeader): bool
    {
        if (blank($this->webhookSecret) || blank($signatureHeader) || $rawPayload === '') {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $rawPayload, $this->webhookSecret);
        return hash_equals($expectedSignature, trim((string) $signatureHeader));
    }

    protected function newIssuePendingRequest(string $idempotencyKey)
    {
        return Http::withToken($this->apiKey)
            ->withOptions(['allow_redirects' => false])
            ->withHeaders([
                'Idempotency-Key' => $idempotencyKey,
                'X-Idempotency-Key' => $idempotencyKey,
                'Accept' => 'application/json',
            ])
            ->timeout($this->timeout)
            ->retry(
                $this->retryTimes,
                $this->retrySleep,
                function (\Throwable $exception): bool {
                    if ($exception instanceof ConnectionException) {
                        return true;
                    }

                    if ($exception instanceof RequestException) {
                        return $this->isTransientHttpStatus($exception->response?->status());
                    }

                    return false;
                },
                throw: false
            );
    }

    protected function isTransientHttpStatus(?int $status): bool
    {
        return in_array($status, [429, 500, 502, 503, 504], true);
    }
}
