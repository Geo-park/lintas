<?php

namespace Tests\Feature;

use App\Models\MahasiswaProfile;
use App\Models\PengajuanMagang;
use App\Models\Prodi;
use App\Models\SuratPersetujuan;
use App\Models\User;
use App\Services\InforArsipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityAndIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'infor_arsip.enabled' => true,
            'infor_arsip.retry_sleep' => 0,
        ]);
    }

    protected function createTestMahasiswaProfile(?string $suffix = null, ?int $prodiId = null): MahasiswaProfile
    {
        $suffix ??= Str::lower(Str::random(6));
        $prodiId ??= Prodi::create([
            'nama_prodi' => 'Prodi Uji ' . $suffix,
        ])->id;

        $user = User::create([
            'name' => 'Mahasiswa Uji ' . $suffix,
            'email' => "mhs.sec.{$suffix}@univ.test",
            'password' => Hash::make('secret'),
            'role' => 'mahasiswa',
            'status' => 'aktif',
        ]);

        return MahasiswaProfile::create([
            'user_id' => $user->id,
            'prodi_id' => $prodiId,
            'nim' => '2104' . substr(preg_replace('/\D/', '', md5($suffix)) . '123456', 0, 8),
            'nama_lengkap' => 'Mahasiswa Uji ' . $suffix,
        ]);
    }

    protected function createTestSurat(array $attributes = []): SuratPersetujuan
    {
        if (empty($attributes['mahasiswa_id'])) {
            $mhs = $this->createTestMahasiswaProfile(null, $attributes['prodi_id'] ?? null);
            $attributes['mahasiswa_id'] = $mhs->id;
            $attributes['prodi_id'] = $attributes['prodi_id'] ?? $mhs->prodi_id;
        }

        return SuratPersetujuan::create(array_merge([
            'jenis_surat' => 'surat_pengantar',
            'status' => 'draft',
        ], $attributes));
    }

    protected function postSignedWebhook(string $uri, array $payload, ?string $secret = null, ?int $timestamp = null)
    {
        $secret ??= (string) config('infor_arsip.webhook_secret', 'test_webhook_secret_123');
        $timestamp ??= time();
        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $rawBody, $secret);

        return $this->call('POST', $uri, [], [], [], [
            'HTTP_X-Infor-Arsip-Signature' => $signature,
            'HTTP_X-Infor-Arsip-Timestamp' => (string) $timestamp,
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $rawBody);
    }

    /**
     * Uji bahwa endpoint debug berbahaya /run-migration-temp-direct telah dihapus permanen.
     */
    public function test_dangerous_debug_migration_route_is_not_found(): void
    {
        $response = $this->get('/run-migration-temp-direct');
        $response->assertStatus(404);
    }

    /**
     * Uji proteksi brute-force login (Rate Limiter throttle:5,1).
     */
    public function test_login_rate_limiting_protects_against_brute_force(): void
    {
        $payload = [
            'email' => 'attacker@malicious.test',
            'password' => 'wrong_password',
        ];

        for ($i = 0; $i < 5; $i++) {
            $response = $this->post('/login', $payload);
            $this->assertNotEquals(429, $response->getStatusCode());
        }

        $blockedResponse = $this->post('/login', $payload);
        $blockedResponse->assertStatus(429);
    }

    /**
     * Uji 1: Kaprodi tidak sah mencoba menyetujui surat.
     */
    public function test_01_kaprodi_tidak_sah_mencoba_menyetujui_surat(): void
    {
        $unauthorizedUser = User::create([
            'name' => 'Bukan Kaprodi',
            'email' => 'dosen.biasa@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'dosen',
            'status' => 'aktif',
        ]);

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-MBKM-TEST-01',
            'status' => 'menunggu_kaprodi',
        ]);

        $response = $this->actingAs($unauthorizedUser)
            ->post("/kaprodi/persetujuan/{$surat->id}/approve");

        $response->assertStatus(403);
    }

    /**
     * Uji 2: Kaprodi prodi A mencoba menyetujui surat prodi B.
     */
    public function test_02_kaprodi_prodi_a_mencoba_menyetujui_surat_prodi_b(): void
    {
        $kaprodiAUser = User::create([
            'name' => 'Kaprodi Informatika',
            'email' => 'kaprodi.if@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'dosen',
            'status' => 'aktif',
        ]);

        $prodiA = Prodi::create([
            'nama_prodi' => 'Teknik Informatika',
            'kaprodi_user_id' => $kaprodiAUser->id,
            'kaprodi_nama' => 'Kaprodi Informatika',
            'kaprodi_nip' => '197501012000031001',
        ]);

        $prodiB = Prodi::create([
            'nama_prodi' => 'Sistem Informasi',
            'kaprodi_user_id' => null,
            'kaprodi_nama' => 'Kaprodi SI',
        ]);

        $suratProdiB = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-MBKM-PRODI-B-01',
            'prodi_id' => $prodiB->id,
            'status' => 'menunggu_kaprodi',
        ]);

        $response = $this->actingAs($kaprodiAUser)
            ->withSession(['active_role' => 'kaprodi'])
            ->post("/kaprodi/persetujuan/{$suratProdiB->id}/approve");

        $response->assertStatus(403);
    }

    /**
     * Uji 3: Admin mencoba melewati persetujuan Kaprodi.
     */
    public function test_03_admin_mencoba_melewati_persetujuan_kaprodi(): void
    {
        $adminUser = User::create([
            'name' => 'Admin Fakultas',
            'email' => 'admin.fakultas@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'admin',
            'status' => 'aktif',
        ]);

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-MBKM-ADMIN-PASS-01',
            'status' => 'menunggu_kaprodi',
        ]);

        $response = $this->actingAs($adminUser)
            ->post("/kaprodi/persetujuan/{$surat->id}/approve");

        $response->assertStatus(403);
    }

    /**
     * Uji 4: PDF awal berubah setelah disetujui (hash mismatch protection).
     */
    public function test_04_pdf_awal_berubah_setelah_disetujui(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'http://localhost:8001/api/v1']);
        config(['infor_arsip.api_key' => 'dummy_key']);

        Storage::fake('local');
        $preliminaryPath = 'surat/preliminary/test_letter.pdf';
        Storage::disk('local')->put($preliminaryPath, 'Original PDF Content');

        $originalHash = hash('sha256', 'Original PDF Content');

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-MBKM-TAMPER-01',
            'preliminary_pdf_path' => $preliminaryPath,
            'preliminary_pdf_hash' => $originalHash,
            'status' => 'disetujui_kaprodi',
        ]);

        // Manipulasi isi file fisik setelah disetujui
        Storage::disk('local')->put($preliminaryPath, 'TAMPERED / MODIFIED CONTENT');

        $service = new InforArsipService();
        $result = $service->sendLetter($surat);

        $this->assertFalse($result['success']);
        $this->assertEquals('gagal_terbit', $surat->fresh()->status);
        $this->assertStringContainsString('Hash mismatch', $result['error']);
    }

    /**
     * Uji 5: Approval lama tidak dapat dipakai kembali.
     */
    public function test_05_approval_lama_dipakai_kembali(): void
    {
        $kaprodiUser = User::create([
            'name' => 'Kaprodi Sah',
            'email' => 'kaprodi.sah@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'dosen',
            'status' => 'aktif',
        ]);

        $prodi = Prodi::create([
            'nama_prodi' => 'Teknik Elektro',
            'kaprodi_user_id' => $kaprodiUser->id,
            'kaprodi_nama' => 'Kaprodi Sah',
        ]);

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-MBKM-REUSE-01',
            'prodi_id' => $prodi->id,
            'status' => 'disetujui_kaprodi',
            'approved_at' => now(),
        ]);

        $response = $this->actingAs($kaprodiUser)
            ->withSession(['active_role' => 'kaprodi'])
            ->post("/kaprodi/persetujuan/{$surat->id}/approve");

        $response->assertSessionHas('error');
    }

    /**
     * Uji 6: Dua permintaan penerbitan berjalan bersamaan (idempotency check).
     */
    public function test_06_dua_permintaan_penerbitan_berjalan_bersamaan(): void
    {
        config(['infor_arsip.webhook_secret' => 'webhook_secret_concurrent_01']);

        Storage::fake('local');
        $finalPath = 'surat/final/surat_final_APV-CONCURRENT-01.pdf';
        Storage::disk('local')->put($finalPath, '%PDF-1.4 Mock Final Stamped Content');

        $finalHash = hash('sha256', '%PDF-1.4 Mock Final Stamped Content');

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-CONCURRENT-01',
            'preliminary_pdf_hash' => str_repeat('a', 64),
            'status' => 'terbit',
            'final_pdf_path' => $finalPath,
            'final_pdf_hash' => $finalHash,
            'qr_token' => 'QR-CONCURRENT-01',
        ]);

        // Permintaan kedua (event baru namun surat sudah terbit) tetap idempoten 200 OK
        $response = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', [
            'event_id' => 'evt-concurrent-002',
            'document_id' => 'DOC-CONCURRENT-01',
            'approval_ref' => 'APV-CONCURRENT-01',
            'qr_token' => 'QR-CONCURRENT-01',
            'qr_verification_url' => 'https://arsip.example.test/v/QR-CONCURRENT-01',
            'final_pdf_sha256' => $finalHash,
        ], 'webhook_secret_concurrent_01');

        $response->assertStatus(200);
        $response->assertJsonFragment(['message' => 'Surat sudah berstatus terbit dan berkas final terverifikasi.']);
    }

    /**
     * Uji 7: Webhook palsu atau signature salah (termasuk percobaan fallback Bearer token ditolak).
     */
    public function test_07_webhook_palsu_atau_signature_salah(): void
    {
        config(['infor_arsip.webhook_secret' => 'super_secret_key_123']);
        config(['infor_arsip.service_token' => 'valid_service_token']);

        $payload = json_encode(['event_id' => 'evt-spoof-01', 'approval_ref' => 'APV-SPOOF-01']);

        $response = $this->call('POST', '/api/v1/infor-arsip/webhook/document-published', [], [], [], [
            'HTTP_X-Infor-Arsip-Signature' => 'invalid_fake_signature_hash',
            'HTTP_X-Infor-Arsip-Timestamp' => (string) time(),
            'HTTP_AUTHORIZATION' => 'Bearer valid_service_token',
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $payload);

        $response->assertStatus(401);
    }

    /**
     * Uji 8: Webhook dikirim ulang dengan payload identik mengembalikan 200 idempoten tanpa proses ganda.
     */
    public function test_08_webhook_dikirim_ulang(): void
    {
        config(['infor_arsip.webhook_secret' => 'super_secret_webhook']);
        config(['infor_arsip.webhook_tolerance_seconds' => 300]);

        $payload = json_encode([
            'event_id' => 'evt-replay-001',
            'approval_ref' => 'APV-REPLAY-01',
            'reason' => 'Test',
        ]);
        $signature = hash_hmac('sha256', $payload, 'super_secret_webhook');

        $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-REPLAY-01',
            'status' => 'dikirim_ke_arsip',
        ]);

        // Panggilan pertama berhasil
        $res1 = $this->call('POST', '/api/v1/infor-arsip/webhook/document-failed', [], [], [], [
            'HTTP_X-Infor-Arsip-Signature' => $signature,
            'HTTP_X-Infor-Arsip-Timestamp' => (string) time(),
            'CONTENT_TYPE' => 'application/json',
        ], $payload);

        $res1->assertOk()->assertDownload('surat_pengantar_magang.pdf');

        // Panggilan kedua dengan event_id & payload identik mengembalikan 200 idempoten (tidak memicu retry loop 409)
        $res2 = $this->call('POST', '/api/v1/infor-arsip/webhook/document-failed', [], [], [], [
            'HTTP_X-Infor-Arsip-Signature' => $signature,
            'HTTP_X-Infor-Arsip-Timestamp' => (string) time(),
            'CONTENT_TYPE' => 'application/json',
        ], $payload);

        $res2->assertStatus(200);
        $res2->assertJson(['idempotent' => true]);
    }

    /**
     * Uji 9: Webhook sukses datang setelah kegagalan definitif.
     */
    public function test_09_webhook_sukses_datang_setelah_kegagalan_definitif(): void
    {
        config(['infor_arsip.webhook_secret' => 'webhook_secret_fail_09']);

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-DEFINITIVE-FAIL-01',
            'status' => 'gagal_terbit',
        ]);

        $response = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', [
            'event_id' => 'evt-late-pub-09',
            'document_id' => 'DOC-LATE-09',
            'approval_ref' => 'APV-DEFINITIVE-FAIL-01',
            'qr_token' => 'QR-TOKEN-LATE',
            'final_pdf_sha256' => str_repeat('f', 64),
        ], 'webhook_secret_fail_09');

        $response->assertStatus(422);
        $this->assertEquals('gagal_terbit', $surat->fresh()->status);
    }

    /**
     * Uji 10: Timeout ketika Infor-Arsip sebenarnya sudah berhasil (query status via idempotency).
     */
    public function test_10_timeout_ketika_infor_arsip_sebenarnya_sudah_berhasil(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'http://localhost:8001/api/v1']);
        config(['infor_arsip.api_key' => 'secret_key']);

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-TIMEOUT-01',
            'idempotency_key' => 'uuid-timeout-check-123',
            'status' => 'dikirim_ke_arsip',
            'sync_status' => 'timeout',
        ]);

        Http::fake([
            'http://localhost:8001/api/v1/documents/status/APV-TIMEOUT-01*' => Http::response([
                'status' => 'completed',
                'document_id' => 'DOC-ARSIP-SUCCESS-99',
            ], 200),
            'http://localhost:8001/api/v1/documents/by-idempotency/*' => Http::response([
                'status' => 'completed',
                'document_id' => 'DOC-ARSIP-SUCCESS-99',
            ], 200),
        ]);

        $service = new InforArsipService();
        $statusCheck = $service->checkStatus($surat);

        $this->assertTrue($statusCheck['success']);
        $this->assertEquals('completed', $statusCheck['data']['status']);
    }

    /**
     * Uji 11: Hash PDF final tidak sesuai (integritas stempel ditolak).
     */
    public function test_11_hash_pdf_final_tidak_sesuai(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'https://arsip.example.test']);
        config(['infor_arsip.api_key' => 'valid_ia03_api_key']);
        config(['infor_arsip.webhook_secret' => 'webhook_secret_hash_11']);

        Storage::fake('local');

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-HASH-MISMATCH-FINAL-01',
            'idempotency_key' => 'uuid-hash-mismatch-11',
            'status' => 'dikirim_ke_arsip',
        ]);

        Http::fake([
            'https://arsip.example.test/api/v1/documents/DOC-HASH-11/download' => Http::response('%PDF-1.4 Actual Physical PDF Content', 200, [
                'Content-Type' => 'application/pdf',
            ]),
        ]);

        $bogusReportedHash = str_repeat('0', 64);

        $response = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', [
            'event_id' => 'evt-hash-mismatch-11',
            'document_id' => 'DOC-HASH-11',
            'approval_ref' => 'APV-HASH-MISMATCH-FINAL-01',
            'qr_token' => 'QR-MISMATCH-01',
            'final_pdf_sha256' => $bogusReportedHash,
        ], 'webhook_secret_hash_11');

        $response->assertStatus(503);
        $this->assertEquals('dikirim_ke_arsip', $surat->fresh()->status);
        $this->assertEquals('pending_delivery', $surat->fresh()->sync_status);
        $this->assertNull($surat->fresh()->final_pdf_path);
    }

    /**
     * Uji 12: PDF belum diambil tetapi status hendak diubah menjadi terbit (harus ditolak).
     */
    public function test_12_pdf_belum_diambil_tetapi_status_hendak_diubah_menjadi_terbit(): void
    {
        config(['infor_arsip.webhook_secret' => 'webhook_secret_nofile_12']);

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-NO-FILE-01',
            'status' => 'dikirim_ke_arsip',
        ]);

        // Webhook mencoba klaim terbit tanpa document_id untuk IA-03
        $response = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', [
            'event_id' => 'evt-no-file-12',
            'approval_ref' => 'APV-NO-FILE-01',
            'qr_token' => 'QR-NO-FILE-01',
            'final_pdf_sha256' => str_repeat('7', 64),
        ], 'webhook_secret_nofile_12');

        $response->assertStatus(422);
        $this->assertNotEquals('terbit', $surat->fresh()->status);
    }

    /**
     * Uji 13: Mahasiswa mencoba mengunduh surat orang lain (IDOR Prevention).
     */
    public function test_13_mahasiswa_mencoba_mengunduh_surat_orang_lain(): void
    {
        $mhs1User = User::create([
            'name' => 'Mahasiswa Satu',
            'email' => 'mhs1@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'mahasiswa',
            'status' => 'aktif',
        ]);
        $mhs1Profile = MahasiswaProfile::create([
            'user_id' => $mhs1User->id,
            'nim' => '2104111001',
            'nama_lengkap' => 'Mahasiswa Satu',
        ]);

        $mhs2User = User::create([
            'name' => 'Mahasiswa Dua (Attacker)',
            'email' => 'mhs2@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'mahasiswa',
            'status' => 'aktif',
        ]);
        $mhs2Profile = MahasiswaProfile::create([
            'user_id' => $mhs2User->id,
            'nim' => '2104111002',
            'nama_lengkap' => 'Mahasiswa Dua',
        ]);

        $suratMhs1 = SuratPersetujuan::create([
            'mahasiswa_id' => $mhs1Profile->id,
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-IDOR-TEST-01',
            'status' => 'terbit',
            'final_pdf_path' => 'surat/final/dummy.pdf',
        ]);

        $response = $this->actingAs($mhs2User)
            ->get("/mahasiswa/surat-resmi/{$suratMhs1->id}/download");

        $response->assertStatus(403);
    }

    /**
     * Uji 14: Mahasiswa mencoba mengunduh PDF yang belum final.
     */
    public function test_14_mahasiswa_mencoba_mengunduh_pdf_yang_belum_final(): void
    {
        $mhsUser = User::create([
            'name' => 'Mahasiswa Pemohon',
            'email' => 'mhs.applicant@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'mahasiswa',
            'status' => 'aktif',
        ]);
        $mhsProfile = MahasiswaProfile::create([
            'user_id' => $mhsUser->id,
            'nim' => '2104111003',
            'nama_lengkap' => 'Mahasiswa Pemohon',
        ]);

        $suratDraft = SuratPersetujuan::create([
            'mahasiswa_id' => $mhsProfile->id,
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-DRAFT-DOWNLOAD-01',
            'status' => 'menunggu_kaprodi',
        ]);

        $response = $this->actingAs($mhsUser)
            ->get("/mahasiswa/surat-resmi/{$suratDraft->id}/download");

        $response->assertStatus(403);
    }

    /**
     * Uji 15: Kredensial API dicabut (revoked token check).
     */
    public function test_15_kredensial_api_dicabut(): void
    {
        config(['infor_arsip.service_token' => 'leaked_service_token_999']);
        config(['infor_arsip.revoked_tokens' => ['leaked_service_token_999']]);

        $response = $this->withHeader('Authorization', 'Bearer leaked_service_token_999')
            ->postJson('/api/v1/infor-arsip/verify-approval', [
                'approval_ref' => 'APV-REVOKED-TEST-01',
                'preliminary_pdf_hash' => str_repeat('9', 64),
            ]);

        $response->assertStatus(401);
    }

    /**
     * Uji 16: Satu mahasiswa mempunyai beberapa surat resmi yang berbeda.
     */
    public function test_16_satu_mahasiswa_mempunyai_beberapa_surat_resmi_yang_berbeda(): void
    {
        $mhsUser = User::create([
            'name' => 'Mahasiswa Multi Surat',
            'email' => 'mhs.multi@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'mahasiswa',
            'status' => 'aktif',
        ]);
        $mhsProfile = MahasiswaProfile::create([
            'user_id' => $mhsUser->id,
            'nim' => '2104111004',
            'nama_lengkap' => 'Mahasiswa Multi Surat',
        ]);

        Storage::fake('local');
        $finalFile1 = 'surat/final/surat_final_APV-MULTI-01.pdf';
        $finalFile2 = 'surat/final/surat_final_APV-MULTI-02.pdf';
        Storage::disk('local')->put($finalFile1, '%PDF File 1 Mitra A');
        Storage::disk('local')->put($finalFile2, '%PDF File 2 Mitra B');

        $surat1 = SuratPersetujuan::create([
            'mahasiswa_id' => $mhsProfile->id,
            'jenis_surat' => 'surat_pengantar',
            'nomor_surat' => 'B/101/UN19/2026',
            'approval_ref' => 'APV-MULTI-01',
            'status' => 'terbit',
            'final_pdf_path' => $finalFile1,
            'final_pdf_hash' => hash('sha256', '%PDF File 1 Mitra A'),
            'qr_token' => 'QR-MULTI-01',
        ]);

        $surat2 = SuratPersetujuan::create([
            'mahasiswa_id' => $mhsProfile->id,
            'jenis_surat' => 'surat_keterangan',
            'nomor_surat' => 'B/102/UN19/2026',
            'approval_ref' => 'APV-MULTI-02',
            'status' => 'terbit',
            'final_pdf_path' => $finalFile2,
            'final_pdf_hash' => hash('sha256', '%PDF File 2 Mitra B'),
            'qr_token' => 'QR-MULTI-02',
        ]);

        $this->assertNotEquals($surat1->approval_ref, $surat2->approval_ref);
        $this->assertEquals('terbit', $surat1->status);
        $this->assertEquals('terbit', $surat2->status);

        // Mahasiswa dapat mengunduh kedua surat secara independen
        $res1 = $this->actingAs($mhsUser)->get("/mahasiswa/surat-resmi/{$surat1->id}/download");
        $res1->assertStatus(200);

        $res2 = $this->actingAs($mhsUser)->get("/mahasiswa/surat-resmi/{$surat2->id}/download");
        $res2->assertStatus(200);
    }

    /**
     * Uji 17: Validasi endpoint verify-approval dengan source_document_id dan preliminary hash.
     */
    public function test_17_verify_approval_dengan_source_document_id(): void
    {
        config(['infor_arsip.service_token' => 'secure_mbkm_service_token_123']);

        $hash = hash('sha256', 'Preliminary PDF Sample');

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-VERIFY-SRC-01',
            'source_document_id' => 'DOC-SRC-2026-001',
            'idempotency_key' => 'uuid-src-001',
            'preliminary_pdf_hash' => $hash,
            'status' => 'disetujui_kaprodi',
            'kaprodi_nama' => 'Dr. Kaprodi, M.Kom.',
            'kaprodi_nip' => '198001012005011001',
            'approved_at' => now(),
        ]);

        // Verifikasi dengan source_document_id yang cocok
        $response = $this->withHeader('Authorization', 'Bearer secure_mbkm_service_token_123')
            ->postJson('/api/v1/infor-arsip/verify-approval', [
                'approval_ref' => 'APV-VERIFY-SRC-01',
                'source_document_id' => 'DOC-SRC-2026-001',
                'preliminary_pdf_hash' => $hash,
            ]);

        $response->assertStatus(200);
        $response->assertJson([
            'valid' => true,
            'approval_ref' => 'APV-VERIFY-SRC-01',
            'source_document_id' => 'DOC-SRC-2026-001',
        ]);

        // Verifikasi dengan source_document_id yang tidak cocok
        $mismatchedResponse = $this->withHeader('Authorization', 'Bearer secure_mbkm_service_token_123')
            ->postJson('/api/v1/infor-arsip/verify-approval', [
                'approval_ref' => 'APV-VERIFY-SRC-01',
                'source_document_id' => 'DOC-SRC-WRONG',
                'preliminary_pdf_hash' => $hash,
            ]);

        $mismatchedResponse->assertStatus(422);
    }

    /**
     * Uji 18: InforArsipService mengirim berkas awal ke endpoint /documents/issue sesuai Section 5.
     */
    public function test_18_infor_arsip_service_dispatches_to_documents_issue(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'http://localhost:8001/api/v1']);
        config(['infor_arsip.api_key' => 'secret_api_key_888']);

        Storage::fake('local');
        $preliminaryPath = 'surat/preliminary/dispatch_test.pdf';
        Storage::disk('local')->put($preliminaryPath, '%PDF-1.4 Mock Preliminary');

        $hash = hash('sha256', '%PDF-1.4 Mock Preliminary');

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-DISPATCH-ISSUE-01',
            'source_document_id' => 'SRC-DOC-ISSUE-01',
            'idempotency_key' => 'uuid-issue-01',
            'preliminary_pdf_path' => $preliminaryPath,
            'preliminary_pdf_hash' => $hash,
            'status' => 'disetujui_kaprodi',
            'nomor_surat' => 'B/555/UN19/2026',
        ]);

        Http::fake([
            'http://localhost:8001/api/v1/documents/issue' => Http::response([
                'document_id' => 'DOC-ARSIP-UUID-1234',
                'status' => 'processing',
                'idempotency_key' => 'uuid-issue-01',
            ], 200),
        ]);

        $service = new InforArsipService();
        $result = $service->sendLetter($surat);

        $this->assertTrue($result['success']);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/documents/issue') &&
                   $request->hasHeader('Idempotency-Key', 'uuid-issue-01');
        });
    }

    /**
     * Uji 19: checkStatus menggunakan endpoint by-idempotency sesuai Section 5.
     */
    public function test_19_check_status_via_by_idempotency_endpoint(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'http://localhost:8001/api/v1']);
        config(['infor_arsip.api_key' => 'secret_key']);

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-IDEMP-STATUS-01',
            'idempotency_key' => 'uuid-by-idemp-999',
            'status' => 'dikirim_ke_arsip',
        ]);

        Http::fake([
            'http://localhost:8001/api/v1/documents/by-idempotency/uuid-by-idemp-999/status*' => Http::response([
                'status' => 'issued',
                'document_id' => 'DOC-IDEMP-888',
            ], 200),
        ]);

        $service = new InforArsipService();
        $statusCheck = $service->checkStatus($surat);

        $this->assertTrue($statusCheck['success']);
        $this->assertEquals('issued', $statusCheck['data']['status']);
    }

    /**
     * Uji 20: IA-01 POST /api/v1/documents/issue dengan document_type = surat_magang dan respons 202 Accepted.
     */
    public function test_20_ia01_documents_issue_payload_and_202_accepted(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'http://localhost:8001/api/v1']);
        config(['infor_arsip.api_key' => 'secret_api_key_ia01']);

        Storage::fake('local');
        $preliminaryPath = 'surat/preliminary/ia01_test.pdf';
        Storage::disk('local')->put($preliminaryPath, '%PDF-1.4 Mock Preliminary');

        $hash = hash('sha256', '%PDF-1.4 Mock Preliminary');

        $prodi = Prodi::create([
            'nama_prodi' => 'Teknik Informatika',
            'kaprodi_nama' => 'Dr. Kaprodi TI, M.Kom.',
            'kaprodi_nip' => '198001012005011002',
        ]);

        $mhsUser = User::create([
            'name' => 'Fulan bin Fulan',
            'email' => 'fulan@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'mahasiswa',
            'status' => 'aktif',
        ]);
        $mhsProfile = MahasiswaProfile::create([
            'user_id' => $mhsUser->id,
            'prodi_id' => $prodi->id,
            'nim' => '2104111999',
            'nama_lengkap' => 'Fulan bin Fulan',
        ]);

        $surat = SuratPersetujuan::create([
            'mahasiswa_id' => $mhsProfile->id,
            'prodi_id' => $prodi->id,
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-MBKM-IA01-01',
            'source_document_id' => 'SURAT-MBKM-IA01-01',
            'idempotency_key' => 'c9a646d3-9c61-4cc9-bc8c-8e434f8a9e22',
            'preliminary_pdf_path' => $preliminaryPath,
            'preliminary_pdf_hash' => $hash,
            'status' => 'disetujui_kaprodi',
            'nomor_surat' => 'B/777/UN19/2026',
            'kaprodi_nama' => 'Dr. Kaprodi TI, M.Kom.',
            'kaprodi_nip' => '198001012005011002',
            'approved_at' => now(),
        ]);

        Http::fake([
            'http://localhost:8001/api/v1/documents/issue' => Http::response([
                'status' => 'processing',
                'message' => 'Permintaan penerbitan dokumen diterima dan sedang diproses dalam antrean.',
                'document_id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d',
                'idempotency_key' => 'c9a646d3-9c61-4cc9-bc8c-8e434f8a9e22',
                'state' => 'received',
                'created_at' => '2026-11-23T10:50:00Z',
            ], 202),
        ]);

        $service = new InforArsipService();
        $result = $service->sendLetter($surat);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['queued']);
        $this->assertEquals('9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', $surat->fresh()->infor_arsip_doc_id);
        $this->assertEquals('processing', $surat->fresh()->sync_status);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/documents/issue') &&
                   $request->hasHeader('Idempotency-Key', 'c9a646d3-9c61-4cc9-bc8c-8e434f8a9e22');
        });
    }

    /**
     * Uji 21: MB-02 Webhook published mengunduh berkas fisik secara otomatis via IA-03 GET /documents/{id}/download.
     */
    public function test_21_mb02_webhook_published_fetches_via_ia03_download(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'http://localhost:8001/api/v1']);
        config(['infor_arsip.api_key' => 'valid_infor_arsip_api_key']);
        config(['infor_arsip.webhook_secret' => 'mbkm_webhook_secret_21']);

        Storage::fake('local');
        $finalPdfBody = '%PDF-1.4 Mock Official Stamped Final Content from IA-03';
        $finalPdfHash = hash('sha256', $finalPdfBody);

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-MB02-HOOK-01',
            'source_document_id' => 'SURAT-MBKM-HOOK-01',
            'idempotency_key' => 'uuid-hook-pub-123',
            'status' => 'dikirim_ke_arsip',
        ]);

        // Mock endpoint IA-03 untuk pengambilan berkas final
        Http::fake([
            'http://localhost:8001/api/v1/documents/DOC-FINAL-UUID-001/download' => Http::response($finalPdfBody, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="surat_magang.pdf"',
            ]),
        ]);

        // Payload webhook persis seperti Section 8.2 DOKUMENTASI_API_INFOR_ARSIP.md
        $webhookPayload = [
            'event_id' => 'evt-example-published-001',
            'event_type' => 'document.published',
            'document_id' => 'DOC-FINAL-UUID-001',
            'source_document_id' => 'SURAT-MBKM-HOOK-01',
            'idempotency_key' => 'uuid-hook-pub-123',
            'final_pdf_sha256' => $finalPdfHash,
            'issued_at' => '2026-11-23T10:51:15Z',
        ];

        $response = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', $webhookPayload, 'mbkm_webhook_secret_21');

        $response->assertStatus(200);

        $suratRefreshed = $surat->fresh();
        $this->assertEquals('terbit', $suratRefreshed->status);
        $this->assertEquals('synced', $suratRefreshed->sync_status);
        $this->assertEquals($finalPdfHash, $suratRefreshed->final_pdf_hash);
        $this->assertEquals('DOC-FINAL-UUID-001', $suratRefreshed->infor_arsip_doc_id);
        $this->assertStringNotContainsString('/api/v1/v/', (string) $suratRefreshed->qr_verification_url);

        // Verifikasi berkas fisik benar-benar ada di private storage
        $this->assertTrue(Storage::disk('local')->exists($suratRefreshed->final_pdf_path));
    }

    /**
     * Uji 22: MB-03 Webhook failed dengan failure_code dan message sesuai Section 8.3.
     */
    public function test_22_mb03_webhook_failed_with_failure_code_and_message(): void
    {
        config(['infor_arsip.webhook_secret' => 'mbkm_webhook_secret_22']);

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-MB03-FAIL-01',
            'source_document_id' => 'SURAT-MBKM-FAIL-01',
            'idempotency_key' => 'uuid-hook-fail-999',
            'status' => 'dikirim_ke_arsip',
        ]);

        // Payload persis Section 8.3 DOKUMENTASI_API_INFOR_ARSIP.md
        $webhookPayload = [
            'event_id' => 'evt-example-failed-001',
            'event_type' => 'document.failed',
            'source_document_id' => 'SURAT-MBKM-FAIL-01',
            'idempotency_key' => 'uuid-hook-fail-999',
            'failure_code' => 'ERR_PDF_LAYOUT_INCOMPATIBLE',
            'message' => 'Dimensi PDF tidak cocok dengan posisi QR yang disetujui.',
            'failed_at' => '2026-11-23T10:51:15Z',
        ];

        $response = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-failed', $webhookPayload, 'mbkm_webhook_secret_22');

        $response->assertStatus(200);

        $suratRefreshed = $surat->fresh();
        $this->assertEquals('gagal_terbit', $suratRefreshed->status);
        $this->assertEquals('failed', $suratRefreshed->sync_status);
        $this->assertStringContainsString('Dimensi PDF tidak cocok', $suratRefreshed->failure_reason);
    }

    /**
     * Uji 23: InforArsipService::buildUrl mencegah duplikasi prefix /api/v1.
     */
    public function test_23_build_url_prevents_duplicate_api_v1_prefix(): void
    {
        // Kondisi 1: base_url sudah berakhiran /api/v1
        config(['infor_arsip.base_url' => 'https://arsip.example.ac.id/api/v1']);
        $service1 = new InforArsipService();
        $this->assertEquals('https://arsip.example.ac.id/api/v1/documents/issue', $service1->buildUrl('/documents/issue'));
        $this->assertEquals('https://arsip.example.ac.id/api/v1/documents/issue', $service1->buildUrl('/api/v1/documents/issue'));

        // Kondisi 2: base_url berupa origin murni tanpa /api/v1
        config(['infor_arsip.base_url' => 'https://arsip.example.ac.id']);
        $service2 = new InforArsipService();
        $this->assertEquals('https://arsip.example.ac.id/api/v1/documents/issue', $service2->buildUrl('/documents/issue'));
        $this->assertEquals('https://arsip.example.ac.id/api/v1/documents/issue', $service2->buildUrl('/api/v1/documents/issue'));
    }

    /**
     * Uji 24: Seluruh fitur dan endpoint Infor-Arsip dinonaktifkan saat INFOR_ARSIP_ENABLED false.
     */
    public function test_24_all_infor_arsip_features_are_disabled_when_flag_is_false(): void
    {
        config(['infor_arsip.enabled' => false]);

        $service = new InforArsipService();
        $this->assertFalse($service->isConfigured());

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-DISABLED-01',
            'status' => 'disetujui_kaprodi',
            'preliminary_pdf_path' => 'surat/preliminary/dummy.pdf',
        ]);

        $dispatchResult = $service->sendLetter($surat);
        $this->assertFalse($dispatchResult['success']);
        $this->assertStringContainsString('dinonaktifkan', $dispatchResult['error']);

        $statusResult = $service->checkStatus($surat);
        $this->assertFalse($statusResult['success']);
        $this->assertStringContainsString('dinonaktifkan', $statusResult['error']);

        $downloadResult = $service->downloadFinalPdf($surat, 'doc-123', 'fake-hash');
        $this->assertFalse($downloadResult['success']);
        $this->assertStringContainsString('dinonaktifkan', $downloadResult['error']);

        // Endpoint verifikasi ditolak dengan status 503
        $this->postJson('/api/v1/infor-arsip/verify-approval', [
            'approval_ref' => 'APV-DISABLED-01',
            'preliminary_pdf_hash' => str_repeat('a', 64),
        ])->assertStatus(503);

        // Webhook published ditolak dengan status 503
        $this->postJson('/api/v1/infor-arsip/webhook/document-published', [
            'approval_ref' => 'APV-DISABLED-01',
        ])->assertStatus(503);

        // Webhook failed ditolak dengan status 503
        $this->postJson('/api/v1/infor-arsip/webhook/document-failed', [
            'approval_ref' => 'APV-DISABLED-01',
        ])->assertStatus(503);

        // Endpoint download surat resmi QR mahasiswa ditolak dengan status 503
        $user = User::create([
            'name' => 'Mhs Test Disabled',
            'email' => 'mhs.disabled@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'mahasiswa',
            'status' => 'aktif',
        ]);
        $this->actingAs($user)
            ->get("/mahasiswa/surat-resmi/{$surat->id}/download")
            ->assertStatus(503);
    }

    /**
     * Uji 25: Webhook tanpa signature ditolak (401), termasuk bila menyertakan Bearer service_token.
     */
    public function test_25_webhook_without_signature_is_rejected_even_with_bearer_token(): void
    {
        config(['infor_arsip.webhook_secret' => 'webhook_secret_stage2a_25']);
        config(['infor_arsip.service_token' => 'service_token_should_not_bypass']);

        $payload = json_encode([
            'event_id' => 'evt-no-sig-25',
            'document_id' => 'DOC-25',
            'approval_ref' => 'APV-25',
            'final_pdf_sha256' => str_repeat('a', 64),
        ]);

        $resPublished = $this->call('POST', '/api/v1/infor-arsip/webhook/document-published', [], [], [], [
            'HTTP_X-Infor-Arsip-Timestamp' => (string) time(),
            'HTTP_AUTHORIZATION' => 'Bearer service_token_should_not_bypass',
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $payload);

        $resPublished->assertStatus(401);

        $resFailed = $this->call('POST', '/api/v1/infor-arsip/webhook/document-failed', [], [], [], [
            'HTTP_X-Infor-Arsip-Timestamp' => (string) time(),
            'HTTP_AUTHORIZATION' => 'Bearer service_token_should_not_bypass',
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $payload);

        $resFailed->assertStatus(401);
    }

    /**
     * Uji 26: Webhook dengan signature tidak valid ditolak (401), termasuk bila menyertakan Bearer service_token.
     */
    public function test_26_webhook_with_invalid_signature_is_rejected_even_with_bearer_token(): void
    {
        config(['infor_arsip.webhook_secret' => 'webhook_secret_stage2a_26']);
        config(['infor_arsip.service_token' => 'service_token_should_not_bypass']);

        $payload = json_encode([
            'event_id' => 'evt-bad-sig-26',
            'approval_ref' => 'APV-26',
        ]);

        $response = $this->call('POST', '/api/v1/infor-arsip/webhook/document-failed', [], [], [], [
            'HTTP_X-Infor-Arsip-Signature' => str_repeat('0', 64),
            'HTTP_X-Infor-Arsip-Timestamp' => (string) time(),
            'HTTP_AUTHORIZATION' => 'Bearer service_token_should_not_bypass',
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $payload);

        $response->assertStatus(401);
    }

    /**
     * Uji 27: Webhook dengan timestamp hilang, format tidak valid, atau kedaluwarsa ditolak (401).
     */
    public function test_27_webhook_with_missing_or_expired_timestamp_is_rejected(): void
    {
        config(['infor_arsip.webhook_secret' => 'webhook_secret_stage2a_27']);
        config(['infor_arsip.webhook_tolerance_seconds' => 300]);

        $payload = json_encode([
            'event_id' => 'evt-ts-27',
            'approval_ref' => 'APV-27',
        ]);
        $signature = hash_hmac('sha256', $payload, 'webhook_secret_stage2a_27');

        // 1. Timestamp hilang
        $this->call('POST', '/api/v1/infor-arsip/webhook/document-failed', [], [], [], [
            'HTTP_X-Infor-Arsip-Signature' => $signature,
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(401);

        // 2. Timestamp format non-unix / tidak valid
        $this->call('POST', '/api/v1/infor-arsip/webhook/document-failed', [], [], [], [
            'HTTP_X-Infor-Arsip-Signature' => $signature,
            'HTTP_X-Infor-Arsip-Timestamp' => 'not-a-timestamp',
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(401);

        // 3. Timestamp kedaluwarsa (> 300 detik lampau)
        $this->call('POST', '/api/v1/infor-arsip/webhook/document-failed', [], [], [], [
            'HTTP_X-Infor-Arsip-Signature' => $signature,
            'HTTP_X-Infor-Arsip-Timestamp' => (string) (time() - 301),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(401);

        // 4. Timestamp terlalu jauh di masa depan (> 300 detik)
        $this->call('POST', '/api/v1/infor-arsip/webhook/document-failed', [], [], [], [
            'HTTP_X-Infor-Arsip-Signature' => $signature,
            'HTTP_X-Infor-Arsip-Timestamp' => (string) (time() + 301),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(401);
    }

    /**
     * Uji 28: Replay event webhook dengan event_id yang sama mengembalikan 200 idempoten tanpa mengunduh ulang IA-03,
     * dan menolak konflik payload berbeda dengan 409 Conflict.
     */
    public function test_28_webhook_replay_event_is_rejected(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'https://arsip.example.test']);
        config(['infor_arsip.api_key' => 'ia03_api_key_28']);
        config(['infor_arsip.webhook_secret' => 'webhook_secret_stage2a_28']);

        Storage::fake('local');
        $finalPdfBody = '%PDF-1.4 Official Stamped Replay Test';
        $finalPdfHash = hash('sha256', $finalPdfBody);

        $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-REPLAY-PUB-28',
            'source_document_id' => 'SRC-REPLAY-28',
            'idempotency_key' => 'uuid-replay-28',
            'status' => 'dikirim_ke_arsip',
        ]);

        Http::fake([
            'https://arsip.example.test/api/v1/documents/DOC-REPLAY-28/download' => Http::response($finalPdfBody, 200, [
                'Content-Type' => 'application/pdf',
            ]),
        ]);

        $payload = [
            'event_id' => 'evt-unique-replay-28',
            'document_id' => 'DOC-REPLAY-28',
            'source_document_id' => 'SRC-REPLAY-28',
            'final_pdf_sha256' => $finalPdfHash,
        ];

        $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', $payload, 'webhook_secret_stage2a_28', time())
            ->assertStatus(200);

        // Replay identik meski cache dibersihkan mengembalikan 200 idempoten dan tidak mengunduh ulang IA-03
        Cache::flush();
        $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', $payload, 'webhook_secret_stage2a_28', time() + 1)
            ->assertStatus(200)
            ->assertJson(['idempotent' => true]);

        Http::assertSentCount(1);

        // Event_id sama dengan payload berbeda harus ditolak 409 Conflict
        $tamperedPayload = $payload;
        $tamperedPayload['document_id'] = 'DOC-TAMPERED-28';
        $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', $tamperedPayload, 'webhook_secret_stage2a_28', time() + 2)
            ->assertStatus(409);
    }

    /**
     * Uji 29: Payload download_url menuju domain eksternal diblokir dan API key tidak pernah dikirim.
     */
    public function test_29_webhook_download_url_to_external_domain_is_blocked_without_api_key_leak(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'https://arsip.example.test']);
        config(['infor_arsip.api_key' => 'super_secret_api_key_never_leak']);
        config(['infor_arsip.webhook_secret' => 'webhook_secret_stage2a_29']);

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-SSRF-29',
            'idempotency_key' => 'uuid-ssrf-29',
            'status' => 'dikirim_ke_arsip',
        ]);

        Http::fake();

        // 1. Webhook membawa download_url eksternal
        $response = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', [
            'event_id' => 'evt-ssrf-29',
            'document_id' => 'DOC-SSRF-29',
            'approval_ref' => 'APV-SSRF-29',
            'final_pdf_sha256' => str_repeat('a', 64),
            'download_url' => 'https://attacker.evil.test/steal-api-key.pdf',
        ], 'webhook_secret_stage2a_29');

        $response->assertStatus(422);
        $this->assertEquals('dikirim_ke_arsip', $surat->fresh()->status);
        Http::assertNothingSent();

        // 2. Pemanggilan langsung fetchAndStoreFinalPdf dengan domain eksternal juga ditolak sebelum request HTTP
        $service = new InforArsipService();
        $directResult = $service->fetchAndStoreFinalPdf($surat, 'https://169.254.169.254/latest/meta-data/', str_repeat('a', 64));

        $this->assertFalse($directResult['success']);
        $this->assertTrue($directResult['ssrf_blocked'] ?? false);
        Http::assertNothingSent();
    }

    /**
     * Uji 30: Redirect ke domain eksternal diblokir tanpa mengikuti redirect atau membocorkan kredensial.
     */
    public function test_30_redirect_to_external_domain_is_blocked_without_leaking_credentials(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'https://arsip.example.test']);
        config(['infor_arsip.api_key' => 'super_secret_api_key_30']);

        Storage::fake('local');
        $preliminaryPath = 'surat/preliminary/redirect_test_30.pdf';
        Storage::disk('local')->put($preliminaryPath, '%PDF-1.4 Preliminary 30');

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-REDIRECT-30',
            'idempotency_key' => 'uuid-redirect-30',
            'preliminary_pdf_path' => $preliminaryPath,
            'preliminary_pdf_hash' => hash('sha256', '%PDF-1.4 Preliminary 30'),
            'status' => 'disetujui_kaprodi',
        ]);

        // IA-03 mengembalikan 302 redirect ke domain eksternal
        Http::fake([
            'https://arsip.example.test/api/v1/documents/DOC-REDIR-30/download' => Http::response('', 302, [
                'Location' => 'https://evil-redirect.test/capture-bearer',
            ]),
            'https://arsip.example.test/api/v1/documents/issue' => Http::response('', 302, [
                'Location' => 'https://evil-redirect.test/capture-issue',
            ]),
        ]);

        $service = new InforArsipService();

        $downloadResult = $service->downloadFinalPdf($surat, 'DOC-REDIR-30', str_repeat('b', 64));
        $this->assertFalse($downloadResult['success']);
        $this->assertTrue($downloadResult['redirect_blocked'] ?? false);

        $issueResult = $service->sendLetter($surat);
        $this->assertFalse($issueResult['success']);
        $this->assertNotEquals('gagal_terbit', $surat->fresh()->status);

        Http::assertNotSent(function ($request) {
            return str_contains($request->url(), 'evil-redirect.test');
        });
        Http::assertSentCount(2);
    }

    /**
     * Uji 31: HTTP 429, HTTP 503, dan timeout tidak menandai surat sebagai gagal_terbit definitif.
     */
    public function test_31_transient_429_503_and_timeout_do_not_mark_gagal_terbit(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'https://arsip.example.test']);
        config(['infor_arsip.api_key' => 'api_key_31']);
        config(['infor_arsip.retry_times' => 2]);
        config(['infor_arsip.retry_sleep' => 0]);

        Storage::fake('local');
        $preliminaryPath = 'surat/preliminary/transient_31.pdf';
        Storage::disk('local')->put($preliminaryPath, '%PDF-1.4 Preliminary 31');
        $hash = hash('sha256', '%PDF-1.4 Preliminary 31');

        // Skenario A: HTTP 429 berulang
        $surat429 = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-429-31',
            'idempotency_key' => 'uuid-429-31',
            'preliminary_pdf_path' => $preliminaryPath,
            'preliminary_pdf_hash' => $hash,
            'status' => 'disetujui_kaprodi',
        ]);

        Http::fake([
            'https://arsip.example.test/api/v1/documents/issue' => Http::response(['message' => 'Too Many Requests'], 429),
        ]);

        $service = new InforArsipService();
        $res429 = $service->sendLetter($surat429);

        $this->assertFalse($res429['success']);
        $this->assertTrue($res429['transient'] ?? false);
        $this->assertEquals('dikirim_ke_arsip', $surat429->fresh()->status);
        $this->assertEquals('unknown', $surat429->fresh()->sync_status);
        $this->assertTrue($surat429->fresh()->needsReconciliation());

        // Skenario B: HTTP 503 berulang
        Http::fake([
            'https://arsip.example.test/api/v1/documents/issue' => Http::response(['message' => 'Service Unavailable'], 503),
        ]);

        $surat503 = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-503-31',
            'idempotency_key' => 'uuid-503-31',
            'preliminary_pdf_path' => $preliminaryPath,
            'preliminary_pdf_hash' => $hash,
            'status' => 'disetujui_kaprodi',
        ]);

        $res503 = $service->sendLetter($surat503);

        $this->assertFalse($res503['success']);
        $this->assertTrue($res503['transient'] ?? false);
        $this->assertEquals('dikirim_ke_arsip', $surat503->fresh()->status);
        $this->assertEquals('unknown', $surat503->fresh()->sync_status);

        // Skenario C: Timeout (ConnectionException)
        Http::fake([
            'https://arsip.example.test/api/v1/documents/issue' => function () {
                throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out');
            },
        ]);

        $suratTimeout = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-TIMEOUT-31',
            'idempotency_key' => 'uuid-timeout-31',
            'preliminary_pdf_path' => $preliminaryPath,
            'preliminary_pdf_hash' => $hash,
            'status' => 'disetujui_kaprodi',
        ]);

        $resTimeout = $service->sendLetter($suratTimeout);

        $this->assertFalse($resTimeout['success']);
        $this->assertTrue($resTimeout['timeout'] ?? false);
        $this->assertEquals('dikirim_ke_arsip', $suratTimeout->fresh()->status);
        $this->assertEquals('timeout', $suratTimeout->fresh()->sync_status);
        $this->assertTrue($suratTimeout->fresh()->needsReconciliation());
    }

    /**
     * Uji 32: Retry pada error sementara menggunakan idempotency key yang sama persis.
     */
    public function test_32_retry_uses_same_idempotency_key_across_transient_failures(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'https://arsip.example.test']);
        config(['infor_arsip.api_key' => 'api_key_32']);
        config(['infor_arsip.retry_times' => 3]);
        config(['infor_arsip.retry_sleep' => 0]);

        Storage::fake('local');
        $preliminaryPath = 'surat/preliminary/retry_32.pdf';
        Storage::disk('local')->put($preliminaryPath, '%PDF-1.4 Preliminary 32');

        $fixedKey = 'c9a646d3-9c61-4cc9-bc8c-8e434f8a9e32';
        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-RETRY-32',
            'source_document_id' => 'SRC-RETRY-32',
            'idempotency_key' => $fixedKey,
            'preliminary_pdf_path' => $preliminaryPath,
            'preliminary_pdf_hash' => hash('sha256', '%PDF-1.4 Preliminary 32'),
            'status' => 'disetujui_kaprodi',
        ]);

        Http::fake([
            'https://arsip.example.test/api/v1/documents/issue' => Http::sequence()
                ->push(['message' => 'Temporarily Unavailable'], 503)
                ->push(['message' => 'Rate Limited'], 429)
                ->push([
                    'status' => 'processing',
                    'document_id' => 'DOC-RETRY-32',
                    'idempotency_key' => $fixedKey,
                ], 202),
        ]);

        $service = new InforArsipService();
        $result = $service->sendLetter($surat);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['queued']);
        $this->assertEquals('dikirim_ke_arsip', $surat->fresh()->status);
        $this->assertEquals('processing', $surat->fresh()->sync_status);
        $this->assertEquals($fixedKey, $surat->fresh()->idempotency_key);

        Http::assertSentCount(3);
        Http::assertSent(function ($request) use ($fixedKey) {
            return $request->hasHeader('Idempotency-Key', $fixedKey)
                && $request->hasHeader('X-Idempotency-Key', $fixedKey);
        });
    }

    /**
     * Uji 33: Respons tidak diketahui/timeout tidak memicu pengiriman ulang dengan identifier baru dan dapat direkonsiliasi IA-02.
     */
    public function test_33_unknown_or_timeout_response_prevents_duplicate_issuance_and_reconciles_via_ia02(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'https://arsip.example.test']);
        config(['infor_arsip.api_key' => 'api_key_33']);

        Storage::fake('local');
        $preliminaryPath = 'surat/preliminary/reconcile_33.pdf';
        Storage::disk('local')->put($preliminaryPath, '%PDF-1.4 Preliminary 33');

        $fixedKey = 'd1a646d3-9c61-4cc9-bc8c-8e434f8a9e33';
        $finalPdfBody = '%PDF-1.4 Final Reconciled PDF 33';
        $finalPdfHash = hash('sha256', $finalPdfBody);

        $surat = $this->createTestSurat([
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-RECON-33',
            'source_document_id' => 'SRC-RECON-33',
            'idempotency_key' => $fixedKey,
            'preliminary_pdf_path' => $preliminaryPath,
            'preliminary_pdf_hash' => hash('sha256', '%PDF-1.4 Preliminary 33'),
            'status' => 'dikirim_ke_arsip',
            'sync_status' => 'unknown',
        ]);

        Http::fake([
            "https://arsip.example.test/api/v1/documents/by-idempotency/{$fixedKey}/status*" => Http::response([
                'status' => 'issued',
                'idempotency_key' => $fixedKey,
                'document_id' => 'DOC-RECON-33',
                'final_pdf_sha256' => $finalPdfHash,
            ], 200),
            'https://arsip.example.test/api/v1/documents/DOC-RECON-33/download' => Http::response($finalPdfBody, 200, [
                'Content-Type' => 'application/pdf',
            ]),
        ]);

        $service = new InforArsipService();

        // 1. Mencoba sendLetter ulang saat status belum pasti harus ditolak tanpa request /documents/issue
        $reissueAttempt = $service->sendLetter($surat);
        $this->assertFalse($reissueAttempt['success']);
        $this->assertTrue($reissueAttempt['requires_reconciliation'] ?? false);
        $this->assertEquals($fixedKey, $surat->fresh()->idempotency_key);
        $this->assertEquals('APV-RECON-33', $surat->fresh()->approval_ref);
        Http::assertNothingSent();

        // 2. Rekonsiliasi IA-02 + unduh IA-03 menyelesaikan penerbitan tanpa penerbitan ganda
        $reconcileResult = $service->reconcileStatus($surat->fresh());
        $this->assertTrue($reconcileResult['success']);
        $this->assertEquals('terbit', $surat->fresh()->status);
        $this->assertEquals('synced', $surat->fresh()->sync_status);
        $this->assertEquals($finalPdfHash, $surat->fresh()->final_pdf_hash);
        $this->assertTrue(Storage::disk('local')->exists($surat->fresh()->final_pdf_path));

        Http::assertNotSent(function ($request) {
            return str_contains($request->url(), '/documents/issue');
        });
    }

    /**
     * Uji 34: Skema non-HTTPS ditolak ketika kebijakan wajib HTTPS aktif.
     */
    public function test_34_https_scheme_is_enforced_when_require_https_enabled(): void
    {
        config(['infor_arsip.enabled' => true]);
        config(['infor_arsip.base_url' => 'http://arsip.example.test']);
        config(['infor_arsip.require_https' => true]);
        config(['infor_arsip.api_key' => 'api_key_34']);

        $service = new InforArsipService();
        $this->assertFalse($service->isConfigured());

        $check = $service->validateTrustedUrl('http://arsip.example.test/api/v1/documents/DOC-1/download');
        $this->assertFalse($check['valid']);
    }
}
