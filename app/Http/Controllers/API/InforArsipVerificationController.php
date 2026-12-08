<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\InforArsipWebhookEvent;
use App\Models\SuratPersetujuan;
use App\Services\InforArsipService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class InforArsipVerificationController extends Controller
{
    /**
     * Memvalidasi keabsahan persetujuan Kaprodi saat Infor-Arsip melakukan verifikasi silang backend.
     */
    public function verifyApproval(Request $request): JsonResponse
    {
        $this->authorizeServiceRequest($request);

        $request->validate([
            'approval_ref' => 'required|string',
            'preliminary_pdf_hash' => 'required|string|size:64',
            'source_document_id' => 'nullable|string',
        ]);

        $surat = SuratPersetujuan::with(['mahasiswa', 'prodi', 'kaprodiUser'])
            ->where('approval_ref', $request->approval_ref)
            ->first();

        if (!$surat) {
            return response()->json([
                'valid' => false,
                'message' => 'Referensi persetujuan tidak ditemukan di MBKM.',
            ], 404);
        }

        if ($request->filled('source_document_id') && $surat->source_document_id && $surat->source_document_id !== $request->source_document_id) {
            return response()->json([
                'valid' => false,
                'message' => 'source_document_id tidak cocok dengan rekaman MBKM.',
            ], 422);
        }

        if (!$surat->isApproved()) {
            return response()->json([
                'valid' => false,
                'message' => 'Persetujuan Kaprodi belum sah atau telah dibatalkan.',
                'status' => $surat->status,
            ], 422);
        }

        if (!hash_equals($surat->preliminary_pdf_hash, (string) $request->preliminary_pdf_hash)) {
            Log::critical('SECURITY INCIDENT: InforArsip verification preliminary hash mismatch', [
                'approval_ref' => $surat->approval_ref,
                'client_ip' => $request->ip(),
            ]);

            return response()->json([
                'valid' => false,
                'message' => 'Hash SHA-256 berkas PDF awal tidak cocok dengan persetujuan Kaprodi.',
            ], 422);
        }

        return response()->json([
            'status' => 'valid',
            'valid' => true,
            'approval_ref' => $surat->approval_ref,
            'source_document_id' => $surat->source_document_id ?: $surat->approval_ref,
            'idempotency_key' => $surat->idempotency_key,
            'document_number' => $surat->nomor_surat,
            'document_type' => 'surat_magang',
            'prodi_nama' => $surat->resolvedProdiNama(),
            'kaprodi_nama' => $surat->kaprodi_nama,
            'kaprodi_nip' => $surat->kaprodi_nip,
            'approved_at' => $surat->approved_at?->toIso8601String(),
            'jenis_surat' => $surat->jenis_surat,
            'nomor_surat' => $surat->nomor_surat,
            'mahasiswa' => [
                'nim' => $surat->resolvedMahasiswaNim(),
                'nama' => $surat->resolvedMahasiswaNama(),
                'prodi' => $surat->resolvedProdiNama(),
            ],
            'kaprodi' => [
                'nama' => $surat->kaprodi_nama,
                'nip' => $surat->kaprodi_nip,
                'approved_at' => $surat->approved_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Webhook penerima konfirmasi dokumen telah terbit dengan QR code dari Infor-Arsip.
     * Mengimplementasikan kontrak MB-02 (POST /api/v1/infor-arsip/webhook/document-published).
     * Deduplikasi persisten berbasis tabel infor_arsip_webhook_events (UNIQUE event_id).
     */
    public function webhookPublished(Request $request, InforArsipService $service): JsonResponse
    {
        $webhookContext = $this->authorizeWebhookRequest($request, $service, 'document.published');

        $claim = $this->claimWebhookEvent($webhookContext, $request);
        if ($claim['response'] !== null) {
            return $claim['response'];
        }

        /** @var InforArsipWebhookEvent $event */
        $event = $claim['event'];

        try {
            if ($request->filled('download_url')) {
                Log::critical('SECURITY INCIDENT: Webhook contained forbidden download_url field (SSRF vector blocked)', [
                    'event_id' => $webhookContext['event_id'],
                    'client_ip' => $request->ip(),
                ]);

                $this->finalizeWebhookEvent($event, 'failed_permanent', 422, 'Penggunaan download_url dilarang.');

                return response()->json([
                    'message' => 'Penggunaan download_url dari webhook ditolak. Pengambilan PDF final hanya melalui endpoint IA-03 dengan document_id.',
                ], 422);
            }

            $request->validate([
                'event_id' => 'required|string|max:128',
                'source_document_id' => 'nullable|string',
                'approval_ref' => 'nullable|string',
                'idempotency_key' => 'nullable|string',
                'document_id' => 'required|string|max:128|regex:/^[A-Za-z0-9_-]{1,128}$/',
                'final_pdf_sha256' => 'nullable|string|size:64',
                'final_pdf_hash' => 'nullable|string|size:64',
                'qr_token' => 'nullable|string',
                'qr_verification_url' => 'nullable|url',
            ]);

            $finalPdfHash = $request->final_pdf_sha256 ?: $request->final_pdf_hash;
            if (blank($finalPdfHash)) {
                $this->finalizeWebhookEvent($event, 'failed_permanent', 422, 'Parameter final_pdf_sha256 wajib disertakan.');
                return response()->json([
                    'message' => 'Parameter final_pdf_sha256 atau final_pdf_hash wajib disertakan dalam webhook.',
                ], 422);
            }

            $surat = $this->findSuratByIdentifiers($request);
            if (!$surat) {
                $this->finalizeWebhookEvent($event, 'failed_permanent', 404, 'Dokumen surat persetujuan tidak ditemukan di MBKM.');
                return response()->json(['message' => 'Dokumen surat persetujuan tidak ditemukan di MBKM.'], 404);
            }

            $this->attachDocumentMetadataToEvent($event, $surat, $request);

            if ($surat->isPublished()) {
                $this->finalizeWebhookEvent($event, 'processed', 200, null, $surat->id);
                return response()->json([
                    'message' => 'Surat sudah berstatus terbit dan berkas final terverifikasi.',
                    'surat_id' => $surat->id,
                    'idempotent' => true,
                ], 200);
            }

            if ($surat->status === 'gagal_terbit') {
                Log::warning('SECURITY INCIDENT: Rejected published webhook for definitive failed letter', [
                    'approval_ref' => $surat->approval_ref,
                    'client_ip' => $request->ip(),
                ]);

                $this->finalizeWebhookEvent($event, 'failed_permanent', 422, 'Surat berstatus gagal_terbit definitif.', $surat->id);

                return response()->json([
                    'message' => 'Surat telah berstatus gagal_terbit definitif. Persetujuan Kaprodi baru diperlukan.',
                ], 422);
            }

            if (!in_array($surat->status, ['dikirim_ke_arsip', 'disetujui_kaprodi'], true)) {
                $this->finalizeWebhookEvent($event, 'failed_permanent', 422, 'Transisi status tidak sah: ' . $surat->status, $surat->id);
                return response()->json([
                    'message' => 'Transisi status tidak sah. Status surat saat ini: ' . $surat->status,
                ], 422);
            }

            // Pengambilan PDF final HANYA melalui endpoint privat IA-03 dari origin tepercaya
            $fetchResult = $service->downloadFinalPdf($surat, (string) $request->document_id, (string) $finalPdfHash);
            if (!$fetchResult['success']) {
                // Hash mismatch atau kendala transfer/IA-03 TIDAK otomatis memvonis penerbitan Infor-Arsip gagal definitif.
                if (!empty($fetchResult['hash_mismatch'])) {
                    $surat->markSyncUncertain('pending_delivery');
                    $this->finalizeWebhookEvent($event, 'failed_transient', 503, 'Hash SHA-256 PDF final unduhan tidak cocok; menunggu rekonsiliasi IA-02.', $surat->id);

                    Log::critical('SECURITY INCIDENT: Final PDF hash mismatch on webhookPublished; kept pending_delivery for IA-02 reconciliation', [
                        'approval_ref' => $surat->approval_ref,
                        'event_id' => $webhookContext['event_id'],
                        'client_ip' => $request->ip(),
                    ]);

                    return response()->json([
                        'message' => 'Verifikasi hash SHA-256 PDF final gagal saat pengunduhan. Status dipertahankan pending_delivery untuk rekonsiliasi.',
                    ], 503);
                }

                if (!empty($fetchResult['transient'])) {
                    $surat->markSyncUncertain('pending_delivery');
                    $this->finalizeWebhookEvent($event, 'failed_transient', 503, $fetchResult['error'], $surat->id);

                    return response()->json([
                        'message' => 'Gagal sementara mengunduh berkas PDF final via IA-03: ' . $fetchResult['error'],
                    ], 503);
                }

                $this->finalizeWebhookEvent($event, 'failed_permanent', 422, $fetchResult['error'], $surat->id);
                return response()->json([
                    'message' => 'Gagal mengunduh berkas PDF final via endpoint IA-03: ' . $fetchResult['error'],
                ], 422);
            }

            $finalFileName = $fetchResult['path'];
            $calculatedHash = $fetchResult['hash'];
            $storageDisk = config('infor_arsip.storage_disk', 'local');

            if (!hash_equals(strtolower((string) $finalPdfHash), strtolower((string) $calculatedHash))) {
                if (Storage::disk($storageDisk)->exists($finalFileName)) {
                    Storage::disk($storageDisk)->delete($finalFileName);
                }

                $surat->markSyncUncertain('pending_delivery');
                $this->finalizeWebhookEvent($event, 'failed_transient', 503, 'Hash SHA-256 PDF final tidak cocok; menunggu rekonsiliasi.', $surat->id);

                return response()->json([
                    'message' => 'Verifikasi hash SHA-256 PDF final gagal. Status dipertahankan pending_delivery untuk rekonsiliasi.',
                ], 503);
            }

            $qrToken = $request->qr_token ?? ('QR-' . ($surat->approval_ref ?: $surat->id));
            $qrUrl = $request->qr_verification_url ?? $service->buildPublicUrl('/v/' . $qrToken);

            $sanitizedMetadata = $request->only([
                'event_id',
                'event_type',
                'event',
                'document_id',
                'source_document_id',
                'idempotency_key',
                'final_pdf_sha256',
                'issued_at',
            ]);

            $outcome = DB::transaction(function () use ($surat, $event, $qrToken, $qrUrl, $finalFileName, $calculatedHash, $request, $sanitizedMetadata) {
                $lockedSurat = SuratPersetujuan::whereKey($surat->id)->lockForUpdate()->firstOrFail();

                if ($lockedSurat->isPublished()) {
                    $this->finalizeWebhookEvent($event, 'processed', 200, null, $lockedSurat->id);
                    return ['status' => 200, 'body' => [
                        'message' => 'Surat sudah berstatus terbit dan berkas final terverifikasi.',
                        'surat_id' => $lockedSurat->id,
                        'idempotent' => true,
                    ]];
                }

                if ($lockedSurat->status === 'gagal_terbit') {
                    $this->finalizeWebhookEvent($event, 'failed_permanent', 422, 'Surat berstatus gagal_terbit definitif.', $lockedSurat->id);
                    return ['status' => 422, 'body' => [
                        'message' => 'Surat telah berstatus gagal_terbit definitif. Persetujuan Kaprodi baru diperlukan.',
                    ]];
                }

                $lockedSurat->markPublished(
                    $qrToken,
                    $qrUrl,
                    $finalFileName,
                    $calculatedHash,
                    $request->document_id,
                    $sanitizedMetadata
                );

                $this->finalizeWebhookEvent($event, 'processed', 200, null, $lockedSurat->id);

                return ['status' => 200, 'body' => [
                    'message' => 'Dokumen resmi berhasil diverifikasi, disimpan di private storage, dan berstatus terbit.',
                ]];
            });

            if ($outcome['status'] === 200) {
                Log::info('Surat resmi berhasil terbit dan diverifikasi via webhook Infor-Arsip', [
                    'approval_ref' => $surat->approval_ref,
                    'event_id' => $webhookContext['event_id'],
                    'final_hash' => $calculatedHash,
                ]);
            }

            return response()->json($outcome['body'], $outcome['status']);
        } catch (ValidationException $e) {
            $this->finalizeWebhookEvent($event, 'failed_permanent', 422, $e->getMessage());
            throw $e;
        } catch (\Throwable $e) {
            $this->finalizeWebhookEvent($event, 'failed_transient', 503, $e->getMessage());
            throw $e;
        }
    }

    /**
     * Webhook pencatat kegagalan penerbitan definitif dari Infor-Arsip.
     * Mengimplementasikan kontrak MB-03 (POST /api/v1/infor-arsip/webhook/document-failed).
     */
    public function webhookFailed(Request $request, InforArsipService $service): JsonResponse
    {
        $webhookContext = $this->authorizeWebhookRequest($request, $service, 'document.failed');

        $claim = $this->claimWebhookEvent($webhookContext, $request);
        if ($claim['response'] !== null) {
            return $claim['response'];
        }

        /** @var InforArsipWebhookEvent $event */
        $event = $claim['event'];

        try {
            $request->validate([
                'event_id' => 'required|string|max:128',
                'source_document_id' => 'nullable|string',
                'approval_ref' => 'nullable|string',
                'idempotency_key' => 'nullable|string',
                'document_id' => 'nullable|string',
                'reason' => 'nullable|string',
                'message' => 'nullable|string',
                'failure_code' => 'nullable|string',
            ]);

            $surat = $this->findSuratByIdentifiers($request);
            if (!$surat) {
                $this->finalizeWebhookEvent($event, 'failed_permanent', 404, 'Surat tidak ditemukan.');
                return response()->json(['message' => 'Surat tidak ditemukan.'], 404);
            }

            $this->attachDocumentMetadataToEvent($event, $surat, $request);

            $outcome = DB::transaction(function () use ($surat, $event, $request) {
                $lockedSurat = SuratPersetujuan::whereKey($surat->id)->lockForUpdate()->firstOrFail();

                if ($lockedSurat->isPublished()) {
                    $this->finalizeWebhookEvent($event, 'failed_permanent', 422, 'Surat sudah berstatus terbit.', $lockedSurat->id);
                    return ['status' => 422, 'body' => [
                        'message' => 'Surat resmi yang sudah terbit tidak dapat dibatalkan melalui webhook kegagalan.',
                    ]];
                }

                if ($lockedSurat->status === 'gagal_terbit') {
                    $this->finalizeWebhookEvent($event, 'processed', 200, null, $lockedSurat->id);
                    return ['status' => 200, 'body' => [
                        'message' => 'Status kegagalan sudah tercatat sebelumnya.',
                        'idempotent' => true,
                    ]];
                }

                if (!in_array($lockedSurat->status, ['dikirim_ke_arsip', 'disetujui_kaprodi'], true)) {
                    $this->finalizeWebhookEvent($event, 'failed_permanent', 422, 'Transisi status gagal tidak sah: ' . $lockedSurat->status, $lockedSurat->id);
                    return ['status' => 422, 'body' => [
                        'message' => 'Transisi status gagal tidak sah. Status surat saat ini: ' . $lockedSurat->status,
                    ]];
                }

                $reason = $request->message ?: ($request->failure_code ?: ($request->reason ?: 'Penerbitan dokumen gagal di Infor-Arsip.'));
                $sanitizedMetadata = $request->only([
                    'event_id',
                    'event_type',
                    'event',
                    'document_id',
                    'source_document_id',
                    'idempotency_key',
                    'failure_code',
                    'message',
                    'failed_at',
                ]);

                $lockedSurat->markFailed($reason, $sanitizedMetadata);
                $this->finalizeWebhookEvent($event, 'processed', 200, null, $lockedSurat->id);

                return ['status' => 200, 'body' => ['message' => 'Status kegagalan dicatat.'], 'reason' => $reason];
            });

            if ($outcome['status'] === 200 && empty($outcome['body']['idempotent'])) {
                Log::warning('Surat resmi ditandai gagal terbit oleh Infor-Arsip via webhook', [
                    'approval_ref' => $surat->approval_ref,
                    'event_id' => $webhookContext['event_id'],
                    'reason' => $outcome['reason'] ?? null,
                    'client_ip' => $request->ip(),
                ]);
            }

            return response()->json($outcome['body'], $outcome['status']);
        } catch (ValidationException $e) {
            $this->finalizeWebhookEvent($event, 'failed_permanent', 422, $e->getMessage());
            throw $e;
        } catch (\Throwable $e) {
            $this->finalizeWebhookEvent($event, 'failed_transient', 503, $e->getMessage());
            throw $e;
        }
    }

    private function findSuratByIdentifiers(Request $request): ?SuratPersetujuan
    {
        $surat = null;
        if ($request->filled('source_document_id')) {
            $surat = SuratPersetujuan::where('source_document_id', $request->source_document_id)
                ->orWhere('approval_ref', $request->source_document_id)
                ->first();
        }
        if (!$surat && $request->filled('approval_ref')) {
            $surat = SuratPersetujuan::where('approval_ref', $request->approval_ref)->first();
        }
        if (!$surat && $request->filled('idempotency_key')) {
            $surat = SuratPersetujuan::where('idempotency_key', $request->idempotency_key)->first();
        }
        if (!$surat && $request->filled('document_id')) {
            $surat = SuratPersetujuan::where('infor_arsip_doc_id', $request->document_id)->first();
        }

        return $surat;
    }

    private function ensureIntegrationEnabled(): void
    {
        if (!config('infor_arsip.enabled', false)) {
            abort(503, 'Fitur integrasi Infor-Arsip sedang dinonaktifkan.');
        }
    }

    private function authorizeServiceRequest(Request $request): void
    {
        $this->ensureIntegrationEnabled();

        $configuredToken = config('infor_arsip.service_token');
        if (blank($configuredToken)) {
            abort(401, 'Kredensial MBKM Service Token belum diatur di server.');
        }

        $bearer = $request->bearerToken() ?: $request->header('X-MBKM-Service-Token');
        if (blank($bearer)) {
            abort(401, 'Kredensial autentikasi service token tidak disertakan.');
        }

        $revokedTokens = config('infor_arsip.revoked_tokens', []);
        if (in_array($bearer, $revokedTokens, true)) {
            Log::critical('SECURITY INCIDENT: Access attempt using revoked service token', [
                'client_ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
            abort(401, 'Kredensial service token telah dicabut (revoked).');
        }

        if (!hash_equals($configuredToken, (string) $bearer)) {
            Log::warning('SECURITY INCIDENT: Invalid service token attempt', [
                'client_ip' => $request->ip(),
            ]);
            abort(401, 'Autentikasi service-to-service Infor-Arsip tidak valid.');
        }
    }

    /**
     * Memverifikasi autentikasi webhook secara ketat:
     * 1. Header X-Infor-Arsip-Timestamp wajib ada dan berada dalam jendela toleransi.
     * 2. Header X-Infor-Arsip-Signature wajib valid atas raw body (tanpa fallback Bearer token).
     * 3. Payload JSON wajib memuat event_id dan dihitung payload_sha256 untuk deduplikasi persisten.
     *
     * @return array{event_id: string, event_type: string, payload_sha256: string}
     */
    private function authorizeWebhookRequest(Request $request, InforArsipService $service, string $defaultEventType): array
    {
        $this->ensureIntegrationEnabled();

        $timestampHeader = $request->header('X-Infor-Arsip-Timestamp');
        if (blank($timestampHeader) || !is_string($timestampHeader) || !preg_match('/^\d{1,13}$/', trim($timestampHeader))) {
            Log::warning('SECURITY INCIDENT: Missing or invalid webhook timestamp header', [
                'client_ip' => $request->ip(),
            ]);
            abort(401, 'Header X-Infor-Arsip-Timestamp wajib disertakan.');
        }

        $parsedTimestamp = (int) trim($timestampHeader);
        $tolerance = max(1, (int) config('infor_arsip.webhook_tolerance_seconds', 300));
        if ($parsedTimestamp <= 0 || abs(time() - $parsedTimestamp) > $tolerance) {
            Log::warning('SECURITY INCIDENT: Webhook timestamp expired or outside tolerance window', [
                'received_timestamp' => $parsedTimestamp,
                'current_time' => time(),
                'tolerance' => $tolerance,
                'client_ip' => $request->ip(),
            ]);
            abort(401, 'Webhook timestamp kedaluwarsa atau berada di luar batas toleransi.');
        }

        $signature = $request->header('X-Infor-Arsip-Signature');
        $rawPayload = $request->getContent();

        if (!$service->verifyWebhookSignature($rawPayload, $signature)) {
            Log::warning('SECURITY INCIDENT: Invalid or missing webhook HMAC signature', [
                'client_ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
            abort(401, 'Webhook signature tidak valid.');
        }

        $decoded = json_decode($rawPayload, true);
        $eventId = is_array($decoded) ? ($decoded['event_id'] ?? null) : null;
        if (!is_string($eventId) || blank(trim($eventId)) || strlen($eventId) > 128) {
            abort(422, 'Parameter event_id wajib disertakan pada payload webhook.');
        }

        $eventType = is_array($decoded) ? ($decoded['event_type'] ?? $decoded['event'] ?? $defaultEventType) : $defaultEventType;
        if (!is_string($eventType) || blank(trim($eventType))) {
            $eventType = $defaultEventType;
        }

        return [
            'event_id' => trim($eventId),
            'event_type' => substr(trim($eventType), 0, 64),
            'payload_sha256' => hash('sha256', $rawPayload),
        ];
    }

    /**
     * Mengklaim hak pemrosesan event secara atomik menggunakan transaksi database & lockForUpdate().
     *
     * @return array{event: ?InforArsipWebhookEvent, response: ?JsonResponse}
     */
    private function claimWebhookEvent(array $context, Request $request): array
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                return DB::transaction(function () use ($context, $request) {
                    $existing = InforArsipWebhookEvent::where('event_id', $context['event_id'])
                        ->lockForUpdate()
                        ->first();

                    if (!$existing) {
                        $created = InforArsipWebhookEvent::create([
                            'event_id' => $context['event_id'],
                            'event_type' => $context['event_type'],
                            'payload_sha256' => $context['payload_sha256'],
                            'processing_status' => 'processing',
                            'source_document_id' => $request->input('source_document_id'),
                            'approval_ref' => $request->input('approval_ref'),
                            'idempotency_key' => $request->input('idempotency_key'),
                            'infor_arsip_doc_id' => $request->input('document_id'),
                            'attempt_count' => 1,
                            'conflict_count' => 0,
                            'received_at' => now(),
                        ]);

                        return ['event' => $created, 'response' => null];
                    }

                    // 1. Konflik payload untuk event_id yang sama -> tolak 409 Conflict & catat konflik
                    if (!hash_equals($existing->payload_sha256, $context['payload_sha256'])) {
                        $existing->increment('conflict_count');
                        $existing->forceFill(['last_conflict_at' => now()])->save();

                        Log::critical('SECURITY INCIDENT: Webhook event_id reused with different payload', [
                            'event_id' => $context['event_id'],
                            'client_ip' => $request->ip(),
                        ]);

                        return [
                            'event' => $existing,
                            'response' => response()->json([
                                'message' => 'Konflik webhook: event_id telah digunakan dengan payload yang berbeda.',
                                'event_id' => $context['event_id'],
                            ], 409),
                        ];
                    }

                    // 2. Event identik sudah selesai diproses -> kembalikan 200 OK idempoten sesuai kontrak
                    if ($existing->processing_status === 'processed') {
                        return [
                            'event' => $existing,
                            'response' => response()->json([
                                'message' => 'Webhook event sudah diproses sebelumnya (idempotent).',
                                'event_id' => $context['event_id'],
                                'idempotent' => true,
                            ], 200),
                        ];
                    }

                    // 3. Kegagalan permanen sebelumnya -> kembalikan hasil penolakan tanpa memproses ulang
                    if ($existing->processing_status === 'failed_permanent') {
                        $statusCode = $existing->response_status_code ?: 422;
                        return [
                            'event' => $existing,
                            'response' => response()->json([
                                'message' => $existing->failure_message ?: 'Webhook event sebelumnya ditolak secara permanen.',
                                'event_id' => $context['event_id'],
                            ], $statusCode),
                        ];
                    }

                    // 4. Sedang diproses secara bersamaan oleh worker lain (in-flight dalam 120 detik terakhir)
                    if ($existing->processing_status === 'processing' && $existing->updated_at && $existing->updated_at->gt(now()->subSeconds(120))) {
                        return [
                            'event' => $existing,
                            'response' => response()->json([
                                'message' => 'Webhook event sedang diproses secara bersamaan. Coba lagi sesaat.',
                                'event_id' => $context['event_id'],
                            ], 503),
                        ];
                    }

                    // 5. Retry aman setelah failed_transient atau worker sebelumnya stale (>120s)
                    $existing->update([
                        'processing_status' => 'processing',
                        'attempt_count' => $existing->attempt_count + 1,
                        'failure_message' => null,
                    ]);

                    return ['event' => $existing->fresh(), 'response' => null];
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt === 1) {
                    throw $e;
                }
            } catch (QueryException $e) {
                $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
                if ($attempt === 0 && in_array($sqlState, ['23000', '23505'], true)) {
                    continue;
                }
                throw $e;
            }
        }

        abort(503, 'Gagal mengklaim status deduplikasi webhook.');
    }

    private function attachDocumentMetadataToEvent(InforArsipWebhookEvent $event, SuratPersetujuan $surat, Request $request): void
    {
        $event->forceFill([
            'surat_persetujuan_id' => $surat->id,
            'source_document_id' => $event->source_document_id ?: ($surat->source_document_id ?: $request->input('source_document_id')),
            'approval_ref' => $event->approval_ref ?: ($surat->approval_ref ?: $request->input('approval_ref')),
            'idempotency_key' => $event->idempotency_key ?: ($surat->idempotency_key ?: $request->input('idempotency_key')),
            'infor_arsip_doc_id' => $request->input('document_id') ?: ($event->infor_arsip_doc_id ?: $surat->infor_arsip_doc_id),
        ])->save();
    }

    private function finalizeWebhookEvent(
        InforArsipWebhookEvent $event,
        string $status,
        int $responseStatusCode,
        ?string $failureMessage = null,
        ?int $suratId = null
    ): void {
        $payload = [
            'processing_status' => $status,
            'response_status_code' => $responseStatusCode,
            'failure_message' => $failureMessage,
        ];

        if ($suratId !== null) {
            $payload['surat_persetujuan_id'] = $suratId;
        }

        if ($status === 'processed') {
            $payload['processed_at'] = now();
        }

        $event->forceFill($payload)->save();
    }
}
